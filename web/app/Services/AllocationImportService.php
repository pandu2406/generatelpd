<?php

namespace App\Services;

use App\Models\ActivityAllocation;
use App\Models\Officer;
use App\Models\SuratTugas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class AllocationImportService
{
    public function parsePdf(string $pdfPath): array
    {
        return $this->parseFile($pdfPath);
    }

    public function parseFile(string $filePath): array
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $python = config('lpd.python_bin', 'python');

        if ($ext === 'xlsx') {
            $script = config('lpd.parse_alokasi_excel_script');
            if (!$script || !file_exists($script)) {
                throw new RuntimeException("Script parser Excel alokasi tidak ditemukan: {$script}");
            }
            $args = [$python, $script, $filePath];
            $geojson = config('lpd.geojson_desa');
            if ($geojson && file_exists($geojson)) {
                $args[] = $geojson;
            }
            $res = Process::timeout(60)->run($args);
        } else {
            $script = config('lpd.parse_alokasi_script');
            if (!$script || !file_exists($script)) {
                throw new RuntimeException("Script parser alokasi tidak ditemukan: {$script}");
            }
            $res = Process::timeout(60)->run([$python, $script, $filePath]);
        }

        if (!$res->successful()) {
            throw new RuntimeException('Gagal membaca file alokasi: ' . ($res->errorOutput() ?: $res->output()));
        }

        $decoded = json_decode($res->output(), true);
        if (!is_array($decoded) || !($decoded['ok'] ?? false)) {
            throw new RuntimeException('Format file alokasi tidak dapat diparsing: ' . ($decoded['error'] ?? $res->output()));
        }

        return $decoded;
    }

    public function importFromPdf(SuratTugas $st, string $pdfPath, bool $replaceExisting = true): array
    {
        return $this->importFromFile($st, $pdfPath, $replaceExisting);
    }

    public function importFromFile(SuratTugas $st, string $filePath, bool $replaceExisting = true): array
    {
        $parsed = $this->parseFile($filePath);
        $rows = $parsed['rows'] ?? [];
        if (empty($rows)) {
            throw new RuntimeException('Tidak ada baris tabel alokasi yang terbaca dari file tersebut.');
        }

        $createdOfficers = 0;

        DB::transaction(function () use ($st, $rows, $replaceExisting, &$createdOfficers) {
            if ($replaceExisting) {
                $st->allocations()->delete();
            }

            $existingOfficers = Officer::orderByRaw("CASE WHEN identitas_nomor IS NOT NULL AND TRIM(identitas_nomor) != '' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->get();

            foreach ($rows as $r) {
                $pplRawName = trim((string) ($r['ppl'] ?? ''));
                $pmlRawName = trim((string) ($r['pml'] ?? ''));
                $pplEmail = strtolower(trim((string) ($r['ppl_email'] ?? '')));
                $pmlEmail = strtolower(trim((string) ($r['pml_email'] ?? '')));

                $pplOfficer = ($pplRawName !== '' || $pplEmail !== '')
                    ? $this->findOrCreateOfficer($existingOfficers, $pplRawName, $pplEmail, 'mitra', 'Mitra Statistik (PPL)', $createdOfficers)
                    : null;

                $pmlOfficer = ($pmlRawName !== '' || $pmlEmail !== '')
                    ? $this->findOrCreateOfficer($existingOfficers, $pmlRawName, $pmlEmail, 'pegawai', 'Pengawas Lapangan (PML)', $createdOfficers)
                    : null;

                $pplDisplayName = $pplOfficer?->nama ?: ($pplRawName !== '' ? $pplRawName : $pplEmail);
                $pmlDisplayName = $pmlOfficer?->nama ?: ($pmlRawName !== '' ? $pmlRawName : $pmlEmail);

                ActivityAllocation::create([
                    'surat_tugas_id' => $st->id,
                    'row_no' => (int) ($r['no'] ?? 0),
                    'kd_kab' => $r['kd_kab'] ?? null,
                    'nm_kab' => $r['nm_kab'] ?? null,
                    'kd_kec' => $r['kd_kec'] ?? null,
                    'nm_kec' => $r['nm_kec'] ?? '',
                    'kd_desa' => $r['kd_desa'] ?? null,
                    'nm_desa' => $r['nm_desa'] ?? '',
                    'kd_sls' => $r['kd_sls'] ?? null,
                    'kd_subsls' => $r['kd_subsls'] ?? null,
                    'nm_sls' => $r['nm_sls'] ?? null,
                    'nks' => $r['nks'] ?? null,
                    'ppl_officer_id' => $pplOfficer?->id,
                    'pml_officer_id' => $pmlOfficer?->id,
                    'ppl_name' => $pplDisplayName,
                    'pml_name' => $pmlDisplayName,
                ]);
            }
        });

        return [
            'title' => $parsed['title'] ?? '',
            'format' => $parsed['format'] ?? 'pdf',
            'rows_imported' => count($rows),
            'new_officers' => $createdOfficers,
        ];
    }

    private function findOrCreateOfficer(
        $collection,
        string $rawName,
        string $rawEmail,
        string $defaultTipe,
        string $defaultJabatan,
        int &$createdCount
    ): Officer {
        // 1. Exact email match against synced Spaneng/Officer email
        if ($rawEmail !== '') {
            foreach ($collection as $off) {
                if ($off->email && strtolower(trim($off->email)) === $rawEmail) {
                    return $off;
                }
            }
        }

        // 2. Normalized base name match
        if ($rawName !== '') {
            $targetBase = $this->normalizeBaseName($rawName);
            foreach ($collection as $off) {
                if ($targetBase !== '' && $this->normalizeBaseName($off->nama) === $targetBase) {
                    if ($rawEmail !== '' && !$off->email) {
                        $off->update(['email' => $rawEmail]);
                    }
                    return $off;
                }
            }
        }

        // 3. Smart email local-part fallback (e.g., sellomitaputri28@ -> Sello Mita Putri)
        if ($rawEmail !== '') {
            $local = explode('@', $rawEmail)[0];
            $localAlpha = preg_replace('/^(1504\.)/', '', strtolower($local));
            $localClean = preg_replace('/[^a-z]/', '', $localAlpha);
            if (strlen($localClean) >= 6) {
                foreach ($collection as $off) {
                    $offBase = preg_replace('/[^a-z]/', '', $this->normalizeBaseName($off->nama));
                    if (strlen($offBase) >= 5 && (str_contains($localClean, $offBase) || str_contains($offBase, $localClean))) {
                        return $off;
                    }
                }
            }
        }

        // 4. Create readable fallback officer if not found anywhere
        $displayName = $rawName !== ''
            ? $rawName
            : ucwords(trim(preg_replace('/[._0-9]+/', ' ', explode('@', $rawEmail)[0])));
        if ($displayName === '') {
            $displayName = $rawEmail;
        }

        $created = Officer::create([
            'nama' => $displayName,
            'tipe' => $defaultTipe,
            'email' => $rawEmail ?: null,
            'jabatan' => $defaultJabatan,
            'unit_kerja' => config('lpd.default_unit_kerja', 'BPS Kabupaten Batang Hari'),
            'aktif' => true,
        ]);
        $collection->push($created);
        $createdCount++;

        return $created;
    }

    private function normalizeBaseName(string $name): string
    {
        $base = explode(',', $name)[0];
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($base)));
    }
}
