<?php

namespace App\Services;

use App\Models\Officer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class SpanengSyncService
{
    public function sync(string $tahun = '2026'): array
    {
        $python = config('lpd.python_bin', 'python');
        $script = config('lpd.sync_spaneng_script');
        if (!file_exists($script)) {
            throw new RuntimeException("Script sinkronisasi Spaneng tidak ditemukan: {$script}");
        }

        $env = [
            'SPANENG_SSH_HOST' => (string) config('lpd.spaneng.host'),
            'SPANENG_SSH_PORT' => (string) config('lpd.spaneng.port'),
            'SPANENG_SSH_USER' => (string) config('lpd.spaneng.user'),
            'SPANENG_SSH_PASS' => (string) config('lpd.spaneng.pass'),
            'SPANENG_REMOTE_PATH' => (string) config('lpd.spaneng.remote_path'),
        ];

        $res = Process::timeout(60)->env($env)->run([$python, $script, $tahun]);
        if (!$res->successful()) {
            throw new RuntimeException('Gagal menghubungi server Spaneng: ' . ($res->errorOutput() ?: $res->output()));
        }

        $payload = json_decode($res->output(), true);
        if (!is_array($payload) || !($payload['ok'] ?? false)) {
            throw new RuntimeException('Sinkronisasi Spaneng gagal: ' . ($payload['error'] ?? $res->output()));
        }

        $mitraList = $payload['mitra'] ?? [];
        $pegawaiList = $payload['pegawai'] ?? [];

        $stats = [
            'tahun' => $tahun,
            'mitra_total' => count($mitraList),
            'pegawai_total' => count($pegawaiList),
            'created' => 0,
            'updated' => 0,
        ];

        DB::transaction(function () use ($mitraList, $pegawaiList, &$stats) {
            $existing = Officer::all();

            foreach ($mitraList as $m) {
                $refId = (string) ($m['id_mitra'] ?? '');
                $nama = trim((string) ($m['nama'] ?? ''));
                if ($nama === '') {
                    continue;
                }

                $sobat = trim((string) ($m['sobat_id'] ?? ''));
                $nik = trim((string) ($m['nik'] ?? ''));
                $identitas = $sobat !== '' ? $sobat : ($nik !== '' ? $nik : null);

                $desa = trim((string) ($m['desa_nama'] ?? ''));
                $kec = trim((string) ($m['kecamatan_nama'] ?? ''));
                $wilayah = ($desa || $kec)
                    ? trim(($desa ? 'Desa ' . ucwords(strtolower($desa)) : '') . ($kec ? ', Kec. ' . ucwords(strtolower($kec)) : ''), ', ')
                    : null;

                $email = strtolower(trim((string) ($m['email'] ?? '')));

                $this->upsertOfficer($existing, [
                    'nama' => $nama,
                    'tipe' => 'mitra',
                    'identitas_nomor' => $identitas,
                    'email' => $email ?: null,
                    'nik' => $nik ?: null,
                    'sobat_id' => $sobat ?: null,
                    'jabatan' => $m['posisi'] ?: 'Mitra Statistik',
                    'unit_kerja' => config('lpd.default_unit_kerja', 'BPS Kabupaten Batang Hari'),
                    'alamat_wilayah' => $wilayah,
                    'no_hp' => $m['no_hp'] ?: null,
                    'spaneng_source' => 'spaneng_mitra',
                    'spaneng_ref_id' => $refId,
                    'last_synced_at' => now(),
                    'aktif' => true,
                ], $stats);
            }

            foreach ($pegawaiList as $p) {
                $refId = (string) ($p['id_peg'] ?? '');
                $nama = trim((string) ($p['nama'] ?? ''));
                if ($nama === '') {
                    continue;
                }

                $nipFormatted = $this->formatNip((string) ($p['nip'] ?? ''));
                $email = strtolower(trim((string) ($p['email'] ?? '')));

                $this->upsertOfficer($existing, [
                    'nama' => $nama,
                    'tipe' => 'pegawai',
                    'identitas_nomor' => $nipFormatted ?: null,
                    'email' => $email ?: null,
                    'jabatan' => $p['jabatan'] ?: 'Pegawai BPS',
                    'unit_kerja' => config('lpd.default_unit_kerja', 'BPS Kabupaten Batang Hari'),
                    'spaneng_source' => 'spaneng_pegawai',
                    'spaneng_ref_id' => $refId,
                    'last_synced_at' => now(),
                    'aktif' => true,
                ], $stats);
            }
        });

        return $stats;
    }

    private function upsertOfficer($collection, array $attrs, array &$stats): void
    {
        $match = $collection->first(fn (Officer $o) =>
            $o->spaneng_source === $attrs['spaneng_source'] && $o->spaneng_ref_id === $attrs['spaneng_ref_id']
        );

        if (!$match) {
            $targetBase = $this->normalizeBaseName($attrs['nama']);
            $match = $collection->first(fn (Officer $o) =>
                $this->normalizeBaseName($o->nama) === $targetBase
            );
        }

        if ($match) {
            // Preserve existing full title name if Spaneng name is shorter, or adopt Spaneng full name with gelar
            if (mb_strlen($match->nama) > mb_strlen($attrs['nama']) && str_contains($match->nama, ',')) {
                $attrs['nama'] = $match->nama;
            }
            $match->update($attrs);
            $stats['updated']++;
        } else {
            $created = Officer::create($attrs);
            $collection->push($created);
            $stats['created']++;
        }
    }

    private function formatNip(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw);
        if (strlen($digits) === 18) {
            return substr($digits, 0, 8) . ' ' . substr($digits, 8, 6) . ' ' . substr($digits, 14, 1) . ' ' . substr($digits, 15, 3);
        }
        return trim($raw);
    }

    private function normalizeBaseName(string $name): string
    {
        $base = explode(',', $name)[0];
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($base)));
    }
}
