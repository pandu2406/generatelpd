<?php

namespace App\Http\Controllers;

use App\Models\Officer;
use App\Models\SuratTugas;
use App\Models\SuratTugasEntry;
use App\Services\SpanengSyncService;
use App\Services\SuratTugasExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MasterDataController extends Controller
{
    public function index()
    {
        $officers = Officer::orderBy('tipe')->orderBy('nama')->get();
        $suratTugas = SuratTugas::orderByDesc('tanggal_st')->get();
        $spanengCount = Officer::whereNotNull('spaneng_source')->count();
        $lastSync = Officer::whereNotNull('last_synced_at')->max('last_synced_at');
        $stRegisterCount = SuratTugasEntry::count();

        $geojsonPath = config('lpd.geojson_desa');
        $geojsonInfo = null;
        if (file_exists($geojsonPath)) {
            $raw = json_decode(file_get_contents($geojsonPath), true);
            $geojsonInfo = [
                'size_kb' => round(filesize($geojsonPath) / 1024, 1),
                'features' => is_array($raw['features'] ?? null) ? count($raw['features']) : 0,
            ];
        }

        return view('master.index', compact('officers', 'suratTugas', 'geojsonInfo', 'spanengCount', 'lastSync', 'stRegisterCount'));
    }

    public function syncSpaneng(Request $request, SpanengSyncService $syncService)
    {
        $tahun = $request->input('tahun', '2026');
        if (!in_array($tahun, ['2025', '2026', 'all'], true)) {
            $tahun = '2026';
        }

        try {
            $res = $syncService->sync($tahun);
            return back()->with(
                'success',
                "Sinkronisasi Spaneng berhasil ({$res['mitra_total']} Mitra & {$res['pegawai_total']} Pegawai): {$res['created']} baru ditambahkan, {$res['updated']} diperbarui."
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['spaneng' => $e->getMessage()]);
        }
    }

    public function storeOfficer(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'tipe' => ['required', 'in:pegawai,mitra'],
            'identitas_nomor' => ['nullable', 'string', 'max:60'],
            'jabatan' => ['required', 'string', 'max:120'],
            'unit_kerja' => ['required', 'string', 'max:150'],
            'no_hp' => ['nullable', 'string', 'max:30'],
        ]);

        Officer::create($data + ['aktif' => true]);
        return back()->with('success', 'Data petugas/mitra berhasil ditambahkan.');
    }

    public function destroyOfficer(Officer $officer)
    {
        $officer->delete();
        return back()->with('success', 'Data petugas/mitra dihapus.');
    }

    public function storeSuratTugas(Request $request)
    {
        $data = $request->validate([
            'nomor_st' => ['required', 'string', 'max:100'],
            'tanggal_st' => ['required', 'date'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'nama_kegiatan' => ['required', 'string', 'max:150'],
            'tujuan_tugas' => ['required', 'string', 'max:500'],
            'tujuan_tugas_mitra' => ['nullable', 'string', 'max:500'],
            'pembebanan_pembiayaan' => ['nullable', 'string', 'max:200'],
            'gdrive_folder_url' => ['nullable', 'url', 'max:500'],
            'default_kendala' => ['nullable', 'string', 'max:1000'],
        ]);

        SuratTugas::create($data);
        return back()->with('success', 'Surat Tugas berhasil ditambahkan.');
    }

    public function destroySuratTugas(SuratTugas $suratTugas)
    {
        $suratTugas->delete();
        return back()->with('success', 'Surat Tugas dihapus.');
    }

    public function uploadGeojson(Request $request)
    {
        $request->validate([
            'geojson_file' => ['required', 'file', 'max:51200'],
        ]);

        $content = file_get_contents($request->file('geojson_file')->getRealPath());
        $decoded = json_decode($content, true);
        if (!is_array($decoded) || !isset($decoded['features'])) {
            return back()->withErrors(['geojson_file' => 'File tidak valid. Pastikan berformat GeoJSON FeatureCollection.']);
        }

        $dest = config('lpd.geojson_desa');
        if (!is_dir(dirname($dest))) {
            mkdir(dirname($dest), 0775, true);
        }
        file_put_contents($dest, $content);

        return back()->with('success', 'Peta batas desa GeoJSON berhasil dipasang (' . count($decoded['features']) . ' poligon).');
    }

    public function importStExcel(Request $request, SuratTugasExcelImportService $importer)
    {
        $request->validate([
            'st_excel' => ['required', 'file', 'extensions:xlsx', 'max:20480'],
        ]);

        $tempPath = $request->file('st_excel')->store('tmp/st_excel', 'local');
        $fullPath = Storage::disk('local')->path($tempPath);

        try {
            $res = $importer->importFromExcel($fullPath);
            return back()->with(
                'success',
                "Impor Excel Register Surat Tugas selesai: {$res['total_rows']} baris ({$res['created']} baru, {$res['updated']} diperbarui, {$res['matched_officers']} cocok petugas)."
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['st_excel' => $e->getMessage()]);
        } finally {
            Storage::disk('local')->delete($tempPath);
        }
    }
}
