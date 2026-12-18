@extends('layouts.app')

@section('title', 'Dashboard Perjalanan Dinas — Otomasi LPD')

@php
    if (request('view') === 'matrix') {
        $activeView = 'matrix';
    } elseif (request('view') === 'register' || request()->hasAny(['st_q', 'st_year', 'st_month', 'st_page'])) {
        $activeView = 'register';
    } else {
        $activeView = 'list';
    }
    $hasActiveFilters = request()->filled('q')
        || request()->filled('officer_id')
        || request()->filled('surat_tugas_id')
        || request()->filled('status')
        || request()->filled('visum');

    $activeStatus = request('status');
    $activeVisum = request('visum');

    $baseMonthParams = ['month' => $month];
    if ($activeView !== 'list') {
        $baseMonthParams['view'] = $activeView;
    }

    $kpiCards = [
        [
            'label' => 'Total Perjalanan',
            'value' => $stats['total'],
            'href' => route('reports.index', ['month' => $month]),
            'active' => !$activeStatus && !$activeVisum,
            'dot' => 'bg-slate-500',
            'numClass' => 'text-slate-900',
            'sub' => $monthDate->translatedFormat('M Y'),
        ],
        [
            'label' => 'Lolos Validasi',
            'value' => $stats['valid'],
            'href' => route('reports.index', ['month' => $month, 'status' => 'valid']),
            'active' => $activeStatus === 'valid',
            'dot' => 'bg-emerald-500',
            'numClass' => 'text-emerald-700',
            'sub' => 'Siap arsip',
        ],
        [
            'label' => 'Perlu Perhatian',
            'value' => $stats['warning_or_conflict'],
            'href' => route('reports.index', ['month' => $month, 'status' => 'attention']),
            'active' => in_array($activeStatus, ['attention', 'warning', 'conflict'], true),
            'dot' => 'bg-amber-500',
            'numClass' => 'text-amber-600',
            'sub' => 'Warning / bentrok',
        ],
        [
            'label' => 'Visum Fisik OK',
            'value' => $stats['visum_fisik_ok'],
            'href' => route('reports.index', ['month' => $month, 'visum' => 'ok']),
            'active' => $activeVisum === 'ok',
            'dot' => 'bg-sky-500',
            'numClass' => 'text-sky-700',
            'sub' => 'Sudah disetor',
        ],
        [
            'label' => 'Belum Setor Visum',
            'value' => $stats['visum_fisik_pending'],
            'href' => route('reports.index', ['month' => $month, 'visum' => 'pending']),
            'active' => $activeVisum === 'pending',
            'dot' => 'bg-rose-500',
            'numClass' => 'text-rose-600',
            'sub' => 'Menunggu fisik',
        ],
    ];

    $dayInitialMap = [
        1 => 'S',
        2 => 'S',
        3 => 'R',
        4 => 'K',
        5 => 'J',
        6 => 'S',
        0 => 'M',
    ];

    $reportPayloads = [];
    foreach ($reports as $rep) {
        $effTujuan = $rep->tujuan_tugas_custom
            ?: ($rep->officer?->tipe === 'mitra' && $rep->suratTugas?->tujuan_tugas_mitra
                ? $rep->suratTugas->tujuan_tugas_mitra
                : $rep->suratTugas?->tujuan_tugas);

        $reportPayloads[$rep->id] = [
            'id' => $rep->id,
            'action' => route('reports.update-page1', $rep),
            'download_url' => route('reports.download', $rep),
            'nama' => $rep->officer?->nama ?? '-',
            'tipe' => strtoupper($rep->officer?->tipe ?? ''),
            'identitas' => $rep->officer?->identitas_nomor ?? '-',
            'kegiatan' => $rep->suratTugas?->nama_kegiatan ?? '-',
            'nomor_st' => $rep->suratTugas?->nomor_st ?? '-',
            'tanggal_tugas' => $rep->tanggal_tugas->format('Y-m-d'),
            'tanggal_tugas_label' => $rep->tanggal_tugas->translatedFormat('d M Y'),
            'tanggal_laporan' => $rep->tanggal_laporan->format('Y-m-d'),
            'desa' => $rep->desa,
            'kecamatan' => $rep->kecamatan,
            'tujuan' => $effTujuan ?? '',
            'visum_date' => $rep->visum_date_input?->format('Y-m-d') ?? $rep->tanggal_tugas->format('Y-m-d'),
            'visum_ok' => (bool) $rep->visum_fisik_diserahkan,
            'kendala' => $rep->kendala ?? '',
            'geotag_info' => trim(($rep->geotag_date?->format('d/m/Y') ?? '-') . ($rep->geotag_time ? ' · ' . $rep->geotag_time : '') . ($rep->geotag_app ? ' · ' . $rep->geotag_app : '')),
            'validation_status' => $rep->validation_status,
            'validation_notes' => $rep->validation_notes ?? [],
        ];
    }

    $matrixCellPayloads = [];
    foreach ($matrix as $offId => $daysMap) {
        foreach ($daysMap as $dayNum => $items) {
            $cellKey = $offId . '_' . $dayNum;
            $cellTrips = [];
            foreach ($items as $itemRep) {
                $effItemTujuan = $itemRep->tujuan_tugas_custom
                    ?: ($itemRep->officer?->tipe === 'mitra' && $itemRep->suratTugas?->tujuan_tugas_mitra
                        ? $itemRep->suratTugas->tujuan_tugas_mitra
                        : $itemRep->suratTugas?->tujuan_tugas);

                $itemPayload = [
                    'id' => $itemRep->id,
                    'action' => route('reports.update-page1', $itemRep),
                    'download_url' => route('reports.download', $itemRep),
                    'nama' => $itemRep->officer?->nama ?? '-',
                    'tipe' => strtoupper($itemRep->officer?->tipe ?? ''),
                    'identitas' => $itemRep->officer?->identitas_nomor ?? '-',
                    'kegiatan' => $itemRep->suratTugas?->nama_kegiatan ?? '-',
                    'nomor_st' => $itemRep->suratTugas?->nomor_st ?? '-',
                    'tanggal_tugas' => $itemRep->tanggal_tugas->format('Y-m-d'),
                    'tanggal_tugas_label' => $itemRep->tanggal_tugas->translatedFormat('d M Y'),
                    'tanggal_laporan' => $itemRep->tanggal_laporan->format('Y-m-d'),
                    'desa' => $itemRep->desa,
                    'kecamatan' => $itemRep->kecamatan,
                    'tujuan' => $effItemTujuan ?? '',
                    'visum_date' => $itemRep->visum_date_input?->format('Y-m-d') ?? $itemRep->tanggal_tugas->format('Y-m-d'),
                    'visum_ok' => (bool) $itemRep->visum_fisik_diserahkan,
                    'kendala' => $itemRep->kendala ?? '',
                    'geotag_info' => trim(($itemRep->geotag_date?->format('d/m/Y') ?? '-') . ($itemRep->geotag_time ? ' · ' . $itemRep->geotag_time : '')),
                    'validation_status' => $itemRep->validation_status,
                    'validation_notes' => $itemRep->validation_notes ?? [],
                ];
                if (!isset($reportPayloads[$itemRep->id])) {
                    $reportPayloads[$itemRep->id] = $itemPayload;
                }
                $cellTrips[] = $itemPayload;
            }
            $matrixCellPayloads[$cellKey] = [
                'officer' => $items[0]->officer?->nama ?? '-',
                'date_label' => $monthDate->copy()->day((int) $dayNum)->translatedFormat('l, d F Y'),
                'trips' => $cellTrips,
            ];
        }
    }

    $prevMonthUrl = route('reports.index', array_merge(request()->query(), ['month' => $prevMonth]));
    $nextMonthUrl = route('reports.index', array_merge(request()->query(), ['month' => $nextMonth]));
    $latestMonthUrl = $latestReportMonth ? route('reports.index', ['month' => $latestReportMonth]) : null;
