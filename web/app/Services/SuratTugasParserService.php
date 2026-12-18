<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class SuratTugasParserService
{
    public function parse(string $filePath, ?string $originalName = null): array
    {
        $python = config('lpd.python_bin', 'python');
        $script = config('lpd.parse_st_script');
        if (!$script || !file_exists($script)) {
            throw new RuntimeException("Script parser Surat Tugas tidak ditemukan: {$script}");
        }

        $tesseract = (string) config('lpd.tesseract_bin', '');
        $orig = $originalName ?: basename($filePath);

        $res = Process::timeout(90)->run([$python, $script, $filePath, $tesseract, $orig]);
        if (!$res->successful()) {
            throw new RuntimeException('Gagal memindai Surat Tugas: ' . ($res->errorOutput() ?: $res->output()));
        }

        $decoded = json_decode($res->output(), true);
        if (!is_array($decoded) || !($decoded['ok'] ?? false)) {
            throw new RuntimeException('Format Surat Tugas tidak terbaca: ' . ($decoded['error'] ?? $res->output()));
        }

        return $decoded;
    }
}
