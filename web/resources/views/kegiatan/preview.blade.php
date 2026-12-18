@extends('layouts.app')

@section('title', 'Preview Foto & Calon Laporan — ' . $suratTugas->nama_kegiatan)

@php
    $groups = $preview['groups'] ?? [];
    $ignored = $preview['ignored'] ?? [];
    $skippedPdfs = $preview['skipped_pdfs'] ?? [];
    $stats = $preview['stats'] ?? [];
    $syncedAt = !empty($preview['synced_at'])
        ? \Carbon\Carbon::parse($preview['synced_at'])->setTimezone('Asia/Jakarta')->translatedFormat('d M Y H:i') . ' WIB'
        : null;

    $pmlCount = $registerEntries->filter(fn ($e) => stripos($e->tugas, 'pengawasan') !== false)->count();
    $pplCount = $registerEntries->count() - $pmlCount;

    $officerOptions = $officers->map(fn ($o) => [
        'id' => $o->id,
        'nama' => $o->nama,
        'tipe' => strtoupper($o->tipe),
        'identitas' => $o->identitas_nomor,
    ])->values()->all();

    $previewGroups = array_values($groups);
    $batchStoreUrl = route('reports.batch-store');
    $batchZipUrl = route('reports.batch-zip');
    $previewAlokasiAjaxUrl = route('kegiatan.preview-alokasi');
    $jatahPpl = max(1, (int) ($suratTugas->jatah_ppl ?? 1));
    $jatahPml = max(1, (int) ($suratTugas->jatah_pml ?? 1));
    $existingByOfficerJson = $existingByOfficer ?? [];
    $officerRoleMapJson = $officerRoleMap ?? [];
    $updateJatahUrl = route('kegiatan.update-jatah', $suratTugas);