@endphp

@section('content')
<div class="space-y-6">
    {{-- Header & Top Action Bar --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Dashboard Perjalanan Dinas</h1>
            <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                <span>Periode <span class="font-semibold text-slate-700">{{ $monthDate->translatedFormat('F Y') }}</span></span>
                @if ($stats['total'] === 0 && $latestMonthUrl && $latestReportMonth !== $month)
                    <span class="text-slate-300">&middot;</span>
                    <a href="{{ $latestMonthUrl }}"
                       class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 transition">
                        Lihat bulan dengan data ({{ \Carbon\Carbon::createFromFormat('Y-m', $latestReportMonth)->translatedFormat('M Y') }}) &rarr;
                    </a>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            {{-- Month Switcher Pill --}}
            <form method="GET" action="{{ route('reports.index') }}" class="inline-flex items-center bg-white rounded-xl border border-slate-200/90 shadow-sm p-1">
                @foreach (request()->except('month', 'page') as $k => $v)
                    @if (!is_array($v))
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                <a href="{{ $prevMonthUrl }}"
                   class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition"
                   title="Bulan sebelumnya" aria-label="Bulan sebelumnya">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                </a>
                <input type="month" name="month" value="{{ $month }}" onchange="this.form.submit()"
                       class="border-0 bg-transparent px-2 py-1 text-xs sm:text-sm font-semibold text-slate-800 focus:outline-none focus:ring-0 cursor-pointer">
                <a href="{{ $nextMonthUrl }}"
                   class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition"
                   title="Bulan berikutnya" aria-label="Bulan berikutnya">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </a>
            </form>

            {{-- Quick Create Activity Button (before Input Laporan) --}}
            <button type="button" onclick="openCreateActivityModal()"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 text-xs sm:text-sm font-semibold shadow-sm transition">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10.5v6m3-3H9m4.06-7.19-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z" />
                </svg>
                <span>Buat Kegiatan</span>
            </button>

            {{-- Quick Input Split Menu --}}
            <div class="relative" id="quickInputWrapper">
                <div class="inline-flex rounded-xl shadow-sm overflow-hidden border border-emerald-600">
                    <a href="{{ route('reports.create', ['mode' => 'single']) }}"
                       class="inline-flex items-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white px-3.5 py-2 text-xs sm:text-sm font-semibold transition">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>Input Baru</span>
                    </a>
                    <button type="button" onclick="toggleQuickInputMenu(event)"
                            class="bg-emerald-700 hover:bg-emerald-800 text-white px-2 py-2 border-l border-emerald-500/60 transition"
                            aria-label="Pilih mode input">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>
                </div>

                <div id="quickInputMenu"
                     class="hidden absolute right-0 mt-2 w-60 rounded-2xl bg-white border border-slate-200 shadow-xl py-1.5 z-30 text-xs">
                    <div class="px-3 py-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Pilih Mode Input</div>
                    <a href="{{ route('reports.create', ['mode' => 'single']) }}" class="flex items-center justify-between px-3 py-2 hover:bg-slate-50 text-slate-700">
                        <div>
                            <div class="font-semibold text-slate-900">Mode Kilat (1 Foto)</div>
                            <div class="text-[11px] text-slate-500">Upload 1 foto langsung jadi DOCX</div>
                        </div>
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    </a>
                    <a href="{{ route('reports.create', ['mode' => 'batch']) }}" class="flex items-center justify-between px-3 py-2 hover:bg-slate-50 text-slate-700">
                        <div>
                            <div class="font-semibold text-slate-900">Mode Borongan</div>
                            <div class="text-[11px] text-slate-500">Banyak foto sekaligus dalam 1 ST</div>
                        </div>
                        <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                    </a>
                    <a href="{{ route('reports.create', ['mode' => 'wa']) }}" class="flex items-center justify-between px-3 py-2 hover:bg-slate-50 text-slate-700">
                        <div>
                            <div class="font-semibold text-slate-900">Import Export WA (.zip)</div>
                            <div class="text-[11px] text-slate-500">Auto-filter screenshot &amp; match No. HP</div>
                        </div>
                        <span class="w-2 h-2 rounded-full bg-teal-500"></span>
                    </a>
                    <a href="{{ route('reports.create', ['mode' => 'gdrive']) }}" class="flex items-center justify-between px-3 py-2 hover:bg-slate-50 text-slate-700">
                        <div>
                            <div class="font-semibold text-slate-900">Sinkron Link GDrive</div>
                            <div class="text-[11px] text-slate-500">Tarik foto folder mitra otomatis</div>
                        </div>
                        <span class="w-2 h-2 rounded-full bg-sky-500"></span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- 5 Interactive KPI Cards --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5">
        @foreach ($kpiCards as $card)
            <a href="{{ $card['href'] }}"
               class="group bg-white rounded-2xl border p-4 shadow-[0_1px_2px_rgba(15,23,42,0.03)] transition hover:border-slate-300 {{ $card['active'] ? 'border-slate-400 ring-2 ring-slate-900/10' : 'border-slate-200/80' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-slate-500">{{ $card['label'] }}</span>
                    <span class="w-2 h-2 rounded-full {{ $card['dot'] }}"></span>
                </div>
                <div class="mt-2 flex items-baseline justify-between gap-2">
                    <span class="text-2xl font-bold tracking-tight {{ $card['numClass'] }}">{{ $card['value'] }}</span>
                    <span class="text-[11px] text-slate-400 group-hover:text-slate-600 transition">{{ $card['sub'] }}</span>
                </div>
            </a>
        @endforeach
    </div>

    {{-- Daftar Kegiatan (Surat Tugas) di atas Daftar Laporan --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-4 sm:p-5 space-y-3.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <h2 class="font-bold text-slate-900 text-sm sm:text-base">Daftar Kegiatan</h2>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700">
                    {{ $suratTugasList->count() }} kegiatan
                </span>
                @if (request()->filled('surat_tugas_id'))
                    <a href="{{ route('reports.index', request()->filled('month') ? ['month' => $month] : []) }}"
                       class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100 transition">
                        Filter Kegiatan Aktif &middot; Tampilkan Semua &times;
                    </a>
                @endif
            </div>
            <button type="button" onclick="openCreateActivityModal()"
                    class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-700 hover:text-indigo-900 transition">
                <span>+ Buat Kegiatan</span>
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @forelse ($suratTugasList as $st)
                @php
                    $isStFiltered = (string) request('surat_tugas_id') === (string) $st->id;
                    $toggleFilterParams = request()->filled('month') ? ['month' => $month] : [];
                    if (!$isStFiltered) {
                        $toggleFilterParams['surat_tugas_id'] = $st->id;
                    }
                @endphp
                <div class="rounded-xl border p-3.5 flex flex-col justify-between gap-3 transition {{ $isStFiltered ? 'border-emerald-400 bg-emerald-50/40 ring-1 ring-emerald-400/50' : 'border-slate-200/90 bg-slate-50/40 hover:bg-white hover:border-slate-300' }}">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2 text-[11px]">
                            <span class="text-slate-500 font-medium">
                                {{ $st->tanggal_mulai->format('d/m') }} &ndash; {{ $st->tanggal_selesai->format('d/m/Y') }}
                            </span>
                            <div class="flex items-center gap-1">
                                @if ($st->st_file_path)
                                    <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/70 text-[10px] font-semibold">ST</span>
                                @endif
                                @if ($st->gdrive_folder_url)
                                    <span class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-200/70 text-[10px] font-semibold">GDrive</span>
                                @endif
                            </div>
                        </div>

                        <div class="font-bold text-slate-900 text-xs sm:text-sm leading-snug line-clamp-2" title="{{ $st->nama_kegiatan }}">
                            {{ $st->nama_kegiatan }}
                        </div>
                        <div class="text-[11px] font-mono text-slate-500 truncate" title="{{ $st->nomor_st }}">
                            {{ $st->nomor_st }}
                        </div>
                    </div>

                    <div class="space-y-2.5 pt-2 border-t border-slate-200/70">
                        <div class="flex items-center gap-2 text-[11px]">
                            <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 font-semibold text-slate-700">
                                {{ $st->trip_reports_count ?? 0 }} Laporan
                            </span>
                            <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 font-semibold {{ ($st->allocations_count ?? 0) > 0 ? 'text-emerald-700 border-emerald-200' : 'text-slate-500' }}">
                                {{ $st->allocations_count ?? 0 }} Alokasi
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                            <a href="{{ route('reports.index', $toggleFilterParams) }}"
                               class="px-2.5 py-1 rounded-lg font-semibold transition {{ $isStFiltered ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100' }}">
                                {{ $isStFiltered ? 'Terfilter ✓' : 'Filter Laporan' }}
                            </a>
                            <a href="{{ route('reports.create', ['surat_tugas_id' => $st->id]) }}"
                               class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold transition">
                                + Laporan
                            </a>
                            @php
                                $stPreviewExists = \Illuminate\Support\Facades\Storage::disk('local')->exists("previews/st_{$st->id}.json");
                            @endphp
                            @if ($st->gdrive_folder_url || $stPreviewExists)
                                <a href="{{ route('kegiatan.preview', $st) }}"
                                   class="px-2.5 py-1 rounded-lg bg-sky-50 border border-sky-200 text-sky-800 hover:bg-sky-100 font-semibold transition">
                                    Preview Foto
                                </a>
                            @endif
                            @if (($st->allocations_count ?? 0) > 0)
                                <a href="{{ route('allocations.index', ['surat_tugas_id' => $st->id]) }}"
                                   class="px-2 py-1 rounded-lg bg-white border border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-100 font-medium transition">
                                    Alokasi
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-span-full rounded-xl border border-dashed border-slate-200 p-5 text-center text-xs text-slate-500">
                    Belum ada kegiatan / Surat Tugas. Klik <strong>+ Buat Kegiatan</strong> untuk mengunggah ST dan memulai.
                </div>
            @endforelse
        </div>
    </div>

    {{-- Unified Workspace Card with Segmented Tabs --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        {{-- Segmented Tab Bar --}}
        <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200/80 bg-slate-50/60 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="inline-flex rounded-xl bg-slate-200/70 p-1 text-xs font-semibold w-fit">
                <button type="button" id="viewTabList" onclick="switchDashboardView('list')"
                        class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg transition {{ $activeView === 'list' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                    <span>Daftar Laporan</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700">{{ $reports->total() }}</span>
                </button>
                <button type="button" id="viewTabMatrix" onclick="switchDashboardView('matrix')"
                        class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg transition {{ $activeView === 'matrix' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                    <span>Matriks Anti-Bentrok</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $officerCounts['active_month'] > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                        {{ $officerCounts['active_month'] }} aktif
                    </span>
                </button>
                <button type="button" id="viewTabRegister" onclick="switchDashboardView('register')"
                        class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg transition {{ $activeView === 'register' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                    <span>Register Surat Tugas</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700">{{ number_format($stRegisterTotal) }}</span>
                </button>
            </div>

            {{-- Batch ZIP Form Button (kept clean on List view) --}}
            <form id="batchZipForm" method="POST" action="{{ route('reports.batch-zip') }}" class="flex items-center gap-2 {{ $activeView === 'list' ? '' : 'hidden' }}">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <button type="submit" id="batchZipBtn"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shadow-sm transition">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    <span id="batchZipLabel">Download ZIP ({{ $monthDate->translatedFormat('M Y') }})</span>
                </button>
            </form>
        </div>

        {{-- ============================================================= --}}
        {{-- PANEL 1: DAFTAR LAPORAN                                       --}}
        {{-- ============================================================= --}}
        <div id="panelList" class="{{ $activeView === 'list' ? '' : 'hidden' }}">
            {{-- Filter Toolbar --}}
            <form method="GET" action="{{ route('reports.index') }}"
                  class="px-4 sm:px-5 py-3 border-b border-slate-100 bg-white flex flex-wrap items-center gap-2 text-xs">
                @if (request()->filled('month'))
                    <input type="hidden" name="month" value="{{ $month }}">
                @endif

                <div class="relative flex-1 min-w-[200px]">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari petugas, desa, kecamatan, nomor ST..."
                           class="w-full rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white pl-9 pr-3 py-1.5 text-xs text-slate-800 focus:outline-none focus:border-emerald-500">
                </div>

                <select name="surat_tugas_id" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-700 max-w-[200px]">
                    <option value="">Semua Kegiatan / ST</option>
                    @foreach ($suratTugasList as $st)
                        <option value="{{ $st->id }}" @selected(request('surat_tugas_id') == $st->id)>
                            {{ \Illuminate\Support\Str::limit($st->nama_kegiatan, 34) }}
                        </option>
                    @endforeach
                </select>

                <select name="officer_id" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-700 max-w-[180px]">
                    <option value="">Semua Petugas</option>
                    @foreach ($officers as $off)
                        <option value="{{ $off->id }}" @selected(request('officer_id') == $off->id)>
                            {{ $off->nama }} ({{ strtoupper($off->tipe) }})
                        </option>
                    @endforeach
                </select>

                <select name="status" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-700">
                    <option value="">Semua Status</option>
                    <option value="valid" @selected($activeStatus === 'valid')>Valid</option>
                    <option value="attention" @selected($activeStatus === 'attention')>Perlu Perhatian</option>
                    <option value="warning" @selected($activeStatus === 'warning')>Peringatan</option>
                    <option value="conflict" @selected($activeStatus === 'conflict')>Bentrok</option>
                </select>

                <select name="visum" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-700">
                    <option value="">Semua Visum</option>
                    <option value="ok" @selected($activeVisum === 'ok')>Fisik OK</option>
                    <option value="pending" @selected($activeVisum === 'pending')>Belum Setor</option>
                </select>

                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-semibold transition">
                    Terapkan
                </button>

                @if ($hasActiveFilters)
                    <a href="{{ route('reports.index', request()->filled('month') ? ['month' => $month] : []) }}"
                       class="px-2.5 py-1.5 rounded-xl text-slate-500 hover:text-slate-900 hover:bg-slate-100 font-medium transition">
                        Reset
                    </a>
                @endif
            </form>

            {{-- Table --}}
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm divide-y divide-slate-200/80">
                    <thead class="bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="pl-4 pr-2 py-3 text-left w-9">
                                <input type="checkbox" id="chkAllReports" onclick="toggleAllReportCheckboxes(this.checked)"
                                       class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            </th>
                            <th class="px-3 py-3 text-left">Tanggal</th>
                            <th class="px-3 py-3 text-left">Petugas</th>
                            <th class="px-3 py-3 text-left">Lokasi &amp; Kegiatan</th>
                            <th class="px-3 py-3 text-left">Bukti &amp; Visum</th>
                            <th class="px-3 py-3 text-left">Validasi</th>
                            <th class="pl-3 pr-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($reports as $rep)
                            @php
                                $effTujuan = $rep->tujuan_tugas_custom
                                    ?: ($rep->officer?->tipe === 'mitra' && $rep->suratTugas?->tujuan_tugas_mitra
                                        ? $rep->suratTugas->tujuan_tugas_mitra
                                        : $rep->suratTugas?->tujuan_tugas);

                                $namaOfficer = $rep->officer?->nama ?? '-';
                                $initials = collect(preg_split('/\s+/', trim($namaOfficer)))
                                    ->filter()
                                    ->take(2)
                                    ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))
                                    ->implode('') ?: '?';
                                $isPegawai = $rep->officer?->tipe === 'pegawai';
                                $notesCount = is_array($rep->validation_notes) ? count($rep->validation_notes) : 0;
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="pl-4 pr-2 py-3.5 align-top">
                                    <input type="checkbox" name="ids[]" value="{{ $rep->id }}" form="batchZipForm"
                                           onchange="updateBatchZipLabel()"
                                           class="chk-rep rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 mt-0.5">
                                </td>
                                <td class="px-3 py-3.5 whitespace-nowrap align-top">
                                    <div class="font-semibold text-slate-900 text-xs sm:text-sm">{{ $rep->tanggal_tugas->translatedFormat('d M Y') }}</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">Lapor {{ $rep->tanggal_laporan->format('d/m') }}</div>
                                </td>
                                <td class="px-3 py-3.5 align-top">
                                    <div class="flex items-start gap-2.5">
                                        <div class="w-8 h-8 rounded-full shrink-0 flex items-center justify-center text-[11px] font-bold {{ $isPegawai ? 'bg-indigo-50 text-indigo-700 border border-indigo-200/70' : 'bg-emerald-50 text-emerald-700 border border-emerald-200/70' }}">
                                            {{ $initials }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-semibold text-slate-900 text-xs sm:text-sm leading-snug">{{ $namaOfficer }}</div>
                                            <div class="text-[11px] text-slate-500 mt-0.5">
                                                {{ strtoupper($rep->officer?->tipe ?? '') }} &middot; {{ $rep->officer?->identitas_nomor ?: '-' }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-3.5 align-top max-w-sm">
                                    <div class="font-semibold text-slate-800 text-xs sm:text-sm">Desa {{ $rep->desa }}, Kec. {{ $rep->kecamatan }}</div>
                                    <div class="text-xs text-slate-500 mt-0.5">
                                        {{ $rep->suratTugas?->nama_kegiatan }}
                                        <span class="text-slate-400">({{ $rep->suratTugas?->nomor_st }})</span>
                                    </div>
                                    @if ($effTujuan)
                                        <div class="text-[11px] text-slate-400 line-clamp-1 mt-0.5" title="{{ $effTujuan }}">
                                            {{ $effTujuan }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-3 py-3.5 align-top text-xs space-y-1.5 whitespace-nowrap">
                                    <div class="text-slate-600 flex items-center gap-1.5">
                                        <span class="text-slate-400">Foto:</span>
                                        <span class="font-medium text-slate-800">{{ $rep->geotag_date?->format('d/m/Y') ?? '-' }}</span>
                                        @if ($rep->geotag_time)
                                            <span class="text-slate-500">{{ $rep->geotag_time }}</span>
                                        @endif
                                        @if ($rep->geotag_app)
                                            <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-medium">{{ $rep->geotag_app }}</span>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-slate-400">Visum:</span>
                                        <button type="submit" form="toggle-visum-{{ $rep->id }}"
                                                title="Klik untuk ubah status penyerahan visum fisik"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium transition {{ $rep->visum_fisik_diserahkan ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100' : 'bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100' }}">
                                            <span>{{ $rep->visum_fisik_diserahkan ? '✓ Fisik OK' : '○ Belum Setor' }}</span>
                                        </button>
                                    </div>
                                </td>
                                <td class="px-3 py-3.5 align-top text-xs whitespace-nowrap">
                                    <div class="flex flex-col items-start gap-1">
                                        @if ($rep->validation_status === 'valid')
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200/80 font-semibold text-[11px]">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Valid
                                            </span>
                                        @elseif ($rep->validation_status === 'warning')
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200/80 font-semibold text-[11px]">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Peringatan
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200/80 font-semibold text-[11px]">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Bentrok
                                            </span>
                                        @endif

                                        @if ($notesCount > 0)
                                            <button type="button" onclick="openEditPage1({{ $rep->id }})"
                                                    class="text-[11px] font-medium text-slate-500 hover:text-slate-900 underline decoration-dotted underline-offset-2">
                                                {{ $notesCount }} catatan validasi
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="pl-3 pr-4 py-3.5 align-top text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <a href="{{ route('reports.download', $rep) }}"
                                           class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm transition"
                                           title="Download Word (.docx)">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                            </svg>
                                            <span>DOCX</span>
                                        </a>
                                        <button type="button" onclick="openEditPage1({{ $rep->id }})"
                                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium transition"
                                                title="Edit data Halaman Pertama & catatan">
                                            Edit Hlm 1
                                        </button>
                                        <button type="submit" form="regen-rep-{{ $rep->id }}"
                                                class="p-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-500 hover:text-slate-900 transition"
                                                title="Generate ulang DOCX">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                            </svg>
                                        </button>
                                        <button type="submit" form="del-rep-{{ $rep->id }}"
                                                onclick="return confirm('Hapus laporan perjalanan dinas ini?')"
                                                class="p-1.5 rounded-lg border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 text-slate-400 hover:text-rose-600 transition"
                                                title="Hapus laporan">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <div class="mx-auto max-w-md space-y-2">
                                        <div class="text-sm font-semibold text-slate-700">
                                            {{ $hasActiveFilters ? 'Tidak ada laporan yang cocok dengan filter ini' : 'Belum ada laporan perjalanan dinas' }}
                                        </div>
                                        <p class="text-xs text-slate-500">
                                            @if ($hasActiveFilters)
                                                Coba hapus kata kunci atau reset filter untuk melihat semua laporan.
                                            @else
                                                Upload foto geotagging dari Mode Kilat, WA Export, atau Sinkron GDrive untuk membuat laporan Word otomatis.
                                            @endif
                                        </p>
                                        <div class="pt-2 flex justify-center gap-2">
                                            @if ($hasActiveFilters)
                                                <a href="{{ route('reports.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                                    Reset Filter
                                                </a>
                                            @endif
                                            <a href="{{ route('reports.create') }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">
                                                + Buat Laporan Sekarang
                                            </a>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($reports->hasPages())
                <div class="px-4 sm:px-5 py-3 border-t border-slate-100 bg-slate-50/40">
                    {{ $reports->links() }}
                </div>
            @endif
        </div>

        {{-- ============================================================= --}}
        {{-- PANEL 2: MATRIKS KALENDER ANTI-BENTROK                        --}}
        {{-- ============================================================= --}}
        <div id="panelMatrix" class="{{ $activeView === 'matrix' ? '' : 'hidden' }}">
            {{-- Smart Matrix Filter Toolbar --}}
            <div class="px-4 sm:px-5 py-3 border-b border-slate-100 bg-white flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span class="text-slate-400 font-medium mr-1">Tampilkan:</span>
                    <button type="button" data-scope="active" onclick="setMatrixScope('active')"
                            class="matrix-scope-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-900 text-white transition">
                        Ada Jadwal ({{ $officerCounts['active_month'] }})
                    </button>
                    <button type="button" data-scope="pegawai" onclick="setMatrixScope('pegawai')"
                            class="matrix-scope-btn px-2.5 py-1 rounded-lg font-medium bg-slate-100 text-slate-700 hover:bg-slate-200 transition">
                        Pegawai ({{ $officerCounts['pegawai'] }})
                    </button>
                    <button type="button" data-scope="mitra" onclick="setMatrixScope('mitra')"
                            class="matrix-scope-btn px-2.5 py-1 rounded-lg font-medium bg-slate-100 text-slate-700 hover:bg-slate-200 transition">
                        Mitra ({{ $officerCounts['mitra'] }})
                    </button>
                    <button type="button" data-scope="all" onclick="setMatrixScope('all')"
                            class="matrix-scope-btn px-2.5 py-1 rounded-lg font-medium bg-slate-100 text-slate-700 hover:bg-slate-200 transition">
                        Semua ({{ $officerCounts['all'] }})
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-3 text-xs">
                    <input type="text" id="matrixSearchInput" oninput="filterMatrixRows()"
                           placeholder="Cari nama petugas di matriks..."
                           class="rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white px-3 py-1.5 text-xs w-56 focus:outline-none focus:border-emerald-500">
                    <div class="flex flex-wrap items-center gap-2.5 text-[11px] text-slate-500">
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-500 inline-block"></span> Valid+Visum</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-sky-400 inline-block"></span> Valid</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-amber-400 inline-block"></span> Peringatan</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-rose-500 inline-block"></span> Bentrok</span>
                        <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-rose-100 border border-rose-200 inline-block"></span> Libur</span>
                    </div>
                </div>
            </div>

            <div class="max-h-[540px] overflow-auto">
                <table class="min-w-full text-xs border-collapse">
                    <thead class="sticky top-0 z-20 bg-slate-50 shadow-[0_1px_0_0_rgba(226,232,240,1)]">
                        <tr class="text-slate-600">
                            <th class="sticky left-0 z-30 bg-slate-50 px-3.5 py-2.5 text-left font-semibold border-r border-slate-200 min-w-[210px]">
                                Petugas / Mitra
                            </th>
                            @for ($d = 1; $d <= $daysInMonth; $d++)
                                @php
                                    $dt = $monthDate->copy()->day($d);
                                    $dateKey = $dt->toDateString();
                                    $holidayName = $holidays[$dateKey] ?? null;
                                    $isHoliday = $dt->isWeekend() || $holidayName !== null;
                                    $dayLetter = $dayInitialMap[$dt->dayOfWeek] ?? '';
                                @endphp
                                <th class="px-1 py-1.5 text-center border-r border-slate-200/70 min-w-[30px] {{ $isHoliday ? 'bg-rose-50 text-rose-700' : '' }}"
                                    title="{{ $holidayName ?: $dt->translatedFormat('l, d M Y') }}">
                                    <div class="text-[9px] font-medium opacity-70 leading-none">{{ $dayLetter }}</div>
                                    <div class="font-semibold leading-tight mt-0.5">{{ $d }}</div>
                                </th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody id="matrixTableBody" class="divide-y divide-slate-100">
                        @foreach ($officers as $off)
                            @php
                                $hasTripThisMonth = isset($matrix[$off->id]);
                            @endphp
                            <tr class="matrix-row hover:bg-slate-50/70 {{ $hasTripThisMonth ? '' : 'hidden' }}"
                                data-has-trip="{{ $hasTripThisMonth ? '1' : '0' }}"
                                data-tipe="{{ $off->tipe }}"
                                data-name="{{ mb_strtolower($off->nama) }}">
                                <td class="sticky left-0 z-10 bg-white px-3.5 py-2 border-r border-slate-200 whitespace-nowrap">
                                    <div class="font-medium text-slate-800">{{ $off->nama }}</div>
                                    <div class="text-[10px] uppercase tracking-wide {{ $off->tipe === 'pegawai' ? 'text-indigo-600' : 'text-emerald-600' }}">
                                        {{ $off->tipe }}
                                    </div>
                                </td>
                                @for ($d = 1; $d <= $daysInMonth; $d++)
                                    @php
                                        $items = $matrix[$off->id][$d] ?? [];
                                        $count = count($items);
                                        $cellDateObj = $monthDate->copy()->day($d);
                                        $cellDateStr = $cellDateObj->toDateString();
                                        $cellIsOff = $cellDateObj->isWeekend() || isset($holidays[$cellDateStr]);
                                        $cellClass = '';
                                        $title = $holidays[$cellDateStr] ?? '';

                                        if ($count > 1) {
                                            $cellClass = 'bg-rose-500 hover:bg-rose-600 text-white font-bold';
                                            $title = "BENTROK ({$count} perjalanan pada tanggal ini)";
                                        } elseif ($count === 1) {
                                            $r = $items[0];
                                            if ($r->validation_status === 'conflict') {
                                                $cellClass = 'bg-rose-500 hover:bg-rose-600 text-white font-bold';
                                            } elseif ($r->validation_status === 'warning') {
                                                $cellClass = 'bg-amber-400 hover:bg-amber-500 text-slate-900 font-semibold';
                                            } elseif ($r->visum_fisik_diserahkan) {
                                                $cellClass = 'bg-emerald-500 hover:bg-emerald-600 text-white font-semibold';
                                            } else {
                                                $cellClass = 'bg-sky-400 hover:bg-sky-500 text-white font-semibold';
                                            }
                                            $title = "{$r->desa} ({$r->suratTugas?->nama_kegiatan})";
                                        }
                                        $cellKey = $off->id . '_' . $d;
                                    @endphp
                                    <td class="border-r border-slate-100 text-center p-0.5 {{ $cellIsOff && $count === 0 ? 'bg-rose-50/40' : '' }}"
                                        title="{{ $title }}">
                                        @if ($count > 0)
                                            <button type="button" onclick="openMatrixCellModal('{{ $cellKey }}')"
                                                    class="block w-full py-1 rounded-md text-[11px] transition {{ $cellClass }}">
                                                {{ $count > 1 ? '!' . $count : '✓' }}
                                            </button>
                                        @endif
                                    </td>
                                @endfor
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div id="matrixEmptyNotice" class="{{ $officerCounts['active_month'] > 0 ? 'hidden' : '' }} px-6 py-10 text-center space-y-2">
                    <div class="text-sm font-semibold text-slate-700">
                        Belum ada petugas yang memiliki jadwal perjalanan pada {{ $monthDate->translatedFormat('F Y') }}
                    </div>
                    <p class="text-xs text-slate-500">Klik tombol di bawah untuk melihat daftar Pegawai/Semua petugas pada kalender bulan ini.</p>
                    <div class="pt-1 flex flex-wrap justify-center gap-2">
                        <button type="button" onclick="setMatrixScope('pegawai')" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold">
                            Tampilkan Pegawai ({{ $officerCounts['pegawai'] }})
                        </button>
                        <button type="button" onclick="setMatrixScope('all')" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold">
                            Tampilkan Semua ({{ $officerCounts['all'] }})
                        </button>
                        @if ($latestMonthUrl && $latestReportMonth !== $month)
                            <a href="{{ $latestMonthUrl . '&view=matrix' }}" class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">
                                Buka Bulan {{ \Carbon\Carbon::createFromFormat('Y-m', $latestReportMonth)->translatedFormat('M Y') }}
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- ============================================================= --}}
        {{-- PANEL 3: REGISTER SURAT TUGAS (EXCEL IMPORT)                  --}}
        {{-- ============================================================= --}}
        <div id="panelRegister" class="{{ $activeView === 'register' ? '' : 'hidden' }}">
            <form method="GET" action="{{ route('reports.index') }}"
                  class="px-4 sm:px-5 py-3 border-b border-slate-100 bg-white flex flex-wrap items-center gap-2 text-xs">
                <input type="hidden" name="view" value="register">

                <div class="relative flex-1 min-w-[220px]">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                    <input type="text" name="st_q" value="{{ request('st_q') }}"
                           placeholder="Cari nomor ST, nama petugas, NIP, atau uraian tugas..."
                           class="w-full rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white pl-9 pr-3 py-1.5 text-xs text-slate-800 focus:outline-none focus:border-emerald-500">
                </div>

                <select name="st_year" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-700">
                    <option value="">Semua Tahun</option>
                    @foreach ($stRegisterYears as $yr)
                        <option value="{{ $yr }}" @selected((string) request('st_year') === (string) $yr)>Tahun {{ $yr }}</option>
                    @endforeach
                </select>

                <select name="st_month" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-700">
                    <option value="">Semua Bulan SPD</option>
                    @for ($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected((string) request('st_month') === (string) $m)>
                            {{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}
                        </option>
                    @endfor
                </select>

                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-semibold transition">
                    Cari ST
                </button>

                @if (request()->hasAny(['st_q', 'st_year', 'st_month']))
                    <a href="{{ route('reports.index', ['view' => 'register']) }}"
                       class="px-2.5 py-1.5 rounded-xl text-slate-500 hover:text-slate-900 hover:bg-slate-100 font-medium transition">
                        Reset
                    </a>
                @endif
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs sm:text-sm divide-y divide-slate-200/80">
                    <thead class="bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="pl-4 pr-3 py-3 text-left">No. ST</th>
                            <th class="px-3 py-3 text-left">Petugas</th>
                            <th class="px-3 py-3 text-left">Uraian Tugas</th>
                            <th class="px-3 py-3 text-left">Tgl ST</th>
                            <th class="px-3 py-3 text-left">Periode Berangkat</th>
                            <th class="pl-3 pr-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($stEntries as $entry)
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="pl-4 pr-3 py-3 whitespace-nowrap align-top">
                                    <span class="font-mono font-semibold text-slate-900 text-xs">{{ $entry->no_surtu ?: '-' }}</span>
                                    <div class="text-[10px] text-slate-400">{{ $entry->sheet_name }} #{{ $entry->row_no }}</div>
                                </td>
                                <td class="px-3 py-3 align-top">
                                    <div class="font-semibold text-slate-900 text-xs">{{ $entry->officer?->nama ?? $entry->nama_raw }}</div>
                                    <div class="flex flex-wrap items-center gap-1 mt-0.5 text-[10px] text-slate-500">
                                        @if ($entry->officer)
                                            <span class="px-1.5 py-0.2 rounded bg-emerald-50 text-emerald-700 border border-emerald-200/70 font-medium">
                                                {{ strtoupper($entry->officer->tipe) }}
                                            </span>
                                        @else
                                            <span class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-600">Register</span>
                                        @endif
                                        <span>{{ $entry->nip_raw ?: ($entry->jabatan_raw ?: ($entry->pangkat_gol ?: '')) }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-3 align-top max-w-md">
                                    <div class="text-xs text-slate-700 leading-relaxed">{{ $entry->tugas }}</div>
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap align-top text-xs text-slate-700">
                                    {{ $entry->tanggal_st ? $entry->tanggal_st->translatedFormat('d M Y') : ($entry->tanggal_st_raw ?: '-') }}
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap align-top text-xs">
                                    <div class="font-medium text-slate-800">{{ $entry->tanggal_berangkat_raw ?: '-' }}</div>
                                    @if ($entry->tanggal_mulai && $entry->tanggal_selesai)
                                        <div class="text-[10px] text-slate-400">
                                            {{ $entry->tanggal_mulai->format('d/m/Y') }} &ndash; {{ $entry->tanggal_selesai->format('d/m/Y') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="pl-3 pr-4 py-3 whitespace-nowrap align-top text-right">
                                    <a href="{{ route('reports.create', ['st_entry_id' => $entry->id]) }}"
                                       class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition">
                                        + Laporan
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-xs text-slate-500">
                                    Belum ada data Register Surat Tugas yang cocok. Impor file Excel dari menu <strong>Master Data</strong>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($stEntries->hasPages())
                <div class="px-4 sm:px-5 py-3 border-t border-slate-100 bg-slate-50/40">
                    {{ $stEntries->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- Hidden single-action forms (kept outside main batch form to avoid nested <form>) --}}
    @foreach ($reports as $rep)
        <form id="toggle-visum-{{ $rep->id }}" method="POST" action="{{ route('reports.toggle-visum', $rep) }}" class="hidden">@csrf</form>
        <form id="regen-rep-{{ $rep->id }}" method="POST" action="{{ route('reports.regenerate', $rep) }}" class="hidden">@csrf</form>
        <form id="del-rep-{{ $rep->id }}" method="POST" action="{{ route('reports.destroy', $rep) }}" class="hidden">@csrf @method('DELETE')</form>
    @endforeach
</div>

{{-- Modal Edit Kelengkapan Halaman Pertama & Catatan Validasi --}}
<div id="editPage1Modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
     onclick="if (event.target === this) closeModal('editPage1Modal')">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-lg w-full p-5 sm:p-6 space-y-4 max-h-[90vh] overflow-y-auto">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 class="font-bold text-slate-900 text-base">Edit Kelengkapan Halaman Pertama</h3>
                <p id="editP1Subtitle" class="text-xs text-slate-500 mt-0.5">-</p>
            </div>
            <button type="button" onclick="closeModal('editPage1Modal')" class="text-slate-400 hover:text-slate-700 text-xl leading-none px-1">&times;</button>
        </div>

        {{-- Alert Catatan Validasi --}}
        <div id="editP1NotesBox" class="hidden rounded-xl border p-3 text-xs space-y-1">
            <div class="font-semibold" id="editP1NotesTitle">Catatan Validasi</div>
            <ul id="editP1NotesList" class="list-disc pl-4 space-y-0.5"></ul>
        </div>

        <form id="editPage1Form" method="POST" action="#" class="space-y-3.5 text-xs">
            @csrf @method('PATCH')
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Tanggal Tugas *</label>
                    <input type="date" name="tanggal_tugas" id="ep1_tgl_tugas" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Tanggal Laporan *</label>
                    <input type="date" name="tanggal_laporan" id="ep1_tgl_laporan" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Tanggal Visum</label>
                    <input type="date" name="visum_date_input" id="ep1_tgl_visum" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Desa / Kelurahan *</label>
                    <input type="text" name="desa" id="ep1_desa" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Kecamatan *</label>
                    <input type="text" name="kecamatan" id="ep1_kecamatan" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
            </div>
            <div>
                <label class="block font-semibold text-slate-700 mb-1">Uraian Kegiatan / Tujuan Tugas (Halaman 1)</label>
                <textarea name="tujuan_tugas_custom" id="ep1_tujuan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
            </div>
            <div>
                <label class="block font-semibold text-slate-700 mb-1">Kendala Lapangan</label>
                <textarea name="kendala" id="ep1_kendala" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
            </div>
            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeModal('editPage1Modal')" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold transition">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold shadow-sm transition">Simpan &amp; Regenerate DOCX</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Detail Sel Matriks --}}
<div id="matrixCellModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
     onclick="if (event.target === this) closeModal('matrixCellModal')">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full p-5 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="mcTitle" class="font-bold text-slate-900 text-base">Detail Jadwal</h3>
                <p id="mcSubtitle" class="text-xs text-slate-500 mt-0.5">-</p>
            </div>
            <button type="button" onclick="closeModal('matrixCellModal')" class="text-slate-400 hover:text-slate-700 text-xl leading-none px-1">&times;</button>
        </div>
        <div id="mcTripsList" class="space-y-3 max-h-[60vh] overflow-y-auto"></div>
    </div>
</div>

<script>
const REPORT_PAYLOADS = @json($reportPayloads);
const MATRIX_CELL_PAYLOADS = @json($matrixCellPayloads);
let currentMatrixScope = 'active';

function closeModal(id) {
    document.getElementById(id)?.classList.add('hidden');
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeModal('editPage1Modal');
        closeModal('matrixCellModal');
        document.getElementById('quickInputMenu')?.classList.add('hidden');
    }
});

function toggleQuickInputMenu(e) {
    e.stopPropagation();
    document.getElementById('quickInputMenu')?.classList.toggle('hidden');
}

document.addEventListener('click', function (e) {
    const wrapper = document.getElementById('quickInputWrapper');
    if (wrapper && !wrapper.contains(e.target)) {
        document.getElementById('quickInputMenu')?.classList.add('hidden');
    }
});

function switchDashboardView(view) {
    document.getElementById('panelList').classList.toggle('hidden', view !== 'list');
    document.getElementById('panelMatrix').classList.toggle('hidden', view !== 'matrix');
    document.getElementById('panelRegister').classList.toggle('hidden', view !== 'register');
    document.getElementById('batchZipForm').classList.toggle('hidden', view !== 'list');

    const activeCls = 'inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg transition bg-white text-slate-900 shadow-sm';
    const inactiveCls = 'inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg transition text-slate-600 hover:text-slate-900';

    document.getElementById('viewTabList').className = view === 'list' ? activeCls : inactiveCls;
    document.getElementById('viewTabMatrix').className = view === 'matrix' ? activeCls : inactiveCls;
    document.getElementById('viewTabRegister').className = view === 'register' ? activeCls : inactiveCls;

    const url = new URL(window.location.href);
    if (view === 'list') {
        url.searchParams.delete('view');
    } else {
        url.searchParams.set('view', view);
    }
    window.history.replaceState({}, '', url);
}

function toggleAllReportCheckboxes(checked) {
    document.querySelectorAll('.chk-rep').forEach((chk) => {
        chk.checked = checked;
    });
    updateBatchZipLabel();
}

function updateBatchZipLabel() {
    const checkedCount = document.querySelectorAll('.chk-rep:checked').length;
    const labelEl = document.getElementById('batchZipLabel');
    if (!labelEl) return;
    labelEl.textContent = checkedCount > 0
        ? `Download ZIP (${checkedCount} dipilih)`
        : @json('Download ZIP (' . $monthDate->translatedFormat('M Y') . ')');
}

function setMatrixScope(scope) {
    currentMatrixScope = scope;
    document.querySelectorAll('.matrix-scope-btn').forEach((btn) => {
        const active = btn.dataset.scope === scope;
        btn.className = active
            ? 'matrix-scope-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-900 text-white transition'
            : 'matrix-scope-btn px-2.5 py-1 rounded-lg font-medium bg-slate-100 text-slate-700 hover:bg-slate-200 transition';
    });
    filterMatrixRows();
}

function filterMatrixRows() {
    const q = (document.getElementById('matrixSearchInput')?.value || '').trim().toLowerCase();
    let visibleCount = 0;

    document.querySelectorAll('.matrix-row').forEach((row) => {
        const hasTrip = row.dataset.hasTrip === '1';
        const tipe = row.dataset.tipe;
        const name = row.dataset.name || '';

        let matchScope = false;
        if (currentMatrixScope === 'active') matchScope = hasTrip;
        else if (currentMatrixScope === 'pegawai') matchScope = tipe === 'pegawai';
        else if (currentMatrixScope === 'mitra') matchScope = tipe === 'mitra';
        else matchScope = true;

        const matchQuery = !q || name.includes(q);
        const show = matchScope && matchQuery;

        row.classList.toggle('hidden', !show);
        if (show) visibleCount++;
    });

    const emptyNotice = document.getElementById('matrixEmptyNotice');
    if (emptyNotice) {
        emptyNotice.classList.toggle('hidden', visibleCount > 0);
    }
}

function openEditPage1(reportId) {
    const d = REPORT_PAYLOADS[reportId];
    if (!d) return;

    document.getElementById('editPage1Form').action = d.action;
    document.getElementById('editP1Subtitle').textContent = `${d.nama} (${d.tipe}) · ${d.kegiatan}`;
    document.getElementById('ep1_tgl_tugas').value = d.tanggal_tugas || '';
    document.getElementById('ep1_tgl_laporan').value = d.tanggal_laporan || '';
    document.getElementById('ep1_tgl_visum').value = d.visum_date || '';
    document.getElementById('ep1_desa').value = d.desa || '';
    document.getElementById('ep1_kecamatan').value = d.kecamatan || '';
    document.getElementById('ep1_tujuan').value = d.tujuan || '';
    document.getElementById('ep1_kendala').value = d.kendala || '';

    const notesBox = document.getElementById('editP1NotesBox');
    const notesTitle = document.getElementById('editP1NotesTitle');
    const notesList = document.getElementById('editP1NotesList');
    notesList.innerHTML = '';

    if (Array.isArray(d.validation_notes) && d.validation_notes.length > 0) {
        const isConflict = d.validation_status === 'conflict';
        notesBox.className = isConflict
            ? 'rounded-xl border border-rose-200 bg-rose-50/80 text-rose-900 p-3 text-xs space-y-1'
            : 'rounded-xl border border-amber-200 bg-amber-50/80 text-amber-900 p-3 text-xs space-y-1';
        notesTitle.textContent = isConflict ? 'Catatan Bentrok / Wajib Cek' : 'Catatan Peringatan';
        d.validation_notes.forEach((n) => {
            const li = document.createElement('li');
            li.textContent = n.message || n.code || '';
            notesList.appendChild(li);
        });
        notesBox.classList.remove('hidden');
    } else {
        notesBox.classList.add('hidden');
    }

    document.getElementById('editPage1Modal').classList.remove('hidden');
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function openMatrixCellModal(cellKey) {
    const cell = MATRIX_CELL_PAYLOADS[cellKey];
    if (!cell) return;

    document.getElementById('mcTitle').textContent = cell.officer;
    document.getElementById('mcSubtitle').textContent = cell.date_label;

    const listEl = document.getElementById('mcTripsList');
    listEl.innerHTML = cell.trips.map((t) => {
        const statusBadge = t.validation_status === 'valid'
            ? '<span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold">Valid</span>'
            : (t.validation_status === 'warning'
                ? '<span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold">Peringatan</span>'
                : '<span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-semibold">Bentrok</span>');

        const visumBadge = t.visum_ok
            ? '<span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-medium">Visum Fisik OK</span>'
            : '<span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 text-[10px] font-medium">Belum Setor Visum</span>';

        return `
            <div class="rounded-xl border border-slate-200 p-3.5 space-y-2 bg-slate-50/50">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="font-semibold text-slate-900 text-sm">Desa ${escapeHtml(t.desa)}, Kec. ${escapeHtml(t.kecamatan)}</div>
                        <div class="text-xs text-slate-500">${escapeHtml(t.kegiatan)} (${escapeHtml(t.nomor_st)})</div>
                    </div>
                    ${statusBadge}
                </div>
                <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                    <span>Foto: ${escapeHtml(t.geotag_info)}</span>
                    ${visumBadge}
                </div>
                <div class="flex items-center gap-2 pt-1">
                    <a href="${escapeHtml(t.download_url)}" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">
                        Download DOCX
                    </a>
                    <button type="button" onclick="closeModal('matrixCellModal'); openEditPage1(${t.id});"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium">
                        Edit Hlm 1
                    </button>
                </div>
            </div>
        `;
    }).join('');

    document.getElementById('matrixCellModal').classList.remove('hidden');
}
</script>
@endsection
