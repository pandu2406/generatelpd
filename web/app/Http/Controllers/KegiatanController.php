<?php

namespace App\Http\Controllers;

use App\Models\ActivityAllocation;
use App\Models\Officer;
use App\Models\SuratTugas;
use App\Models\SuratTugasEntry;
use App\Models\TripReport;
use App\Services\AllocationImportService;
use App\Services\GoogleDriveSyncService;
use App\Services\SuratTugasParserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class KegiatanController extends Controller
{
    public function __construct(
        private readonly SuratTugasParserService $stParser,
        private readonly AllocationImportService $allocationImporter,
        private readonly GoogleDriveSyncService $gdriveSync,
    ) {}

    public function index()
    {
        $kegiatanList = SuratTugas::withCount(['tripReports', 'allocations'])
            ->orderByDesc('tanggal_st')
            ->orderByDesc('id')
            ->get()
            ->map(function (SuratTugas $st) {
                $entries = SuratTugasEntry::where('surat_tugas_id', $st->id)->get(['tugas']);
                $pmlCount = $entries->filter(fn ($e) => stripos($e->tugas, 'pengawasan') !== false)->count();
                $pplCount = $entries->count() - $pmlCount;

                $previewGroupsCount = null;
                $previewSyncedAt = null;
                $previewPath = "previews/st_{$st->id}.json";
                if (Storage::disk('local')->exists($previewPath)) {
                    $decoded = json_decode(Storage::disk('local')->get($previewPath), true);
                    if (is_array($decoded)) {
                        $previewGroupsCount = count($decoded['groups'] ?? []);
                        $previewSyncedAt = $decoded['synced_at'] ?? null;
                    }
                }

                $st->setAttribute('register_total', $entries->count());
                $st->setAttribute('register_ppl', $pplCount);
                $st->setAttribute('register_pml', $pmlCount);
                $st->setAttribute('preview_groups_count', $previewGroupsCount);
                $st->setAttribute('preview_synced_at', $previewSyncedAt);
                return $st;
            });

        return view('kegiatan.index', compact('kegiatanList'));
    }

    public function ajaxParseSuratTugas(Request $request)
    {
        $request->validate([
            'surat_tugas_file' => ['required', 'file', 'extensions:pdf,docx,jpg,jpeg,png,webp', 'max:20480'],
        ]);

        $file = $request->file('surat_tugas_file');
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $tempPath = $file->storeAs('tmp/st', 'st_' . uniqid('', true) . '.' . $ext, 'local');
        $fullPath = Storage::disk('local')->path($tempPath);

        try {
            $parsed = $this->stParser->parse($fullPath, $originalName);

            return response()->json([
                'ok' => true,
                'temp_path' => $tempPath,
                'original_name' => $originalName,
                'parsed' => $parsed,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($tempPath);

            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function ajaxPreviewAlokasi(Request $request)
    {
        $request->validate([
            'alokasi_pdf' => ['required', 'file', 'extensions:pdf,xlsx', 'max:20480'],
        ]);

        $file = $request->file('alokasi_pdf');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $tempPath = $file->storeAs('tmp/alokasi', uniqid('al_', true) . '.' . $ext, 'local');
        $fullPath = Storage::disk('local')->path($tempPath);

        try {
            $parsed = $this->allocationImporter->parseFile($fullPath);
            $rows = $parsed['rows'] ?? [];
            $desaCount = collect($rows)->pluck('nm_desa')->filter()->unique()->count();

            return response()->json([
                'ok' => true,
                'title' => $parsed['title'] ?? '',
                'rows_count' => count($rows),
                'desa_count' => $desaCount,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        } finally {
            Storage::disk('local')->delete($tempPath);
        }
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nama_kegiatan' => ['required', 'string', 'max:150'],
            'nomor_st' => ['required', 'string', 'max:100'],
            'tanggal_st' => ['required', 'date'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'tujuan_tugas' => ['required', 'string', 'max:500'],
            'tujuan_tugas_mitra' => ['nullable', 'string', 'max:500'],
            'pembebanan_pembiayaan' => ['nullable', 'string', 'max:200'],
            'gdrive_folder_url' => ['nullable', 'url', 'max:500'],
            'surat_tugas_file' => ['nullable', 'file', 'extensions:pdf,docx,jpg,jpeg,png,webp', 'max:20480'],
            'st_temp_path' => ['nullable', 'string', 'max:255'],
            'st_original_name' => ['nullable', 'string', 'max:255'],
            'alokasi_pdf' => ['nullable', 'file', 'extensions:pdf,xlsx', 'max:20480'],
            'jatah_ppl' => ['nullable', 'integer', 'min:1', 'max:31'],
            'jatah_pml' => ['nullable', 'integer', 'min:1', 'max:31'],
            'after_action' => ['nullable', 'in:stay,input,allocations'],
        ]);

        // Pre-validate allocation file before inserting SuratTugas so we do not leave orphan rows
        $alokasiFilePath = null;
        $alokasiOriginalName = null;
        $fullAlokasiPdf = null;
        if ($request->hasFile('alokasi_pdf')) {
            $alokasiUploaded = $request->file('alokasi_pdf');
            $alokasiOriginalName = $alokasiUploaded->getClientOriginalName();
            $alokasiExt = strtolower($alokasiUploaded->getClientOriginalExtension() ?: 'pdf');
            $alokasiSlug = Str::slug($data['nama_kegiatan'], '_') ?: 'alokasi';
            $alokasiFilePath = $alokasiUploaded->storeAs('alokasi', $alokasiSlug . '_' . uniqid() . '.' . $alokasiExt, 'local');
            $fullAlokasiPdf = Storage::disk('local')->path($alokasiFilePath);
            try {
                $preview = $this->allocationImporter->parseFile($fullAlokasiPdf);
                if (empty($preview['rows'])) {
                    throw new \RuntimeException('Tidak ada baris tabel alokasi yang terbaca dari file tersebut.');
                }
            } catch (\Throwable $e) {
                Storage::disk('local')->delete($alokasiFilePath);

                return back()
                    ->withErrors(['alokasi_pdf' => $e->getMessage()])
                    ->withInput();
            }
        }

        // Persist Surat Tugas attachment if uploaded
        $stFilePath = null;
        $stOriginalName = null;
        $slug = Str::slug($data['nama_kegiatan'], '_') ?: 'surat_tugas';

        if ($request->hasFile('surat_tugas_file')) {
            $uploaded = $request->file('surat_tugas_file');
            $ext = strtolower($uploaded->getClientOriginalExtension() ?: 'pdf');
            $stOriginalName = $uploaded->getClientOriginalName();
            $stFilePath = $uploaded->storeAs('surat_tugas', $slug . '_' . uniqid() . '.' . $ext, 'local');
        } elseif (!empty($data['st_temp_path'])) {
            $tempRel = (string) $data['st_temp_path'];
            if (
                str_starts_with($tempRel, 'tmp/st/')
                && !str_contains($tempRel, '..')
                && Storage::disk('local')->exists($tempRel)
            ) {
                $ext = strtolower(pathinfo($tempRel, PATHINFO_EXTENSION) ?: 'pdf');
                $destRel = 'surat_tugas/' . $slug . '_' . uniqid() . '.' . $ext;
                Storage::disk('local')->move($tempRel, $destRel);
                $stFilePath = $destRel;
                $stOriginalName = ($data['st_original_name'] ?? null) ?: basename($destRel);
            }
        }

        $pembebanan = trim((string) ($data['pembebanan_pembiayaan'] ?? ''));
        if ($pembebanan === '') {
            $pembebanan = 'DIPA BPS Kabupaten Batang Hari TA ' . date('Y', strtotime($data['tanggal_st']));
        }

        $st = SuratTugas::create([
            'nama_kegiatan' => $data['nama_kegiatan'],
            'nomor_st' => $data['nomor_st'],
            'tanggal_st' => $data['tanggal_st'],
            'tanggal_mulai' => $data['tanggal_mulai'],
            'tanggal_selesai' => $data['tanggal_selesai'],
            'tujuan_tugas' => $data['tujuan_tugas'],
            'tujuan_tugas_mitra' => ($data['tujuan_tugas_mitra'] ?? null) ?: null,
            'pembebanan_pembiayaan' => $pembebanan,
            'gdrive_folder_url' => ($data['gdrive_folder_url'] ?? null) ?: null,
            'st_file_path' => $stFilePath,
            'st_original_name' => $stOriginalName,
            'alokasi_file_path' => $alokasiFilePath,
            'alokasi_original_name' => $alokasiOriginalName,
            'jatah_ppl' => (int) ($data['jatah_ppl'] ?? 1),
            'jatah_pml' => (int) ($data['jatah_pml'] ?? 1),
        ]);

        $alokasiSummary = '';
        if ($fullAlokasiPdf) {
            $imp = $this->allocationImporter->importFromFile($st, $fullAlokasiPdf, true);
            $alokasiSummary = " serta mengimpor {$imp['rows_imported']} target wilayah/SLS ({$imp['new_officers']} petugas baru)";
        }

        $msg = "Kegiatan '{$st->nama_kegiatan}' ({$st->nomor_st}) berhasil dibuat{$alokasiSummary}.";
        $after = $data['after_action'] ?? 'stay';

        if ($after === 'input') {
            return redirect()
                ->route('reports.create', ['surat_tugas_id' => $st->id])
                ->with('success', $msg);
        }

        if ($after === 'allocations') {
            return redirect()
                ->route('allocations.index', ['surat_tugas_id' => $st->id])
                ->with('success', $msg);
        }

        return back()
            ->with('success', $msg)
            ->with('created_kegiatan_id', $st->id)
            ->with('created_kegiatan_name', $st->nama_kegiatan);
    }

    public function updateJatah(Request $request, SuratTugas $suratTugas)
    {
        $data = $request->validate([
            'jatah_ppl' => ['required', 'integer', 'min:1', 'max:31'],
            'jatah_pml' => ['required', 'integer', 'min:1', 'max:31'],
        ]);

        $suratTugas->update([
            'jatah_ppl' => (int) $data['jatah_ppl'],
            'jatah_pml' => (int) $data['jatah_pml'],
        ]);

        return redirect()
            ->route('kegiatan.preview', $suratTugas)
            ->with('success', "Jatah laporan diperbarui: {$suratTugas->jatah_ppl} laporan/PPL dan {$suratTugas->jatah_pml} laporan/PML.");
    }

    public function preview(SuratTugas $suratTugas)
    {
        $previewPath = "previews/st_{$suratTugas->id}.json";
        $preview = null;
        if (Storage::disk('local')->exists($previewPath)) {
            $decoded = json_decode(Storage::disk('local')->get($previewPath), true);
            if (is_array($decoded)) {
                foreach ($decoded['groups'] ?? [] as $k => $g) {
                    if (!empty($g['temp_path'])) {
                        $b64 = rtrim(strtr(base64_encode($g['temp_path']), '+/', '-_'), '=');
                        $decoded['groups'][$k]['preview_url'] = route('reports.temp-preview', ['path' => $b64], false);
                    }
                    if (empty($g['desa_source'])) {
                        if (!empty($g['geo_detected_desa']) || !empty($g['ocr_location_hint'])) {
                            $decoded['groups'][$k]['desa_source'] = 'photo';
                        } elseif (!empty($g['desa']) && !empty($g['allocation_id'])) {
                            $decoded['groups'][$k]['desa_source'] = 'allocation';
                        } else {
                            $decoded['groups'][$k]['desa_source'] = '';
                        }
                    }
                }
                foreach ($decoded['ignored'] ?? [] as $k => $ig) {
                    if (!empty($ig['temp_path'])) {
                        $b64 = rtrim(strtr(base64_encode($ig['temp_path']), '+/', '-_'), '=');
                        $decoded['ignored'][$k]['preview_url'] = route('reports.temp-preview', ['path' => $b64], false);
                    }
                }
                $preview = $decoded;
            }
        }

        $registerEntries = SuratTugasEntry::with('officer')
            ->where('surat_tugas_id', $suratTugas->id)
            ->orderBy('no_surtu')
            ->get();

        $officers = Officer::where('aktif', true)->orderBy('tipe')->orderBy('nama')->get();
        $existingReportsCount = TripReport::where('surat_tugas_id', $suratTugas->id)->count();
        $existingByOfficer = TripReport::where('surat_tugas_id', $suratTugas->id)
            ->selectRaw('officer_id, COUNT(*) as cnt')
            ->groupBy('officer_id')
            ->pluck('cnt', 'officer_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        // Determine each officer's active role (PML/PPL) in this activity:
        // 1. Default by tipe, 2. Override from allocations, 3. Override from Register ST
        $officerRoleMap = [];
        foreach ($officers as $off) {
            $officerRoleMap[(int) $off->id] = strtolower((string) $off->tipe) === 'pegawai' ? 'PML' : 'PPL';
        }
        $allocRoles = ActivityAllocation::where('surat_tugas_id', $suratTugas->id)
            ->get(['ppl_officer_id', 'pml_officer_id']);
        foreach ($allocRoles as $ar) {
            if ($ar->ppl_officer_id) {
                $officerRoleMap[(int) $ar->ppl_officer_id] = 'PPL';
            }
            if ($ar->pml_officer_id) {
                $officerRoleMap[(int) $ar->pml_officer_id] = 'PML';
            }
        }
        foreach ($registerEntries as $re) {
            if ($re->officer_id) {
                $officerRoleMap[(int) $re->officer_id] = stripos((string) $re->tugas, 'pengawasan') !== false ? 'PML' : 'PPL';
            }
        }

        // Compute register officers who have not uploaded any recognized photo or PDF yet
        $norm = fn (?string $s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower(explode(',', (string) $s)[0]));

        $uploadedOfficerIds = collect($preview['groups'] ?? [])->pluck('officer_id')->filter()->map(fn ($v) => (int) $v)->all();
        $uploadedEntryIds = collect($preview['groups'] ?? [])->pluck('st_entry_id')->filter()->map(fn ($v) => (int) $v)->all();
        $uploadedSenderNames = collect($preview['groups'] ?? [])->pluck('sender_raw')
            ->merge(collect($preview['skipped_pdfs'] ?? [])->pluck('sender_hint'))
            ->filter()
            ->map($norm)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $missingEntries = $registerEntries->filter(function (SuratTugasEntry $entry) use ($uploadedOfficerIds, $uploadedEntryIds, $uploadedSenderNames, $norm) {
            if (in_array($entry->id, $uploadedEntryIds, true)) {
                return false;
            }
            if ($entry->officer_id && in_array((int) $entry->officer_id, $uploadedOfficerIds, true)) {
                return false;
            }
            $nb = $norm($entry->nama_raw);
            foreach ($uploadedSenderNames as $sn) {
                if ($nb === $sn || (strlen($nb) >= 5 && strlen($sn) >= 5 && (str_contains($nb, $sn) || str_contains($sn, $nb)))) {
                    return false;
                }
            }
            return true;
        })->values();

        $allocationsCount = ActivityAllocation::where('surat_tugas_id', $suratTugas->id)->count();
        $allocatedDesaCount = ActivityAllocation::where('surat_tugas_id', $suratTugas->id)
            ->distinct('nm_desa')
            ->count('nm_desa');

        return view('kegiatan.preview', compact(
            'suratTugas',
            'preview',
            'registerEntries',
            'missingEntries',
            'officers',
            'existingReportsCount',
            'existingByOfficer',
            'officerRoleMap',
            'allocationsCount',
            'allocatedDesaCount'
        ));
    }

    public function uploadAlokasi(Request $request, SuratTugas $suratTugas)
    {
        $request->validate([
            'alokasi_pdf' => ['required', 'file', 'extensions:pdf,xlsx', 'max:20480'],
        ]);

        $file = $request->file('alokasi_pdf');
        $origName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $slug = Str::slug($suratTugas->nama_kegiatan, '_') ?: 'alokasi';
        $relPath = $file->storeAs('alokasi', $slug . '_' . uniqid() . '.' . $ext, 'local');
        $absPath = Storage::disk('local')->path($relPath);

        try {
            $imp = $this->allocationImporter->importFromFile($suratTugas, $absPath, true);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($relPath);
            return back()->withErrors(['alokasi_pdf' => $e->getMessage()]);
        }

        if ($suratTugas->alokasi_file_path && $suratTugas->alokasi_file_path !== $relPath) {
            Storage::disk('local')->delete($suratTugas->alokasi_file_path);
        }

        $suratTugas->update([
            'alokasi_file_path' => $relPath,
            'alokasi_original_name' => $origName,
        ]);

        $enrichedDesaCount = $this->enrichPreviewFromAllocations($suratTugas);

        $extra = $enrichedDesaCount > 0
            ? " dan otomatis mengisi Desa/Kecamatan pada {$enrichedDesaCount} baris preview."
            : '.';

        return redirect()
            ->route('kegiatan.preview', $suratTugas)
            ->with('success', "File Alokasi '{$origName}' berhasil diimpor ({$imp['rows_imported']} target SLS, {$imp['new_officers']} petugas baru){$extra}");
    }

    public function enrichPreviewFromAllocations(SuratTugas $suratTugas): int
    {
        $enrichedDesaCount = 0;
        $previewPath = "previews/st_{$suratTugas->id}.json";
        if (!Storage::disk('local')->exists($previewPath)) {
            return 0;
        }

        $decoded = json_decode(Storage::disk('local')->get($previewPath), true);
        if (!is_array($decoded) || empty($decoded['groups'])) {
            return 0;
        }

        $allocs = ActivityAllocation::where('surat_tugas_id', $suratTugas->id)->get();
        $norm = fn (?string $s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower(explode(',', (string) $s)[0]));

        foreach ($decoded['groups'] as $k => $g) {
            if (!empty($g['temp_path'])) {
                $b64 = rtrim(strtr(base64_encode($g['temp_path']), '+/', '-_'), '=');
                $decoded['groups'][$k]['preview_url'] = route('reports.temp-preview', ['path' => $b64], false);
            }

            $offId = !empty($g['officer_id']) ? (int) $g['officer_id'] : null;
            $gNameNorm = $norm($g['officer_name'] ?? ($g['sender_raw'] ?? ''));

            $matchedAllocs = $allocs->filter(function (ActivityAllocation $al) use ($offId, $gNameNorm, $norm) {
                if ($offId && ($al->ppl_officer_id === $offId || $al->pml_officer_id === $offId)) {
                    return true;
                }
                if ($gNameNorm !== '') {
                    return $norm($al->ppl_name) === $gNameNorm || $norm($al->pml_name) === $gNameNorm;
                }
                return false;
            });

            $villages = $matchedAllocs
                ->map(fn (ActivityAllocation $al) => [
                    'allocation_id' => $al->id,
                    'desa' => $al->displayDesa(),
                    'kecamatan' => $al->displayKecamatan(),
                    'is_pml' => $offId ? ($al->pml_officer_id === $offId) : ($norm($al->pml_name) === $gNameNorm),
                    'ppl_name' => $al->ppl_name ?: '',
                ])
                ->filter(fn ($v) => $v['desa'] !== '')
                ->unique(fn ($v) => mb_strtolower($v['desa'] . '|' . $v['kecamatan']))
                ->values()
                ->all();

            $decoded['groups'][$k]['allocated_villages'] = $villages;

            if (empty($g['desa']) && count($villages) === 1) {
                $v = $villages[0];
                $decoded['groups'][$k]['desa'] = $v['desa'];
                $decoded['groups'][$k]['kecamatan'] = $v['kecamatan'];
                $decoded['groups'][$k]['desa_source'] = 'allocation';
                $decoded['groups'][$k]['allocation_id'] = $v['allocation_id'];
                if ($v['is_pml'] && empty($decoded['groups'][$k]['petugas_didampingi']) && $v['ppl_name'] !== '') {
                    $decoded['groups'][$k]['petugas_didampingi'] = $v['ppl_name'];
                }
                $enrichedDesaCount++;
            } elseif (!empty($g['desa'])) {
                if (empty($decoded['groups'][$k]['desa_source'])) {
                    $decoded['groups'][$k]['desa_source'] = (!empty($g['geo_detected_desa']) || !empty($g['ocr_location_hint'])) ? 'photo' : 'photo';
                }
                $desaKey = $norm($g['desa']);
                $matchV = collect($villages)->first(fn ($v) => $norm($v['desa']) === $desaKey);
                if ($matchV) {
                    $decoded['groups'][$k]['allocation_id'] = $matchV['allocation_id'];
                }
            }
        }

        Storage::disk('local')->put(
            $previewPath,
            json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        return $enrichedDesaCount;
    }

    public function syncPreview(SuratTugas $suratTugas)
    {
        if (!$suratTugas->gdrive_folder_url) {
            return back()->withErrors(['gdrive' => 'Link folder Google Drive belum diatur untuk kegiatan ini.']);
        }

        try {
            $res = $this->gdriveSync->syncFolder($suratTugas->gdrive_folder_url, $suratTugas->id, true);
            $groupsCount = count($res['groups'] ?? []);
            $downloadedCount = $res['downloaded_count'] ?? 0;
            $pdfCount = count($res['skipped_pdfs'] ?? []);

            return redirect()
                ->route('kegiatan.preview', $suratTugas)
                ->with('success', "Sinkronisasi selesai: {$downloadedCount} foto diunduh, {$groupsCount} calon laporan siap direview (belum digenerate), {$pdfCount} file PDF terlacak.");
        } catch (\Throwable $e) {
            return back()->withErrors(['gdrive' => $e->getMessage()]);
        }
    }
}
