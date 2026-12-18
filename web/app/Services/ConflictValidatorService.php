<?php

namespace App\Services;

use App\Models\ActivityAllocation;
use App\Models\Officer;
use App\Models\SuratTugas;
use App\Models\TripReport;
use Carbon\Carbon;

class ConflictValidatorService
{
    /**
     * Evaluate all anti-collision & consistency rules before saving/generating a report.
     *
     * @return array{status: string, notes: array<int, array{level: string, code: string, message: string}>}
     */
    public function validate(array $input, ?int $ignoreReportId = null): array
    {
        $notes = [];

        $officerId = (int) ($input['officer_id'] ?? 0);
        $stId = (int) ($input['surat_tugas_id'] ?? 0);
        $tanggalTugas = !empty($input['tanggal_tugas']) ? Carbon::parse($input['tanggal_tugas']) : null;
        $tanggalLaporan = !empty($input['tanggal_laporan']) ? Carbon::parse($input['tanggal_laporan']) : null;
        $desa = trim((string) ($input['desa'] ?? ''));

        $geotagDate = !empty($input['geotag_date']) ? Carbon::parse($input['geotag_date']) : null;
        $visumDateInput = !empty($input['visum_date_input']) ? Carbon::parse($input['visum_date_input']) : null;
        $visumDateOcr = !empty($input['visum_date_ocr']) ? Carbon::parse($input['visum_date_ocr']) : null;

        $sha256 = $input['geotag_sha256'] ?? null;
        $dhash = $input['geotag_dhash'] ?? null;
        $geoDetectedDesa = trim((string) ($input['geo_detected_desa'] ?? ''));
        $hasPolygonEvaluation = array_key_exists('geo_polygon_desa', $input);
        $geoPolygonDesa = $hasPolygonEvaluation
            ? trim((string) ($input['geo_polygon_desa'] ?? ''))
            : $geoDetectedDesa;
        $ocrLocationHint = trim((string) ($input['ocr_location_hint'] ?? ''));
        $geotagLat = isset($input['geotag_lat']) && $input['geotag_lat'] !== '' ? (float) $input['geotag_lat'] : null;
        $geotagLon = isset($input['geotag_lon']) && $input['geotag_lon'] !== '' ? (float) $input['geotag_lon'] : null;

        $officer = $officerId ? Officer::find($officerId) : null;
        $st = $stId ? SuratTugas::find($stId) : null;

        // 1. BENTROK JADWAL PETUGAS/MITRA PADA TANGGAL YANG SAMA
        if ($officerId && $tanggalTugas) {
            $conflicts = TripReport::with('suratTugas')
                ->where('officer_id', $officerId)
                ->whereDate('tanggal_tugas', $tanggalTugas->toDateString())
                ->when($ignoreReportId, fn ($q) => $q->where('id', '!=', $ignoreReportId))
                ->get();

            foreach ($conflicts as $c) {
                $stName = $c->suratTugas?->nama_kegiatan ?? 'Kegiatan lain';
                $sameSt = $stId > 0 && (int) $c->surat_tugas_id === $stId;
                $sameDesa = $desa !== '' && $this->desaMatches($c->desa, $desa);

                if ($sameSt && $desa !== '' && !$sameDesa) {
                    $notes[] = [
                        'level' => 'warning',
                        'code' => 'SAME_ST_MULTI_DESA',
                        'message' => sprintf(
                            'MULTI-DESA (1 ST): %s sudah tercatat turun pada %s di Desa %s dalam ST yang sama (%s). Pastikan diperbolehkan sesuai ketentuan SPPD.',
                            $officer?->nama ?? 'Petugas',
                            IndonesianDateHelper::formatTanggal($tanggalTugas),
                            $c->desa,
                            $stName
                        ),
                    ];
                } else {
                    $notes[] = [
                        'level' => 'conflict',
                        'code' => 'SCHEDULE_COLLISION',
                        'message' => sprintf(
                            'TABRAKAN JADWAL: %s sudah tercatat turun pada %s di Desa %s (%s).',
                            $officer?->nama ?? 'Petugas',
                            IndonesianDateHelper::formatTanggal($tanggalTugas),
                            $c->desa,
                            $stName
                        ),
                    ];
                }
            }
        }

        // 2. SINKRON TANGGAL FOTO GEOTAGGING vs TANGGAL TUGAS vs TANGGAL VISUM FISIK
        if ($tanggalTugas && $geotagDate && !$geotagDate->isSameDay($tanggalTugas)) {
            $notes[] = [
                'level' => 'conflict',
                'code' => 'GEOTAG_DATE_MISMATCH',
                'message' => sprintf(
                    'TANGGAL FOTO BEDA: Foto geotagging tercatat diambil pada %s, sedangkan Tanggal Tugas diisi %s.',
                    IndonesianDateHelper::formatTanggal($geotagDate),
                    IndonesianDateHelper::formatTanggal($tanggalTugas)
                ),
            ];
        }

        if ($tanggalTugas && $visumDateInput && !$visumDateInput->isSameDay($tanggalTugas)) {
            $notes[] = [
                'level' => 'conflict',
                'code' => 'VISUM_DATE_MISMATCH',
                'message' => sprintf(
                    'TANGGAL VISUM BEDA: Tanggal keterangan visum desa (%s) tidak sama dengan Tanggal Tugas (%s).',
                    IndonesianDateHelper::formatTanggal($visumDateInput),
                    IndonesianDateHelper::formatTanggal($tanggalTugas)
                ),
            ];
        }

        if ($geotagDate && $visumDateInput && !$geotagDate->isSameDay($visumDateInput)) {
            $notes[] = [
                'level' => 'conflict',
                'code' => 'PHOTO_VISUM_MISMATCH',
                'message' => sprintf(
                    'FOTO vs VISUM BENTROK: Tanggal di foto geotagging (%s) berbeda dengan tanggal di visum desa (%s).',
                    IndonesianDateHelper::formatTanggal($geotagDate),
                    IndonesianDateHelper::formatTanggal($visumDateInput)
                ),
            ];
        }

        if ($visumDateOcr && $visumDateInput && !$visumDateOcr->isSameDay($visumDateInput)) {
            $notes[] = [
                'level' => 'warning',
                'code' => 'VISUM_OCR_DIFF',
                'message' => sprintf(
                    'OCR Visum Fisik mendeteksi tanggal %s, berbeda dengan input tanggal visum %s. Mohon cek ulang foto kertas visum.',
                    IndonesianDateHelper::formatTanggal($visumDateOcr),
                    IndonesianDateHelper::formatTanggal($visumDateInput)
                ),
            ];
        }

        // 3. RENTANG SURAT TUGAS & TANGGAL LAPORAN
        if ($st && $tanggalTugas) {
            if ($tanggalTugas->lt($st->tanggal_st)) {
                $notes[] = [
                    'level' => 'conflict',
                    'code' => 'BEFORE_ST_DATE',
                    'message' => sprintf(
                        'Tanggal Tugas (%s) mendahului Tanggal Surat Tugas (%s).',
                        IndonesianDateHelper::formatTanggal($tanggalTugas),
                        IndonesianDateHelper::formatTanggal($st->tanggal_st)
                    ),
                ];
            }
            if ($tanggalTugas->lt($st->tanggal_mulai) || $tanggalTugas->gt($st->tanggal_selesai)) {
                $notes[] = [
                    'level' => 'conflict',
                    'code' => 'OUTSIDE_ST_RANGE',
                    'message' => sprintf(
                        'Tanggal Tugas (%s) berada di luar masa berlaku ST (%s s.d. %s).',
                        IndonesianDateHelper::formatTanggal($tanggalTugas),
                        IndonesianDateHelper::formatTanggal($st->tanggal_mulai),
                        IndonesianDateHelper::formatTanggal($st->tanggal_selesai)
                    ),
                ];
            }
        }

        if ($tanggalTugas && $tanggalLaporan && $tanggalLaporan->lt($tanggalTugas)) {
            $notes[] = [
                'level' => 'conflict',
                'code' => 'REPORT_BEFORE_TRIP',
                'message' => 'Tanggal Laporan tidak boleh lebih awal dari Tanggal Tugas.',
            ];
        }

        // 4. KESESUAIAN LOKASI GPS / WATERMARK FOTO vs DESA VISUM + BATAS WILAYAH KAB. BATANG HARI
        if (
            $hasPolygonEvaluation
            && $geotagLat !== null
            && $geotagLon !== null
            && abs($geotagLat) > 0.01
            && abs($geotagLon) > 0.01
            && $geoPolygonDesa === ''
            && file_exists(config('lpd.geojson_desa'))
        ) {
            $notes[] = [
                'level' => 'conflict',
                'code' => 'OUT_OF_BATANGHARI_BOUNDS',
                'message' => sprintf(
                    'KOORDINAT DI LUAR BATANG HARI: Titik GPS foto (%.6f, %.6f) jatuh di luar seluruh poligon desa Kabupaten Batang Hari.',
                    $geotagLat,
                    $geotagLon
                ),
            ];
        }

        if ($desa !== '') {
            if ($geoDetectedDesa !== '' && !$this->desaMatches($desa, $geoDetectedDesa)) {
                $notes[] = [
                    'level' => 'conflict',
                    'code' => 'GPS_DESA_MISMATCH',
                    'message' => sprintf(
                        'LOKASI GPS BERBEDA: Titik GPS foto jatuh di Desa "%s", sedangkan desa tujuan/visum diisi "%s".',
                        $geoDetectedDesa,
                        $desa
                    ),
                ];
            } elseif ($geoDetectedDesa === '' && $ocrLocationHint !== '' && !$this->desaInHint($desa, $ocrLocationHint)) {
                $notes[] = [
                    'level' => 'warning',
                    'code' => 'WATERMARK_DESA_CHECK',
                    'message' => sprintf(
                        'Teks lokasi di watermark foto ("%s") tidak menyebut "%s". Pastikan desa tujuan sudah benar.',
                        $ocrLocationHint,
                        $desa
                    ),
                ];
            }
        }

        // 5. ANTI FOTO DUPLIKAT (EXACT SHA-256 & PERCEPTUAL DHASH)
        if ($sha256) {
            $dup = TripReport::with('officer')
                ->where('geotag_sha256', $sha256)
                ->when($ignoreReportId, fn ($q) => $q->where('id', '!=', $ignoreReportId))
                ->first();
            if ($dup) {
                $notes[] = [
                    'level' => 'conflict',
                    'code' => 'DUPLICATE_PHOTO_EXACT',
                    'message' => sprintf(
                        'FOTO DUPLIKAT: Foto persis sama sudah pernah dipakai oleh %s untuk Desa %s (%s).',
                        $dup->officer?->nama ?? '-',
                        $dup->desa,
                        IndonesianDateHelper::formatTanggal($dup->tanggal_tugas)
                    ),
                ];
            } elseif ($dhash) {
                $others = TripReport::with('officer')
                    ->whereNotNull('geotag_dhash')
                    ->when($ignoreReportId, fn ($q) => $q->where('id', '!=', $ignoreReportId))
                    ->get(['id', 'officer_id', 'desa', 'tanggal_tugas', 'geotag_dhash']);
                foreach ($others as $o) {
                    if ($this->hammingDistanceHex($dhash, $o->geotag_dhash) <= 4) {
                        $notes[] = [
                            'level' => 'warning',
                            'code' => 'SIMILAR_PHOTO',
                            'message' => sprintf(
                                'Foto sangat mirip dengan laporan %s di Desa %s (%s). Mohon pastikan bukan foto daur ulang.',
                                $o->officer?->nama ?? '-',
                                $o->desa,
                                IndonesianDateHelper::formatTanggal($o->tanggal_tugas)
                            ),
                        ];
                        break;
                    }
                }
            }
        }

        // 6. CEK AKHIR PEKAN & HARI LIBUR NASIONAL / CUTI BERSAMA (WARNING)
        if ($tanggalTugas) {
            $holidays = config('lpd.holidays', []);
            $dateStr = $tanggalTugas->toDateString();
            if (isset($holidays[$dateStr])) {
                $notes[] = [
                    'level' => 'warning',
                    'code' => 'NATIONAL_HOLIDAY_TRIP',
                    'message' => sprintf(
                        'HARI LIBUR NASIONAL: Tanggal Tugas (%s) bertepatan dengan "%s". Pastikan memang terdapat surat perintah/izin turun di hari libur.',
                        IndonesianDateHelper::formatTanggal($tanggalTugas),
                        $holidays[$dateStr]
                    ),
                ];
            }
            if ($tanggalTugas->isWeekend()) {
                $notes[] = [
                    'level' => 'warning',
                    'code' => 'WEEKEND_TRIP',
                    'message' => sprintf(
                        'Tanggal Tugas (%s) jatuh pada hari %s (akhir pekan). Pastikan memang diperbolehkan sesuai jadwal lapangan.',
                        IndonesianDateHelper::formatTanggal($tanggalTugas),
                        IndonesianDateHelper::formatHari($tanggalTugas)
                    ),
                ];
            }
        }

        // 8. KELENGKAPAN DOKUMEN HALAMAN PERTAMA LPD (IDENTITAS & PEMBEBANAN)
        if ($officer && trim((string) $officer->identitas_nomor) === '') {
            $notes[] = [
                'level' => 'warning',
                'code' => 'MISSING_OFFICER_IDENTITY',
                'message' => sprintf(
                    'HALAMAN 1 BELUM LENGKAP: %s belum memiliki nomor identitas (NIP/ID Sobat/NIK) pada data master.',
                    $officer->nama
                ),
            ];
        }
        if ($st && trim((string) $st->pembebanan_pembiayaan) === '') {
            $notes[] = [
                'level' => 'warning',
                'code' => 'MISSING_PEMBEBANAN',
                'message' => sprintf(
                    'HALAMAN 1 BELUM LENGKAP: Surat Tugas "%s" belum diisi Pembebanan Pembiayaan-nya di Master ST.',
                    $st->nama_kegiatan
                ),
            ];
        }

        // 7. CEK ALOKASI PETUGAS KEGIATAN (JIKA ST MEMILIKI DATA ALOKASI PDF)
        if ($st && $officerId) {
            $hasAllocations = ActivityAllocation::where('surat_tugas_id', $st->id)->exists();
            if ($hasAllocations) {
                $officerAllocs = ActivityAllocation::where('surat_tugas_id', $st->id)
                    ->where(function ($q) use ($officerId) {
                        $q->where('ppl_officer_id', $officerId)
                            ->orWhere('pml_officer_id', $officerId);
                    })
                    ->get();

                if ($officerAllocs->isEmpty()) {
                    $notes[] = [
                        'level' => 'warning',
                        'code' => 'NOT_IN_ACTIVITY_ALLOCATION',
                        'message' => sprintf(
                            'DI LUAR ALOKASI: %s tidak tercantum pada daftar alokasi PPL/PML untuk kegiatan %s.',
                            $officer?->nama ?? 'Petugas',
                            $st->nama_kegiatan
                        ),
                    ];
                } elseif ($desa !== '') {
                    $matchedDesa = $officerAllocs->contains(fn ($al) => $this->desaMatches($desa, $al->nm_desa));
                    if (!$matchedDesa) {
                        $assignedList = $officerAllocs->map(fn ($al) => $al->displayDesa())->unique()->implode(', ');
                        $notes[] = [
                            'level' => 'warning',
                            'code' => 'ALLOCATION_DESA_MISMATCH',
                            'message' => sprintf(
                                'BEDA DESA ALOKASI: Pada alokasi %s, %s ditugaskan di (%s), bukan Desa %s.',
                                $st->nama_kegiatan,
                                $officer?->nama ?? 'Petugas',
                                $assignedList,
                                $desa
                            ),
                        ];
                    }
                }
            }
        }

        $hasConflict = collect($notes)->contains(fn ($n) => $n['level'] === 'conflict');
        $hasWarning = collect($notes)->contains(fn ($n) => $n['level'] === 'warning');

        $status = $hasConflict ? 'conflict' : ($hasWarning ? 'warning' : 'valid');

        return [
            'status' => $status,
            'notes' => $notes,
        ];
    }

    private function normalizeName(string $name): string
    {
        $s = mb_strtolower(trim($name));
        $s = preg_replace('/^(desa|kelurahan|kel\.?)\s+/i', '', $s);
        return preg_replace('/[^a-z0-9]/', '', $s);
    }

    private function desaMatches(string $a, string $b): bool
    {
        $na = $this->normalizeName($a);
        $nb = $this->normalizeName($b);
        return $na !== '' && ($na === $nb || str_contains($na, $nb) || str_contains($nb, $na));
    }

    private function desaInHint(string $desa, string $hint): bool
    {
        $nd = $this->normalizeName($desa);
        $nh = preg_replace('/[^a-z0-9]/', '', mb_strtolower($hint));
        return $nd !== '' && str_contains($nh, $nd);
    }

    private function hammingDistanceHex(string $h1, string $h2): int
    {
        if (strlen($h1) !== 16 || strlen($h2) !== 16) {
            return 64;
        }
        $dist = 0;
        for ($i = 0; $i < 16; $i++) {
            $x = hexdec($h1[$i]) ^ hexdec($h2[$i]);
            while ($x > 0) {
                $dist += $x & 1;
                $x >>= 1;
            }
        }
        return $dist;
    }
}
