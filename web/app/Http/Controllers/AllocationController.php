<?php

namespace App\Http\Controllers;

use App\Models\ActivityAllocation;
use App\Models\SuratTugas;
use App\Services\AllocationImportService;
use Illuminate\Http\Request;

class AllocationController extends Controller
{
    public function __construct(
        private readonly AllocationImportService $importer
    ) {}

    public function index(Request $request)
    {
        $suratTugasList = SuratTugas::with(['allocations', 'tripReports'])
            ->withCount('allocations')
            ->orderByDesc('tanggal_st')
            ->get()
            ->map(function (SuratTugas $st) {
                $allocs = $st->allocations;
                $reports = $st->tripReports;

                $pplDone = 0;
                $pmlDone = 0;
                $visumOk = 0;

                foreach ($allocs as $al) {
                    $desaNorm = $this->norm($al->nm_desa);
                    $pplRep = $reports->first(fn ($r) =>
                        $r->allocation_id === $al->id && $r->officer_id === $al->ppl_officer_id
                    ) ?? $reports->first(fn ($r) =>
                        $r->officer_id === $al->ppl_officer_id && $this->norm($r->desa) === $desaNorm
                    );
                    $pmlRep = $reports->first(fn ($r) =>
                        $r->allocation_id === $al->id && $r->officer_id === $al->pml_officer_id
                    ) ?? $reports->first(fn ($r) =>
                        $r->officer_id === $al->pml_officer_id && $this->norm($r->desa) === $desaNorm
                    );

                    if ($pplRep) {
                        $pplDone++;
                        if ($pplRep->visum_fisik_diserahkan) {
                            $visumOk++;
                        }
                    }
                    if ($pmlRep) {
                        $pmlDone++;
                        if ($pmlRep->visum_fisik_diserahkan) {
                            $visumOk++;
                        }
                    }
                }

                $st->setAttribute('ppl_done', $pplDone);
                $st->setAttribute('pml_done', $pmlDone);
                $st->setAttribute('visum_fisik_ok', $visumOk);
                $st->setAttribute('desa_count', $allocs->pluck('nm_desa')->filter()->unique()->count());
                return $st;
            });

        $selectedStId = $request->filled('surat_tugas_id') ? $request->integer('surat_tugas_id') : null;
        $selectedSt = $selectedStId ? $suratTugasList->firstWhere('id', $selectedStId) : null;

        $enriched = collect();
        $summary = [
            'total_slots' => 0,
            'ppl_done' => 0,
            'pml_done' => 0,
            'visum_fisik_ok' => 0,
        ];

        if ($selectedSt) {
            $allocationsQuery = ActivityAllocation::with(['pplOfficer', 'pmlOfficer'])
                ->where('surat_tugas_id', $selectedSt->id)
                ->orderBy('row_no');

            if ($request->filled('search')) {
                $s = '%' . trim($request->input('search')) . '%';
                $allocationsQuery->where(function ($q) use ($s) {
                    $q->where('nm_desa', 'like', $s)
                        ->orWhere('nm_kec', 'like', $s)
                        ->orWhere('nks', 'like', $s)
                        ->orWhere('ppl_name', 'like', $s)
                        ->orWhere('pml_name', 'like', $s);
                });
            }

            $allocations = $allocationsQuery->get();
            $stReports = $selectedSt->tripReports;
            $summary['total_slots'] = $allocations->count();

            $enriched = $allocations->map(function (ActivityAllocation $al) use ($stReports, &$summary) {
                $desaNorm = $this->norm($al->nm_desa);

                $pplReport = $stReports->first(fn ($r) =>
                    $r->allocation_id === $al->id && $r->officer_id === $al->ppl_officer_id
                ) ?? $stReports->first(fn ($r) =>
                    $r->officer_id === $al->ppl_officer_id && $this->norm($r->desa) === $desaNorm
                );

                $pmlReport = $stReports->first(fn ($r) =>
                    $r->allocation_id === $al->id && $r->officer_id === $al->pml_officer_id
                ) ?? $stReports->first(fn ($r) =>
                    $r->officer_id === $al->pml_officer_id && $this->norm($r->desa) === $desaNorm
                );

                if ($pplReport) {
                    $summary['ppl_done']++;
                    if ($pplReport->visum_fisik_diserahkan) {
                        $summary['visum_fisik_ok']++;
                    }
                }
                if ($pmlReport) {
                    $summary['pml_done']++;
                    if ($pmlReport->visum_fisik_diserahkan) {
                        $summary['visum_fisik_ok']++;
                    }
                }

                $al->setAttribute('ppl_report', $pplReport);
                $al->setAttribute('pml_report', $pmlReport);
                return $al;
            });
        }

        return view('allocations.index', [
            'suratTugasList' => $suratTugasList,
            'selectedSt' => $selectedSt,
            'allocations' => $enriched,
            'summary' => $summary,
        ]);
    }

    public function import(Request $request)
    {
        $data = $request->validate([
            'mode' => ['required', 'in:existing,new_st'],
            'surat_tugas_id' => ['required_if:mode,existing', 'nullable', 'exists:surat_tugas,id'],
            'new_nama_kegiatan' => ['required_if:mode,new_st', 'nullable', 'string', 'max:150'],
            'new_nomor_st' => ['required_if:mode,new_st', 'nullable', 'string', 'max:100'],
            'new_tanggal_st' => ['required_if:mode,new_st', 'nullable', 'date'],
            'new_tanggal_mulai' => ['required_if:mode,new_st', 'nullable', 'date'],
            'new_tanggal_selesai' => ['required_if:mode,new_st', 'nullable', 'date'],
            'new_tujuan_tugas' => ['nullable', 'string', 'max:500'],
            'alokasi_pdf' => ['required', 'file', 'extensions:pdf,xlsx', 'max:20480'],
        ]);

        if ($data['mode'] === 'new_st') {
            $st = SuratTugas::create([
                'nama_kegiatan' => $data['new_nama_kegiatan'],
                'nomor_st' => $data['new_nomor_st'],
                'tanggal_st' => $data['new_tanggal_st'],
                'tanggal_mulai' => $data['new_tanggal_mulai'],
                'tanggal_selesai' => $data['new_tanggal_selesai'],
                'tujuan_tugas' => $data['new_tujuan_tugas'] ?: ('Melaksanakan kegiatan ' . $data['new_nama_kegiatan']),
                'pembebanan_pembiayaan' => 'DIPA BPS Kabupaten Batang Hari TA 2026',
            ]);
        } else {
            $st = SuratTugas::findOrFail($data['surat_tugas_id']);
        }

        $uploadedAl = $request->file('alokasi_pdf');
        $alExt = strtolower($uploadedAl->getClientOriginalExtension() ?: 'pdf');
        $tmpPdf = $uploadedAl->storeAs('tmp/alokasi', uniqid('al_', true) . '.' . $alExt, 'local');
        $fullPdf = \Illuminate\Support\Facades\Storage::disk('local')->path($tmpPdf);

        try {
            $result = $this->importer->importFromFile($st, $fullPdf, true);
        } finally {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($tmpPdf);
        }

        return redirect()
            ->route('allocations.index', ['surat_tugas_id' => $st->id])
            ->with('success', "Alokasi '{$result['title']}' berhasil diimpor: {$result['rows_imported']} target wilayah/SLS dan {$result['new_officers']} petugas/mitra baru didaftarkan.");
    }

    private function norm(?string $v): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim((string) $v)));
    }
}
