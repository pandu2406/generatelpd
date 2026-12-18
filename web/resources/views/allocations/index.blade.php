@extends('layouts.app')

@section('title', 'Daftar Kegiatan & Alokasi Visum')

@section('content')
<div class="space-y-6">
    @if (!$selectedSt)
        {{-- TAMPILAN 1: DAFTAR KEGIATAN TERLEBIH DAHULU --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-slate-900">Daftar Kegiatan &amp; Alokasi Petugas</h1>
                <p class="text-sm text-slate-500">Pilih kegiatan untuk membuka rincian alokasi PPL/PML dan status pengurusan visum fisiknya, atau impor PDF alokasi baru.</p>
            </div>
        </div>

        {{-- Daftar Kartu Kegiatan --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @forelse($suratTugasList as $st)
                @php
                    $totalSlots = $st->allocations_count;
                    $pplDone = $st->getAttribute('ppl_done') ?? 0;
                    $pmlDone = $st->getAttribute('pml_done') ?? 0;
                    $visumOk = $st->getAttribute('visum_fisik_ok') ?? 0;
                    $desaCount = $st->getAttribute('desa_count') ?? 0;
                    $pct = $totalSlots > 0 ? round((($pplDone + $pmlDone) / ($totalSlots * 2)) * 100) : 0;
                @endphp
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 flex flex-col justify-between hover:border-emerald-300 transition">
                    <div class="space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <span class="px-2 py-0.5 rounded text-[11px] font-semibold {{ $totalSlots > 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600' }}">
                                {{ $totalSlots > 0 ? "{$totalSlots} Target SLS ({$desaCount} Desa)" : 'Belum Ada Alokasi PDF' }}
                            </span>
                            <span class="text-[11px] text-slate-500">{{ $st->tanggal_mulai->format('d/m') }} – {{ $st->tanggal_selesai->format('d/m/Y') }}</span>
                        </div>
                        <h2 class="font-bold text-slate-900 text-base leading-snug">{{ $st->nama_kegiatan }}</h2>
                        <div class="text-xs text-slate-500 font-mono">{{ $st->nomor_st }}</div>
                        <p class="text-xs text-slate-600 line-clamp-2">{{ $st->tujuan_tugas }}</p>

                        @if($totalSlots > 0)
                            <div class="pt-2 space-y-1.5">
                                <div class="flex justify-between text-[11px] text-slate-600">
                                    <span>Progress PPL &amp; PML</span>
                                    <span class="font-semibold">{{ $pct }}%</span>
                                </div>
                                <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                                    <div class="h-full bg-emerald-500 rounded-full" style="width: {{ $pct }}%"></div>
                                </div>
                                <div class="grid grid-cols-3 gap-1 pt-1 text-[11px] text-center">
                                    <div class="rounded bg-slate-50 py-1 px-1">
                                        <div class="text-slate-500">PPL</div>
                                        <div class="font-bold text-slate-800">{{ $pplDone }}/{{ $totalSlots }}</div>
                                    </div>
                                    <div class="rounded bg-slate-50 py-1 px-1">
                                        <div class="text-slate-500">PML</div>
                                        <div class="font-bold text-slate-800">{{ $pmlDone }}/{{ $totalSlots }}</div>
                                    </div>
                                    <div class="rounded bg-sky-50 py-1 px-1">
                                        <div class="text-sky-700">Visum OK</div>
                                        <div class="font-bold text-sky-900">{{ $visumOk }}</div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                        <a href="{{ route('allocations.index', ['surat_tugas_id' => $st->id]) }}"
                           class="w-full text-center px-3 py-2 rounded-lg {{ $totalSlots > 0 ? 'bg-slate-900 hover:bg-slate-800 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-700' }} text-xs font-semibold transition">
                            {{ $totalSlots > 0 ? 'Lihat Daftar Alokasi & Visum →' : 'Buka Detail Kegiatan →' }}
                        </a>
                    </div>
                </div>
            @empty
                <div class="col-span-full bg-white rounded-xl border border-slate-200 p-8 text-center text-sm text-slate-500">
                    Belum ada kegiatan / Surat Tugas. Silakan buat atau impor PDF alokasi di bawah ini.
                </div>
            @endforelse
        </div>

        {{-- Form Import PDF Alokasi --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
            <h2 class="font-semibold text-slate-900 text-sm mb-3">Impor File Alokasi Petugas Baru (PDF / Excel FASIH .xlsx)</h2>
            <form method="POST" action="{{ route('allocations.import') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="inline-flex items-center gap-2">
                        <input type="radio" name="mode" value="existing" checked onchange="toggleStMode(this.value)">
                        <span>Pasang ke Kegiatan / ST yang sudah ada</span>
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="radio" name="mode" value="new_st" onchange="toggleStMode(this.value)">
                        <span>Buat Kegiatan / Surat Tugas baru sekalian</span>
                    </label>
                </div>

                <div id="existingStBox">
                    <label class="block text-xs font-medium text-slate-600 mb-1">Pilih Kegiatan / Surat Tugas *</label>
                    <select name="surat_tugas_id" class="w-full md:w-1/2 rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        @foreach($suratTugasList as $st)
                            <option value="{{ $st->id }}">
                                {{ $st->nama_kegiatan }} ({{ $st->nomor_st }}) — {{ $st->allocations_count }} alokasi
                            </option>
                        @endforeach
                    </select>
                </div>

                <div id="newStBox" class="hidden grid grid-cols-1 md:grid-cols-4 gap-3 bg-slate-50 p-3 rounded-lg border border-slate-200">
                    <input type="text" name="new_nama_kegiatan" placeholder="Nama Kegiatan (cth: SPKRT TW I 2026)" class="md:col-span-2 rounded border border-slate-300 px-3 py-1.5 text-sm">
                    <input type="text" name="new_nomor_st" placeholder="No. ST (cth: B-100/15040/KP.650/2026)" class="md:col-span-2 rounded border border-slate-300 px-3 py-1.5 text-sm">
                    <div>
                        <label class="block text-[11px] text-slate-500">Tanggal ST</label>
                        <input type="date" name="new_tanggal_st" class="w-full rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-[11px] text-slate-500">Mulai Tugas</label>
                        <input type="date" name="new_tanggal_mulai" class="w-full rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-[11px] text-slate-500">Selesai Tugas</label>
                        <input type="date" name="new_tanggal_selesai" class="w-full rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                    </div>
                    <input type="text" name="new_tujuan_tugas" placeholder="Tujuan Tugas lengkap (opsional)" class="rounded border border-slate-300 px-2.5 py-1.5 text-sm">
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                    <input type="file" name="alokasi_pdf" accept=".pdf,.xlsx" required
                           class="text-sm text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:text-emerald-700 file:font-semibold hover:file:bg-emerald-100">
                    <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold">
                        Impor Alokasi &amp; Daftarkan PPL/PML Otomatis
                    </button>
                </div>
            </form>
        </div>
    @else
        {{-- TAMPILAN 2: DETAIL ALOKASI & PENGURUSAN VISUM KEGIATAN TERPILIH --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <a href="{{ route('allocations.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-700 hover:underline mb-1">
                    ← Kembali ke Daftar Kegiatan
                </a>
                <h1 class="text-xl font-bold text-slate-900">{{ $selectedSt->nama_kegiatan }}</h1>
                <p class="text-xs text-slate-500">{{ $selectedSt->nomor_st }} &bull; Berlaku {{ $selectedSt->tanggal_mulai->format('d/m/Y') }} s.d. {{ $selectedSt->tanggal_selesai->format('d/m/Y') }}</p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs">
                <span class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 font-semibold">Total Target SLS: {{ $summary['total_slots'] }}</span>
                <span class="px-3 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-semibold">PPL Selesai: {{ $summary['ppl_done'] }}/{{ $summary['total_slots'] }}</span>
                <span class="px-3 py-1.5 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-800 font-semibold">PML Selesai: {{ $summary['pml_done'] }}/{{ $summary['total_slots'] }}</span>
                <span class="px-3 py-1.5 rounded-lg bg-sky-50 border border-sky-200 text-sky-800 font-semibold">Visum Fisik OK: {{ $summary['visum_fisik_ok'] }}</span>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <form method="GET" action="{{ route('allocations.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="surat_tugas_id" value="{{ $selectedSt->id }}">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari desa, kecamatan, NKS, PPL, PML..."
                       class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm w-72">
                <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-slate-800 text-white text-sm font-medium">Cari</button>
                @if(request('search'))
                    <a href="{{ route('allocations.index', ['surat_tugas_id' => $selectedSt->id]) }}" class="text-xs text-slate-500 hover:underline">Reset</a>
                @endif
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs divide-y divide-slate-200">
                    <thead class="bg-slate-50 text-slate-600 uppercase">
                        <tr>
                            <th class="px-3 py-2.5 text-left">No</th>
                            <th class="px-3 py-2.5 text-left">Kecamatan / Desa</th>
                            <th class="px-3 py-2.5 text-left">SLS &amp; NKS</th>
                            <th class="px-3 py-2.5 text-left">PPL (Mitra) &amp; Status Visum/LPD</th>
                            <th class="px-3 py-2.5 text-left">PML (Pengawas) &amp; Status Visum/LPD</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($allocations as $al)
                            @php
                                $pplRep = $al->getAttribute('ppl_report');
                                $pmlRep = $al->getAttribute('pml_report');
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-3 py-2.5 font-medium text-slate-500">{{ $al->row_no }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="font-semibold text-slate-900">{{ $al->displayDesa() }}</div>
                                    <div class="text-slate-500">Kec. {{ $al->displayKecamatan() }}</div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="text-slate-800">{{ $al->nm_sls }} ({{ $al->kd_sls }}-{{ $al->kd_subsls }})</div>
                                    <div class="text-slate-500">NKS: <span class="font-mono font-medium">{{ $al->nks }}</span></div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="font-semibold text-slate-800">{{ $al->ppl_name ?: '-' }}</div>
                                    @if($pplRep)
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                            <span class="px-2 py-0.5 rounded-full {{ $pplRep->visum_fisik_diserahkan ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }} font-medium">
                                                {{ $pplRep->tanggal_tugas->format('d/m/Y') }} &bull; {{ $pplRep->visum_fisik_diserahkan ? 'Visum Fisik OK' : 'Menunggu Fisik' }}
                                            </span>
                                            <a href="{{ route('reports.download', $pplRep) }}" class="text-emerald-700 font-semibold hover:underline">DOCX</a>
                                        </div>
                                    @elseif($al->ppl_officer_id)
                                        <a href="{{ route('reports.create', ['allocation_id' => $al->id, 'role' => 'ppl']) }}"
                                           class="mt-1 inline-block px-2.5 py-0.5 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-semibold border border-emerald-200">
                                            + Input Visum &amp; LPD PPL
                                        </a>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="font-semibold text-slate-800">{{ $al->pml_name ?: '-' }}</div>
                                    @if($pmlRep)
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                            <span class="px-2 py-0.5 rounded-full {{ $pmlRep->visum_fisik_diserahkan ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }} font-medium">
                                                {{ $pmlRep->tanggal_tugas->format('d/m/Y') }} &bull; {{ $pmlRep->visum_fisik_diserahkan ? 'Visum Fisik OK' : 'Menunggu Fisik' }}
                                            </span>
                                            <a href="{{ route('reports.download', $pmlRep) }}" class="text-emerald-700 font-semibold hover:underline">DOCX</a>
                                        </div>
                                    @elseif($al->pml_officer_id)
                                        <a href="{{ route('reports.create', ['allocation_id' => $al->id, 'role' => 'pml']) }}"
                                           class="mt-1 inline-block px-2.5 py-0.5 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-semibold border border-indigo-200">
                                            + Input Visum &amp; LPD PML
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-slate-400">
                                    Belum ada alokasi PDF untuk kegiatan ini. Kembali ke Daftar Kegiatan untuk mengimpor PDF alokasi.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

<script>
function toggleStMode(mode) {
    const eBox = document.getElementById('existingStBox');
    const nBox = document.getElementById('newStBox');
    if (eBox) eBox.classList.toggle('hidden', mode !== 'existing');
    if (nBox) nBox.classList.toggle('hidden', mode !== 'new_st');
}
</script>
@endsection