@endphp

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <a href="{{ route('reports.index') }}" class="text-slate-500 hover:text-slate-900 font-medium">&larr; Kembali ke Dashboard</a>
                    <span class="text-slate-300">&middot;</span>
                    <span class="font-mono text-slate-500">{{ $suratTugas->nomor_st }}</span>
                    @if ($syncedAt)
                        <span class="text-slate-300">&middot;</span>
                        <span class="text-emerald-700 font-medium">Terakhir sinkron: {{ $syncedAt }}</span>
                    @endif
                </div>
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900">{{ $suratTugas->nama_kegiatan }}</h1>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs pt-1">
                    <div class="rounded-xl bg-indigo-50/70 border border-indigo-200/70 px-3 py-2 text-indigo-950">
                        <span class="font-bold text-indigo-700">PML:</span> {{ $suratTugas->tujuan_tugas }}
                    </div>
                    @if ($suratTugas->tujuan_tugas_mitra)
                        <div class="rounded-xl bg-emerald-50/70 border border-emerald-200/70 px-3 py-2 text-emerald-950">
                            <span class="font-bold text-emerald-700">PPL:</span> {{ $suratTugas->tujuan_tugas_mitra }}
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if ($suratTugas->gdrive_folder_url)
                    <a href="{{ $suratTugas->gdrive_folder_url }}" target="_blank" rel="noopener"
                       class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                        Buka Folder GDrive &nearr;
                    </a>
                    <form method="POST" action="{{ route('kegiatan.sync-preview', $suratTugas) }}"
                          onsubmit="const b=this.querySelector('button'); b.disabled=true; b.textContent='Menyinkronkan GDrive...';">
                        @csrf
                        <button type="submit"
                                class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-semibold shadow-sm transition">
                            &#x21bb; Sinkron Ulang GDrive
                        </button>
                    </form>
                @endif
                <button type="button" onclick="document.getElementById('alokasiUploadCard').classList.toggle('hidden')"
                        class="px-4 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold shadow-sm transition">
                    {{ $allocationsCount > 0 ? 'Ganti File Alokasi (PDF / Excel)' : '+ Upload File Alokasi (PDF / Excel)' }}
                </button>
            </div>
        </div>

        @if ($allocationsCount > 0 || $suratTugas->alokasi_original_name)
            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 text-xs">
                <div class="flex items-center gap-2 text-emerald-800">
                    <span class="px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 font-semibold">
                        Alokasi Terpasang: {{ $allocationsCount }} target SLS ({{ $allocatedDesaCount }} desa)
                    </span>
                    @if ($suratTugas->alokasi_original_name)
                        <span class="text-slate-500">File: {{ $suratTugas->alokasi_original_name }}</span>
                    @endif
                </div>
                <a href="{{ route('allocations.index', ['surat_tugas_id' => $suratTugas->id]) }}"
                   class="text-indigo-700 hover:underline font-semibold">Lihat Matriks Alokasi &amp; Visum &rarr;</a>
            </div>
        @endif

        {{-- Form Upload File Alokasi (PDF) di Halaman Preview --}}
        <form id="alokasiUploadCard" method="POST" action="{{ route('kegiatan.upload-alokasi', $suratTugas) }}"
              enctype="multipart/form-data"
              class="{{ $errors->has('alokasi_pdf') ? '' : 'hidden' }} rounded-xl border border-emerald-200 bg-emerald-50/50 p-4 space-y-2.5 text-xs">
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <div class="font-bold text-emerald-950">Upload / Perbarui File Alokasi Petugas (PDF / Excel FASIH .xlsx)</div>
                    <div class="text-[11px] text-slate-600">Sistem membaca alokasi PPL/PML &amp; kode wilayah desa (termasuk Excel ekspor FASIH via GeoJSON &amp; email Spaneng), lalu otomatis melengkapi Desa/Kecamatan yang kosong di preview ini.</div>
                </div>
                <button type="button" onclick="document.getElementById('alokasiUploadCard').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 text-base font-bold">&times;</button>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                <input type="file" name="alokasi_pdf" id="pv_alokasi_pdf" accept=".pdf,.xlsx" required
                       onchange="previewPageAlokasiFile(this)"
                       class="flex-1 text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-emerald-600 file:text-white file:font-semibold hover:file:bg-emerald-700">
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold shadow-sm transition shrink-0">
                    Impor Alokasi &amp; Lengkapi Desa Preview
                </button>
            </div>
            <div id="pvAlokasiHint" class="hidden rounded-lg px-3 py-1.5 text-[11px]"></div>
        </form>
    </div>

    {{-- KPI Summary --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-sm">
            <div class="text-xs font-medium text-slate-500">Foto Terunduh</div>
            <div class="mt-1.5 text-2xl font-bold text-slate-900">{{ $preview['downloaded_count'] ?? 0 }}</div>
            <div class="text-[11px] text-slate-400">{{ $stats['ignored_count'] ?? 0 }} diabaikan / non-geotag</div>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200/80 p-4 shadow-sm">
            <div class="text-xs font-medium text-emerald-700">Siap Preview</div>
            <div class="mt-1.5 text-2xl font-bold text-emerald-700">{{ count($groups) }}</div>
            <div class="text-[11px] text-slate-500">Calon laporan (belum DOCX)</div>
        </div>
        <div class="bg-white rounded-2xl border border-indigo-200/80 p-4 shadow-sm">
            <div class="text-xs font-medium text-indigo-700">Register ST</div>
            <div class="mt-1.5 text-2xl font-bold text-indigo-700">{{ $registerEntries->count() }}</div>
            <div class="text-[11px] text-slate-500">{{ $pplCount }} PPL &middot; {{ $pmlCount }} PML</div>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200/80 p-4 shadow-sm">
            <div class="text-xs font-medium text-emerald-700">Alokasi Petugas</div>
            <div class="mt-1.5 text-2xl font-bold text-emerald-700">{{ $allocationsCount }}</div>
            <div class="text-[11px] text-slate-500">
                @if ($allocationsCount > 0)
                    {{ $allocatedDesaCount }} desa di alokasi
                @else
                    <button type="button" onclick="document.getElementById('alokasiUploadCard').classList.remove('hidden')" class="text-emerald-700 hover:underline font-medium">
                        + Upload File Alokasi
                    </button>
                @endif
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-sm">
            <div class="text-xs font-medium text-slate-500">Belum Upload</div>
            <div class="mt-1.5 text-2xl font-bold text-slate-800">{{ $missingEntries->count() }}</div>
            <div class="text-[11px] text-slate-400">{{ $existingReportsCount }} sudah jadi laporan</div>
        </div>
    </div>

    {{-- Hasil Generate DOCX (muncul hanya setelah user menekan Generate) --}}
    <div id="generatedResultBanner" class="hidden rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-5 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-emerald-700">Laporan DOCX Berhasil Dibuat</div>
                <div id="generatedSummaryText" class="text-sm font-semibold text-slate-900 mt-0.5"></div>
            </div>
            <form id="generatedZipForm" method="POST" action="{{ $batchZipUrl }}" class="hidden">
                @csrf
                <div id="generatedZipIds"></div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shadow-sm">
                    Download Semua DOCX (.zip)
                </button>
            </form>
        </div>
        <div id="generatedDownloadLinks" class="flex flex-wrap gap-2 text-xs"></div>
    </div>

    {{-- Pengaturan Jatah Laporan per Petugas & Pilihan Otomatis --}}
    <div class="bg-white rounded-2xl border border-indigo-200/80 shadow-sm p-4 sm:p-5 space-y-3">
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900 text-sm sm:text-base">Pengaturan Jatah Laporan &amp; Pilihan Otomatis</h2>
                <p class="text-xs text-slate-500">Atur batas maksimal laporan per PPL dan per PML pada kegiatan ini. Visum di bawah otomatis menyesuaikan desa tempat foto tersedia.</p>
            </div>

            <form method="POST" action="{{ $updateJatahUrl }}" class="flex flex-wrap items-end gap-2.5 text-xs">
                @csrf
                @method('PATCH')
                <div>
                    <label for="inputJatahPpl" class="block text-[11px] font-semibold text-emerald-800 mb-1">Jatah per PPL (laporan)</label>
                    <input type="number" id="inputJatahPpl" name="jatah_ppl" min="1" max="31" required
                           value="{{ old('jatah_ppl', $jatahPpl) }}"
                           oninput="refreshQuotaAndVisumUI()"
                           class="w-24 rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-900 focus:outline-none focus:border-emerald-500">
                </div>
                <div>
                    <label for="inputJatahPml" class="block text-[11px] font-semibold text-indigo-800 mb-1">Jatah per PML (laporan)</label>
                    <input type="number" id="inputJatahPml" name="jatah_pml" min="1" max="31" required
                           value="{{ old('jatah_pml', $jatahPml) }}"
                           oninput="refreshQuotaAndVisumUI()"
                           class="w-24 rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-900 focus:outline-none focus:border-indigo-500">
                </div>
                <button type="submit"
                        class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-sm transition">
                    Simpan Jatah
                </button>
                <button type="button" onclick="autoSelectByQuota(true)"
                        class="px-3.5 py-2 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-900 font-semibold transition">
                    &#x2713; Pilih Otomatis Sesuai Jatah
                </button>
            </form>
        </div>

        <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100 text-[11px]">
            <span class="px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 font-semibold">
                PPL Terpilih: <span id="quotaSummaryPpl">0</span>
            </span>
            <span class="px-2.5 py-1 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-800 font-semibold">
                PML Terpilih: <span id="quotaSummaryPml">0</span>
            </span>
            <span class="px-2.5 py-1 rounded-full bg-sky-50 border border-sky-200 text-sky-800 font-semibold">
                Desa Visum: <span id="quotaSummaryDesa">0</span> desa
            </span>
            <span id="quotaOverLimitBadge" class="hidden px-2.5 py-1 rounded-full bg-amber-100 border border-amber-300 text-amber-900 font-semibold"></span>
            <span id="autoSelectFeedback" class="hidden px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-medium"></span>
        </div>
    </div>

    {{-- Tabel Preview Calon Laporan --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200/80 bg-slate-50/70 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900 text-sm sm:text-base">
                    Daftar Preview Calon Laporan ({{ count($groups) }})
                </h2>
                <p class="text-xs text-slate-500">Periksa nama petugas (PPL/PML), nomor ST dari register, tanggal, desa, dan uraian kegiatan sebelum generate DOCX.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <select id="globalTglLaporanMode" onchange="document.getElementById('globalCustomDate').classList.toggle('hidden', this.value !== 'custom')"
                        class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                    <option value="today">Tgl Laporan: Hari Ini</option>
                    <option value="same_as_tugas">Tgl Laporan: Sama dgn Tgl Tugas</option>
                    <option value="h_plus_1">Tgl Laporan: H+1 Tgl Tugas</option>
                    <option value="custom">Tgl Laporan: Tanggal Khusus</option>
                </select>
                <input type="date" id="globalCustomDate" value="{{ now()->format('Y-m-d') }}"
                       class="hidden rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs">

                <button type="button" id="generateSelectedBtn" onclick="generateSelectedPreviews()"
                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold shadow-sm transition disabled:opacity-50"
                        {{ count($groups) === 0 ? 'disabled' : '' }}>
                    Generate Terpilih ke DOCX (<span id="selectedPreviewCount">{{ count(array_filter($groups, fn ($g) => !empty($g['officer_id']) && !empty($g['desa']) && ($g['validation_status'] ?? '') !== 'conflict')) }}</span>)
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-xs divide-y divide-slate-200/80">
                <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="pl-4 pr-2 py-3 text-left w-8">
                            <input type="checkbox" id="chkAllPreview" checked onclick="toggleAllPreview(this.checked)"
                                   class="rounded border-slate-300 text-emerald-600">
                        </th>
                        <th class="px-3 py-3 text-left">Foto</th>
                        <th class="px-3 py-3 text-left">Petugas &amp; No. ST Register</th>
                        <th class="px-3 py-3 text-left">Tanggal &amp; Wilayah</th>
                        <th class="px-3 py-3 text-left">Uraian Tugas (Hlm 1)</th>
                        <th class="pl-3 pr-4 py-3 text-left">Status Validasi</th>
                    </tr>
                </thead>
                <tbody id="previewTableBody" class="divide-y divide-slate-100 bg-white">
                    @forelse ($previewGroups as $idx => $g)
                        @php
                            $isConflict = ($g['validation_status'] ?? 'valid') === 'conflict';
                            $isReady = !empty($g['officer_id']) && !empty($g['desa']) && !$isConflict;
                            $defaultUraian = $g['tujuan_tugas_entry'] ?? ($suratTugas->tujuan_tugas_mitra ?: $suratTugas->tujuan_tugas);
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition align-top" id="previewRow_{{ $idx }}">
                            <td class="pl-4 pr-2 py-3">
                                <input type="checkbox" class="preview-chk rounded border-slate-300 text-emerald-600 mt-1"
                                       data-idx="{{ $idx }}" onchange="refreshQuotaAndVisumUI()"
                                       @checked($isReady)>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <button type="button" onclick="openLightbox('{{ $g['preview_url'] }}', '{{ e($g['orig_name'] ?? '') }}')" class="block group">
                                    <img src="{{ $g['preview_url'] }}" alt="{{ $g['orig_name'] ?? 'Foto' }}"
                                         class="w-16 h-16 object-cover rounded-xl border border-slate-200 group-hover:ring-2 group-hover:ring-emerald-500 transition">
                                </button>
                                <div class="text-[10px] text-slate-400 mt-1 max-w-[80px] truncate" title="{{ $g['orig_name'] ?? '' }}">
                                    {{ $g['photo_count'] ?? 1 }} foto
                                </div>
                            </td>
                            <td class="px-3 py-3 space-y-1.5 min-w-[230px]">
                                <select id="pv_officer_{{ $idx }}" onchange="onPreviewRowFieldChange({{ $idx }})"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs font-medium text-slate-800">
                                    <option value="">-- Pilih Petugas --</option>
                                    @foreach ($officers as $off)
                                        <option value="{{ $off->id }}" @selected((int) ($g['officer_id'] ?? 0) === $off->id)>
                                            {{ $off->nama }} ({{ strtoupper($off->tipe) }})
                                        </option>
                                    @endforeach
                                </select>
                                <div class="flex flex-wrap items-center gap-1 text-[10px]">
                                    @if (!empty($g['role_register']))
                                        <span class="px-1.5 py-0.5 rounded font-bold {{ $g['role_register'] === 'PML' ? 'bg-indigo-100 text-indigo-800' : 'bg-emerald-100 text-emerald-800' }}">
                                            {{ $g['role_register'] }}
                                        </span>
                                    @endif
                                    @if (!empty($g['nomor_st_formatted']))
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 font-mono text-slate-700">{{ $g['nomor_st_formatted'] }}</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800">Belum di Register ST</span>
                                    @endif
                                </div>
                                <div id="pv_quota_badge_{{ $idx }}" class="flex flex-wrap items-center gap-1 text-[10px]"></div>
                                <div class="text-[10px] text-slate-400">
                                    Folder/Pengirim: <span class="font-medium text-slate-600">{{ $g['sender_raw'] ?? '-' }}</span>
                                    @if (!empty($g['match_method'])) &middot; {{ $g['match_method'] }} @endif
                                </div>
                            </td>
                            <td class="px-3 py-3 space-y-1.5 min-w-[235px]">
                                <div class="flex items-center gap-1.5">
                                    <input type="date" id="pv_tgl_{{ $idx }}" value="{{ $g['tanggal'] ?? '' }}"
                                           oninput="onPreviewRowFieldChange({{ $idx }})"
                                           class="rounded-lg border border-slate-300 px-2 py-1 text-xs bg-white">
                                    <span class="text-[11px] text-slate-500 font-mono">{{ $g['jam'] ?? '-' }}</span>
                                </div>
                                <div class="grid grid-cols-2 gap-1">
                                    <input type="text" id="pv_desa_{{ $idx }}" value="{{ $g['desa'] ?? '' }}" placeholder="Desa *"
                                           oninput="onPreviewRowFieldChange({{ $idx }})"
                                           class="rounded-lg border border-slate-300 px-2 py-1 text-xs bg-white">
                                    <input type="text" id="pv_kec_{{ $idx }}" value="{{ $g['kecamatan'] ?? '' }}" placeholder="Kecamatan *"
                                           oninput="onPreviewRowFieldChange({{ $idx }})"
                                           class="rounded-lg border border-slate-300 px-2 py-1 text-xs bg-white">
                                </div>
                                <div id="pv_visum_badge_{{ $idx }}" class="rounded-lg px-2 py-1 text-[10px] border border-slate-200 bg-slate-50 text-slate-600"></div>
                                @if (empty($g['desa']) && !empty($g['allocated_villages']))
                                    <div class="flex flex-wrap gap-1 pt-0.5">
                                        @foreach ($g['allocated_villages'] as $av)
                                            <button type="button"
                                                    onclick="applyAllocatedVillage({{ $idx }}, @json($av['desa']), @json($av['kecamatan']))"
                                                    class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 hover:bg-emerald-100 text-[10px] font-medium">
                                                + {{ $av['desa'] }}
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-3 py-3 min-w-[240px]">
                                <textarea id="pv_tujuan_{{ $idx }}" rows="2"
                                          class="w-full rounded-lg border border-slate-300 px-2 py-1 text-[11px] bg-white">{{ $defaultUraian }}</textarea>
                            </td>
                            <td class="pl-3 pr-4 py-3 min-w-[210px] space-y-1">
                                @if (($g['validation_status'] ?? 'valid') === 'valid')
                                    <span class="inline-flex px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold text-[10px]">VALID</span>
                                @elseif (($g['validation_status'] ?? '') === 'warning')
                                    <span class="inline-flex px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 font-semibold text-[10px]">PERINGATAN</span>
                                @else
                                    <span class="inline-flex px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-[10px]">BENTROK</span>
                                    <label class="flex items-center gap-1 text-[10px] text-rose-700 font-medium pt-0.5">
                                        <input type="checkbox" id="pv_override_{{ $idx }}" class="rounded border-rose-300">
                                        <span>Override &amp; tetap buat</span>
                                    </label>
                                @endif
                                @if (!empty($g['validation_notes']))
                                    <ul class="list-disc pl-3.5 text-[10px] text-slate-600 space-y-0.5">
                                        @foreach ($g['validation_notes'] as $n)
                                            <li>{{ $n['message'] ?? '' }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-slate-500">
                                Belum ada data preview. Klik <strong>Sinkron Ulang GDrive</strong> di kanan atas untuk mengunduh dan menganalisis foto tanpa langsung membuat DOCX.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Panel Rekap Visum per Desa (Berdasarkan Foto Tersedia) --}}
    <div class="bg-white rounded-2xl border border-sky-200/80 shadow-sm overflow-hidden">
        <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200/80 bg-sky-50/50 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900 text-sm sm:text-base">Rekap Visum per Desa (Berdasarkan Foto Tersedia)</h2>
                <p class="text-xs text-slate-500">Daftar lokasi &amp; tanggal Visum otomatis mengikuti desa dan tanggal foto yang tersedia (bukan sekadar alokasi awal).</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <select id="visumScopeMode" onchange="renderVisumRecap()"
                        class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700">
                    <option value="selected">Foto Terpilih Sesuai Jatah (Tercentang)</option>
                    <option value="all">Semua Foto Tersedia</option>
                </select>
                <input type="text" id="visumSearchInput" oninput="renderVisumRecap()"
                       placeholder="Cari desa, kecamatan, atau petugas..."
                       class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs w-52 focus:outline-none focus:border-sky-500">
                <button type="button" onclick="exportVisumCsv()"
                        class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold shadow-sm transition">
                    &#11015; Export CSV Daftar Visum
                </button>
            </div>
        </div>

        <div class="px-4 sm:px-5 py-2.5 bg-slate-50/60 border-b border-slate-100 flex flex-wrap items-center gap-3 text-[11px] text-slate-600">
            <span>Total Desa Visum: <strong id="visumRecapDesaCount" class="text-slate-900">0</strong> desa</span>
            <span class="text-slate-300">&middot;</span>
            <span>Total Baris Visum: <strong id="visumRecapTotalCount" class="text-slate-900">0</strong></span>
            <span class="text-slate-300">&middot;</span>
            <span>Foto Tanpa Desa: <strong id="visumRecapEmptyCount" class="text-amber-700">0</strong></span>
        </div>

        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
            <table class="min-w-full text-xs divide-y divide-slate-200/80">
                <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500 sticky top-0">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Desa &amp; Kecamatan (Lokasi Visum)</th>
                        <th class="px-4 py-2.5 text-left whitespace-nowrap">Jumlah Visum</th>
                        <th class="px-4 py-2.5 text-left">Petugas &amp; Tanggal Visum (Foto)</th>
                    </tr>
                </thead>
                <tbody id="visumRecapBody" class="divide-y divide-slate-100 bg-white">
                    <tr>
                        <td colspan="3" class="px-4 py-6 text-center text-slate-400">Memuat rekap visum per desa...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Section Tambahan: PDF Scan Saja, Foto Diabaikan, dan Belum Upload --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <details class="bg-white rounded-2xl border border-amber-200/80 shadow-sm p-4" open>
            <summary class="cursor-pointer font-bold text-xs sm:text-sm text-amber-900 select-none">
                Upload PDF Scan Saja ({{ count($skippedPdfs) }})
            </summary>
            <p class="text-[11px] text-slate-500 mt-1">Folder mitra berikut mengunggah file PDF (biasanya hasil scan) dan bukan foto geotagging JPG/PNG.</p>
            <ul class="mt-3 space-y-1.5 text-xs max-h-60 overflow-y-auto">
                @forelse ($skippedPdfs as $pdf)
                    <li class="rounded-lg bg-amber-50/70 border border-amber-100 px-2.5 py-1.5">
                        <div class="font-semibold text-slate-800">{{ $pdf['sender_hint'] ?: 'Folder Root' }}</div>
                        <div class="text-[11px] text-slate-500 truncate">{{ $pdf['orig_name'] ?? '' }}</div>
                    </li>
                @empty
                    <li class="text-slate-400">Tidak ada file PDF.</li>
                @endforelse
            </ul>
        </details>

        <details class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-4" open>
            <summary class="cursor-pointer font-bold text-xs sm:text-sm text-slate-900 select-none">
                Foto Diabaikan / Tanpa Geotagging ({{ count($ignored) }})
            </summary>
            <p class="text-[11px] text-slate-500 mt-1">File gambar yang terdeteksi bukan foto geotagging lapangan (mis. scan kertas visum polos atau screenshot).</p>
            <ul class="mt-3 space-y-1.5 text-xs max-h-60 overflow-y-auto">
                @forelse ($ignored as $ig)
                    <li class="rounded-lg bg-slate-50 border border-slate-200/70 px-2.5 py-1.5">
                        <div class="font-semibold text-slate-800">{{ $ig['sender'] ?: 'Tanpa Pengirim' }} &middot; {{ $ig['filename'] ?? '' }}</div>
                        <div class="text-[11px] text-rose-600">{{ $ig['reason'] ?? '' }}</div>
                    </li>
                @empty
                    <li class="text-slate-400">Semua foto valid geotagging.</li>
                @endforelse
            </ul>
        </details>

        <details class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-4" open>
            <summary class="cursor-pointer font-bold text-xs sm:text-sm text-slate-900 select-none">
                Belum Upload di GDrive ({{ $missingEntries->count() }})
            </summary>
            <p class="text-[11px] text-slate-500 mt-1">Petugas pada Register ST kegiatan ini yang belum ditemukan unggahannya di folder GDrive.</p>
            <ul class="mt-3 space-y-1.5 text-xs max-h-60 overflow-y-auto">
                @forelse ($missingEntries as $me)
                    @php
                        $isPml = stripos($me->tugas, 'pengawasan') !== false;
                    @endphp
                    <li class="rounded-lg bg-slate-50 border border-slate-200/70 px-2.5 py-1.5 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold text-slate-800 truncate">{{ $me->officer?->nama ?? $me->nama_raw }}</div>
                            <div class="text-[10px] text-slate-500">
                                <span class="font-bold {{ $isPml ? 'text-indigo-700' : 'text-emerald-700' }}">{{ $isPml ? 'PML' : 'PPL' }}</span>
                                &middot; ST {{ $me->no_surtu }}
                            </div>
                        </div>
                        <a href="{{ route('reports.create', ['st_entry_id' => $me->id]) }}"
                           class="shrink-0 px-2 py-1 rounded bg-white border border-slate-200 hover:bg-emerald-50 text-[10px] font-semibold text-slate-700">
                            + Input
                        </a>
                    </li>
                @empty
                    <li class="text-emerald-700 font-medium">Semua petugas di register sudah mengunggah foto/PDF!</li>
                @endforelse
            </ul>
        </details>
    </div>
</div>

{{-- Lightbox Foto --}}
<div id="photoLightbox" class="hidden fixed inset-0 z-50 bg-slate-950/80 flex items-center justify-center p-4"
     onclick="this.classList.add('hidden')">
    <div class="max-w-3xl w-full bg-white rounded-2xl overflow-hidden shadow-2xl" onclick="event.stopPropagation()">
        <div class="px-4 py-2.5 border-b border-slate-200 flex items-center justify-between text-xs">
            <span id="lightboxCaption" class="font-semibold text-slate-800 truncate"></span>
            <button type="button" onclick="document.getElementById('photoLightbox').classList.add('hidden')" class="text-lg font-bold text-slate-500 hover:text-slate-900">&times;</button>
        </div>
        <div class="p-3 bg-slate-900 flex justify-center">
            <img id="lightboxImg" src="" alt="Preview Foto" class="max-h-[75vh] object-contain">
        </div>
    </div>
</div>

<script>
const PREVIEW_GROUPS = @json($previewGroups);
const BATCH_STORE_URL = @json($batchStoreUrl);
const PREVIEW_ALOKASI_URL = @json($previewAlokasiAjaxUrl);
const SURAT_TUGAS_ID = @json($suratTugas->id);
const EXISTING_BY_OFFICER = @json($existingByOfficerJson);
const OFFICER_ROLE_MAP = @json($officerRoleMapJson);
const OFFICER_OPTIONS = @json($officerOptions);

const OFFICER_BY_ID = {};
(OFFICER_OPTIONS || []).forEach((o) => {
    OFFICER_BY_ID[String(o.id)] = o;
});

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function normStr(val) {
    return String(val ?? '').toLowerCase().replace(/[^a-z0-9]/g, '');
}

function formatDateId(ymd) {
    if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return ymd || '-';
    const [y, m, d] = ymd.split('-');
    return `${d}/${m}/${y}`;
}

function getJatahValues() {
    const ppl = Math.max(1, parseInt(document.getElementById('inputJatahPpl')?.value || '1', 10) || 1);
    const pml = Math.max(1, parseInt(document.getElementById('inputJatahPml')?.value || '1', 10) || 1);
    return { ppl, pml };
}

function getRowRole(idx) {
    const g = PREVIEW_GROUPS[idx] || {};
    const selVal = document.getElementById('pv_officer_' + idx)?.value || '';
    if (selVal && g.officer_id && String(g.officer_id) === String(selVal) && g.role_register) {
        return String(g.role_register).toUpperCase();
    }
    if (selVal && OFFICER_ROLE_MAP[selVal]) {
        return String(OFFICER_ROLE_MAP[selVal]).toUpperCase();
    }
    if (selVal && OFFICER_BY_ID[selVal]) {
        return String(OFFICER_BY_ID[selVal].tipe).toUpperCase() === 'PEGAWAI' ? 'PML' : 'PPL';
    }
    return String(g.role_register || 'PPL').toUpperCase();
}

function getDesaSourceLabel(idx) {
    const g = PREVIEW_GROUPS[idx] || {};
    const desaVal = document.getElementById('pv_desa_' + idx)?.value?.trim() || '';
    if (!desaVal) return '';
    if (normStr(desaVal) !== normStr(g.desa || '')) {
        return 'Manual';
    }
    if (g.desa_source === 'allocation') return 'Alokasi';
    if (g.desa_source === 'photo' || g.geo_detected_desa || g.ocr_location_hint) return 'Foto';
    if (g.allocation_id) return 'Alokasi';
    return 'Foto';
}

function onPreviewRowFieldChange(idx) {
    const chk = document.querySelector(`.preview-chk[data-idx="${idx}"]`);
    const g = PREVIEW_GROUPS[idx] || {};
    const offVal = document.getElementById('pv_officer_' + idx)?.value || '';
    const desaVal = document.getElementById('pv_desa_' + idx)?.value?.trim() || '';
    if (chk && !chk.checked && offVal && desaVal && g.validation_status !== 'conflict') {
        // Leave checkbox state under user or auto-select control, just re-render indicators cleanly
    }
    refreshQuotaAndVisumUI();
}

function applyAllocatedVillage(idx, desa, kecamatan) {
    const dEl = document.getElementById('pv_desa_' + idx);
    const kEl = document.getElementById('pv_kec_' + idx);
    if (dEl) dEl.value = desa || '';
    if (kEl) kEl.value = kecamatan || '';
    onPreviewRowFieldChange(idx);
}

function autoSelectByQuota(showFeedback = false) {
    const { ppl: jatahPpl, pml: jatahPml } = getJatahValues();
    const byOfficer = {};

    PREVIEW_GROUPS.forEach((g, idx) => {
        const chk = document.querySelector(`.preview-chk[data-idx="${idx}"]`);
        if (!chk) return;
        const offId = document.getElementById('pv_officer_' + idx)?.value || '';
        const tgl = document.getElementById('pv_tgl_' + idx)?.value || '';
        const desa = document.getElementById('pv_desa_' + idx)?.value?.trim() || '';
        const isConflict = (g.validation_status || 'valid') === 'conflict';
        const overrideChk = document.getElementById('pv_override_' + idx);
        const allowConflict = !isConflict || Boolean(overrideChk?.checked);

        if (!offId || !tgl || !desa || !allowConflict) {
            chk.checked = false;
            return;
        }
        if (!byOfficer[offId]) byOfficer[offId] = [];
        byOfficer[offId].push({
            idx,
            role: getRowRole(idx),
            desaKey: normStr(desa),
            score: Number(g.score || 0),
            isPhotoDesa: getDesaSourceLabel(idx) === 'Foto' ? 1 : 0,
            hasTime: g.jam && g.jam !== '-' ? 1 : 0,
            photoCount: Number(g.photo_count || 1),
        });
    });

    let pickedTotal = 0;
    Object.entries(byOfficer).forEach(([offId, candidates]) => {
        const role = candidates[0]?.role || 'PPL';
        const quota = role === 'PML' ? jatahPml : jatahPpl;
        const existing = Number(EXISTING_BY_OFFICER[offId] || EXISTING_BY_OFFICER[String(offId)] || 0);
        const remaining = Math.max(0, quota - existing);

        candidates.sort((a, b) => {
            if (b.score !== a.score) return b.score - a.score;
            if (b.isPhotoDesa !== a.isPhotoDesa) return b.isPhotoDesa - a.isPhotoDesa;
            if (b.hasTime !== a.hasTime) return b.hasTime - a.hasTime;
            if (b.photoCount !== a.photoCount) return b.photoCount - a.photoCount;
            return a.idx - b.idx;
        });

        const pickedSet = new Set();
        const seenDesa = new Set();

        // Pass 1: prefer distinct villages first
        for (const c of candidates) {
            if (pickedSet.size >= remaining) break;
            if (!seenDesa.has(c.desaKey)) {
                pickedSet.add(c.idx);
                seenDesa.add(c.desaKey);
            }
        }
        // Pass 2: fill remaining quota if officer has fewer distinct villages than quota
        for (const c of candidates) {
            if (pickedSet.size >= remaining) break;
            if (!pickedSet.has(c.idx)) {
                pickedSet.add(c.idx);
            }
        }

        candidates.forEach((c) => {
            const chk = document.querySelector(`.preview-chk[data-idx="${c.idx}"]`);
            if (chk) {
                chk.checked = pickedSet.has(c.idx);
                if (chk.checked) pickedTotal++;
            }
        });
    });

    refreshQuotaAndVisumUI();

    if (showFeedback) {
        const fb = document.getElementById('autoSelectFeedback');
        if (fb) {
            fb.textContent = `Otomatis memilih ${pickedTotal} laporan sesuai jatah (${jatahPpl} PPL / ${jatahPml} PML).`;
            fb.classList.remove('hidden');
        }
    }
}

function refreshQuotaAndVisumUI() {
    updatePreviewSelectedCount();

    const { ppl: jatahPpl, pml: jatahPml } = getJatahValues();
    const selectedByOfficer = {};
    const totalAvailableByOfficer = {};
    const selectedVillages = new Set();

    let pplSelectedRows = 0;
    let pmlSelectedRows = 0;

    PREVIEW_GROUPS.forEach((g, idx) => {
        const chk = document.querySelector(`.preview-chk[data-idx="${idx}"]`);
        const offId = document.getElementById('pv_officer_' + idx)?.value || '';
        const desaVal = document.getElementById('pv_desa_' + idx)?.value?.trim() || '';
        const role = getRowRole(idx);

        if (offId) {
            totalAvailableByOfficer[offId] = (totalAvailableByOfficer[offId] || 0) + 1;
            if (chk?.checked) {
                selectedByOfficer[offId] = (selectedByOfficer[offId] || 0) + 1;
                if (role === 'PML') pmlSelectedRows++;
                else pplSelectedRows++;
            }
        }
        if (chk?.checked && desaVal) {
            selectedVillages.add(normStr(desaVal));
        }
    });

    let overLimitOfficers = 0;
    const overOfficerSeen = new Set();

    PREVIEW_GROUPS.forEach((g, idx) => {
        const chk = document.querySelector(`.preview-chk[data-idx="${idx}"]`);
        const offId = document.getElementById('pv_officer_' + idx)?.value || '';
        const tglVal = document.getElementById('pv_tgl_' + idx)?.value || '';
        const desaVal = document.getElementById('pv_desa_' + idx)?.value?.trim() || '';
        const kecVal = document.getElementById('pv_kec_' + idx)?.value?.trim() || '';
        const role = getRowRole(idx);
        const quota = role === 'PML' ? jatahPml : jatahPpl;

        // Per-row Quota Badge
        const qBadge = document.getElementById('pv_quota_badge_' + idx);
        if (qBadge) {
            if (!offId) {
                qBadge.innerHTML = `<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-500">Pilih petugas untuk hitung jatah</span>`;
            } else {
                const existing = Number(EXISTING_BY_OFFICER[offId] || EXISTING_BY_OFFICER[String(offId)] || 0);
                const selCount = selectedByOfficer[offId] || 0;
                const totalProj = existing + selCount;
                const availCount = totalAvailableByOfficer[offId] || 0;

                if (totalProj > quota && !overOfficerSeen.has(offId)) {
                    overOfficerSeen.add(offId);
                    overLimitOfficers++;
                }

                let pills = [];
                if (totalProj > quota) {
                    pills.push(`<span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 border border-rose-200 font-semibold">&#9888; Melebihi Jatah (${totalProj}/${quota} ${role})</span>`);
                } else if (chk?.checked) {
                    pills.push(`<span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold">&#10003; Jatah ${role}: ${totalProj}/${quota}</span>`);
                } else if (existing >= quota) {
                    pills.push(`<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200">Jatah ${role} penuh (${existing}/${quota})</span>`);
                } else {
                    pills.push(`<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">Cadangan (${availCount} foto · jatah ${quota})</span>`);
                }

                if (existing > 0) {
                    pills.push(`<span class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-200">${existing} sudah digenerate</span>`);
                }
                qBadge.innerHTML = pills.join('');
            }
        }

        // Per-row Live Visum Badge
        const vBadge = document.getElementById('pv_visum_badge_' + idx);
        if (vBadge) {
            if (!desaVal) {
                vBadge.className = 'rounded-lg px-2 py-1 text-[10px] border border-amber-200 bg-amber-50 text-amber-800';
                vBadge.innerHTML = 'Visum belum ditentukan &mdash; isi Desa foto terlebih dahulu.';
            } else {
                const src = getDesaSourceLabel(idx);
                const kecText = kecVal ? `, Kec. ${escapeHtml(kecVal)}` : '';
                const allocList = Array.isArray(g.allocated_villages) ? g.allocated_villages : [];
                const desaNorm = normStr(desaVal);
                const matchesAlloc = allocList.length === 0 || allocList.some((av) => normStr(av.desa) === desaNorm);

                let html = `<div class="flex flex-wrap items-center justify-between gap-1">
                    <span class="font-semibold text-sky-950">Visum: Desa ${escapeHtml(desaVal)}${kecText} &middot; ${escapeHtml(formatDateId(tglVal))}</span>
                    <span class="px-1.5 py-0.2 rounded text-[9px] font-bold ${src === 'Alokasi' ? 'bg-indigo-100 text-indigo-800' : (src === 'Manual' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800')}">${src}</span>
                </div>`;

                if (!matchesAlloc) {
                    const allocNames = allocList.map((a) => escapeHtml(a.desa)).join(', ');
                    html += `<div class="mt-0.5 text-[9.5px] text-amber-700">Visum mengikuti lokasi foto (alokasi awal: ${allocNames})</div>`;
                    vBadge.className = 'rounded-lg px-2 py-1 text-[10px] border border-amber-200 bg-amber-50/70 text-amber-900';
                } else {
                    vBadge.className = 'rounded-lg px-2 py-1 text-[10px] border border-sky-200 bg-sky-50/70 text-sky-900';
                }
                vBadge.innerHTML = html;
            }
        }
    });

    const sumPplEl = document.getElementById('quotaSummaryPpl');
    const sumPmlEl = document.getElementById('quotaSummaryPml');
    const sumDesaEl = document.getElementById('quotaSummaryDesa');
    const overEl = document.getElementById('quotaOverLimitBadge');
    if (sumPplEl) sumPplEl.textContent = pplSelectedRows;
    if (sumPmlEl) sumPmlEl.textContent = pmlSelectedRows;
    if (sumDesaEl) sumDesaEl.textContent = selectedVillages.size;
    if (overEl) {
        if (overLimitOfficers > 0) {
            overEl.textContent = `\u26A0 ${overLimitOfficers} petugas melebihi jatah`;
            overEl.classList.remove('hidden');
        } else {
            overEl.classList.add('hidden');
        }
    }

    renderVisumRecap();
}

function collectVisumEntries(scopeMode) {
    const entries = [];
    let emptyVillageCount = 0;

    PREVIEW_GROUPS.forEach((g, idx) => {
        const chk = document.querySelector(`.preview-chk[data-idx="${idx}"]`);
        if (scopeMode === 'selected' && !chk?.checked) {
            return;
        }
        const offId = document.getElementById('pv_officer_' + idx)?.value || '';
        const offInfo = offId ? OFFICER_BY_ID[offId] : null;
        const nama = offInfo?.nama || g.officer_name || g.sender_raw || 'Belum Dikenali';
        const role = getRowRole(idx);
        const tgl = document.getElementById('pv_tgl_' + idx)?.value || '';
        const desa = document.getElementById('pv_desa_' + idx)?.value?.trim() || '';
        const kec = document.getElementById('pv_kec_' + idx)?.value?.trim() || '';
        const src = getDesaSourceLabel(idx) || '-';

        if (!desa) {
            emptyVillageCount++;
            return;
        }

        const allocList = Array.isArray(g.allocated_villages) ? g.allocated_villages : [];
        const differsFromAlloc = allocList.length > 0 && !allocList.some((av) => normStr(av.desa) === normStr(desa));

        entries.push({
            idx,
            desa,
            kecamatan: kec,
            nama,
            role,
            nomor_st: (offId && g.officer_id && String(offId) === String(g.officer_id) && g.nomor_st_formatted) ? g.nomor_st_formatted : '-',
            tanggal: tgl,
            desa_source: src,
            differs_from_alloc: differsFromAlloc,
        });
    });

    return { entries, emptyVillageCount };
}

function renderVisumRecap() {
    const body = document.getElementById('visumRecapBody');
    if (!body) return;

    const scopeMode = document.getElementById('visumScopeMode')?.value || 'selected';
    const search = (document.getElementById('visumSearchInput')?.value || '').trim().toLowerCase();
    const { entries, emptyVillageCount } = collectVisumEntries(scopeMode);

    const groupedMap = new Map();
    entries.forEach((item) => {
        const key = `${normStr(item.desa)}|${normStr(item.kecamatan)}`;
        if (!groupedMap.has(key)) {
            groupedMap.set(key, {
                desa: item.desa,
                kecamatan: item.kecamatan,
                items: [],
            });
        }
        groupedMap.get(key).items.push(item);
    });

    const groups = Array.from(groupedMap.values())
        .filter((grp) => {
            if (!search) return true;
            if (grp.desa.toLowerCase().includes(search) || grp.kecamatan.toLowerCase().includes(search)) {
                return true;
            }
            return grp.items.some((it) => it.nama.toLowerCase().includes(search) || it.role.toLowerCase().includes(search));
        })
        .sort((a, b) => a.desa.localeCompare(b.desa, 'id'));

    const filteredTotal = groups.reduce((acc, g) => acc + g.items.length, 0);
    const dEl = document.getElementById('visumRecapDesaCount');
    const tEl = document.getElementById('visumRecapTotalCount');
    const eEl = document.getElementById('visumRecapEmptyCount');
    if (dEl) dEl.textContent = groups.length;
    if (tEl) tEl.textContent = filteredTotal;
    if (eEl) eEl.textContent = emptyVillageCount;

    if (groups.length === 0) {
        body.innerHTML = `<tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Belum ada data Visum sesuai filter saat ini.</td></tr>`;
        return;
    }

    body.innerHTML = groups.map((grp) => {
        const pplCnt = grp.items.filter((i) => i.role !== 'PML').length;
        const pmlCnt = grp.items.filter((i) => i.role === 'PML').length;
        const chips = grp.items.map((it) => {
            const roleCls = it.role === 'PML'
                ? 'bg-indigo-50 border-indigo-200 text-indigo-900'
                : 'bg-emerald-50 border-emerald-200 text-emerald-900';
            const roleBadge = it.role === 'PML' ? 'bg-indigo-200 text-indigo-900' : 'bg-emerald-200 text-emerald-900';
            const diffBadge = it.differs_from_alloc
                ? `<span title="Desa foto berbeda dari alokasi awal" class="px-1 rounded bg-amber-100 text-amber-800 text-[9px] font-bold">Foto</span>`
                : '';
            return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border text-[11px] ${roleCls}">
                <span class="px-1 rounded text-[9px] font-bold ${roleBadge}">${escapeHtml(it.role)}</span>
                <span class="font-semibold">${escapeHtml(it.nama)}</span>
                <span class="text-slate-500 font-mono text-[10px]">&middot; ${escapeHtml(formatDateId(it.tanggal))}</span>
                ${diffBadge}
            </span>`;
        }).join('');

        return `<tr class="hover:bg-sky-50/30 transition align-top">
            <td class="px-4 py-2.5 whitespace-nowrap">
                <div class="font-bold text-slate-900">Desa ${escapeHtml(grp.desa)}</div>
                <div class="text-[11px] text-slate-500">${grp.kecamatan ? 'Kec. ' + escapeHtml(grp.kecamatan) : '-'}</div>
            </td>
            <td class="px-4 py-2.5 whitespace-nowrap">
                <div class="font-bold text-sky-800">${grp.items.length} Visum</div>
                <div class="text-[10px] text-slate-500">${pplCnt} PPL &middot; ${pmlCnt} PML</div>
            </td>
            <td class="px-4 py-2.5">
                <div class="flex flex-wrap gap-1.5">${chips}</div>
            </td>
        </tr>`;
    }).join('');
}

function exportVisumCsv() {
    const scopeMode = document.getElementById('visumScopeMode')?.value || 'selected';
    const { entries } = collectVisumEntries(scopeMode);
    if (!entries.length) {
        alert('Belum ada daftar Visum dengan desa terisi untuk diekspor.');
        return;
    }

    entries.sort((a, b) => a.desa.localeCompare(b.desa, 'id') || a.tanggal.localeCompare(b.tanggal) || a.nama.localeCompare(b.nama, 'id'));
    const csvCell = (val) => '"' + String(val ?? '').replace(/"/g, '""') + '"';
    const lines = [
        ['Desa', 'Kecamatan', 'Nama Petugas', 'Peran', 'No ST Register', 'Tanggal Visum (Foto)', 'Sumber Desa'].map(csvCell).join(','),
        ...entries.map((it) => [
            it.desa,
            it.kecamatan,
            it.nama,
            it.role,
            it.nomor_st,
            it.tanggal,
            it.desa_source,
        ].map(csvCell).join(',')),
    ];

    const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `rekap_visum_kegiatan_${SURAT_TUGAS_ID}.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
}

async function previewPageAlokasiFile(input) {
    const file = input.files?.[0];
    const hint = document.getElementById('pvAlokasiHint');
    if (!file || !hint) return;
    hint.className = 'rounded-lg px-3 py-1.5 text-[11px] bg-sky-50 text-sky-800 border border-sky-200';
    hint.textContent = 'Membaca isi PDF alokasi...';
    hint.classList.remove('hidden');

    const fd = new FormData();
    fd.append('alokasi_pdf', file);
    try {
        const res = await fetch(PREVIEW_ALOKASI_URL, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'Accept': 'application/json',
            },
            body: fd,
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            hint.className = 'rounded-lg px-3 py-1.5 text-[11px] bg-rose-50 text-rose-800 border border-rose-200';
            hint.textContent = data.message || 'Format PDF alokasi tidak terbaca.';
            return;
        }
        hint.className = 'rounded-lg px-3 py-1.5 text-[11px] bg-emerald-100/70 text-emerald-900 border border-emerald-200 font-medium';
        hint.textContent = `✓ Terbaca ${data.rows_count} target SLS (${data.desa_count} desa). Klik "Impor Alokasi & Lengkapi Desa Preview" untuk menerapkan.`;
    } catch (_) {
        hint.className = 'rounded-lg px-3 py-1.5 text-[11px] bg-rose-50 text-rose-800 border border-rose-200';
        hint.textContent = 'Gagal membaca preview PDF alokasi.';
    }
}

function openLightbox(url, caption) {
    document.getElementById('lightboxImg').src = url;
    document.getElementById('lightboxCaption').textContent = caption || 'Preview Foto';
    document.getElementById('photoLightbox').classList.remove('hidden');
}

function toggleAllPreview(checked) {
    document.querySelectorAll('.preview-chk').forEach((c) => {
        if (!c.disabled) c.checked = checked;
    });
    refreshQuotaAndVisumUI();
}

function updatePreviewSelectedCount() {
    const count = document.querySelectorAll('.preview-chk:checked').length;
    const el = document.getElementById('selectedPreviewCount');
    if (el) el.textContent = count;
}

document.addEventListener('DOMContentLoaded', () => {
    autoSelectByQuota(false);
});

async function generateSelectedPreviews() {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const checked = Array.from(document.querySelectorAll('.preview-chk:checked'));
    if (!checked.length) {
        alert('Centang minimal satu calon laporan untuk digenerate.');
        return;
    }

    const items = [];
    for (const chk of checked) {
        const idx = Number(chk.dataset.idx);
        const g = PREVIEW_GROUPS[idx];
        const officerId = document.getElementById('pv_officer_' + idx)?.value;
        const tanggalTugas = document.getElementById('pv_tgl_' + idx)?.value;
        const desa = document.getElementById('pv_desa_' + idx)?.value?.trim();
        const kecamatan = document.getElementById('pv_kec_' + idx)?.value?.trim();
        const tujuan = document.getElementById('pv_tujuan_' + idx)?.value?.trim();
        const overrideEl = document.getElementById('pv_override_' + idx);

        if (!officerId || !tanggalTugas || !desa || !kecamatan) {
            alert(`Baris #${idx + 1} (${g?.sender_raw || '-'}) belum lengkap: pastikan Petugas, Tanggal, Desa, dan Kecamatan terisi.`);
            return;
        }

        items.push({
            officer_id: Number(officerId),
            allocation_id: g.allocation_id || null,
            tanggal_tugas: tanggalTugas,
            desa: desa,
            kecamatan: kecamatan,
            petugas_didampingi: g.petugas_didampingi || '',
            tujuan_tugas_custom: tujuan || '',
            geotag_temp_path: g.temp_path,
            override_conflict: overrideEl ? Boolean(overrideEl.checked) : false,
        });
    }

    const btn = document.getElementById('generateSelectedBtn');
    const origText = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = 'Sedang membuat file Word (.docx)...';

    try {
        const res = await fetch(BATCH_STORE_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                surat_tugas_id: SURAT_TUGAS_ID,
                tanggal_laporan_mode: document.getElementById('globalTglLaporanMode').value,
                tanggal_laporan: document.getElementById('globalCustomDate').value,
                items: items,
            }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            alert(data.message || 'Gagal membuat laporan DOCX.');
            return;
        }

        const banner = document.getElementById('generatedResultBanner');
        const summary = document.getElementById('generatedSummaryText');
        const linksEl = document.getElementById('generatedDownloadLinks');
        const zipForm = document.getElementById('generatedZipForm');
        const zipIds = document.getElementById('generatedZipIds');

        const created = data.created || [];
        const skipped = data.skipped || [];
        summary.textContent = `${created.length} file DOCX berhasil dibuat` + (skipped.length ? ` (${skipped.length} dilewati karena bentrok/error).` : '.');

        linksEl.innerHTML = created.map((c) => `
            <a href="${c.download_url}" class="px-3 py-1.5 rounded-lg bg-white border border-emerald-300 hover:bg-emerald-100 text-emerald-900 font-semibold">
                &#11015; ${c.nama} (${c.desa})
            </a>
        `).join('');

        zipIds.innerHTML = created.map((c) => `<input type="hidden" name="ids[]" value="${c.id}">`).join('');
        zipForm.classList.toggle('hidden', created.length === 0);
        banner.classList.remove('hidden');
        banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } catch (err) {
        alert('Terjadi kesalahan koneksi saat membuat DOCX.');
    } finally {
        btn.disabled = false;
        btn.innerHTML = origText;
        updatePreviewSelectedCount();
    }
}
</script>
@endsection
