<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleDriveSyncService
{
    public function __construct(
        private readonly WhatsAppExportService $waExport,
    ) {}

    public function syncFolder(string $folderUrlOrId, ?int $suratTugasId, bool $persistPreview = false): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(900);
        }

        $python = config('lpd.python_bin', 'python');
        $script = config('lpd.sync_gdrive_script');
        if (!file_exists($script)) {
            throw new RuntimeException("Script sinkronisasi GDrive tidak ditemukan: {$script}");
        }

        if ($persistPreview && $suratTugasId) {
            $relFolder = 'tmp/gdrive_st_' . $suratTugasId;
            if (Storage::disk('local')->exists($relFolder)) {
                Storage::disk('local')->deleteDirectory($relFolder);
            }
        } else {
            $relFolder = 'tmp/gdrive_' . Str::uuid();
        }

        $absFolder = Storage::disk('local')->path($relFolder);
        if (!is_dir($absFolder)) {
            mkdir($absFolder, 0775, true);
        }

        $res = Process::timeout(300)
            ->env(['GDRIVE_API_KEY' => (string) config('lpd.gdrive_api_key', '')])
            ->run([$python, $script, $folderUrlOrId, $absFolder]);

        if (!$res->successful()) {
            $decodedErr = json_decode($res->output(), true);
            $msg = $decodedErr['error'] ?? ($res->errorOutput() ?: $res->output());
            throw new RuntimeException($msg);
        }

        $payload = json_decode($res->output(), true);
        if (!is_array($payload) || !($payload['ok'] ?? false)) {
            throw new RuntimeException($payload['error'] ?? 'Gagal sinkronisasi Google Drive.');
        }

        $files = [];
        foreach ($payload['files'] ?? [] as $f) {
            $abs = $f['path'] ?? '';
            if (!$abs || !file_exists($abs)) {
                continue;
            }
            $base = basename($abs);
            $relPath = $relFolder . '/' . $base;
            $files[] = [
                'rel_path' => $relPath,
                'orig_name' => $f['orig_name'] ?? $base,
                'sender_hint' => $f['sender_hint'] ?? null,
            ];
        }

        $skippedPdfs = $payload['skipped_pdfs'] ?? [];

        if (empty($files) && empty($skippedPdfs)) {
            throw new RuntimeException('Tidak ada file foto atau paket WA ditemukan di folder Google Drive tersebut.');
        }

        $chatContent = null;
        if (!empty($payload['chat_txt_path']) && file_exists($payload['chat_txt_path'])) {
            $chatContent = file_get_contents($payload['chat_txt_path']);
        }

        $result = !empty($files)
            ? $this->waExport->processExportFiles($files, $chatContent, $suratTugasId)
            : [
                'groups' => [],
                'ignored' => [],
                'stats' => [
                    'total_uploaded' => 0,
                    'field_photos' => 0,
                    'ignored_count' => 0,
                    'report_groups' => 0,
                ],
            ];

        $out = [
            'ok' => true,
            'folder_id' => $payload['folder_id'] ?? null,
            'has_chat_txt' => $chatContent !== null,
            'downloaded_count' => count($files),
            'skipped_pdfs' => $skippedPdfs,
            'synced_at' => now()->toIso8601String(),
        ] + $result;

        if ($persistPreview && $suratTugasId) {
            Storage::disk('local')->put(
                "previews/st_{$suratTugasId}.json",
                json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
        }

        return $out;
    }
}
