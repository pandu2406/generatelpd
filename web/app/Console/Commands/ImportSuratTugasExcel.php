<?php

namespace App\Console\Commands;

use App\Services\SuratTugasExcelImportService;
use Illuminate\Console\Command;

class ImportSuratTugasExcel extends Command
{
    protected $signature = 'lpd:import-st-excel {path : Path ke file Excel Register Surat Tugas (.xlsx)}';

    protected $description = 'Impor daftar Surat Tugas per petugas dari file Excel ke tabel surat_tugas_entries';

    public function handle(SuratTugasExcelImportService $importer): int
    {
        $path = (string) $this->argument('path');
        if (!file_exists($path)) {
            $this->error("File Excel tidak ditemukan: {$path}");
            return self::FAILURE;
        }

        $res = $importer->importFromExcel($path);

        $this->info('Impor Register Surat Tugas selesai:');
        $this->line(' - Sheet: ' . implode(', ', $res['sheets']));
        $this->line(" - Total baris terbaca: {$res['total_rows']} (unparsed date: {$res['unparsed_dates']})");
        $this->line(" - Baru: {$res['created']} | Diperbarui: {$res['updated']}");
        $this->line(" - Cocok petugas/mitra: {$res['matched_officers']} | Belum cocok: {$res['unmatched_officers']}");

        $yrSummary = collect($res['year_counts'])->map(fn ($c, $y) => "{$y}: {$c}")->implode(', ');
        $this->line(" - Sebaran tahun: {$yrSummary}");

        return self::SUCCESS;
    }
}
