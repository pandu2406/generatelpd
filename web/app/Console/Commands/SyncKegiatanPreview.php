<?php

namespace App\Console\Commands;

use App\Models\SuratTugas;
use App\Services\GoogleDriveSyncService;
use Illuminate\Console\Command;

class SyncKegiatanPreview extends Command
{
    protected $signature = 'lpd:sync-kegiatan-preview {suratTugasId : ID Surat Tugas / Kegiatan}';

    protected $description = 'Sinkronkan folder Google Drive kegiatan ke daftar preview tanpa membuat DOCX';

    public function handle(GoogleDriveSyncService $gdriveSync): int
    {
        $st = SuratTugas::find($this->argument('suratTugasId'));
        if (!$st) {
            $this->error('Surat Tugas tidak ditemukan.');
            return self::FAILURE;
        }
        if (!$st->gdrive_folder_url) {
            $this->error('gdrive_folder_url belum diatur untuk kegiatan ini.');
            return self::FAILURE;
        }

        $res = $gdriveSync->syncFolder($st->gdrive_folder_url, $st->id, true);

        $stats = $res['stats'] ?? [];
        $this->info("Preview GDrive untuk '{$st->nama_kegiatan}' selesai:");
        $this->line(' - File gambar terunduh: ' . ($res['downloaded_count'] ?? 0));
        $this->line(' - Foto geotagging valid: ' . ($stats['field_photos'] ?? 0));
        $this->line(' - Calon laporan (group): ' . count($res['groups'] ?? []));
        $this->line(' - Foto diabaikan: ' . count($res['ignored'] ?? []));
        $this->line(' - PDF scan dilewati: ' . count($res['skipped_pdfs'] ?? []));

        return self::SUCCESS;
    }
}
