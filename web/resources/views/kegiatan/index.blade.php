@extends('layouts.app')

@section('title', 'Daftar Kegiatan & Surat Tugas — Otomasi LPD')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Daftar Kegiatan &amp; Surat Tugas</h1>
            <p class="text-sm text-slate-500 mt-0.5">
                Kelola kegiatan survei, cek preview foto Google Drive, target alokasi SLS, dan buat laporan perjalanan dinas.
            </p>
        </div>
        <button type="button" onclick="openCreateActivityModal()"
                class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-semibold shadow-sm transition w-fit">
            <span>+ Buat Kegiatan Baru</span>
        </button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @forelse ($kegiatanList as $st)
            @php
                $hasPreview = $st->gdrive_folder_url || $st->getAttribute('preview_groups_count') !== null;
                $previewGroupsCount = $st->getAttribute('preview_groups_count');
                $syncedAt = $st->getAttribute('preview_synced_at')
                    ? \Carbon\Carbon::parse($st->getAttribute('preview_synced_at'))->setTimezone('Asia/Jakarta')->translatedFormat('d M Y H:i')
                    : null;
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 flex flex-col justify-between gap-4 hover:border-slate-300 transition">
                <div class="space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 font-medium">
                            {{ $st->tanggal_mulai->format('d M') }} &ndash; {{ $st->tanggal_selesai->format('d M Y') }}
                        </span>
                        <div class="flex items-center gap-1.5">
                            @if ($st->st_file_path)
                                <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/70 text-[10px] font-semibold">File ST</span>
                            @endif
                            @if ($st->gdrive_folder_url)
                                <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-200/70 text-[10px] font-semibold">GDrive Aktif</span>
                            @endif
                        </div>
                    </div>

                    <div>
                        <h2 class="text-base font-bold text-slate-900 leading-snug">{{ $st->nama_kegiatan }}</h2>
                        <div class="text-xs font-mono text-slate-500 mt-0.5">{{ $st->nomor_st }} &middot; Tgl ST {{ $st->tanggal_st->format('d/m/Y') }}</div>
                    </div>

                    <div class="space-y-1 text-xs">
                        <div class="rounded-lg bg-slate-50 px-2.5 py-1.5 text-slate-700">
                            <span class="font-semibold text-indigo-700">PML:</span> {{ $st->tujuan_tugas }}
                        </div>
                        @if ($st->tujuan_tugas_mitra)
                            <div class="rounded-lg bg-emerald-50/60 px-2.5 py-1.5 text-slate-700">
                                <span class="font-semibold text-emerald-700">PPL:</span> {{ $st->tujuan_tugas_mitra }}
                            </div>
                        @endif
                    </div>
                </div>

                <div class="space-y-3 pt-3 border-t border-slate-100">
                    <div class="flex flex-wrap items-center gap-2 text-[11px]">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200 font-semibold text-slate-800">
                            {{ $st->trip_reports_count ?? 0 }} Laporan
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-indigo-50/70 border border-indigo-200/70 font-semibold text-indigo-800">
                            {{ $st->getAttribute('register_total') }} Register ST ({{ $st->getAttribute('register_ppl') }} PPL / {{ $st->getAttribute('register_pml') }} PML)
                        </span>
                        @if (($st->allocations_count ?? 0) > 0)
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200/70 font-semibold text-emerald-800">
                                {{ $st->allocations_count }} Alokasi SLS
                            </span>
                        @endif
                        @if ($previewGroupsCount !== null)
                            <span class="px-2.5 py-1 rounded-lg bg-sky-50 border border-sky-200 font-semibold text-sky-800" title="Terakhir sinkron: {{ $syncedAt }}">
                                {{ $previewGroupsCount }} Preview Siap
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        @if ($hasPreview)
                            <a href="{{ route('kegiatan.preview', $st) }}"
                               class="px-3 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-semibold transition">
                                Preview Foto &rarr;
                            </a>
                        @endif
                        <a href="{{ route('reports.create', ['surat_tugas_id' => $st->id]) }}"
                           class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold transition">
                            + Buat Laporan
                        </a>
                        @if (($st->allocations_count ?? 0) > 0)
                            <a href="{{ route('allocations.index', ['surat_tugas_id' => $st->id]) }}"
                               class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold transition">
                                Alokasi
                            </a>
                        @endif
                        <a href="{{ route('reports.index', ['surat_tugas_id' => $st->id]) }}"
                           class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-medium transition">
                            Lihat Laporan
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">
                Belum ada kegiatan terdaftar. Klik <strong>+ Buat Kegiatan Baru</strong> untuk memulai.
            </div>
        @endforelse
    </div>
</div>
@endsection
