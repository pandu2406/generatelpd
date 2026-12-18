<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PdfImageExtractorService
{
    /**
     * Render up to $maxPages pages of a PDF into JPEG files inside $destRelFolder (local disk).
     *
     * @return array<int, array{rel_path: string, abs_path: string, page_no: int}>
     */
    public function extractToLocalFolder(string $absPdfPath, string $destRelFolder, int $maxPages = 5): array
    {
        $python = config('lpd.python_bin', 'python');
        $script = config('lpd.pdf_to_images_script');
        if (!$script || !file_exists($script)) {
            throw new RuntimeException("Script konversi PDF ke gambar tidak ditemukan: {$script}");
        }

        $absDest = Storage::disk('local')->path($destRelFolder);
        if (!is_dir($absDest)) {
            mkdir($absDest, 0775, true);
        }

        $res = Process::timeout(60)->run([$python, $script, $absPdfPath, $absDest, (string) $maxPages]);
        if (!$res->successful()) {
            throw new RuntimeException('Gagal mengonversi PDF menjadi gambar: ' . ($res->errorOutput() ?: $res->output()));
        }

        $decoded = json_decode($res->output(), true);
        if (!is_array($decoded) || !($decoded['ok'] ?? false)) {
            throw new RuntimeException('Gagal membaca halaman PDF: ' . ($decoded['error'] ?? $res->output()));
        }

        $out = [];
        $normFolder = trim(str_replace('\\', '/', $destRelFolder), '/');
        foreach ($decoded['pages'] ?? [] as $pg) {
            $p = $pg['path'] ?? '';
            if (!$p || !file_exists($p)) {
                continue;
            }
            $out[] = [
                'rel_path' => $normFolder . '/' . basename($p),
                'abs_path' => $p,
                'page_no' => (int) ($pg['page_no'] ?? 1),
            ];
        }

        if (empty($out)) {
            throw new RuntimeException('PDF tidak memiliki halaman gambar yang dapat dibaca.');
        }

        return $out;
    }
}
