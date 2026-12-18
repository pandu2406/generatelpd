<?php

namespace App\Http\Controllers;

use App\Models\ActivityAllocation;
use App\Models\Officer;
use App\Models\SuratTugas;
use App\Models\SuratTugasEntry;
use App\Models\TripReport;
use App\Services\ConflictValidatorService;
use App\Services\GoogleDriveSyncService;
use App\Services\IndonesianDateHelper;
use App\Services\PdfImageExtractorService;
use App\Services\RustEngineService;
use App\Services\WhatsAppExportService;
use App\Services\WilayahMatcherService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class TripReportController extends Controller
{
    public function __construct(
        private readonly RustEngineService $rust,
        private readonly ConflictValidatorService $validator,
        private readonly WilayahMatcherService $wilayahMatcher,
        private readonly WhatsAppExportService $waExport,
        private readonly GoogleDriveSyncService $gdriveSync,
        private readonly PdfImageExtractorService $pdfExtractor,
    ) {}

    public function index(Request $request)
    {
        $month = $request->input('month', now()->format('Y-m'));
        try {
            $monthDate = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        } catch (\Throwable) {
            $monthDate = now()->startOfMonth();
            $month = $monthDate->format('Y-m');
        }

        $prevMonth = $monthDate->copy()->subMonth()->format('Y-m');
        $nextMonth = $monthDate->copy()->addMonth()->format('Y-m');
        $daysInMonth = $monthDate->daysInMonth;
        $officers = Officer::where('aktif', true)->orderBy('tipe')->orderBy('nama')->get();
        $suratTugasList = SuratTugas::withCount(['tripReports', 'allocations'])
            ->orderByDesc('tanggal_st')
            ->orderByDesc('id')
            ->get();

        $monthReports = TripReport::with(['officer', 'suratTugas'])
            ->whereYear('tanggal_tugas', $monthDate->year)
            ->whereMonth('tanggal_tugas', $monthDate->month)
            ->orderByDesc('tanggal_tugas')
            ->get();

        // Build calendar matrix: matrix[officer_id][day] => Collection<TripReport>
        $matrix = [];
        foreach ($monthReports as $rep) {
            $d = $rep->tanggal_tugas->day;
            $matrix[$rep->officer_id][$d][] = $rep;
        }

        $activeMatrixOfficerIds = array_map('intval', array_keys($matrix));
        $officerCounts = [
            'active_month' => count($activeMatrixOfficerIds),
            'pegawai' => $officers->where('tipe', 'pegawai')->count(),
            'mitra' => $officers->where('tipe', 'mitra')->count(),
            'all' => $officers->count(),
        ];

        $stats = [
            'total' => $monthReports->count(),
            'valid' => $monthReports->where('validation_status', 'valid')->count(),
            'warning_or_conflict' => $monthReports->whereIn('validation_status', ['warning', 'conflict'])->count(),
            'visum_fisik_ok' => $monthReports->where('visum_fisik_diserahkan', true)->count(),
            'visum_fisik_pending' => $monthReports->where('visum_fisik_diserahkan', false)->count(),
        ];

        $latestReportMonth = null;
        if ($stats['total'] === 0) {
            $maxDate = TripReport::max('tanggal_tugas');
            if ($maxDate) {
                $latestReportMonth = Carbon::parse($maxDate)->format('Y-m');
            }
        }

        $reportsQuery = TripReport::with(['officer', 'suratTugas'])->orderByDesc('tanggal_tugas')->orderByDesc('id');
        $likeOp = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        if ($request->filled('officer_id')) {
            $reportsQuery->where('officer_id', $request->integer('officer_id'));
        }
        if ($request->filled('surat_tugas_id')) {
            $reportsQuery->where('surat_tugas_id', $request->integer('surat_tugas_id'));
        }
        if ($request->filled('status')) {
            $statusFilter = $request->input('status');
            if ($statusFilter === 'attention') {
                $reportsQuery->whereIn('validation_status', ['warning', 'conflict']);
            } else {
                $reportsQuery->where('validation_status', $statusFilter);
            }
        }
        if ($request->filled('visum')) {
            $visumFilter = $request->input('visum');
            if ($visumFilter === 'ok') {
                $reportsQuery->where('visum_fisik_diserahkan', true);
            } elseif ($visumFilter === 'pending') {
                $reportsQuery->where('visum_fisik_diserahkan', false);
            }
        }
        if ($request->filled('q')) {
            $search = trim((string) $request->input('q'));
            if ($search !== '') {
                $like = '%' . $search . '%';
                $reportsQuery->where(function ($sub) use ($like, $likeOp) {
                    $sub->where('desa', $likeOp, $like)
                        ->orWhere('kecamatan', $likeOp, $like)
                        ->orWhere('tujuan_tugas_custom', $likeOp, $like)
                        ->orWhereHas('officer', function ($oq) use ($like, $likeOp) {
                            $oq->where('nama', $likeOp, $like)
                                ->orWhere('identitas_nomor', $likeOp, $like);
                        })
                        ->orWhereHas('suratTugas', function ($sq) use ($like, $likeOp) {
                            $sq->where('nama_kegiatan', $likeOp, $like)
                                ->orWhere('nomor_st', $likeOp, $like);
                        });
                });
            }
        }
        if ($request->filled('month')) {
            $reportsQuery->whereYear('tanggal_tugas', $monthDate->year)->whereMonth('tanggal_tugas', $monthDate->month);
        }

        $reports = $reportsQuery->paginate(20)->withQueryString();
        $holidays = config('lpd.holidays', []);

        $stEntriesQuery = SuratTugasEntry::with(['officer', 'suratTugas'])
            ->orderByDesc('tanggal_st')
            ->orderByDesc('id');
        if ($request->filled('st_q')) {
            $stQ = '%' . trim((string) $request->input('st_q')) . '%';
            $stEntriesQuery->where(function ($sub) use ($stQ, $likeOp) {
                $sub->where('nama_raw', $likeOp, $stQ)
                    ->orWhere('nip_raw', $likeOp, $stQ)
                    ->orWhere('no_surtu', $likeOp, $stQ)
                    ->orWhere('tugas', $likeOp, $stQ)
                    ->orWhere('jabatan_raw', $likeOp, $stQ);
            });
        }
        if ($request->filled('st_year')) {
            $stEntriesQuery->where('tahun', $request->integer('st_year'));
        }
        if ($request->filled('st_month')) {
            $stEntriesQuery->where('bulan_spd', $request->integer('st_month'));
        }
        $stEntries = $stEntriesQuery->paginate(20, ['*'], 'st_page')->withQueryString();
        $stRegisterTotal = SuratTugasEntry::count();
        $stRegisterYears = SuratTugasEntry::whereNotNull('tahun')->distinct()->orderByDesc('tahun')->pluck('tahun');

        return view('reports.index', compact(
            'month',
            'monthDate',
            'prevMonth',
            'nextMonth',
            'daysInMonth',
            'officers',
            'suratTugasList',
            'activeMatrixOfficerIds',
            'officerCounts',
            'latestReportMonth',
            'matrix',
            'stats',
            'reports',
            'holidays',
            'stEntries',
            'stRegisterTotal',
            'stRegisterYears'
        ));
    }

    public function create(Request $request)
    {
        $officers = Officer::where('aktif', true)->orderBy('tipe')->orderBy('nama')->get();
        $suratTugasList = SuratTugas::withCount('allocations')->orderByDesc('tanggal_st')->get();
        $hasGeojson = file_exists(config('lpd.geojson_desa'));

        $prefill = [];
        if ($request->filled('allocation_id')) {
            $al = ActivityAllocation::find($request->integer('allocation_id'));
            if ($al) {
                $role = $request->input('role', 'ppl');
                $prefill = [
                    'allocation_id' => $al->id,
                    'surat_tugas_id' => $al->surat_tugas_id,
                    'officer_id' => $role === 'pml' ? $al->pml_officer_id : $al->ppl_officer_id,
                    'desa' => $al->displayDesa(),
                    'kecamatan' => $al->displayKecamatan(),
                    'petugas_didampingi' => $role === 'pml' ? ($al->ppl_name ?: '') : '',
                ];
            }
        } elseif ($request->filled('st_entry_id')) {
            $entry = SuratTugasEntry::find($request->integer('st_entry_id'));
            if ($entry) {
                $prefill = [
                    'officer_id' => $entry->officer_id,
                    'surat_tugas_id' => $entry->surat_tugas_id,
                    'tanggal_tugas' => $entry->tanggal_mulai?->format('Y-m-d'),
                    'tujuan_tugas_custom' => $entry->tugas,
                ];
            }
        } elseif ($request->filled('surat_tugas_id')) {
            $prefill['surat_tugas_id'] = $request->integer('surat_tugas_id');
        }

        return view('reports.create', compact('officers', 'suratTugasList', 'hasGeojson', 'prefill'));
    }

    public function ajaxStAllocations(SuratTugas $suratTugas)
    {
        $allocations = $suratTugas->allocations()
            ->orderBy('row_no')
            ->get([
                'id', 'row_no', 'nm_kec', 'nm_desa', 'nm_sls', 'nks',
                'ppl_officer_id', 'pml_officer_id', 'ppl_name', 'pml_name',
            ]);

        return response()->json([
            'ok' => true,
            'count' => $allocations->count(),
            'allocations' => $allocations,
        ]);
    }

    public function ajaxAnalyzePhoto(Request $request)
    {
        $request->validate([
            'photo' => ['required', 'file', 'extensions:jpg,jpeg,png,webp,pdf', 'max:20480'],
        ]);

        $uploaded = $request->file('photo');
        $ext = mb_strtolower($uploaded->getClientOriginalExtension());

        try {
            if ($ext === 'pdf') {
                $tmpPdfRel = $uploaded->store('tmp/geotag', 'local');
                $tmpPdfAbs = Storage::disk('local')->path($tmpPdfRel);
                try {
                    $best = $this->pickBestPdfPage($tmpPdfAbs, 'tmp/geotag');
                    $path = $best['rel_path'];
                    $analysis = $best['analysis'];
                } finally {
                    Storage::disk('local')->delete($tmpPdfRel);
                }
            } else {
                $path = $uploaded->store('tmp/geotag', 'local');
                $fullPath = Storage::disk('local')->path($path);
                $analysis = $this->rust->analyzePhoto($fullPath);
            }

            $analysis = $this->enrichWithCleanWilayah($analysis);

            $b64Path = rtrim(strtr(base64_encode($path), '+/', '-_'), '=');

            // Check duplicate immediately against DB
            $dup = TripReport::with('officer')
                ->where('geotag_sha256', $analysis['sha256'])
                ->first();

            return response()->json([
                'ok' => true,
                'temp_path' => $path,
                'preview_url' => route('reports.temp-preview', ['path' => $b64Path], false),
                'analysis' => $analysis,
                'duplicate_report' => $dup ? [
                    'id' => $dup->id,
                    'officer' => $dup->officer?->nama,
                    'desa' => $dup->desa,
                    'tanggal' => $dup->tanggal_tugas->format('Y-m-d'),
                ] : null,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function ajaxAnalyzeVisum(Request $request)
    {
        $request->validate([
            'photo' => ['required', 'image', 'max:20480'],
        ]);

        $path = $request->file('photo')->store('tmp/visum', 'local');
        $fullPath = Storage::disk('local')->path($path);

        try {
            $analysis = $this->rust->analyzeVisum($fullPath);
            $analysis = $this->enrichWithCleanWilayah($analysis);

            $b64Path = rtrim(strtr(base64_encode($path), '+/', '-_'), '=');

            return response()->json([
                'ok' => true,
                'temp_path' => $path,
                'preview_url' => route('reports.temp-preview', ['path' => $b64Path], false),
                'analysis' => $analysis,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function tempPreview(string $path)
    {
        $b64 = strtr($path, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($b64, true);
        if (
            !$decoded
            || str_contains($decoded, '..')
            || !str_starts_with($decoded, 'tmp/')
            || !Storage::disk('local')->exists($decoded)
        ) {
            abort(404);
        }
        return response()->file(Storage::disk('local')->path($decoded));
    }

    public function ajaxCheckConflicts(Request $request)
    {
        $result = $this->validator->validate($request->all());
        return response()->json($result);
    }

    public function ajaxMatchAllocation(Request $request)
    {
        $desa = trim((string) $request->input('desa', ''));
        $stId = $request->integer('surat_tugas_id');

        if ($desa === '') {
            return response()->json(['ok' => true, 'matches' => []]);
        }

        $normTarget = preg_replace('/[^a-z0-9]/', '', mb_strtolower(preg_replace('/^(desa|kelurahan|kel\.?)\s+/i', '', $desa)));

        $query = ActivityAllocation::with('suratTugas')
            ->when($stId > 0, fn ($q) => $q->where('surat_tugas_id', $stId))
            ->orderBy('row_no');

        $matches = $query->get()->filter(function (ActivityAllocation $al) use ($normTarget) {
            $d = preg_replace('/[^a-z0-9]/', '', mb_strtolower($al->nm_desa));
            return $d !== '' && ($d === $normTarget || str_contains($d, $normTarget) || str_contains($normTarget, $d));
        })->values()->map(fn (ActivityAllocation $al) => [
            'id' => $al->id,
            'surat_tugas_id' => $al->surat_tugas_id,
            'kegiatan' => $al->suratTugas?->nama_kegiatan,
            'nm_desa' => $al->displayDesa(),
            'nm_kec' => $al->displayKecamatan(),
            'nm_sls' => $al->nm_sls,
            'nks' => $al->nks,
            'ppl_officer_id' => $al->ppl_officer_id,
            'ppl_name' => $al->ppl_name,
            'pml_officer_id' => $al->pml_officer_id,
            'pml_name' => $al->pml_name,
        ]);

        return response()->json(['ok' => true, 'matches' => $matches]);
    }

    public function ajaxImportWaExport(Request $request)
    {
        $request->validate([
            'surat_tugas_id' => ['nullable', 'exists:surat_tugas,id'],
            'wa_zip' => ['nullable', 'file', 'mimes:zip', 'max:102400'],
            'wa_files' => ['nullable', 'array'],
            'wa_files.*' => ['file', 'max:20480'],
        ]);

        $stId = $request->integer('surat_tugas_id') ?: null;
        $batchFolder = 'tmp/wa_' . Str::uuid();
        $extractedImages = [];
        $chatContent = null;

        if ($request->hasFile('wa_zip')) {
            $zip = new ZipArchive();
            $zipPath = $request->file('wa_zip')->getRealPath();
            if ($zip->open($zipPath) !== true) {
                return response()->json(['ok' => false, 'message' => 'Gagal membuka file ZIP ekspor WhatsApp.'], 422);
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (str_ends_with($entryName, '/')) {
                    continue;
                }
                $base = basename($entryName);
                $ext = mb_strtolower(pathinfo($base, PATHINFO_EXTENSION));
                $bytes = $zip->getFromIndex($i);
                if ($bytes === false) {
                    continue;
                }
                if (str_ends_with(mb_strtolower($base), '.txt') && str_contains(mb_strtolower($base), 'chat')) {
                    $chatContent = $bytes;
                } elseif ($ext === 'pdf') {
                    $tmpPdfRel = $batchFolder . '/_pdf_' . Str::uuid() . '.pdf';
                    Storage::disk('local')->put($tmpPdfRel, $bytes);
                    try {
                        $pages = $this->pdfExtractor->extractToLocalFolder(Storage::disk('local')->path($tmpPdfRel), $batchFolder);
                        $totalPg = count($pages);
                        foreach ($pages as $pg) {
                            $label = $totalPg > 1 ? "{$base} (Hlm {$pg['page_no']})" : $base;
                            $extractedImages[] = ['rel_path' => $pg['rel_path'], 'orig_name' => $label];
                        }
                    } catch (\Throwable) {
                    } finally {
                        Storage::disk('local')->delete($tmpPdfRel);
                    }
                } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $rel = $batchFolder . '/' . Str::uuid() . '.' . $ext;
                    Storage::disk('local')->put($rel, $bytes);
                    $extractedImages[] = ['rel_path' => $rel, 'orig_name' => $base];
                }
            }
            $zip->close();
        }

        if ($request->hasFile('wa_files')) {
            foreach ($request->file('wa_files') as $file) {
                $base = $file->getClientOriginalName();
                $ext = mb_strtolower($file->getClientOriginalExtension());
                if ($ext === 'txt') {
                    $chatContent = file_get_contents($file->getRealPath());
                } elseif ($ext === 'pdf') {
                    $tmpPdfRel = $file->store($batchFolder, 'local');
                    try {
                        $pages = $this->pdfExtractor->extractToLocalFolder(Storage::disk('local')->path($tmpPdfRel), $batchFolder);
                        $totalPg = count($pages);
                        foreach ($pages as $pg) {
                            $label = $totalPg > 1 ? "{$base} (Hlm {$pg['page_no']})" : $base;
                            $extractedImages[] = ['rel_path' => $pg['rel_path'], 'orig_name' => $label];
                        }
                    } catch (\Throwable) {
                    } finally {
                        Storage::disk('local')->delete($tmpPdfRel);
                    }
                } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $rel = $file->store($batchFolder, 'local');
                    $extractedImages[] = ['rel_path' => $rel, 'orig_name' => $base];
                }
            }
        }

        if (empty($extractedImages)) {
            return response()->json(['ok' => false, 'message' => 'Tidak ada file foto ditemukan di paket ekspor WA.'], 422);
        }

        $result = $this->waExport->processExportFiles($extractedImages, $chatContent, $stId);

        return response()->json([
            'ok' => true,
            'has_chat_txt' => $chatContent !== null,
        ] + $result);
    }

    public function ajaxSyncGdrive(Request $request)
    {
        $validated = $request->validate([
            'surat_tugas_id' => ['nullable', 'exists:surat_tugas,id'],
            'gdrive_url' => ['required', 'string', 'max:500'],
        ]);

        $stId = isset($validated['surat_tugas_id']) ? (int) $validated['surat_tugas_id'] : null;

        try {
            $result = $this->gdriveSync->syncFolder($validated['gdrive_url'], $stId);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json($result);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'officer_id' => ['required', 'exists:officers,id'],
            'surat_tugas_id' => ['required', 'exists:surat_tugas,id'],
            'allocation_id' => ['nullable', 'exists:activity_allocations,id'],
            'tanggal_tugas' => ['required', 'date'],
            'tanggal_laporan' => ['nullable', 'date'],
            'desa' => ['required', 'string', 'max:120'],
            'kecamatan' => ['required', 'string', 'max:120'],
            'petugas_didampingi' => ['nullable', 'string', 'max:150'],
            'tujuan_tugas_custom' => ['nullable', 'string', 'max:500'],
            'kendala' => ['nullable', 'string', 'max:1500'],
            'resume_custom' => ['nullable', 'string', 'max:2000'],
            'geotag_temp_path' => ['nullable', 'string'],
            'geotag_photo' => ['nullable', 'file', 'extensions:jpg,jpeg,png,webp,pdf', 'max:20480'],
            'visum_temp_path' => ['nullable', 'string'],
            'visum_photo' => ['nullable', 'image', 'max:20480'],
            'visum_date_input' => ['nullable', 'date'],
            'visum_fisik_diserahkan' => ['nullable', 'boolean'],
            'override_conflict' => ['nullable', 'boolean'],
        ]);

        $st = SuratTugas::findOrFail($validated['surat_tugas_id']);
        $tanggalLaporan = !empty($validated['tanggal_laporan'])
            ? $validated['tanggal_laporan']
            : now()->toDateString();
        $visumDateInput = !empty($validated['visum_date_input'])
            ? $validated['visum_date_input']
            : $validated['tanggal_tugas'];
        $kendala = trim((string) ($validated['kendala'] ?? ''));
        if ($kendala === '') {
            $kendala = trim((string) ($st->default_kendala ?? ''))
                ?: 'tidak ditemukan kendala berarti; kegiatan lapangan berjalan lancar dengan koordinasi baik bersama aparat desa dan responden setempat.';
        }

        // Resolve geotag photo (either pre-analyzed temp file or freshly uploaded)
        $geotagRel = $this->persistUploadedOrTemp(
            $request->file('geotag_photo'),
            $request->input('geotag_temp_path'),
            'uploads/geotag'
        );
        if (!$geotagRel) {
            return back()->withErrors(['geotag_photo' => 'Foto geotagging wajib diunggah.'])->withInput();
        }
        $geotagFull = Storage::disk('public')->path($geotagRel);
        $geoAnalysis = $this->rust->analyzePhoto($geotagFull);

        // Resolve visum physical photo (optional if admin only inputs date, recommended if uploaded)
        $visumRel = $this->persistUploadedOrTemp(
            $request->file('visum_photo'),
            $request->input('visum_temp_path'),
            'uploads/visum'
        );
        $visumAnalysis = null;
        if ($visumRel) {
            $visumAnalysis = $this->rust->analyzeVisum(Storage::disk('public')->path($visumRel));
        }

        // Run 5-layer conflict check server-side (never trust client-only state)
        $checkInput = [
            'officer_id' => $validated['officer_id'],
            'surat_tugas_id' => $validated['surat_tugas_id'],
            'tanggal_tugas' => $validated['tanggal_tugas'],
            'tanggal_laporan' => $tanggalLaporan,
            'desa' => $validated['desa'],
            'geotag_date' => $geoAnalysis['best_date'] ?? null,
            'visum_date_input' => $visumDateInput,
            'visum_date_ocr' => $visumAnalysis['primary_date'] ?? null,
            'geotag_sha256' => $geoAnalysis['sha256'] ?? null,
            'geotag_dhash' => $geoAnalysis['dhash'] ?? null,
            'geotag_lat' => $geoAnalysis['best_lat'] ?? null,
            'geotag_lon' => $geoAnalysis['best_lon'] ?? null,
            'geo_detected_desa' => $geoAnalysis['geo_match']['nama_desa'] ?? '',
            'geo_polygon_desa' => $geoAnalysis['geo_match']['nama_desa'] ?? '',
            'ocr_location_hint' => $geoAnalysis['ocr']['location_hint'] ?? '',
        ];

        $validation = $this->validator->validate($checkInput);
        $override = $request->boolean('override_conflict');

        if ($validation['status'] === 'conflict' && !$override) {
            return back()
                ->withErrors(['conflict' => 'Laporan ditolak karena terdeteksi tabrakan jadwal/tanggal/lokasi. Perbaiki data atau centang opsi Paksa Simpan (Override Admin) bila memang sah.'])
                ->with('conflict_notes', $validation['notes'])
                ->withInput();
        }

        $times = IndonesianDateHelper::buildScheduleTimes($geoAnalysis['best_time'] ?? null);

        $report = TripReport::create([
            'officer_id' => $validated['officer_id'],
            'surat_tugas_id' => $validated['surat_tugas_id'],
            'allocation_id' => $validated['allocation_id'] ?? null,
            'tanggal_tugas' => $validated['tanggal_tugas'],
            'tanggal_laporan' => $tanggalLaporan,
            'desa' => $validated['desa'],
            'kecamatan' => $validated['kecamatan'],
            'petugas_didampingi' => $validated['petugas_didampingi'] ?? null,
            'tujuan_tugas_custom' => $validated['tujuan_tugas_custom'] ?? null,
            'waktu_berangkat' => $times['berangkat'],
            'waktu_lapor' => $times['lapor'],
            'waktu_kegiatan' => $times['kegiatan'],
            'waktu_kembali' => $times['kembali'],
            'resume_custom' => $validated['resume_custom'] ?? null,
            'kendala' => $kendala,
            'geotag_photo_path' => $geotagRel,
            'geotag_sha256' => $geoAnalysis['sha256'] ?? null,
            'geotag_dhash' => $geoAnalysis['dhash'] ?? null,
            'geotag_date' => $geoAnalysis['best_date'] ?? null,
            'geotag_time' => $geoAnalysis['best_time'] ?? null,
            'geotag_lat' => $geoAnalysis['best_lat'] ?? null,
            'geotag_lon' => $geoAnalysis['best_lon'] ?? null,
            'geotag_app' => $geoAnalysis['ocr']['app_detected'] ?? ($geoAnalysis['exif']['date'] ? 'EXIF' : null),
            'geotag_raw_ocr' => $geoAnalysis['ocr']['raw_ocr'] ?? null,
            'visum_photo_path' => $visumRel,
            'visum_date_input' => $visumDateInput,
            'visum_date_ocr' => $visumAnalysis['primary_date'] ?? null,
            'visum_fisik_diserahkan' => $request->boolean('visum_fisik_diserahkan'),
            'visum_raw_ocr' => $visumAnalysis['raw_ocr'] ?? null,
            'validation_status' => $validation['status'],
            'validation_notes' => $validation['notes'],
            'override_conflict' => $override,
        ]);

        $this->generateReportDocx($report);

        return redirect()
            ->route('reports.create')
            ->with('success', "Laporan {$report->officer->nama} (Desa {$report->desa}) berhasil dibuat!")
            ->with('generated_report_id', $report->id)
            ->with('generated_report_label', "{$report->officer->nama} — Desa {$report->desa} ({$report->tanggal_tugas->format('d/m/Y')})");
    }

    public function batchStore(Request $request)
    {
        $data = $request->validate([
            'surat_tugas_id' => ['required', 'exists:surat_tugas,id'],
            'tanggal_laporan_mode' => ['nullable', 'in:today,same_as_tugas,h_plus_1,custom'],
            'tanggal_laporan' => ['nullable', 'date'],
            'tujuan_tugas_global' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.officer_id' => ['required', 'exists:officers,id'],
            'items.*.allocation_id' => ['nullable', 'exists:activity_allocations,id'],
            'items.*.tanggal_tugas' => ['required', 'date'],
            'items.*.tanggal_laporan' => ['nullable', 'date'],
            'items.*.desa' => ['required', 'string', 'max:120'],
            'items.*.kecamatan' => ['required', 'string', 'max:120'],
            'items.*.petugas_didampingi' => ['nullable', 'string', 'max:150'],
            'items.*.tujuan_tugas_custom' => ['nullable', 'string', 'max:500'],
            'items.*.kendala' => ['nullable', 'string', 'max:1500'],
            'items.*.geotag_temp_path' => ['required', 'string'],
            'items.*.override_conflict' => ['nullable', 'boolean'],
        ]);

        $st = SuratTugas::findOrFail($data['surat_tugas_id']);
        $stAllocations = ActivityAllocation::where('surat_tugas_id', $st->id)->get();
        $normDesa = fn (?string $s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim((string) $s)));
        $tglMode = $data['tanggal_laporan_mode'] ?? 'today';
        $globalTglLaporan = $data['tanggal_laporan'] ?? null;
        $globalTujuan = trim((string) ($data['tujuan_tugas_global'] ?? ''));
        $created = [];
        $skipped = [];

        foreach ($data['items'] as $idx => $item) {
            $geotagRel = $this->persistUploadedOrTemp(null, $item['geotag_temp_path'], 'uploads/geotag');
            if (!$geotagRel) {
                $skipped[] = ['index' => $idx, 'reason' => 'File foto sementara sudah kedaluwarsa/tidak ditemukan.'];
                continue;
            }

            if (!empty($item['tanggal_laporan'])) {
                $itemTglLaporan = $item['tanggal_laporan'];
            } elseif ($tglMode === 'same_as_tugas') {
                $itemTglLaporan = $item['tanggal_tugas'];
            } elseif ($tglMode === 'h_plus_1') {
                $itemTglLaporan = Carbon::parse($item['tanggal_tugas'])->addDay()->toDateString();
            } elseif ($tglMode === 'custom' && $globalTglLaporan) {
                $itemTglLaporan = $globalTglLaporan;
            } else {
                $itemTglLaporan = now()->toDateString();
            }

            $itemTujuan = trim((string) ($item['tujuan_tugas_custom'] ?? '')) ?: ($globalTujuan !== '' ? $globalTujuan : null);

            $geoAnalysis = $this->rust->analyzePhoto(Storage::disk('public')->path($geotagRel));
            $checkInput = [
                'officer_id' => $item['officer_id'],
                'surat_tugas_id' => $st->id,
                'tanggal_tugas' => $item['tanggal_tugas'],
                'tanggal_laporan' => $itemTglLaporan,
                'desa' => $item['desa'],
                'geotag_date' => $geoAnalysis['best_date'] ?? null,
                'visum_date_input' => $item['tanggal_tugas'],
                'geotag_sha256' => $geoAnalysis['sha256'] ?? null,
                'geotag_dhash' => $geoAnalysis['dhash'] ?? null,
                'geotag_lat' => $geoAnalysis['best_lat'] ?? null,
                'geotag_lon' => $geoAnalysis['best_lon'] ?? null,
                'geo_detected_desa' => $geoAnalysis['geo_match']['nama_desa'] ?? '',
                'geo_polygon_desa' => $geoAnalysis['geo_match']['nama_desa'] ?? '',
                'ocr_location_hint' => $geoAnalysis['ocr']['location_hint'] ?? '',
            ];

            $validation = $this->validator->validate($checkInput);
            $override = !empty($item['override_conflict']);

            if ($validation['status'] === 'conflict' && !$override) {
                Storage::disk('public')->delete($geotagRel);
                $skipped[] = [
                    'index' => $idx,
                    'desa' => $item['desa'],
                    'reason' => collect($validation['notes'])->pluck('message')->implode(' | '),
                ];
                continue;
            }

            $kendala = trim((string) ($item['kendala'] ?? ''));
            if ($kendala === '') {
                $kendala = trim((string) ($st->default_kendala ?? ''))
                    ?: 'tidak ditemukan kendala berarti; kegiatan lapangan berjalan lancar dengan koordinasi baik bersama aparat desa dan responden setempat.';
            }

            $times = IndonesianDateHelper::buildScheduleTimes($geoAnalysis['best_time'] ?? null);

            // Bind allocation_id strictly to an allocation matching the photo's actual village ($item['desa'])
            $targetDesaKey = $normDesa($item['desa']);
            $officerIdInt = (int) $item['officer_id'];
            $resolvedAllocationId = null;
            if ($targetDesaKey !== '' && $stAllocations->isNotEmpty()) {
                $providedAlloc = !empty($item['allocation_id'])
                    ? $stAllocations->firstWhere('id', (int) $item['allocation_id'])
                    : null;
                if ($providedAlloc && $normDesa($providedAlloc->displayDesa()) === $targetDesaKey) {
                    $resolvedAllocationId = $providedAlloc->id;
                } else {
                    $villageAllocs = $stAllocations->filter(
                        fn (ActivityAllocation $al) => $normDesa($al->displayDesa()) === $targetDesaKey
                    );
                    $preferredAlloc = $villageAllocs->first(
                        fn (ActivityAllocation $al) => $al->ppl_officer_id === $officerIdInt || $al->pml_officer_id === $officerIdInt
                    ) ?: $villageAllocs->first();
                    $resolvedAllocationId = $preferredAlloc?->id;
                }
            }

            $report = TripReport::create([
                'officer_id' => $item['officer_id'],
                'surat_tugas_id' => $st->id,
                'allocation_id' => $resolvedAllocationId,
                'tanggal_tugas' => $item['tanggal_tugas'],
                'tanggal_laporan' => $itemTglLaporan,
                'desa' => $item['desa'],
                'kecamatan' => $item['kecamatan'],
                'petugas_didampingi' => $item['petugas_didampingi'] ?? null,
                'tujuan_tugas_custom' => $itemTujuan,
                'waktu_berangkat' => $times['berangkat'],
                'waktu_lapor' => $times['lapor'],
                'waktu_kegiatan' => $times['kegiatan'],
                'waktu_kembali' => $times['kembali'],
                'kendala' => $kendala,
                'geotag_photo_path' => $geotagRel,
                'geotag_sha256' => $geoAnalysis['sha256'] ?? null,
                'geotag_dhash' => $geoAnalysis['dhash'] ?? null,
                'geotag_date' => $geoAnalysis['best_date'] ?? null,
                'geotag_time' => $geoAnalysis['best_time'] ?? null,
                'geotag_lat' => $geoAnalysis['best_lat'] ?? null,
                'geotag_lon' => $geoAnalysis['best_lon'] ?? null,
                'geotag_app' => $geoAnalysis['ocr']['app_detected'] ?? ($geoAnalysis['exif']['date'] ? 'EXIF' : null),
                'geotag_raw_ocr' => $geoAnalysis['ocr']['raw_ocr'] ?? null,
                'visum_date_input' => $item['tanggal_tugas'],
                'visum_fisik_diserahkan' => false,
                'validation_status' => $validation['status'],
                'validation_notes' => $validation['notes'],
                'override_conflict' => $override,
            ]);

            $this->generateReportDocx($report);
            $created[] = [
                'id' => $report->id,
                'nama' => $report->officer?->nama,
                'desa' => $report->desa,
                'tanggal' => $report->tanggal_tugas->format('d/m/Y'),
                'download_url' => route('reports.download', $report),
            ];
        }

        return response()->json([
            'ok' => true,
            'created' => $created,
            'skipped' => $skipped,
        ]);
    }

    public function toggleVisumFisik(TripReport $tripReport)
    {
        $tripReport->update([
            'visum_fisik_diserahkan' => !$tripReport->visum_fisik_diserahkan,
        ]);

        return back()->with('success', 'Status penyerahan bukti fisik visum diperbarui.');
    }

    public function updatePage1(Request $request, TripReport $tripReport)
    {
        $validated = $request->validate([
            'tanggal_tugas' => ['required', 'date'],
            'tanggal_laporan' => ['required', 'date'],
            'desa' => ['required', 'string', 'max:120'],
            'kecamatan' => ['required', 'string', 'max:120'],
            'tujuan_tugas_custom' => ['nullable', 'string', 'max:500'],
            'visum_date_input' => ['nullable', 'date'],
            'kendala' => ['nullable', 'string', 'max:1500'],
        ]);

        $visumDate = !empty($validated['visum_date_input'])
            ? $validated['visum_date_input']
            : $validated['tanggal_tugas'];

        $checkInput = [
            'officer_id' => $tripReport->officer_id,
            'surat_tugas_id' => $tripReport->surat_tugas_id,
            'tanggal_tugas' => $validated['tanggal_tugas'],
            'tanggal_laporan' => $validated['tanggal_laporan'],
            'desa' => $validated['desa'],
            'geotag_date' => $tripReport->geotag_date?->toDateString(),
            'visum_date_input' => $visumDate,
            'visum_date_ocr' => $tripReport->visum_date_ocr?->toDateString(),
            'geotag_sha256' => $tripReport->geotag_sha256,
            'geotag_dhash' => $tripReport->geotag_dhash,
            'geotag_lat' => $tripReport->geotag_lat,
            'geotag_lon' => $tripReport->geotag_lon,
        ];
        $validation = $this->validator->validate($checkInput, $tripReport->id);

        $tripReport->update([
            'tanggal_tugas' => $validated['tanggal_tugas'],
            'tanggal_laporan' => $validated['tanggal_laporan'],
            'desa' => $validated['desa'],
            'kecamatan' => $validated['kecamatan'],
            'tujuan_tugas_custom' => trim((string) ($validated['tujuan_tugas_custom'] ?? '')) ?: null,
            'visum_date_input' => $visumDate,
            'kendala' => trim((string) ($validated['kendala'] ?? '')) ?: $tripReport->kendala,
            'validation_status' => $validation['status'],
            'validation_notes' => $validation['notes'],
        ]);

        $this->generateReportDocx($tripReport);

        return back()->with('success', 'Data Halaman Pertama (Tanggal & Uraian Kegiatan) diperbarui dan file DOCX digenerate ulang.');
    }

    public function regenerateDocx(TripReport $tripReport)
    {
        $this->generateReportDocx($tripReport);
        return back()->with('success', 'File DOCX berhasil digenerate ulang.');
    }

    public function downloadDocx(TripReport $tripReport)
    {
        if (!$tripReport->docx_path || !Storage::disk('local')->exists($tripReport->docx_path)) {
            $this->generateReportDocx($tripReport);
            $tripReport->refresh();
        }
        return response()->download(Storage::disk('local')->path($tripReport->docx_path));
    }

    public function downloadBatchZip(Request $request)
    {
        $ids = array_filter(array_map('intval', (array) $request->input('ids', [])));
        $query = TripReport::with(['officer', 'suratTugas']);
        if (!empty($ids)) {
            $query->whereIn('id', $ids);
        } elseif ($request->filled('month')) {
            $m = Carbon::createFromFormat('Y-m', $request->input('month'));
            $query->whereYear('tanggal_tugas', $m->year)->whereMonth('tanggal_tugas', $m->month);
        }
        $reports = $query->get();

        if ($reports->isEmpty()) {
            return back()->withErrors(['batch' => 'Tidak ada laporan untuk diunduh.']);
        }

        $zipDir = storage_path('app/tmp');
        if (!is_dir($zipDir)) {
            mkdir($zipDir, 0775, true);
        }
        $zipPath = $zipDir . DIRECTORY_SEPARATOR . 'Batch_LPD_' . now()->format('Ymd_His') . '.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($reports as $rep) {
            if (!$rep->docx_path || !Storage::disk('local')->exists($rep->docx_path)) {
                $this->generateReportDocx($rep);
                $rep->refresh();
            }
            $full = Storage::disk('local')->path($rep->docx_path);
            if (file_exists($full)) {
                $zip->addFile($full, basename($full));
            }
        }
        $zip->close();

        return response()->download($zipPath)->deleteFileAfterSend(true);
    }

    public function destroy(TripReport $tripReport)
    {
        if ($tripReport->geotag_photo_path) {
            Storage::disk('public')->delete($tripReport->geotag_photo_path);
        }
        if ($tripReport->visum_photo_path) {
            Storage::disk('public')->delete($tripReport->visum_photo_path);
        }
        if ($tripReport->docx_path) {
            Storage::disk('local')->delete($tripReport->docx_path);
        }
        $tripReport->delete();

        return back()->with('success', 'Laporan perjalanan berhasil dihapus.');
    }

    private function enrichWithCleanWilayah(array $analysis): array
    {
        if (!empty($analysis['geo_match']['nama_desa'])) {
            $d = ucwords(strtolower($analysis['geo_match']['nama_desa']));
            $k = ucwords(strtolower($analysis['geo_match']['nama_kecamatan'] ?? ''));
            $analysis['resolved_desa'] = $d;
            $analysis['resolved_kecamatan'] = $k;
            $analysis['clean_location'] = $k ? "{$d}, Kec. {$k}, Kab. Batang Hari" : $d;
            $analysis['detection_method'] = 'GeoJSON Point-in-Polygon';
        } else {
            $hint = $analysis['ocr']['location_hint'] ?? ($analysis['location_hint'] ?? null);
            $raw = $analysis['ocr']['raw_ocr'] ?? ($analysis['raw_ocr'] ?? null);
            $resolved = $this->wilayahMatcher->resolveFromOcr($hint, $raw);

            $analysis['resolved_desa'] = $resolved['desa'];
            $analysis['resolved_kecamatan'] = $resolved['kecamatan'];
            $analysis['clean_location'] = $resolved['clean_location'] ?: $hint;
            $analysis['detection_method'] = $resolved['desa'] ? 'Kamus Resmi Wilayah (124 Desa)' : 'OCR Watermark';
        }

        $bestDate = $analysis['best_date'] ?? ($analysis['primary_date'] ?? null);
        $bestTime = $analysis['best_time'] ?? null;
        $lat = $analysis['best_lat'] ?? null;
        $lon = $analysis['best_lon'] ?? null;

        $analysis['tanggal_hari_indo'] = $bestDate
            ? IndonesianDateHelper::formatHari($bestDate) . ', ' . IndonesianDateHelper::formatTanggal($bestDate)
            : null;
        $analysis['schedule_preview'] = IndonesianDateHelper::buildScheduleTimes($bestTime);
        $analysis['google_maps_url'] = ($lat !== null && $lon !== null)
            ? "https://www.google.com/maps?q={$lat},{$lon}"
            : null;
        $analysis['date_source'] = !empty($analysis['exif']['date']) ? 'EXIF Kamera' : ($bestDate ? 'OCR Watermark' : null);
        $analysis['time_source'] = !empty($analysis['exif']['time']) ? 'EXIF Kamera' : ($bestTime ? 'OCR Watermark' : null);
        $analysis['notes'] = $analysis['ocr']['notes'] ?? ($analysis['notes'] ?? null);

        return $analysis;
    }

    private function pickBestPdfPage(string $absPdfPath, string $destRelFolder): array
    {
        $pages = $this->pdfExtractor->extractToLocalFolder($absPdfPath, $destRelFolder);
        $pathMap = [];
        foreach ($pages as $idx => $pg) {
            $pathMap[$idx] = $pg['abs_path'];
        }

        $analyses = $this->rust->analyzePhotosBatch($pathMap, 4);
        $bestIdx = 0;
        $bestScore = -1;
        $bestAnalysis = null;

        foreach ($pages as $idx => $pg) {
            $res = $analyses[$idx] ?? [];
            if (!($res['ok'] ?? false)) {
                continue;
            }
            $a = $res['data'];
            $score = (($a['is_field_photo'] ?? false) ? 100 : 0)
                + (($a['best_lat'] ?? null) !== null ? 20 : 0)
                + (($a['best_time'] ?? null) !== null ? 15 : 0)
                + (($a['best_date'] ?? null) !== null ? 10 : 0);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestIdx = $idx;
                $bestAnalysis = $a;
            }
        }

        if ($bestAnalysis === null) {
            $bestAnalysis = $this->rust->analyzePhoto($pages[$bestIdx]['abs_path']);
        }

        foreach ($pages as $idx => $pg) {
            if ($idx !== $bestIdx) {
                Storage::disk('local')->delete($pg['rel_path']);
            }
        }

        return [
            'rel_path' => $pages[$bestIdx]['rel_path'],
            'abs_path' => $pages[$bestIdx]['abs_path'],
            'analysis' => $bestAnalysis,
        ];
    }

    private function persistUploadedOrTemp($uploadedFile, ?string $tempPath, string $destFolder): ?string
    {
        if ($uploadedFile) {
            $ext = mb_strtolower($uploadedFile->getClientOriginalExtension());
            if ($ext === 'pdf') {
                $tmpPdfRel = $uploadedFile->store('tmp/geotag', 'local');
                $tmpPdfAbs = Storage::disk('local')->path($tmpPdfRel);
                try {
                    $best = $this->pickBestPdfPage($tmpPdfAbs, 'tmp/geotag');
                    $dest = $destFolder . '/' . Str::uuid() . '.jpg';
                    Storage::disk('public')->put($dest, Storage::disk('local')->get($best['rel_path']));
                    Storage::disk('local')->delete($best['rel_path']);
                    return $dest;
                } finally {
                    Storage::disk('local')->delete($tmpPdfRel);
                }
            }
            return $uploadedFile->store($destFolder, 'public');
        }
        if ($tempPath && str_starts_with($tempPath, 'tmp/') && Storage::disk('local')->exists($tempPath)) {
            $ext = pathinfo($tempPath, PATHINFO_EXTENSION) ?: 'jpg';
            $dest = $destFolder . '/' . Str::uuid() . '.' . $ext;
            Storage::disk('public')->put($dest, Storage::disk('local')->get($tempPath));
            Storage::disk('local')->delete($tempPath);
            return $dest;
        }
        return null;
    }

    private function generateReportDocx(TripReport $report): void
    {
        $report->loadMissing(['officer', 'suratTugas']);
        $officer = $report->officer;
        $st = $report->suratTugas;

        $hari = IndonesianDateHelper::formatHari($report->tanggal_tugas);
        $tglTugasText = IndonesianDateHelper::formatTanggal($report->tanggal_tugas);
        $jamBerangkat = explode(' – ', $report->waktu_berangkat)[0] ?? '07.30';

        $tujuanClean = trim((string) $report->tujuan_tugas_custom);
        if ($tujuanClean === '') {
            $tujuanClean = ($officer->tipe === 'mitra' && !empty($st->tujuan_tugas_mitra))
                ? trim($st->tujuan_tugas_mitra)
                : trim($st->tujuan_tugas);
        }
        $tujuanRingkas = preg_replace('/^(Melakukan|Melaksanakan|Mengikuti)\s+/iu', '', $tujuanClean);

        $resume = trim((string) $report->resume_custom);
        if ($resume === '') {
            $damping = $report->petugas_didampingi
                ? " mendampingi petugas {$report->petugas_didampingi} yang mendata di SubSLS terpilih"
                : '';
            $resume = "Melakukan perjalanan dinas pada hari {$hari} tanggal {$tglTugasText} yaitu melaksanakan {$tujuanRingkas}. Berangkat dari Muara Bulian pada pukul {$jamBerangkat} WIB menuju ke Desa {$report->desa}, Kecamatan {$report->kecamatan}{$damping}.";
        }

        $kendala = trim($report->kendala);
        if (!str_starts_with(mb_strtolower($kendala), 'kendala')) {
            $kendala = "Kendala yang dialami ketika turun ke lapangan yaitu {$kendala}";
        }

        $safeSlug = Str::slug($officer->nama . '_' . $report->desa . '_' . $report->tanggal_tugas->format('Ymd'), '_');
        $relOutput = "generated/LPD_{$report->id}_{$safeSlug}.docx";
        $absOutput = Storage::disk('local')->path($relOutput);

        // Resolve per-officer ST number & date from Register Surat Tugas if available
        $stEntry = SuratTugasEntry::where('surat_tugas_id', $st->id)
            ->where('officer_id', $officer->id)
            ->first();
        $resolvedNoSt = $st->nomor_st;
        $resolvedTglSt = $st->tanggal_st;
        if ($stEntry) {
            if ($stEntry->tanggal_st) {
                $resolvedTglSt = $stEntry->tanggal_st;
            }
            if (!empty($stEntry->no_surtu)) {
                $yrSt = $resolvedTglSt ? $resolvedTglSt->format('Y') : date('Y');
                $resolvedNoSt = "B-{$stEntry->no_surtu}/15040/KP.650/{$yrSt}";
            }
        }

        $payload = [
            'tanggal_laporan' => IndonesianDateHelper::formatTanggal($report->tanggal_laporan),
            'nama' => $officer->nama,
            'label_identitas' => $officer->labelIdentitas(),
            'nilai_identitas' => $officer->identitas_nomor ?: '-',
            'label_identitas_ttd' => $officer->labelIdentitasTtd(),
            'jabatan' => $officer->jabatan,
            'unit_kerja' => $officer->unit_kerja ?: config('lpd.default_unit_kerja'),
            'no_st' => $resolvedNoSt,
            'tanggal_st' => IndonesianDateHelper::formatTanggal($resolvedTglSt),
            'tanggal_tugas' => $tglTugasText,
            'tujuan_tugas' => $tujuanClean,
            'tujuan_ringkas' => $tujuanRingkas,
            'pembebanan' => $st->pembebanan_pembiayaan ?: '-',
            'hari_tanggal' => IndonesianDateHelper::formatHariTanggal($report->tanggal_tugas),
            'waktu_berangkat' => $report->waktu_berangkat,
            'waktu_lapor' => $report->waktu_lapor,
            'waktu_kegiatan' => $report->waktu_kegiatan,
            'waktu_kembali' => $report->waktu_kembali,
            'desa' => $report->desa,
            'kecamatan' => $report->kecamatan,
            'resume_paragraf' => $resume,
            'kendala_paragraf' => $kendala,
            'photo_path' => $report->geotag_photo_path ? Storage::disk('public')->path($report->geotag_photo_path) : null,
        ];

        $this->rust->generateDocx($payload, $absOutput);
        $report->update(['docx_path' => $relOutput]);
    }
}
