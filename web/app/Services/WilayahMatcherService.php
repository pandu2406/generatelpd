<?php

namespace App\Services;

class WilayahMatcherService
{
    private ?array $data = null;

    private function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        $path = storage_path('app/geo/batanghari_wilayah.json');
        if (file_exists($path)) {
            $decoded = json_decode(file_get_contents($path), true);
            if (is_array($decoded)) {
                return $this->data = $decoded;
            }
        }
        return $this->data = ['kecamatan' => [], 'keldes' => []];
    }

    /**
     * Resolve noisy OCR location text (e.g. "Tapalisari, Mersam, BatangHari")
     * against the official 124 Desa/Kelurahan & 8 Kecamatan of Kab. Batang Hari.
     *
     * @return array{desa: ?string, kecamatan: ?string, clean_location: ?string}
     */
    public function resolveFromOcr(?string $locationHint, ?string $rawOcr = null): array
    {
        $dict = $this->load();
        $keldes = $dict['keldes'] ?? [];
        $kecList = $dict['kecamatan'] ?? [];

        $text = trim((string) $locationHint);
        if ($text === '' && $rawOcr) {
            $text = $rawOcr;
        }
        if ($text === '' || empty($keldes)) {
            return ['desa' => null, 'kecamatan' => null, 'clean_location' => $locationHint];
        }

        // First detect Kecamatan hint from text (fuzzy across segments and tokens)
        $matchedKec = null;
        $segments = array_values(array_filter(array_map('trim', preg_split('/[,|\n]+/', $text))));
        $words = array_values(array_filter(preg_split('/[\s,|.]+/', $text)));

        foreach (array_merge($segments, $words) as $seg) {
            $segClean = $this->norm($seg);
            if (strlen($segClean) < 4) {
                continue;
            }
            $bestK = null;
            $bestScore = 0;
            foreach ($kecList as $k) {
                $kNorm = $this->norm($k);
                similar_text($segClean, $kNorm, $pct);
                if ($pct > $bestScore) {
                    $bestScore = $pct;
                    $bestK = $k;
                }
            }
            if ($bestScore >= 75) {
                $matchedKec = $bestK;
                break;
            }
        }

        // Also check 2-3 word kecamatan names (e.g. "Muara Bulian", "Maro Sebo Ulu") inside normalized text
        if (!$matchedKec) {
            $fullNorm = $this->norm($text);
            foreach ($kecList as $k) {
                if (str_contains($fullNorm, $this->norm($k))) {
                    $matchedKec = $k;
                    break;
                }
            }
        }

        // Prepare candidate village text: take first segment, and strip matched kecamatan name if comma was missed by OCR
        $firstSeg = $segments[0] ?? $text;
        $firstStripped = preg_replace('/^(desa|kelurahan|kel\.?)\s+/i', '', $firstSeg);
        if ($matchedKec) {
            $firstStripped = preg_replace('/\b' . preg_quote($matchedKec, '/') . '\b/i', '', $firstStripped);
        }
        $firstClean = $this->norm($firstStripped);
        if ($firstClean === '') {
            $firstClean = $this->norm($firstSeg);
        }

        // Now match Desa against official dictionary across all candidate segments (handles street-prefixed addresses like "Jl. Lintas ..., Pelayangan, Batang Hari")
        $candidateSegs = [$firstClean];
        foreach ($segments as $seg) {
            $s = preg_replace('/^(desa|kelurahan|kel\.?|jl\.?|jalan)\s+/i', '', $seg);
            if ($matchedKec) {
                $s = preg_replace('/\b' . preg_quote($matchedKec, '/') . '\b/i', '', $s);
            }
            $sn = $this->norm($s);
            if (strlen($sn) >= 4 && !in_array($sn, ['batanghari', 'jambi', 'regency', 'indonesia'], true)) {
                $candidateSegs[] = $sn;
            }
        }
        $candidateSegs = array_values(array_unique($candidateSegs));

        $bestDesa = null;
        $bestDesaKec = null;
        $bestDesaScore = 0;

        foreach ($keldes as $row) {
            $dName = $row['desa'];
            $kName = $row['kecamatan'];
            $dNorm = $this->norm($dName);
            if ($dNorm === '') {
                continue;
            }

            foreach ($candidateSegs as $cand) {
                similar_text($cand, $dNorm, $pct1);
                $bonus = ($matchedKec && strcasecmp($matchedKec, $kName) === 0) ? 12 : 0;
                $score = $pct1 + $bonus;

                if ($score > $bestDesaScore) {
                    $bestDesaScore = $score;
                    $bestDesa = $dName;
                    $bestDesaKec = $kName;
                }
            }
        }

        if ($bestDesaScore >= 68 && $bestDesa) {
            $finalKec = $bestDesaKec ?: $matchedKec;
            return [
                'desa' => $bestDesa,
                'kecamatan' => $finalKec,
                'clean_location' => "{$bestDesa}, Kec. {$finalKec}, Kab. Batang Hari",
            ];
        }

        if ($matchedKec) {
            return [
                'desa' => null,
                'kecamatan' => $matchedKec,
                'clean_location' => $text,
            ];
        }

        return ['desa' => null, 'kecamatan' => null, 'clean_location' => $locationHint];
    }

    private function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($s)));
    }
}
