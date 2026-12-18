<?php

namespace App\Services;

use App\Models\ActivityAllocation;
use App\Models\Officer;
use App\Models\SuratTugas;
use App\Models\SuratTugasEntry;
use App\Models\TripReport;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WhatsAppExportService
{
    public function __construct(
        private readonly RustEngineService $rust,
        private readonly WilayahMatcherService $wilayah,
        private readonly ConflictValidatorService $validator,
    ) {}

    /**
     * Parse WhatsApp exported _chat.txt (Android & iOS formats) into filename => sender metadata.
     */
    public function parseChatTxt(string $content): array
    {
        // Remove UTF-8 BOM and invisible LTR/RTL directional markers used by WhatsApp around filenames
        $clean = str_replace(["\xEF\xBB\xBF", "\u{200E}", "\u{200F}", "\u{202A}", "\u{202C}"], '', $content);
        $lines = preg_split("/\r\n|\n|\r/", $clean);

        $map = [];
        $reAndroid = '/^(\d{1,2}\/\d{1,2}\/\d{2,4}),?\s+(\d{1,2}[:.]\d{2}(?:[:.]\d{2})?)\s*-\s*([^:]+?):\s*(.+)$/';
        $reIos = '/^\[(\d{1,2}\/\d{1,2}\/\d{2,4}),?\s+(\d{1,2}[:.]\d{2}(?:[:.]\d{2})?)\]\s*([^:]+?):\s*(.+)$/';
        $reFile = '/([A-Za-z0-9_\-\.]+\.(?:jpg|jpeg|png|webp))/i';

        $lastFileKey = null;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            $matched = null;
            if (preg_match($reAndroid, $line, $m)) {
                $matched = $m;
            } elseif (preg_match($reIos, $line, $m)) {
                $matched = $m;
            }

            if ($matched) {
                $waDate = $this->parseWaDate($matched[1]);
                $waTime = str_replace('.', ':', substr($matched[2], 0, 5));
                $senderRaw = trim(ltrim($matched[3], '~ '));
                $body = trim($matched[4]);

                if (preg_match($reFile, $body, $fm)) {
                    $fileKey = mb_strtolower($fm[1]);
                    $caption = trim(preg_replace('/\(file (?:attached|terlampir)\)|<attached:\s*[^>]+>/i', '', str_replace($fm[1], '', $body)));
                    $map[$fileKey] = [
                        'filename' => $fm[1],
                        'sender_raw' => $senderRaw,
                        'sender_phone' => $this->normalizePhone($senderRaw),
                        'wa_date' => $waDate,
                        'wa_time' => $waTime,
                        'caption' => $caption,
                    ];
                    $lastFileKey = $fileKey;
                } else {
                    $lastFileKey = null;
                }
            } elseif ($lastFileKey !== null && isset($map[$lastFileKey]) && mb_strlen($line) <= 100) {
                $map[$lastFileKey]['caption'] = trim($map[$lastFileKey]['caption'] . ' ' . $line);
            }
        }

        return $map;
    }

    public function matchOfficer(?string $senderRaw, ?string $senderPhone, ?int $suratTugasId = null): array
    {
        // Order officers so records with identitas_nomor are always preferred over duplicates without ID
        $officers = Officer::where('aktif', true)
            ->orderByRaw("CASE WHEN identitas_nomor IS NOT NULL AND TRIM(identitas_nomor) != '' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();

        // 1. Match by phone digits (last 9 digits handles 08xx vs +628xx vs 628xx)
        if ($senderPhone && strlen($senderPhone) >= 9) {
            $tail = substr($senderPhone, -9);
            foreach ($officers as $off) {
                $offPhone = $this->normalizePhone((string) $off->no_hp);
                if ($offPhone && strlen($offPhone) >= 9 && substr($offPhone, -9) === $tail) {
                    return ['officer' => $off, 'match_method' => 'No. HP Spaneng'];
                }
            }
        }

        // 2. Fallback: match by normalized name (exact, substring, Levenshtein <= 2, or two-token fuzzy)
        if ($senderRaw) {
            $senderBase = $this->normName($senderRaw);
            $senderTokens = $this->normTokens($senderRaw);

            if (strlen($senderBase) >= 4) {
                // 2a. Exact normalized match
                foreach ($officers as $off) {
                    $offBase = $this->normName($off->nama);
                    if ($offBase === $senderBase) {
                        return ['officer' => $off, 'match_method' => 'Nama Pengirim WA'];
                    }
                }

                // 2b. Substring match (length >= 5)
                if (strlen($senderBase) >= 5) {
                    foreach ($officers as $off) {
                        $offBase = $this->normName($off->nama);
                        if (strlen($offBase) >= 5 && (str_contains($offBase, $senderBase) || str_contains($senderBase, $offBase))) {
                            return ['officer' => $off, 'match_method' => 'Nama Pengirim WA'];
                        }
                    }
                }

                // 2c. Levenshtein <= 2 (len >= 6) or two-token fuzzy match (e.g. "Maya Marina Marpaung" vs "Maya Mariana M")
                foreach ($officers as $off) {
                    $offBase = $this->normName($off->nama);
                    if (strlen($senderBase) >= 6 && strlen($offBase) >= 6 && abs(strlen($offBase) - strlen($senderBase)) <= 2) {
                        if (levenshtein($senderBase, $offBase) <= 2) {
                            return ['officer' => $off, 'match_method' => 'Nama Pengirim WA'];
                        }
                    }

                    $offTokens = $this->normTokens($off->nama);
                    if (count($senderTokens) >= 2 && count($offTokens) >= 2) {
                        if ($senderTokens[0] === $offTokens[0] && strlen($senderTokens[1]) >= 4 && strlen($offTokens[1]) >= 4) {
                            if (levenshtein($senderTokens[1], $offTokens[1]) <= 1) {
                                return ['officer' => $off, 'match_method' => 'Nama Pengirim WA'];
                            }
                        }
                    }
                }
            }
        }

        return ['officer' => null, 'match_method' => null];
    }

    /**
     * Process extracted WA images + optional _chat.txt into grouped report candidates & ignored screenshots.
     *
     * @param array<int, array{rel_path: string, orig_name: string}> $files
     */
    public function processExportFiles(array $files, ?string $chatTxtContent, ?int $suratTugasId): array
    {
        $chatMap = $chatTxtContent ? $this->parseChatTxt($chatTxtContent) : [];
        $fieldItems = [];
        $ignoredItems = [];

        $validFiles = [];
        $absPathsMap = [];
        foreach ($files as $idx => $f) {
            $absPath = Storage::disk('local')->path($f['rel_path']);
            if (!file_exists($absPath)) {
                continue;
            }
            $validFiles[$idx] = $f;
            $absPathsMap[$idx] = $absPath;
        }

        $batchAnalyses = !empty($absPathsMap) ? $this->rust->analyzePhotosBatch($absPathsMap, 4) : [];

        $stAllocations = $suratTugasId
            ? ActivityAllocation::where('surat_tugas_id', $suratTugasId)->get()
            : collect();

        foreach ($validFiles as $idx => $f) {
            $relPath = $f['rel_path'];
            $origName = $f['orig_name'];
            $itemRes = $batchAnalyses[$idx] ?? ['ok' => false, 'error' => 'Gagal memproses gambar.'];

            if (!($itemRes['ok'] ?? false)) {
                $ignoredItems[] = [
                    'temp_path' => $relPath,
                    'filename' => $origName,
                    'preview_url' => route('reports.temp-preview', ['path' => rtrim(strtr(base64_encode($relPath), '+/', '-_'), '=')], false),
                    'reason' => 'Gagal membaca gambar: ' . ($itemRes['error'] ?? 'Unknown error'),
                ];
                continue;
            }

            $analysis = $itemRes['data'];

            $key = mb_strtolower(basename($origName));
            $chatMeta = $chatMap[$key] ?? null;
            $effectiveSender = $chatMeta['sender_raw'] ?? ($f['sender_hint'] ?? null);

            $isField = (bool) ($analysis['is_field_photo'] ?? true);
            if (!$isField) {
                $ignoredItems[] = [
                    'temp_path' => $relPath,
                    'filename' => $origName,
                    'sender' => $effectiveSender,
                    'preview_url' => route('reports.temp-preview', ['path' => rtrim(strtr(base64_encode($relPath), '+/', '-_'), '=')], false),
                    'reason' => $analysis['skip_reason'] ?? 'Bukan foto geotagging lapangan.',
                ];
                continue;
            }

            // Resolve clean Batang Hari Desa & Kecamatan
            $desa = '';
            $kec = '';
            $desaSource = '';
            if (!empty($analysis['geo_match']['nama_desa'])) {
                $desa = ucwords(strtolower($analysis['geo_match']['nama_desa']));
                $kec = ucwords(strtolower($analysis['geo_match']['nama_kecamatan'] ?? ''));
                $desaSource = 'photo';
            } else {
                $wil = $this->wilayah->resolveFromOcr($analysis['ocr']['location_hint'] ?? null, $analysis['ocr']['raw_ocr'] ?? null);
                $desa = $wil['desa'] ?? '';
                $kec = $wil['kecamatan'] ?? '';
                if ($desa !== '') {
                    $desaSource = 'photo';
                }
            }

            $matched = $this->matchOfficer($effectiveSender, $chatMeta['sender_phone'] ?? null, $suratTugasId);
            $officer = $matched['officer'];
            $matchMethod = $matched['match_method'];

            // Fallback: suggest from ActivityAllocation if WA sender unknown and Desa was detected,
            // or auto-fill Desa/Kecamatan from officer's allocation when photo has no location
            $allocId = null;
            $didampingi = '';
            $allocatedVillages = [];

            if ($officer && $stAllocations->isNotEmpty()) {
                $offNameNorm = $this->normName($officer->nama);
                $offAllocs = $stAllocations->filter(function (ActivityAllocation $al) use ($officer, $offNameNorm) {
                    return $al->ppl_officer_id === $officer->id
                        || $al->pml_officer_id === $officer->id
                        || ($offNameNorm !== '' && ($this->normName((string) $al->ppl_name) === $offNameNorm || $this->normName((string) $al->pml_name) === $offNameNorm));
                });

                $allocatedVillages = $offAllocs
                    ->map(fn (ActivityAllocation $al) => [
                        'allocation_id' => $al->id,
                        'desa' => $al->displayDesa(),
                        'kecamatan' => $al->displayKecamatan(),
                        'is_pml' => $al->pml_officer_id === $officer->id || $this->normName((string) $al->pml_name) === $offNameNorm,
                        'ppl_name' => $al->ppl_name ?: '',
                    ])
                    ->filter(fn ($v) => $v['desa'] !== '')
                    ->unique(fn ($v) => mb_strtolower($v['desa'] . '|' . $v['kecamatan']))
                    ->values()
                    ->all();

                if ($desa === '' && count($allocatedVillages) === 1) {
                    $v = $allocatedVillages[0];
                    $desa = $v['desa'];
                    $kec = $v['kecamatan'];
                    $desaSource = 'allocation';
                    $allocId = $v['allocation_id'];
                    if ($v['is_pml'] && $v['ppl_name'] !== '') {
                        $didampingi = $v['ppl_name'];
                    }
                }
            }

            if ($desa !== '' && $allocId === null) {
                $alQuery = $stAllocations->isNotEmpty()
                    ? $stAllocations->first(fn (ActivityAllocation $al) => strcasecmp($al->displayDesa(), $desa) === 0)
                    : ActivityAllocation::query()
                        ->when($suratTugasId, fn ($q) => $q->where('surat_tugas_id', $suratTugasId))
                        ->get()
                        ->first(fn (ActivityAllocation $al) => strcasecmp($al->displayDesa(), $desa) === 0);
                if ($alQuery) {
                    $allocId = $alQuery->id;
                    if (!$officer && $alQuery->pplOfficer) {
                        $officer = $alQuery->pplOfficer;
                        $matchMethod = 'Alokasi Desa';
                    } elseif ($officer && $officer->id === $alQuery->pml_officer_id) {
                        $didampingi = $alQuery->ppl_name ?: '';
                    }
                }
            }

            $bestDate = $analysis['best_date'] ?? ($chatMeta['wa_date'] ?? now()->toDateString());
            $bestTime = $analysis['best_time'] ?? ($chatMeta['wa_time'] ?? null);

            $score = ($analysis['best_lat'] !== null ? 20 : 0)
                + ($analysis['best_time'] !== null ? 15 : 0)
                + ($analysis['best_date'] !== null ? 10 : 0)
                + (($desa !== '') ? 10 : 0);

            $fieldItems[] = [
                'temp_path' => $relPath,
                'orig_name' => $origName,
                'preview_url' => route('reports.temp-preview', ['path' => rtrim(strtr(base64_encode($relPath), '+/', '-_'), '=')], false),
                'officer_id' => $officer?->id,
                'officer_name' => $officer?->nama ?? ($effectiveSender ?? 'Belum Dikenali'),
                'match_method' => $matchMethod,
                'sender_raw' => $effectiveSender,
                'allocation_id' => $allocId,
                'allocated_villages' => $allocatedVillages,
                'petugas_didampingi' => $didampingi,
                'tanggal' => $bestDate,
                'jam' => $bestTime ?: '-',
                'desa' => $desa,
                'kecamatan' => $kec,
                'desa_source' => $desaSource,
                'lat' => $analysis['best_lat'] ?? null,
                'lon' => $analysis['best_lon'] ?? null,
                'geo_detected_desa' => $analysis['geo_match']['nama_desa'] ?? '',
                'ocr_location_hint' => $analysis['ocr']['location_hint'] ?? '',
                'sha256' => $analysis['sha256'] ?? null,
                'dhash' => $analysis['dhash'] ?? null,
                'app_detected' => $analysis['ocr']['app_detected'] ?? null,
                'score' => $score,
            ];
        }

        // Group photos by (officer_or_sender, tanggal, desa) so 4 consecutive photos by 1 mitra become 1 report
        $groupedMap = [];
        foreach ($fieldItems as $item) {
            $whoKey = $item['officer_id'] ? ('O:' . $item['officer_id']) : ('S:' . mb_strtolower($item['sender_raw'] ?? Str::uuid()));
            $desaKey = $this->normName($item['desa']) ?: ('unknown_' . $item['orig_name']);
            $groupKey = $whoKey . '|' . $item['tanggal'] . '|' . $desaKey;

            if (!isset($groupedMap[$groupKey])) {
                $groupedMap[$groupKey] = [
                    'primary' => $item,
                    'photos' => [$item],
                ];
            } else {
                $groupedMap[$groupKey]['photos'][] = $item;
                if ($item['score'] > $groupedMap[$groupKey]['primary']['score']) {
                    $groupedMap[$groupKey]['primary'] = $item;
                }
            }
        }

        $stEntries = $suratTugasId
            ? SuratTugasEntry::where('surat_tugas_id', $suratTugasId)->get()
            : collect();
        $stParent = $suratTugasId ? SuratTugas::find($suratTugasId) : null;

        $groups = [];
        foreach ($groupedMap as $g) {
            $p = $g['primary'];
            $dup = $p['sha256']
                ? TripReport::with('officer')->where('geotag_sha256', $p['sha256'])->first()
                : null;

            $matchedEntry = $this->matchStEntry($stEntries, $p['officer_id'], $p['officer_name'] ?? $p['sender_raw']);
            $roleRegister = $matchedEntry
                ? (stripos($matchedEntry->tugas, 'pengawasan') !== false ? 'PML' : 'PPL')
                : null;
            $nomorStFormatted = null;
            $tanggalStEntry = null;
            if ($matchedEntry) {
                $tglStObj = $matchedEntry->tanggal_st ?? $stParent?->tanggal_st;
                $tanggalStEntry = $tglStObj?->format('Y-m-d');
                $yrSt = $tglStObj ? $tglStObj->format('Y') : date('Y');
                if ($matchedEntry->no_surtu) {
                    $nomorStFormatted = "B-{$matchedEntry->no_surtu}/15040/KP.650/{$yrSt}";
                }
            }

            $conflictCheck = ($p['officer_id'] && $suratTugasId && $p['desa'] !== '')
                ? $this->validator->validate([
                    'officer_id' => $p['officer_id'],
                    'surat_tugas_id' => $suratTugasId,
                    'tanggal_tugas' => $p['tanggal'],
                    'tanggal_laporan' => now()->toDateString(),
                    'desa' => $p['desa'],
                    'geotag_date' => $p['tanggal'],
                    'visum_date_input' => $p['tanggal'],
                    'geotag_sha256' => $p['sha256'],
                    'geotag_dhash' => $p['dhash'],
                    'geotag_lat' => $p['lat'],
                    'geotag_lon' => $p['lon'],
                    'geo_detected_desa' => $p['geo_detected_desa'],
                    'geo_polygon_desa' => $p['geo_detected_desa'],
                    'ocr_location_hint' => $p['ocr_location_hint'],
                ])
                : ['status' => $dup ? 'conflict' : 'valid', 'notes' => []];

            $groups[] = [
                'temp_path' => $p['temp_path'],
                'preview_url' => $p['preview_url'],
                'orig_name' => $p['orig_name'],
                'photo_count' => count($g['photos']),
                'all_filenames' => array_column($g['photos'], 'orig_name'),
                'officer_id' => $p['officer_id'],
                'officer_name' => $p['officer_name'],
                'match_method' => $p['match_method'],
                'sender_raw' => $p['sender_raw'],
                'allocation_id' => $p['allocation_id'],
                'allocated_villages' => $p['allocated_villages'] ?? [],
                'petugas_didampingi' => $p['petugas_didampingi'],
                'st_entry_id' => $matchedEntry?->id,
                'no_surtu' => $matchedEntry?->no_surtu,
                'nomor_st_formatted' => $nomorStFormatted,
                'tanggal_st' => $tanggalStEntry,
                'role_register' => $roleRegister,
                'tujuan_tugas_entry' => $matchedEntry?->tugas,
                'tanggal' => $p['tanggal'],
                'jam' => $p['jam'],
                'desa' => $p['desa'],
                'kecamatan' => $p['kecamatan'],
                'app_detected' => $p['app_detected'],
                'validation_status' => $conflictCheck['status'],
                'validation_notes' => $conflictCheck['notes'],
            ];
        }

        return [
            'groups' => $groups,
            'ignored' => $ignoredItems,
            'stats' => [
                'total_uploaded' => count($files),
                'field_photos' => count($fieldItems),
                'ignored_count' => count($ignoredItems),
                'report_groups' => count($groups),
            ],
        ];
    }

    private function parseWaDate(string $raw): ?string
    {
        $parts = explode('/', trim($raw));
        if (count($parts) !== 3) {
            return null;
        }
        $a = (int) $parts[0];
        $b = (int) $parts[1];
        $y = (int) $parts[2];
        if ($y < 100) {
            $y += 2000;
        }
        // Handle both DD/MM/YY (ID) and MM/DD/YY (US Android default)
        if ($b > 12 && $a <= 12) {
            [$m, $d] = [$a, $b];
        } else {
            [$d, $m] = [$a, $b];
        }
        if ($m < 1 || $m > 12 || $d < 1 || $d > 31) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    private function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $digits;
    }

    private function normName(string $name): string
    {
        $base = explode(',', $name)[0];
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($base)));
    }

    private function normTokens(string $name): array
    {
        $base = preg_replace('/[^a-z0-9\s]/', ' ', mb_strtolower(explode(',', $name)[0]));
        return array_values(array_filter(preg_split('/\s+/', trim($base)) ?: [], fn ($t) => $t !== ''));
    }

    private function matchStEntry($entries, ?int $officerId, ?string $rawName): ?SuratTugasEntry
    {
        if ($entries->isEmpty()) {
            return null;
        }

        if ($officerId) {
            $byId = $entries->firstWhere('officer_id', $officerId);
            if ($byId) {
                return $byId;
            }
        }

        $targetBase = $this->normName((string) $rawName);
        if ($targetBase === '') {
            return null;
        }
        $targetTokens = $this->normTokens((string) $rawName);

        foreach ($entries as $e) {
            $eb = $this->normName($e->nama_raw);
            if ($eb === $targetBase) {
                return $e;
            }
            if (strlen($targetBase) >= 5 && strlen($eb) >= 5 && (str_contains($eb, $targetBase) || str_contains($targetBase, $eb))) {
                return $e;
            }
            if (strlen($targetBase) >= 6 && strlen($eb) >= 6 && abs(strlen($eb) - strlen($targetBase)) <= 2 && levenshtein($targetBase, $eb) <= 2) {
                return $e;
            }
            $et = $this->normTokens($e->nama_raw);
            if (count($targetTokens) >= 2 && count($et) >= 2 && $targetTokens[0] === $et[0] && strlen($targetTokens[1]) >= 4 && strlen($et[1]) >= 4) {
                if (levenshtein($targetTokens[1], $et[1]) <= 1) {
                    return $e;
                }
            }
        }

        return null;
    }
}
