<?php

namespace App\Services;

use App\Models\Officer;
use App\Models\SuratTugas;
use App\Models\SuratTugasEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class SuratTugasExcelImportService
{
    public function parseExcel(string $excelPath): array
    {
        $python = config('lpd.python_bin', 'python');
        $script = config('lpd.parse_st_excel_script');
        if (!$script || !file_exists($script)) {
            throw new RuntimeException("Script parser Excel Surat Tugas tidak ditemukan: {$script}");
        }

        $res = Process::timeout(120)->run([$python, $script, $excelPath]);
        if (!$res->successful()) {
            throw new RuntimeException('Gagal membaca file Excel Surat Tugas: ' . ($res->errorOutput() ?: $res->output()));
        }

        $decoded = json_decode($res->output(), true);
        if (!is_array($decoded) || !($decoded['ok'] ?? false)) {
            throw new RuntimeException('Format Excel Surat Tugas tidak valid: ' . ($decoded['error'] ?? $res->output()));
        }

        return $decoded;
    }

    public function importFromExcel(string $excelPath): array
    {
        $parsed = $this->parseExcel($excelPath);
        $rows = $parsed['rows'] ?? [];
        if (empty($rows)) {
            throw new RuntimeException('Tidak ada baris Surat Tugas yang terbaca dari file Excel.');
        }

        $officers = Officer::all();
        $nipMap = [];
        $nameMap = [];
        $normOfficers = [];

        foreach ($officers as $off) {
            $nipNorm = preg_replace('/[^0-9]/', '', (string) $off->identitas_nomor);
            if (strlen($nipNorm) >= 15) {
                $nipMap[$nipNorm] = $off->id;
            }
            $base = $this->normalizeBaseName($off->nama);
            if ($base !== '') {
                $nameMap[$base] = $nameMap[$base] ?? $off->id;
                $normOfficers[] = ['id' => $off->id, 'base' => $base];
            }
        }

        // Map numeric ST code (e.g. "B-2840/15040/KP.650/2026" -> "2840") to SuratTugas id
        $stCodeMap = [];
        foreach (SuratTugas::all(['id', 'nomor_st']) as $st) {
            if (preg_match('/\b[A-Z]{1,3}-0*(\d+)\//i', (string) $st->nomor_st, $m)) {
                $stCodeMap[$m[1]] = $st->id;
            }
        }

        $existingKeys = SuratTugasEntry::whereIn(
            'source_key',
            array_column($rows, 'source_key')
        )->pluck('source_key')->flip()->all();

        $created = 0;
        $updated = 0;
        $matchedOfficers = 0;
        $unmatchedOfficers = 0;
        $yearCounts = [];

        DB::transaction(function () use (
            $rows,
            $nipMap,
            $nameMap,
            $normOfficers,
            $stCodeMap,
            $existingKeys,
            &$created,
            &$updated,
            &$matchedOfficers,
            &$unmatchedOfficers,
            &$yearCounts
        ) {
            foreach ($rows as $row) {
                $officerId = null;

                $nipNorm = preg_replace('/[^0-9]/', '', (string) ($row['nip_raw'] ?? ''));
                if (strlen($nipNorm) >= 15 && isset($nipMap[$nipNorm])) {
                    $officerId = $nipMap[$nipNorm];
                }

                if ($officerId === null) {
                    $base = $this->normalizeBaseName((string) ($row['nama_raw'] ?? ''));
                    if ($base !== '') {
                        if (isset($nameMap[$base])) {
                            $officerId = $nameMap[$base];
                        } elseif (strlen($base) >= 7) {
                            foreach ($normOfficers as $cand) {
                                if (abs(strlen($cand['base']) - strlen($base)) <= 1 && levenshtein($base, $cand['base']) <= 1) {
                                    $officerId = $cand['id'];
                                    break;
                                }
                            }
                        }
                    }
                }

                if ($officerId !== null) {
                    $matchedOfficers++;
                } else {
                    $unmatchedOfficers++;
                }

                $noSurtuNorm = ltrim(preg_replace('/[^0-9]/', '', (string) ($row['no_surtu'] ?? '')), '0');
                $suratTugasId = $noSurtuNorm !== '' ? ($stCodeMap[$noSurtuNorm] ?? null) : null;

                $sourceKey = $row['source_key'];
                $isExisting = isset($existingKeys[$sourceKey]);

                SuratTugasEntry::updateOrCreate(
                    ['source_key' => $sourceKey],
                    [
                        'sheet_name' => $row['sheet_name'],
                        'row_no' => $row['row_no'],
                        'officer_id' => $officerId,
                        'surat_tugas_id' => $suratTugasId,
                        'nama_raw' => $row['nama_raw'],
                        'nip_raw' => $row['nip_raw'],
                        'jabatan_raw' => $row['jabatan_raw'],
                        'pangkat_gol' => $row['pangkat_gol'],
                        'tugas' => $row['tugas'],
                        'tanggal_st' => $row['tanggal_st'],
                        'tanggal_st_raw' => $row['tanggal_st_raw'],
                        'tanggal_mulai' => $row['tanggal_mulai'],
                        'tanggal_selesai' => $row['tanggal_selesai'],
                        'tanggal_berangkat_raw' => $row['tanggal_berangkat_raw'],
                        'no_surtu' => $row['no_surtu'],
                        'no_spd' => $row['no_spd'],
                        'bulan_spd' => $row['bulan_spd'],
                        'tahun' => $row['tahun'],
                    ]
                );

                if ($isExisting) {
                    $updated++;
                } else {
                    $created++;
                }

                $yr = (string) ($row['tahun'] ?? 'lainnya');
                $yearCounts[$yr] = ($yearCounts[$yr] ?? 0) + 1;
            }
        });

        ksort($yearCounts);

        return [
            'sheets' => $parsed['sheets'] ?? [],
            'total_rows' => count($rows),
            'unparsed_dates' => $parsed['unparsed_dates'] ?? 0,
            'created' => $created,
            'updated' => $updated,
            'matched_officers' => $matchedOfficers,
            'unmatched_officers' => $unmatchedOfficers,
            'year_counts' => $yearCounts,
        ];
    }

    private function normalizeBaseName(string $name): string
    {
        $base = explode(',', $name)[0];
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($base)));
    }
}
