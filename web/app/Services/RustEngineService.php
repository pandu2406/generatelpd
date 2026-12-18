<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class RustEngineService
{
    private function binPath(): string
    {
        $bin = config('lpd.rust_bin');
        if (!file_exists($bin)) {
            throw new RuntimeException("Rust engine binary tidak ditemukan di: {$bin}. Jalankan 'cargo build --release' di folder rust-engine.");
        }
        return $bin;
    }

    private function buildAnalyzeArgs(string $subcommand, string $photoPath): array
    {
        $args = [
            $this->binPath(),
            $subcommand,
            '--photo',
            $photoPath,
        ];

        $tess = config('lpd.tesseract_bin');
        if ($tess && file_exists($tess)) {
            $args[] = '--tesseract';
            $args[] = $tess;
        }

        $geojson = config('lpd.geojson_desa');
        if ($geojson && file_exists($geojson)) {
            $args[] = '--geojson';
            $args[] = $geojson;
        }

        return $args;
    }

    public function analyzePhoto(string $photoPath): array
    {
        $res = Process::timeout(45)->run($this->buildAnalyzeArgs('analyze-photo', $photoPath));
        if (!$res->successful()) {
            throw new RuntimeException('Gagal menganalisis foto di Rust engine: ' . ($res->errorOutput() ?: $res->output()));
        }

        $decoded = json_decode($res->output(), true);
        if (!is_array($decoded) || !($decoded['ok'] ?? false)) {
            throw new RuntimeException('Output analisis foto tidak valid: ' . $res->output());
        }

        return $decoded;
    }

    /**
     * Analyze many photos concurrently in bounded Process::pool chunks.
     *
     * @param array<int|string, string> $photoPathsMap key => absolute path
     * @return array<int|string, array{ok: bool, data?: array, error?: string}>
     */
    public function analyzePhotosBatch(array $photoPathsMap, int $concurrency = 4): array
    {
        $results = [];
        foreach (array_chunk($photoPathsMap, max(1, $concurrency), true) as $chunk) {
            $poolResults = Process::concurrently(function ($pool) use ($chunk) {
                foreach ($chunk as $key => $path) {
                    $pool->as((string) $key)
                        ->timeout(45)
                        ->command($this->buildAnalyzeArgs('analyze-photo', $path));
                }
            });

            foreach ($chunk as $key => $path) {
                $res = $poolResults[(string) $key] ?? null;
                if (!$res || !$res->successful()) {
                    $results[$key] = [
                        'ok' => false,
                        'error' => $res ? ($res->errorOutput() ?: $res->output()) : 'Proses analisis tidak merespons.',
                    ];
                    continue;
                }
                $decoded = json_decode($res->output(), true);
                if (!is_array($decoded) || !($decoded['ok'] ?? false)) {
                    $results[$key] = [
                        'ok' => false,
                        'error' => 'Output analisis foto tidak valid.',
                    ];
                    continue;
                }
                $results[$key] = [
                    'ok' => true,
                    'data' => $decoded,
                ];
            }
        }

        return $results;
    }

    public function analyzeVisum(string $visumPhotoPath): array
    {
        $res = Process::timeout(45)->run($this->buildAnalyzeArgs('analyze-visum', $visumPhotoPath));
        if (!$res->successful()) {
            throw new RuntimeException('Gagal menganalisis foto visum di Rust engine: ' . ($res->errorOutput() ?: $res->output()));
        }

        $decoded = json_decode($res->output(), true);
        if (!is_array($decoded) || !($decoded['ok'] ?? false)) {
            throw new RuntimeException('Output analisis visum tidak valid: ' . $res->output());
        }

        return $decoded;
    }

    public function generateDocx(array $payload, string $outputPath): string
    {
        $template = config('lpd.template_docx');
        if (!file_exists($template)) {
            throw new RuntimeException("Template DOCX tidak ditemukan di: {$template}");
        }

        $tmpDir = storage_path('app/tmp');
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }

        $jsonFile = $tmpDir . DIRECTORY_SEPARATOR . 'payload_' . uniqid('', true) . '.json';
        file_put_contents($jsonFile, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        try {
            $res = Process::timeout(45)->run([
                $this->binPath(),
                'generate-docx',
                '--template',
                $template,
                '--data',
                $jsonFile,
                '--output',
                $outputPath,
            ]);

            if (!$res->successful()) {
                throw new RuntimeException('Gagal generate DOCX di Rust engine: ' . ($res->errorOutput() ?: $res->output()));
            }
        } finally {
            if (file_exists($jsonFile)) {
                @unlink($jsonFile);
            }
        }

        return $outputPath;
    }
}
