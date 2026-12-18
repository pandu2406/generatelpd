@extends('layouts.app')

@section('title', 'Mode Kilat Input Foto & Generate LPD')

@section('content')
<div class="max-w-5xl mx-auto space-y-5">
    {{-- Instant Download Card after generating --}}
    @if (session('generated_report_id'))
        <div class="rounded-2xl border-2 border-emerald-400 bg-emerald-50 p-5 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-emerald-700">Laporan Word Siap!</div>
                <div class="text-base font-bold text-slate-900 mt-0.5">{{ session('generated_report_label') }}</div>
                <div class="text-xs text-slate-600 mt-0.5">File sudah diformat sesuai template resmi BPS beserta foto geotagging.</div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('reports.download', session('generated_report_id')) }}"
                   class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm shadow">
                    ⬇ Download Word (.docx)
                </a>
                <a href="{{ route('reports.index') }}"
                   class="px-4 py-2.5 rounded-xl bg-white border border-emerald-300 text-emerald-800 font-semibold text-sm hover:bg-emerald-100">
                    Lihat Kalender &amp; Rekap
                </a>
            </div>
        </div>
    @endif

    {{-- Header + Mode Switcher --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Buat Laporan Perjalanan Dinas Cepat</h1>
            <p class="text-sm text-slate-500">Cukup setor foto geotagging — tanggal, jam, desa, dan file Word otomatis terisi tanpa ribet.</p>
        </div>
        <div class="inline-flex flex-wrap rounded-xl bg-slate-200/80 p-1 text-xs font-semibold gap-1">
            <button type="button" id="tabBtnSingle" onclick="switchInputMode('single')"
                    class="px-3.5 py-2 rounded-lg bg-white text-slate-900 shadow-sm">
                Mode Kilat (1 Foto)
            </button>
            <button type="button" id="tabBtnBatch" onclick="switchInputMode('batch')"
                    class="px-3.5 py-2 rounded-lg text-slate-600 hover:text-slate-900">
                Mode Borongan (Banyak Foto)
            </button>
            <button type="button" id="tabBtnWa" onclick="switchInputMode('wa')"
                    class="px-3.5 py-2 rounded-lg text-slate-600 hover:text-slate-900">
                Import Export WA (.zip / _chat.txt)
            </button>
            <button type="button" id="tabBtnGdrive" onclick="switchInputMode('gdrive')"
                    class="px-3.5 py-2 rounded-lg text-slate-600 hover:text-slate-900">
                Sinkron Link GDrive
            </button>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- MODE 1: KILAT (1 FOTO -> 1 LAPORAN)                                   --}}
    {{-- ===================================================================== --}}
    <form id="lpdForm" method="POST" action="{{ route('reports.store') }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <input type="hidden" name="allocation_id" id="allocation_id" value="{{ old('allocation_id', $prefill['allocation_id'] ?? '') }}">
        <input type="hidden" name="geotag_temp_path" id="geotag_temp_path" value="{{ old('geotag_temp_path') }}">
        <input type="hidden" name="visum_temp_path" id="visum_temp_path" value="{{ old('visum_temp_path') }}">
        <input type="hidden" id="geotag_date_val" value="">
        <input type="hidden" id="visum_date_ocr_val" value="">
        <input type="hidden" id="geotag_sha256_val" value="">
        <input type="hidden" id="geotag_dhash_val" value="">
        <input type="hidden" id="geo_detected_desa_val" value="">
        <input type="hidden" id="geo_polygon_desa_val" value="">
        <input type="hidden" id="geotag_lat_val" value="">
        <input type="hidden" id="geotag_lon_val" value="">
        <input type="hidden" id="ocr_location_hint_val" value="">

        {{-- KOTAK 1: TARUH FOTO GEOTAGGING PALING ATAS --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-7 h-7 rounded-full bg-emerald-600 text-white text-xs font-bold flex items-center justify-center">1</span>
                    <div>
                        <h2 class="font-bold text-slate-900 text-sm">Upload Foto Geotagging (Timemark / GPS Camera) *</h2>
                        <p class="text-xs text-slate-500">Tanggal, jam, dan desa otomatis terbaca dari foto.</p>
                    </div>
                </div>
                <span id="geoSpinner" class="hidden text-xs text-emerald-700 font-semibold animate-pulse">Membaca foto...</span>
            </div>

            <label for="geotag_photo" id="singleDropZone"
                   class="flex flex-col items-center justify-center border-2 border-dashed border-emerald-300 hover:border-emerald-500 bg-emerald-50/40 hover:bg-emerald-50 rounded-xl p-6 cursor-pointer transition text-center">
                <div class="text-sm font-semibold text-emerald-800">Klik di sini untuk memilih Foto Geotagging, atau tarik file ke kotak ini</div>
                <div class="text-xs text-slate-500 mt-1">Mendukung foto langsung dari HP, foto WhatsApp, atau hasil scan PDF (JPG/PNG/PDF)</div>
                <input type="file" name="geotag_photo" id="geotag_photo" accept="image/*,.pdf" class="hidden">
            </label>

            <div id="geoResultBox" class="hidden rounded-xl bg-slate-50 border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-3 gap-4 items-start">
                <div class="space-y-1.5">
                    <img id="geoPreviewImg" src="" alt="Preview Geotag" class="w-full max-h-48 object-contain rounded-lg bg-white border border-slate-200">
                    <div class="text-[11px] text-slate-500 text-center" id="geoMetaResText">-</div>
                </div>
                <div class="md:col-span-2 space-y-2.5 text-xs">
                    <div class="flex flex-wrap gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200">
                            Hari &amp; Tanggal: <strong id="geoDateChip">-</strong>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900">
                            Jam Foto: <strong id="geoTimeChip">-</strong>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200">
                            Sumber: <strong id="geoAppText">-</strong>
                        </span>
                    </div>

                    <div class="bg-white rounded-lg border border-slate-200 p-2.5 space-y-1">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-slate-500">Wilayah Resmi: <strong id="geoRegionText" class="text-slate-900">-</strong></span>
                            <span id="geoMethodBadge" class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-semibold">-</span>
                        </div>
                        <div class="text-slate-500">Alamat di Watermark: <span id="geoRawHintText" class="text-slate-700">-</span></div>
                        <div class="text-slate-500 flex flex-wrap items-center gap-2">
                            <span>Koordinat GPS: <strong id="geoCoordText" class="text-slate-800">-</strong></span>
                            <a id="geoMapsLink" href="#" target="_blank" rel="noopener" class="hidden text-indigo-700 font-semibold hover:underline">Buka Peta ↗</a>
                        </div>
                        <div id="geoNotesRow" class="hidden text-slate-500">Catatan Foto (Notes): <strong id="geoNotesText" class="text-slate-800">-</strong></div>
                    </div>

                    <div class="bg-emerald-50/70 rounded-lg border border-emerald-200 p-2 text-[11px] text-emerald-900">
                        <span class="font-semibold">Estimasi Tabel Jadwal Otomatis:</span>
                        <span id="geoSchedulePreview">-</span>
                    </div>

                    <div id="geoDupWarning" class="hidden text-rose-700 font-semibold bg-rose-50 border border-rose-200 rounded-lg p-2"></div>
                </div>
            </div>
        </div>

        {{-- KOTAK 2: PILIH KEGIATAN & NAMA PETUGAS (PLUS SARAN OTOMATIS DARI DESA FOTO) --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
            <div class="flex items-center gap-2.5">
                <span class="w-7 h-7 rounded-full bg-emerald-600 text-white text-xs font-bold flex items-center justify-center">2</span>
                <div>
                    <h2 class="font-bold text-slate-900 text-sm">Siapa yang Turun &amp; Kegiatannya Apa?</h2>
                    <p class="text-xs text-slate-500">Ketik beberapa huruf nama untuk mencari cepat, atau klik saran dari alokasi desa.</p>
                </div>
            </div>

            {{-- Saran Petugas Otomatis dari Desa Foto --}}
            <div id="autoMatchBox" class="hidden rounded-xl bg-indigo-50 border border-indigo-200 p-3.5 space-y-2">
                <div class="text-xs font-bold text-indigo-900">Petugas yang Dialokasikan di Desa Ini (Klik 1x untuk isi otomatis):</div>
                <div id="autoMatchChips" class="flex flex-wrap gap-2"></div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kegiatan / Surat Tugas *</label>
                    <select name="surat_tugas_id" id="surat_tugas_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="">-- Pilih Kegiatan --</option>
                        @foreach($suratTugasList as $st)
                            <option value="{{ $st->id }}"
                                    data-kendala="{{ $st->default_kendala }}"
                                    data-tujuan="{{ $st->tujuan_tugas }}"
                                    data-tujuan-mitra="{{ $st->tujuan_tugas_mitra }}"
                                    data-pembebanan="{{ $st->pembebanan_pembiayaan }}"
                                    data-tgl-st="{{ $st->tanggal_st->format('d/m/Y') }}"
                                    data-range="{{ $st->tanggal_mulai->format('d/m/Y') }} s.d. {{ $st->tanggal_selesai->format('d/m/Y') }}"
                                    @selected(old('surat_tugas_id', $prefill['surat_tugas_id'] ?? '') == $st->id)>
                                {{ $st->nama_kegiatan }} ({{ $st->nomor_st }}) @if($st->allocations_count > 0) [{{ $st->allocations_count }} Alokasi] @endif
                            </option>
                        @endforeach
                    </select>
                    <div id="stRangeHint" class="text-[11px] text-slate-500 mt-1"></div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Anda / Mitra / PML *</label>
                    <input type="text" id="officerSearchInput" placeholder="Ketik nama untuk filter cepat (cth: pariha / pandu)..."
                           class="w-full rounded-t-lg border border-b-0 border-slate-300 px-3 py-1.5 text-xs bg-slate-50 focus:bg-white focus:outline-none">
                    <select name="officer_id" id="officer_id" required class="w-full rounded-b-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="">-- Pilih Nama Pegawai / Mitra --</option>
                        @foreach($officers as $off)
                            <option value="{{ $off->id }}" data-search="{{ strtolower($off->nama . ' ' . $off->tipe . ' ' . $off->identitas_nomor) }}"
                                    @selected(old('officer_id', $prefill['officer_id'] ?? '') == $off->id)>
                                {{ $off->nama }} ({{ strtoupper($off->tipe) }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-3 pt-1">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Turun *</label>
                    <input type="date" name="tanggal_tugas" id="tanggal_tugas" required value="{{ old('tanggal_tugas', $prefill['tanggal_tugas'] ?? '') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-semibold text-slate-700">Tanggal Laporan (Hlm 1)</label>
                        <div class="flex gap-1 text-[10px]">
                            <button type="button" onclick="setTglLaporanOffset(0)" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-indigo-100 text-slate-700">Sama</button>
                            <button type="button" onclick="setTglLaporanOffset(1)" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-indigo-100 text-slate-700">H+1</button>
                        </div>
                    </div>
                    <input type="date" name="tanggal_laporan" id="tanggal_laporan" value="{{ old('tanggal_laporan', now()->format('Y-m-d')) }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Desa / Kelurahan *</label>
                    <input type="text" name="desa" id="desa" required placeholder="Otomatis dari foto..." value="{{ old('desa', $prefill['desa'] ?? '') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kecamatan *</label>
                    <input type="text" name="kecamatan" id="kecamatan" required placeholder="Otomatis dari foto..." value="{{ old('kecamatan', $prefill['kecamatan'] ?? '') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>

            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-1.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="text-xs font-semibold text-slate-700">Uraian Kegiatan / Tujuan Tugas (Halaman 1 &amp; Resume)</label>
                    <span id="page1SummaryHint" class="text-[11px] text-slate-500">Pilih ST untuk melihat tanggal ST &amp; pembebanan</span>
                </div>
                <textarea name="tujuan_tugas_custom" id="tujuan_tugas_custom" rows="2"
                          placeholder="Otomatis terisi dari Surat Tugas (pegawai/mitra) — ubah di sini jika sub-kegiatan berbeda..."
                          class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs bg-white">{{ old('tujuan_tugas_custom', $prefill['tujuan_tugas_custom'] ?? '') }}</textarea>
            </div>
        </div>

        {{-- KOTAK 3: KONDISI LAPANGAN + OPSI LANJUTAN TERSEMBUNYI --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="w-7 h-7 rounded-full bg-emerald-600 text-white text-xs font-bold flex items-center justify-center">3</span>
                    <div>
                        <h2 class="font-bold text-slate-900 text-sm">Catatan Lapangan &amp; Buat Laporan</h2>
                        <p class="text-xs text-slate-500">Boleh langsung klik salah satu tombol kondisi di bawah (atau biarkan default).</p>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 text-xs">
                <button type="button" onclick="setKendala('kesulitan menemui beberapa responden karena sedang bekerja di kebun dari pagi hingga sore. Petugas melakukan kunjungan ulang serta penjadwalan melalui ketua RT setempat.')"
                        class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-emerald-100 hover:text-emerald-900 text-slate-700 font-medium">
                    Responden di Kebun
                </button>
                <button type="button" onclick="setKendala('akses jalan menuju lokasi cukup licin akibat hujan dan sinyal seluler lemah di beberapa titik. Petugas tetap menyelesaikan pendataan menggunakan mode offline aplikasi.')"
                        class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-emerald-100 hover:text-emerald-900 text-slate-700 font-medium">
                    Cuaca / Sinyal Lemah
                </button>
                <button type="button" onclick="setKendala('tidak ditemukan kendala berarti; kegiatan lapangan berjalan lancar dengan koordinasi baik bersama aparat desa dan responden setempat.')"
                        class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-emerald-100 hover:text-emerald-900 text-slate-700 font-medium">
                    Berjalan Lancar
                </button>
            </div>

            <textarea name="kendala" id="kendala" rows="2"
                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                      placeholder="Kosongkan untuk pakai kalimat standar kegiatan, atau klik tombol di atas...">{{ old('kendala') }}</textarea>

            {{-- Opsi Tambahan (Collapsed by default agar tidak membingungkan PML) --}}
            <div class="border-t border-slate-100 pt-3">
                <button type="button" onclick="document.getElementById('advancedBox').classList.toggle('hidden')"
                        class="text-xs font-semibold text-indigo-700 hover:underline">
                    ▸ Pengaturan Tambahan &amp; Upload Bukti Fisik Visum (Opsional — Tidak Wajib Diisi)
                </button>

                <div id="advancedBox" class="hidden mt-4 space-y-4 bg-slate-50 rounded-xl p-4 border border-slate-200">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Petugas yang Didampingi (Khusus PML)</label>
                            <input type="text" name="petugas_didampingi" id="petugas_didampingi" placeholder="cth: Sari Mustifah" value="{{ old('petugas_didampingi', $prefill['petugas_didampingi'] ?? '') }}"
                                   class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm bg-white">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Tanggal Keterangan Visum Fisik</label>
                            <input type="date" name="visum_date_input" id="visum_date_input" value="{{ old('visum_date_input') }}"
                                   class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm bg-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Foto Kertas Visum Fisik (Opsional untuk OCR cek tanggal)</label>
                            <input type="file" name="visum_photo" id="visum_photo" accept="image/*"
                                   class="block w-full text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-indigo-100 file:text-indigo-800 file:font-semibold">
                            <span id="visumSpinner" class="hidden text-xs text-indigo-700 animate-pulse">Membaca visum...</span>
                            <div id="visumResultBox" class="hidden mt-2 rounded-lg bg-white border border-slate-200 p-2.5 text-xs space-y-1">
                                <img id="visumPreviewImg" src="" class="w-full max-h-32 object-contain rounded">
                                <div>Tanggal &amp; Jam: <strong id="visumOcrDateText">-</strong></div>
                                <div>Lokasi: <strong id="visumRegionText">-</strong></div>
                                <div>Koordinat: <strong id="visumCoordText">-</strong></div>
                                <div id="visumDateChips" class="flex flex-wrap gap-1"></div>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <label class="block text-xs font-medium text-slate-700">Paragraf Resume Tambahan (Kosongkan = Auto)</label>
                            <input type="text" name="resume_custom" placeholder="Opsional" value="{{ old('resume_custom') }}"
                                   class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm bg-white">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700 pt-1">
                                <input type="checkbox" name="visum_fisik_diserahkan" value="1" @checked(old('visum_fisik_diserahkan')) class="rounded text-emerald-600">
                                <span>Bukti fisik kertas visum sudah diserahkan ke kantor</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Live Anti-Conflict Validation Panel --}}
        <div id="validationPanel" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between">
                <div class="text-xs font-bold uppercase tracking-wide text-slate-700">Cek Otomatis Anti-Tabrakan Tanggal &amp; Wilayah</div>
                <span id="validationBadge" class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">Menunggu Foto</span>
            </div>
            <ul id="validationList" class="mt-2 text-xs space-y-1 text-slate-600"></ul>
            <div id="overrideBox" class="hidden mt-3 pt-3 border-t border-rose-200">
                <label class="inline-flex items-center gap-2 text-xs text-rose-800 font-semibold">
                    <input type="checkbox" name="override_conflict" value="1" class="rounded text-rose-600">
                    <span>Saya Admin: tetap simpan laporan ini meskipun ada tabrakan (Override)</span>
                </label>
            </div>
        </div>

        <button type="submit" id="submitBtn"
                class="w-full py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-base shadow-md transition">
            Buat Laporan Word (.docx) Sekarang
        </button>
    </form>

    {{-- ===================================================================== --}}
    {{-- MODE 2: BORONGAN (BANYAK FOTO SEKALIGUS DARI WA -> 1 ZIP)             --}}
    {{-- ===================================================================== --}}
    <div id="batchContainer" class="hidden space-y-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">1. Pilih Kegiatan / Surat Tugas untuk Semua Foto *</label>
                    <select id="batch_st_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="">-- Pilih Kegiatan --</option>
                        @foreach($suratTugasList as $st)
                            <option value="{{ $st->id }}" @selected(($prefill['surat_tugas_id'] ?? '') == $st->id)>{{ $st->nama_kegiatan }} ({{ $st->nomor_st }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">2. Pilih Banyak Foto / PDF Geotagging Sekaligus *</label>
                    <input type="file" id="batchPhotoInput" multiple accept="image/*,.pdf"
                           class="block w-full text-sm text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-indigo-600 file:text-white file:font-semibold hover:file:bg-indigo-500">
                </div>
            </div>

            <div id="batchProgressBar" class="hidden text-xs font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-lg px-3 py-2"></div>
        </div>

        <div id="batchTableWrap" class="hidden bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <div class="text-sm font-bold text-slate-800">Daftar Foto Siap Digenerate (<span id="batchCount">0</span>)</div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <select id="batch_tgl_mode" onchange="toggleCustomDateInput('batch_tgl_mode', 'batch_tgl_custom')" class="rounded-lg border border-slate-300 px-2 py-1.5 bg-white">
                        <option value="h_plus_1">Tgl Lapor: H+1 Tgl Tugas</option>
                        <option value="same_as_tugas">Tgl Lapor: Sama dg Tgl Tugas</option>
                        <option value="custom">Tgl Lapor: Tanggal Tetap...</option>
                        <option value="today">Tgl Lapor: Hari Ini</option>
                    </select>
                    <input type="date" id="batch_tgl_custom" value="{{ now()->format('Y-m-d') }}" class="hidden rounded-lg border border-slate-300 px-2 py-1 bg-white">
                    <input type="text" id="batch_tujuan_global" placeholder="Uraian kegiatan Halaman 1 (kosong = sesuai ST)" class="w-60 rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                    <button type="button" onclick="submitBatchReports()" id="batchSubmitBtn"
                            class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow">
                        Generate Semua Laporan &amp; Siapkan ZIP
                    </button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs divide-y divide-slate-200">
                    <thead class="bg-slate-50 text-slate-600 uppercase">
                        <tr>
                            <th class="px-3 py-2 text-left">Foto</th>
                            <th class="px-3 py-2 text-left">Tanggal &amp; Jam</th>
                            <th class="px-3 py-2 text-left">Desa &amp; Kecamatan</th>
                            <th class="px-3 py-2 text-left">Petugas (Pegawai/Mitra)</th>
                            <th class="px-3 py-2 text-left">Status</th>
                            <th class="px-3 py-2 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="batchTableBody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div id="batchResultBox" class="hidden rounded-2xl border-2 border-emerald-400 bg-emerald-50 p-5 space-y-3"></div>
    </div>

    {{-- ===================================================================== --}}
    {{-- MODE 3: IMPORT EXPORT CHAT WA (.ZIP / _chat.txt + MEDIA CAMPURAN)     --}}
    {{-- ===================================================================== --}}
    <div id="waContainer" class="hidden space-y-4">
        <div class="bg-white rounded-2xl border border-indigo-200 shadow-sm p-5 space-y-4">
            <div class="rounded-xl bg-indigo-50 border border-indigo-200 p-3.5 text-xs text-indigo-950 space-y-1">
                <div class="font-bold">Cara Paling Cepat (Tanpa Memilah Foto Satu per Satu di Grup WA):</div>
                <div>1. Di Grup WA kegiatan, pilih <strong>Ekspor Chat → Sertakan Media</strong>.</div>
                <div>2. Langsung unggah file <strong>.zip</strong>-nya di bawah (atau blok file <strong>_chat.txt + semua foto campur-aduk</strong> sekaligus).</div>
                <div>3. Sistem otomatis <strong>membuang screenshot FASIH/Excel</strong>, mengenali <strong>Mitra dari No. HP Spaneng</strong> di <code>_chat.txt</code>, dan <strong>menggabungkan foto-foto dari kunjungan yang sama</strong> menjadi 1 laporan siap cetak!</div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">1. Kegiatan / Surat Tugas *</label>
                    <select id="wa_st_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="">-- Pilih Kegiatan --</option>
                        @foreach($suratTugasList as $st)
                            <option value="{{ $st->id }}" @selected(($prefill['surat_tugas_id'] ?? '') == $st->id)>{{ $st->nama_kegiatan }} ({{ $st->nomor_st }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">2A. Upload File ZIP Export WA</label>
                    <input type="file" id="waZipInput" accept=".zip"
                           class="block w-full text-xs text-slate-600 file:mr-2 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:text-white file:font-semibold hover:file:bg-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">2B. Atau Pilih _chat.txt + Foto/PDF Sekaligus</label>
                    <input type="file" id="waFilesInput" multiple accept=".txt,image/*,.pdf"
                           class="block w-full text-xs text-slate-600 file:mr-2 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-slate-800 file:text-white file:font-semibold hover:file:bg-slate-700">
                </div>
            </div>

            <button type="button" onclick="processWaExport()" id="waProcessBtn"
                    class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-sm shadow">
                Proses Paket Export WA (Auto-Filter Screenshot + Auto-Match Spaneng + Grouping)
            </button>
            <div id="waStatusBanner" class="hidden text-xs font-semibold rounded-lg px-3 py-2"></div>
        </div>

        <div id="waResultsSection" class="hidden space-y-4">
            <div id="waStatsBar" class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs"></div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <div class="text-sm font-bold text-slate-800">Kandidat Laporan Hasil Pengelompokan (<span id="waGroupCount">0</span>)</div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <select id="wa_tgl_mode" onchange="toggleCustomDateInput('wa_tgl_mode', 'wa_tgl_custom')" class="rounded-lg border border-slate-300 px-2 py-1.5 bg-white">
                            <option value="h_plus_1">Tgl Lapor: H+1 Tgl Tugas</option>
                            <option value="same_as_tugas">Tgl Lapor: Sama dg Tgl Tugas</option>
                            <option value="custom">Tgl Lapor: Tanggal Tetap...</option>
                            <option value="today">Tgl Lapor: Hari Ini</option>
                        </select>
                        <input type="date" id="wa_tgl_custom" value="{{ now()->format('Y-m-d') }}" class="hidden rounded-lg border border-slate-300 px-2 py-1 bg-white">
                        <input type="text" id="wa_tujuan_global" placeholder="Uraian kegiatan Hlm 1 (kosong = sesuai ST)" class="w-56 rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                        <button type="button" onclick="submitWaBatchReports()" id="waGenerateBtn"
                                class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow">
                            Generate Semua Laporan &amp; Download ZIP
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs divide-y divide-slate-200">
                        <thead class="bg-slate-50 text-slate-600 uppercase">
                            <tr>
                                <th class="px-3 py-2 text-left">Foto Utama</th>
                                <th class="px-3 py-2 text-left">Petugas (Auto-Match WA)</th>
                                <th class="px-3 py-2 text-left">Tanggal &amp; Jam</th>
                                <th class="px-3 py-2 text-left">Desa &amp; Kecamatan</th>
                                <th class="px-3 py-2 text-left">Status Anti-Tabrakan</th>
                                <th class="px-3 py-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="waGroupsBody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>

            <div id="waIgnoredBox" class="hidden bg-white rounded-2xl border border-amber-200 shadow-sm p-4 space-y-2">
                <button type="button" onclick="document.getElementById('waIgnoredGrid').classList.toggle('hidden')"
                        class="text-xs font-bold text-amber-800 hover:underline">
                    ▸ Lihat Foto yang Diabaikan Otomatis (Screenshot FASIH/Excel/Non-Geotag: <span id="waIgnoredCount">0</span>)
                </button>
                <div id="waIgnoredGrid" class="hidden grid grid-cols-2 md:grid-cols-4 gap-3 pt-2"></div>
            </div>

            <div id="waFinalResultBox" class="hidden rounded-2xl border-2 border-emerald-400 bg-emerald-50 p-5 space-y-3"></div>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- MODE 4: SINKRON LINK GOOGLE DRIVE (FOLDER DOKUMENTASI PETUGAS)        --}}
    {{-- ===================================================================== --}}
    <div id="gdriveContainer" class="hidden space-y-4">
        <div class="bg-white rounded-2xl border border-sky-200 shadow-sm p-5 space-y-4">
            <div class="rounded-xl bg-sky-50 border border-sky-200 p-3.5 text-xs text-sky-950 space-y-1">
                <div class="font-bold">Sinkron Otomatis Folder Google Drive Kegiatan:</div>
                <div>1. Buat 1 folder Google Drive kegiatan (akses <strong>Anyone with the link / Viewer</strong>) lalu bagikan link-nya ke mitra/petugas.</div>
                <div>2. Petugas cukup upload foto geotagging ke folder tersebut (atau ke dalam subfolder bernama nama petugas, cth: <code>/Pariha/</code>).</div>
                <div>3. Tempel link folder di bawah (atau pilih Surat Tugas yang sudah terhubung), sistem otomatis mengunduh foto baru, membuang screenshot, mencocokkan petugas, dan mengelompokkan menjadi siap cetak DOCX!</div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">1. Kegiatan / Surat Tugas *</label>
                    <select id="gdrive_st_id" onchange="onSelectGdriveSt()" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                        <option value="" data-gdrive="">-- Pilih Kegiatan --</option>
                        @foreach($suratTugasList as $st)
                            <option value="{{ $st->id }}" data-gdrive="{{ $st->gdrive_folder_url }}" @selected(($prefill['surat_tugas_id'] ?? '') == $st->id)>{{ $st->nama_kegiatan }} ({{ $st->nomor_st }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">2. Link Folder Google Drive *</label>
                    <input type="url" id="gdriveUrlInput" placeholder="https://drive.google.com/drive/folders/..."
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                </div>
            </div>

            <button type="button" onclick="processGdriveSync()" id="gdriveProcessBtn"
                    class="w-full py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-bold text-sm shadow">
                Sinkron &amp; Pindai Foto Google Drive (Auto-Filter Screenshot + Auto-Match + Grouping)
            </button>
            <div id="gdriveStatusBanner" class="hidden text-xs font-semibold rounded-lg px-3 py-2"></div>
        </div>

        <div id="gdriveResultsSection" class="hidden space-y-4">
            <div id="gdriveStatsBar" class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs"></div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <div class="text-sm font-bold text-slate-800">Kandidat Laporan dari Google Drive (<span id="gdriveGroupCount">0</span>)</div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <select id="gdrive_tgl_mode" onchange="toggleCustomDateInput('gdrive_tgl_mode', 'gdrive_tgl_custom')" class="rounded-lg border border-slate-300 px-2 py-1.5 bg-white">
                            <option value="h_plus_1">Tgl Lapor: H+1 Tgl Tugas</option>
                            <option value="same_as_tugas">Tgl Lapor: Sama dg Tgl Tugas</option>
                            <option value="custom">Tgl Lapor: Tanggal Tetap...</option>
                            <option value="today">Tgl Lapor: Hari Ini</option>
                        </select>
                        <input type="date" id="gdrive_tgl_custom" value="{{ now()->format('Y-m-d') }}" class="hidden rounded-lg border border-slate-300 px-2 py-1 bg-white">
                        <input type="text" id="gdrive_tujuan_global" placeholder="Uraian kegiatan Hlm 1 (kosong = sesuai ST)" class="w-56 rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                        <button type="button" onclick="submitGroupedBatch('gdrive')" id="gdriveGenerateBtn"
                                class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow">
                            Generate Semua Laporan &amp; Download ZIP
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs divide-y divide-slate-200">
                        <thead class="bg-slate-50 text-slate-600 uppercase">
                            <tr>
                                <th class="px-3 py-2 text-left">Foto Utama</th>
                                <th class="px-3 py-2 text-left">Petugas (Auto-Match Folder/Alokasi)</th>
                                <th class="px-3 py-2 text-left">Tanggal &amp; Jam</th>
                                <th class="px-3 py-2 text-left">Desa &amp; Kecamatan</th>
                                <th class="px-3 py-2 text-left">Status Anti-Tabrakan</th>
                                <th class="px-3 py-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="gdriveGroupsBody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>

            <div id="gdriveIgnoredBox" class="hidden bg-white rounded-2xl border border-amber-200 shadow-sm p-4 space-y-2">
                <button type="button" onclick="document.getElementById('gdriveIgnoredGrid').classList.toggle('hidden')"
                        class="text-xs font-bold text-amber-800 hover:underline">
                    ▸ Lihat Foto yang Diabaikan Otomatis (Screenshot FASIH/Excel/Non-Geotag: <span id="gdriveIgnoredCount">0</span>)
                </button>
                <div id="gdriveIgnoredGrid" class="hidden grid grid-cols-2 md:grid-cols-4 gap-3 pt-2"></div>
            </div>

            <div id="gdriveFinalResultBox" class="hidden rounded-2xl border-2 border-emerald-400 bg-emerald-50 p-5 space-y-3"></div>
        </div>
    </div>
</div>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const officersData = @json($officers->map(fn($o) => ['id' => $o->id, 'nama' => $o->nama, 'tipe' => strtoupper($o->tipe)]));

function toggleCustomDateInput(modeElId, dateElId) {
    const mode = document.getElementById(modeElId).value;
    document.getElementById(dateElId).classList.toggle('hidden', mode !== 'custom');
}

function setTglLaporanOffset(days) {
    const base = document.getElementById('tanggal_tugas').value;
    if (!base) return;
    const d = new Date(base + 'T00:00:00');
    d.setDate(d.getDate() + days);
    document.getElementById('tanggal_laporan').value = d.toISOString().slice(0, 10);
    runLiveCheck();
}

function syncDefaultTujuanFromSelection() {
    const stSel = document.getElementById('surat_tugas_id');
    const stOpt = stSel.options[stSel.selectedIndex];
    const offSel = document.getElementById('officer_id');
    const offText = (offSel.options[offSel.selectedIndex]?.text || '').toLowerCase();
    const isMitra = offText.includes('(mitra)');
    const tujuan = (isMitra && stOpt?.getAttribute('data-tujuan-mitra'))
        ? stOpt.getAttribute('data-tujuan-mitra')
        : (stOpt?.getAttribute('data-tujuan') || '');
    const tujuanEl = document.getElementById('tujuan_tugas_custom');
    if (tujuanEl && (!tujuanEl.dataset.userEdited || !tujuanEl.value.trim())) {
        tujuanEl.value = tujuan;
    }
    const tglSt = stOpt?.getAttribute('data-tgl-st') || '-';
    const pembebanan = stOpt?.getAttribute('data-pembebanan') || 'Belum diisi';
    const hintEl = document.getElementById('page1SummaryHint');
    if (hintEl && stOpt?.value) {
        hintEl.textContent = `Tgl ST: ${tglSt} • Pembebanan: ${pembebanan}`;
    }
}

function switchInputMode(mode) {
    document.getElementById('lpdForm').classList.toggle('hidden', mode !== 'single');
    document.getElementById('batchContainer').classList.toggle('hidden', mode !== 'batch');
    document.getElementById('waContainer').classList.toggle('hidden', mode !== 'wa');
    document.getElementById('gdriveContainer').classList.toggle('hidden', mode !== 'gdrive');

    const active = 'px-3.5 py-2 rounded-lg bg-white text-slate-900 shadow-sm';
    const inactive = 'px-3.5 py-2 rounded-lg text-slate-600 hover:text-slate-900';
    document.getElementById('tabBtnSingle').className = mode === 'single' ? active : inactive;
    document.getElementById('tabBtnBatch').className = mode === 'batch' ? active : inactive;
    document.getElementById('tabBtnWa').className = mode === 'wa' ? active : inactive;
    document.getElementById('tabBtnGdrive').className = mode === 'gdrive' ? active : inactive;
}

function setKendala(txt) {
    document.getElementById('kendala').value = txt;
}

// Fast Officer Search Filter
document.getElementById('officerSearchInput').addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    const sel = document.getElementById('officer_id');
    let firstMatch = null;
    Array.from(sel.options).forEach((opt, idx) => {
        if (idx === 0) return;
        const hay = opt.getAttribute('data-search') || opt.textContent.toLowerCase();
        const show = q === '' || hay.includes(q);
        opt.hidden = !show;
        if (show && !firstMatch) firstMatch = opt;
    });
    if (q !== '' && firstMatch && sel.selectedOptions[0]?.hidden) {
        sel.value = firstMatch.value;
        runLiveCheck();
    }
});

// Drag & Drop support for single photo zone
const dropZone = document.getElementById('singleDropZone');
['dragover', 'dragenter'].forEach(ev => dropZone.addEventListener(ev, e => {
    e.preventDefault();
    dropZone.classList.add('bg-emerald-100', 'border-emerald-600');
}));
['dragleave', 'drop'].forEach(ev => dropZone.addEventListener(ev, e => {
    e.preventDefault();
    dropZone.classList.remove('bg-emerald-100', 'border-emerald-600');
}));
dropZone.addEventListener('drop', e => {
    if (e.dataTransfer.files.length) {
        const input = document.getElementById('geotag_photo');
        input.files = e.dataTransfer.files;
        input.dispatchEvent(new Event('change'));
    }
});

async function matchAllocationByDesa(desa) {
    const box = document.getElementById('autoMatchBox');
    const chips = document.getElementById('autoMatchChips');
    if (!desa) {
        box.classList.add('hidden');
        return;
    }
    const stId = document.getElementById('surat_tugas_id').value || '';
    try {
        const res = await fetch(`{{ route('reports.match-allocation') }}?desa=${encodeURIComponent(desa)}&surat_tugas_id=${encodeURIComponent(stId)}`);
        const data = await res.json();
        chips.innerHTML = '';
        if (!data.matches || data.matches.length === 0) {
            box.classList.add('hidden');
            return;
        }
        data.matches.slice(0, 6).forEach(al => {
            if (al.ppl_officer_id) {
                const b1 = document.createElement('button');
                b1.type = 'button';
                b1.className = 'px-3 py-1.5 rounded-lg bg-white hover:bg-indigo-600 hover:text-white border border-indigo-300 text-xs font-semibold text-indigo-900 transition shadow-sm';
                b1.textContent = `${al.ppl_name} (PPL • ${al.kegiatan || 'Kegiatan'})`;
                b1.onclick = () => applyAllocationSuggestion(al, 'ppl');
                chips.appendChild(b1);
            }
            if (al.pml_officer_id) {
                const b2 = document.createElement('button');
                b2.type = 'button';
                b2.className = 'px-3 py-1.5 rounded-lg bg-white hover:bg-emerald-600 hover:text-white border border-emerald-300 text-xs font-semibold text-emerald-900 transition shadow-sm';
                b2.textContent = `${al.pml_name} (PML • dampingi ${al.ppl_name})`;
                b2.onclick = () => applyAllocationSuggestion(al, 'pml');
                chips.appendChild(b2);
            }
        });
        box.classList.remove('hidden');
    } catch (_) {
        box.classList.add('hidden');
    }
}

function applyAllocationSuggestion(al, role) {
    document.getElementById('allocation_id').value = al.id;
    document.getElementById('surat_tugas_id').value = al.surat_tugas_id;
    document.getElementById('officer_id').value = role === 'pml' ? al.pml_officer_id : al.ppl_officer_id;
    document.getElementById('desa').value = al.nm_desa;
    document.getElementById('kecamatan').value = al.nm_kec;
    document.getElementById('petugas_didampingi').value = role === 'pml' ? (al.ppl_name || '') : '';
    document.getElementById('surat_tugas_id').dispatchEvent(new Event('change'));
}

document.getElementById('surat_tugas_id').addEventListener('change', function () {
    const opt = this.options[this.selectedIndex];
    const defKendala = opt?.getAttribute('data-kendala') || '';
    const range = opt?.getAttribute('data-range') || '';
    document.getElementById('stRangeHint').textContent = range ? 'Masa berlaku ST: ' + range : '';
    const kendalaEl = document.getElementById('kendala');
    if (!kendalaEl.value.trim() && defKendala) {
        kendalaEl.value = defKendala;
    }
    syncDefaultTujuanFromSelection();
    runLiveCheck();
});

document.getElementById('tujuan_tugas_custom').addEventListener('input', function () {
    this.dataset.userEdited = this.value.trim() ? '1' : '';
});
document.getElementById('officer_id').addEventListener('change', syncDefaultTujuanFromSelection);

document.getElementById('geotag_photo').addEventListener('change', async function () {
    if (!this.files.length) return;
    const spinner = document.getElementById('geoSpinner');
    spinner.classList.remove('hidden');

    const fd = new FormData();
    fd.append('photo', this.files[0]);

    try {
        const res = await fetch("{{ route('reports.analyze-photo') }}", {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            body: fd
        });
        const data = await res.json();
        if (!data.ok) {
            alert(data.message || 'Gagal membaca foto');
            return;
        }

        const a = data.analysis;
        document.getElementById('geotag_temp_path').value = data.temp_path;
        document.getElementById('geotag_date_val').value = a.best_date || '';
        document.getElementById('geotag_sha256_val').value = a.sha256 || '';
        document.getElementById('geotag_dhash_val').value = a.dhash || '';
        document.getElementById('geotag_lat_val').value = a.best_lat ?? '';
        document.getElementById('geotag_lon_val').value = a.best_lon ?? '';
        document.getElementById('geo_polygon_desa_val').value = a.geo_match?.nama_desa || '';
        document.getElementById('ocr_location_hint_val').value = a.ocr?.location_hint || '';

        document.getElementById('geoPreviewImg').src = data.preview_url;
        document.getElementById('geoMetaResText').textContent = `${a.width}×${a.height} px • SHA256: ${(a.sha256 || '').slice(0, 10)}…`;
        document.getElementById('geoAppText').textContent = (a.ocr?.app_detected || 'Kamera') + (a.date_source ? ` (${a.date_source})` : '');
        document.getElementById('geoDateChip').textContent = a.tanggal_hari_indo || a.best_date || 'Tidak terbaca';
        document.getElementById('geoTimeChip').textContent = a.best_time ? `${a.best_time} WIB` : 'Tidak terbaca';
        document.getElementById('geoCoordText').textContent = (a.best_lat && a.best_lon) ? `${a.best_lat.toFixed(6)}, ${a.best_lon.toFixed(6)}` : 'Tidak terbaca';
        document.getElementById('geoMethodBadge').textContent = a.detection_method || 'OCR';
        document.getElementById('geoRawHintText').textContent = a.ocr?.location_hint || '-';

        const mapsLink = document.getElementById('geoMapsLink');
        if (a.google_maps_url) {
            mapsLink.href = a.google_maps_url;
            mapsLink.classList.remove('hidden');
        } else {
            mapsLink.classList.add('hidden');
        }

        const notesRow = document.getElementById('geoNotesRow');
        if (a.notes) {
            document.getElementById('geoNotesText').textContent = a.notes;
            notesRow.classList.remove('hidden');
        } else {
            notesRow.classList.add('hidden');
        }

        if (a.schedule_preview) {
            const sp = a.schedule_preview;
            document.getElementById('geoSchedulePreview').textContent =
                `Berangkat ${sp.berangkat} | Lapor ${sp.lapor} | Lapangan ${sp.kegiatan} | Kembali ${sp.kembali}`;
        }

        let detectedDesa = '';
        if (a.resolved_desa) {
            detectedDesa = a.resolved_desa;
            document.getElementById('geo_detected_desa_val').value = a.geo_match?.nama_desa || a.resolved_desa;
            document.getElementById('geoRegionText').textContent = a.clean_location || `${a.resolved_desa}, Kec. ${a.resolved_kecamatan || '-'}`;
            document.getElementById('desa').value = a.resolved_desa;
            if (a.resolved_kecamatan) document.getElementById('kecamatan').value = a.resolved_kecamatan;
        } else if (a.geo_match && a.geo_match.nama_desa) {
            detectedDesa = a.geo_match.nama_desa;
            document.getElementById('geo_detected_desa_val').value = detectedDesa;
            document.getElementById('geoRegionText').textContent = a.clean_location || `${a.geo_match.nama_desa}, Kec. ${a.geo_match.nama_kecamatan || '-'}`;
            document.getElementById('desa').value = a.geo_match.nama_desa;
            if (a.geo_match.nama_kecamatan) document.getElementById('kecamatan').value = a.geo_match.nama_kecamatan;
        } else {
            document.getElementById('geo_detected_desa_val').value = '';
            document.getElementById('geoRegionText').textContent = a.clean_location || a.ocr?.location_hint || 'Silakan ketik desa & kecamatan';
            if (a.ocr?.location_hint) {
                const segs = a.ocr.location_hint.split(',').map(s => s.trim());
                if (segs.length >= 2) {
                    detectedDesa = segs[0].replace(/^Desa\s+/i, '');
                    document.getElementById('desa').value = detectedDesa;
                    document.getElementById('kecamatan').value = segs[1].replace(/^Kec(\.|amatan)?\s+/i, '');
                }
            }
        }

        if (a.best_date) {
            document.getElementById('tanggal_tugas').value = a.best_date;
            if (!document.getElementById('visum_date_input').value) {
                document.getElementById('visum_date_input').value = a.best_date;
            }
        }

        const dupBox = document.getElementById('geoDupWarning');
        if (data.duplicate_report) {
            dupBox.textContent = `DUPLIKAT: Foto ini sudah dipakai oleh ${data.duplicate_report.officer} di Desa ${data.duplicate_report.desa} (${data.duplicate_report.tanggal})!`;
            dupBox.classList.remove('hidden');
        } else {
            dupBox.classList.add('hidden');
        }

        document.getElementById('geoResultBox').classList.remove('hidden');
        await matchAllocationByDesa(document.getElementById('desa').value || detectedDesa);
        runLiveCheck();
    } catch (err) {
        alert('Terjadi kesalahan memproses foto geotagging.');
    } finally {
        spinner.classList.add('hidden');
    }
});

document.getElementById('visum_photo').addEventListener('change', async function () {
    if (!this.files.length) return;
    const spinner = document.getElementById('visumSpinner');
    spinner.classList.remove('hidden');

    const fd = new FormData();
    fd.append('photo', this.files[0]);

    try {
        const res = await fetch("{{ route('reports.analyze-visum') }}", {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            body: fd
        });
        const data = await res.json();
        if (!data.ok) return;

        const a = data.analysis;
        document.getElementById('visum_temp_path').value = data.temp_path;
        document.getElementById('visum_date_ocr_val').value = a.primary_date || '';
        document.getElementById('visumPreviewImg').src = data.preview_url;
        document.getElementById('visumOcrDateText').textContent = (a.primary_date || 'Tidak terbaca') + (a.best_time ? ' jam ' + a.best_time : '');
        document.getElementById('visumCoordText').textContent = (a.best_lat && a.best_lon) ? `${a.best_lat.toFixed(6)}, ${a.best_lon.toFixed(6)}` : '-';
        document.getElementById('visumRegionText').textContent = a.clean_location || a.geo_match?.nama_desa || a.location_hint || '-';

        if (a.primary_date) document.getElementById('visum_date_input').value = a.primary_date;
        document.getElementById('visumResultBox').classList.remove('hidden');
        runLiveCheck();
    } finally {
        spinner.classList.add('hidden');
    }
});

['officer_id', 'tanggal_tugas', 'tanggal_laporan', 'desa', 'visum_date_input'].forEach(id => {
    document.getElementById(id).addEventListener('change', runLiveCheck);
});

async function runLiveCheck() {
    const tglTugas = document.getElementById('tanggal_tugas').value;
    const visumDate = document.getElementById('visum_date_input').value || tglTugas;
    const payload = {
        officer_id: document.getElementById('officer_id').value,
        surat_tugas_id: document.getElementById('surat_tugas_id').value,
        tanggal_tugas: tglTugas,
        tanggal_laporan: document.getElementById('tanggal_laporan').value,
        desa: document.getElementById('desa').value,
        geotag_date: document.getElementById('geotag_date_val').value,
        visum_date_input: visumDate,
        visum_date_ocr: document.getElementById('visum_date_ocr_val').value,
        geotag_sha256: document.getElementById('geotag_sha256_val').value,
        geotag_dhash: document.getElementById('geotag_dhash_val').value,
        geotag_lat: document.getElementById('geotag_lat_val').value,
        geotag_lon: document.getElementById('geotag_lon_val').value,
        geo_detected_desa: document.getElementById('geo_detected_desa_val').value,
        geo_polygon_desa: document.getElementById('geo_polygon_desa_val').value,
        ocr_location_hint: document.getElementById('ocr_location_hint_val').value,
    };

    const res = await fetch("{{ route('reports.check-conflicts') }}", {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(payload)
    });
    const data = await res.json();

    const panel = document.getElementById('validationPanel');
    const badge = document.getElementById('validationBadge');
    const list = document.getElementById('validationList');
    const overrideBox = document.getElementById('overrideBox');

    list.innerHTML = '';
    panel.className = 'rounded-xl border p-4 shadow-sm ';

    if (data.status === 'conflict') {
        panel.className += 'border-rose-300 bg-rose-50';
        badge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-600 text-white';
        badge.textContent = 'TABRAKAN TERDETEKSI';
        overrideBox.classList.remove('hidden');
    } else if (data.status === 'warning') {
        panel.className += 'border-amber-300 bg-amber-50';
        badge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-500 text-white';
        badge.textContent = 'PERINGATAN';
        overrideBox.classList.add('hidden');
    } else {
        panel.className += 'border-emerald-300 bg-emerald-50';
        badge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-600 text-white';
        badge.textContent = 'AMAN — SIAP GENERATE';
        overrideBox.classList.add('hidden');
    }

    if (!data.notes || data.notes.length === 0) {
        const li = document.createElement('li');
        li.textContent = 'Tanggal foto, jadwal petugas, dan wilayah aman tanpa tabrakan.';
        li.className = 'text-emerald-800 font-medium';
        list.appendChild(li);
    } else {
        data.notes.forEach(n => {
            const li = document.createElement('li');
            li.textContent = n.message;
            li.className = n.level === 'conflict' ? 'text-rose-800 font-semibold' : 'text-amber-800 font-medium';
            list.appendChild(li);
        });
    }
}

// =====================================================================
// MODE BORONGAN (BATCH MULTI-FOTO WA)
// =====================================================================
let batchItems = [];

document.getElementById('batchPhotoInput').addEventListener('change', async function () {
    const files = Array.from(this.files || []);
    if (!files.length) return;

    const bar = document.getElementById('batchProgressBar');
    bar.classList.remove('hidden');
    document.getElementById('batchTableWrap').classList.remove('hidden');

    const stId = document.getElementById('batch_st_id').value || '';

    for (let i = 0; i < files.length; i++) {
        bar.textContent = `Memindai foto ${i + 1} dari ${files.length} dengan Rust OCR/EXIF...`;
        const fd = new FormData();
        fd.append('photo', files[i]);
        try {
            const res = await fetch("{{ route('reports.analyze-photo') }}", {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf },
                body: fd
            });
            const data = await res.json();
            if (!data.ok) continue;

            const a = data.analysis;
            let desa = a.resolved_desa || a.geo_match?.nama_desa || '';
            let kec = a.resolved_kecamatan || a.geo_match?.nama_kecamatan || '';
            if (!desa && a.ocr?.location_hint) {
                const segs = a.ocr.location_hint.split(',').map(s => s.trim());
                if (segs.length >= 2) {
                    desa = segs[0].replace(/^Desa\s+/i, '');
                    kec = segs[1].replace(/^Kec(\.|amatan)?\s+/i, '');
                }
            }

            let suggestedOfficerId = '';
            let suggestedAllocId = '';
            let suggestedDidampingi = '';
            if (desa) {
                const mRes = await fetch(`{{ route('reports.match-allocation') }}?desa=${encodeURIComponent(desa)}&surat_tugas_id=${encodeURIComponent(stId)}`);
                const mData = await mRes.json();
                if (mData.matches && mData.matches.length > 0) {
                    const al = mData.matches[0];
                    suggestedAllocId = al.id;
                    suggestedOfficerId = al.ppl_officer_id || al.pml_officer_id || '';
                }
            }

            batchItems.push({
                preview: data.preview_url,
                temp_path: data.temp_path,
                tanggal: a.best_date || new Date().toISOString().slice(0, 10),
                jam: a.best_time || '-',
                desa: desa,
                kecamatan: kec,
                officer_id: suggestedOfficerId,
                allocation_id: suggestedAllocId,
                petugas_didampingi: suggestedDidampingi,
                dup: data.duplicate_report,
            });
            renderBatchTable();
        } catch (_) {}
    }
    bar.textContent = `Selesai memindai ${files.length} foto. Periksa nama petugas lalu klik "Generate Semua Laporan".`;
});

function renderBatchTable() {
    const tbody = document.getElementById('batchTableBody');
    document.getElementById('batchCount').textContent = batchItems.length;
    tbody.innerHTML = '';

    batchItems.forEach((item, idx) => {
        const tr = document.createElement('tr');
        const opts = officersData.map(o =>
            `<option value="${o.id}" ${String(item.officer_id) === String(o.id) ? 'selected' : ''}>${o.nama} (${o.tipe})</option>`
        ).join('');

        tr.innerHTML = `
            <td class="px-3 py-2"><img src="${item.preview}" class="w-16 h-12 object-cover rounded border"></td>
            <td class="px-3 py-2">
                <input type="date" value="${item.tanggal}" onchange="batchItems[${idx}].tanggal=this.value" class="rounded border border-slate-300 px-2 py-1 text-xs">
                <div class="text-[10px] text-slate-500 mt-0.5">Jam: ${item.jam}</div>
            </td>
            <td class="px-3 py-2 space-y-1">
                <input type="text" value="${item.desa}" placeholder="Desa" onchange="batchItems[${idx}].desa=this.value" class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
                <input type="text" value="${item.kecamatan}" placeholder="Kecamatan" onchange="batchItems[${idx}].kecamatan=this.value" class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
            </td>
            <td class="px-3 py-2">
                <select onchange="batchItems[${idx}].officer_id=this.value" class="w-56 rounded border border-slate-300 px-2 py-1 text-xs bg-white">
                    <option value="">-- Pilih Petugas --</option>
                    ${opts}
                </select>
            </td>
            <td class="px-3 py-2">
                ${item.dup
                    ? `<span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-semibold">Foto Duplikat</span>`
                    : `<span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold">Siap Cek</span>`}
            </td>
            <td class="px-3 py-2 text-right">
                <button type="button" onclick="batchItems.splice(${idx}, 1); renderBatchTable()" class="text-rose-600 hover:underline">Hapus</button>
            </td>
        `;
        tbody.appendChild(tr);
    });
}

async function submitBatchReports() {
    const stId = document.getElementById('batch_st_id').value;
    if (!stId) {
        alert('Pilih Kegiatan / Surat Tugas terlebih dahulu di bagian atas.');
        return;
    }
    if (!batchItems.length) return;
    if (batchItems.some(x => !x.officer_id || !x.desa || !x.kecamatan)) {
        alert('Pastikan setiap baris foto sudah memiliki Nama Petugas, Desa, dan Kecamatan.');
        return;
    }

    const btn = document.getElementById('batchSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Memvalidasi & Menggenerate DOCX...';

    try {
        const res = await fetch("{{ route('reports.batch-store') }}", {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                surat_tugas_id: stId,
                tanggal_laporan_mode: document.getElementById('batch_tgl_mode').value,
                tanggal_laporan: document.getElementById('batch_tgl_custom').value,
                tujuan_tugas_global: document.getElementById('batch_tujuan_global').value,
                items: batchItems.map(x => ({
                    officer_id: x.officer_id,
                    allocation_id: x.allocation_id || null,
                    tanggal_tugas: x.tanggal,
                    desa: x.desa,
                    kecamatan: x.kecamatan,
                    petugas_didampingi: x.petugas_didampingi || '',
                    geotag_temp_path: x.temp_path,
                }))
            })
        });
        const data = await res.json();
        const box = document.getElementById('batchResultBox');
        box.classList.remove('hidden');

        const createdHtml = (data.created || []).map(c =>
            `<li class="flex items-center justify-between bg-white rounded-lg px-3 py-2 border border-emerald-200">
                <span><strong>${c.nama}</strong> — Desa ${c.desa} (${c.tanggal})</span>
                <a href="${c.download_url}" class="px-3 py-1 rounded bg-emerald-600 text-white font-semibold text-xs">⬇ DOCX</a>
            </li>`
        ).join('');

        const skippedHtml = (data.skipped || []).map(s =>
            `<li class="bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-3 py-2 text-xs">
                Baris #${s.index + 1} (${s.desa || '-'}) dilewati: ${s.reason}
            </li>`
        ).join('');

        const idsInputs = (data.created || []).map(c => `<input type="hidden" name="ids[]" value="${c.id}">`).join('');

        box.innerHTML = `
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-sm font-bold text-emerald-900">Selesai: ${(data.created || []).length} laporan dibuat, ${(data.skipped || []).length} ditolak karena bentrok/duplikat.</div>
                ${(data.created || []).length ? `
                    <form method="POST" action="{{ route('reports.batch-zip') }}">
                        <input type="hidden" name="_token" value="${csrf}">
                        ${idsInputs}
                        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow">
                            ⬇ Download Semua (.zip)
                        </button>
                    </form>` : ''}
            </div>
            <ul class="space-y-1.5 text-xs">${createdHtml}</ul>
            ${skippedHtml ? `<div class="text-xs font-bold text-rose-800 pt-2">Ditolak Anti-Tabrakan:</div><ul class="space-y-1">${skippedHtml}</ul>` : ''}
        `;
    } finally {
        btn.disabled = false;
        btn.textContent = 'Generate Semua Laporan & Siapkan ZIP';
    }
}

// =====================================================================
// MODE 3 & 4 SHARED: WA EXPORT & GOOGLE DRIVE FOLDER SYNC
// =====================================================================
const groupedBatches = { wa: [], gdrive: [] };

function getGroupedConfig(source) {
    return source === 'gdrive'
        ? {
            stId: 'gdrive_st_id',
            statsId: 'gdriveStatsBar',
            resultsId: 'gdriveResultsSection',
            tbodyId: 'gdriveGroupsBody',
            countId: 'gdriveGroupCount',
            tglModeId: 'gdrive_tgl_mode',
            tglCustomId: 'gdrive_tgl_custom',
            tujuanGlobalId: 'gdrive_tujuan_global',
            ignoredBoxId: 'gdriveIgnoredBox',
            ignoredGridId: 'gdriveIgnoredGrid',
            ignoredCountId: 'gdriveIgnoredCount',
            genBtnId: 'gdriveGenerateBtn',
            finalBoxId: 'gdriveFinalResultBox',
            senderPrefix: 'Folder/Chat',
        }
        : {
            stId: 'wa_st_id',
            statsId: 'waStatsBar',
            resultsId: 'waResultsSection',
            tbodyId: 'waGroupsBody',
            countId: 'waGroupCount',
            tglModeId: 'wa_tgl_mode',
            tglCustomId: 'wa_tgl_custom',
            tujuanGlobalId: 'wa_tujuan_global',
            ignoredBoxId: 'waIgnoredBox',
            ignoredGridId: 'waIgnoredGrid',
            ignoredCountId: 'waIgnoredCount',
            genBtnId: 'waGenerateBtn',
            finalBoxId: 'waFinalResultBox',
            senderPrefix: 'WA',
        };
}

function renderGroupedStats(source, st) {
    const cfg = getGroupedConfig(source);
    document.getElementById(cfg.statsId).innerHTML = `
        <div class="bg-white p-3 rounded-xl border border-slate-200"><div class="text-slate-500">Total Gambar</div><div class="text-lg font-bold">${st.total_uploaded || 0}</div></div>
        <div class="bg-white p-3 rounded-xl border border-emerald-200"><div class="text-emerald-700">Foto Lapangan</div><div class="text-lg font-bold text-emerald-700">${st.field_photos || 0}</div></div>
        <div class="bg-white p-3 rounded-xl border border-amber-200"><div class="text-amber-700">Screenshot Diabaikan</div><div class="text-lg font-bold text-amber-700">${st.ignored_count || 0}</div></div>
        <div class="bg-white p-3 rounded-xl border border-indigo-200"><div class="text-indigo-700">Laporan Dikelompokkan</div><div class="text-lg font-bold text-indigo-700">${st.report_groups || 0}</div></div>
    `;
}

function renderGroupedTable(source) {
    const cfg = getGroupedConfig(source);
    const items = groupedBatches[source];
    const tbody = document.getElementById(cfg.tbodyId);
    document.getElementById(cfg.countId).textContent = items.length;
    tbody.innerHTML = '';

    items.forEach((g, idx) => {
        const opts = officersData.map(o =>
            `<option value="${o.id}" ${String(g.officer_id) === String(o.id) ? 'selected' : ''}>${o.nama} (${o.tipe})</option>`
        ).join('');

        const badge = g.validation_status === 'conflict'
            ? `<span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-semibold">BENTROK</span>`
            : (g.validation_status === 'warning'
                ? `<span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold">PERINGATAN</span>`
                : `<span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold">VALID</span>`);

        const notesHtml = (g.validation_notes || []).map(n => `<div class="text-[10px] text-slate-600 mt-0.5">• ${n.message}</div>`).join('');

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="px-3 py-2">
                <img src="${g.preview_url}" class="w-16 h-12 object-cover rounded border">
                <div class="text-[10px] font-semibold text-indigo-700 mt-1">${g.photo_count > 1 ? g.photo_count + ' foto digabung' : '1 foto'}</div>
            </td>
            <td class="px-3 py-2 space-y-1">
                <select onchange="groupedBatches['${source}'][${idx}].officer_id=this.value" class="w-56 rounded border border-slate-300 px-2 py-1 text-xs bg-white">
                    <option value="">-- Pilih Petugas --</option>
                    ${opts}
                </select>
                <div class="text-[10px] text-slate-500">
                    ${g.sender_raw ? `${cfg.senderPrefix}: ${g.sender_raw}` : ''} ${g.match_method ? `• <span class="text-indigo-700 font-semibold">${g.match_method}</span>` : ''}
                </div>
            </td>
            <td class="px-3 py-2">
                <input type="date" value="${g.tanggal}" onchange="groupedBatches['${source}'][${idx}].tanggal=this.value" class="rounded border border-slate-300 px-2 py-1 text-xs">
                <div class="text-[10px] text-slate-500 mt-0.5">Jam: ${g.jam} (${g.app_detected || 'OCR'})</div>
            </td>
            <td class="px-3 py-2 space-y-1">
                <input type="text" value="${g.desa}" placeholder="Desa" onchange="groupedBatches['${source}'][${idx}].desa=this.value" class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
                <input type="text" value="${g.kecamatan}" placeholder="Kecamatan" onchange="groupedBatches['${source}'][${idx}].kecamatan=this.value" class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
                <input type="text" value="${g.tujuan_tugas_custom || ''}" placeholder="Uraian kegiatan Hlm 1 (opsional)" onchange="groupedBatches['${source}'][${idx}].tujuan_tugas_custom=this.value" class="w-full rounded border border-slate-200 px-2 py-1 text-[11px] bg-slate-50">
            </td>
            <td class="px-3 py-2 max-w-xs">${badge}${notesHtml}</td>
            <td class="px-3 py-2 text-right">
                <button type="button" onclick="groupedBatches['${source}'].splice(${idx}, 1); renderGroupedTable('${source}')" class="text-rose-600 hover:underline">Hapus</button>
            </td>
        `;
        tbody.appendChild(tr);
    });
}

function renderGroupedIgnored(source, ignored) {
    const cfg = getGroupedConfig(source);
    const box = document.getElementById(cfg.ignoredBoxId);
    const grid = document.getElementById(cfg.ignoredGridId);
    document.getElementById(cfg.ignoredCountId).textContent = ignored.length;
    if (!ignored.length) {
        box.classList.add('hidden');
        return;
    }
    box.classList.remove('hidden');
    grid.innerHTML = ignored.map(item => `
        <div class="rounded-lg border border-amber-200 bg-amber-50/40 p-2 text-[11px] space-y-1">
            <img src="${item.preview_url}" class="w-full h-24 object-contain bg-white rounded border">
            <div class="font-semibold text-slate-800 truncate">${item.filename}</div>
            <div class="text-amber-800">${item.reason}</div>
        </div>
    `).join('');
}

async function submitGroupedBatch(source) {
    const cfg = getGroupedConfig(source);
    const items = groupedBatches[source];
    const stId = document.getElementById(cfg.stId).value;
    if (!stId) {
        alert('Pilih Kegiatan / Surat Tugas terlebih dahulu di bagian atas.');
        return;
    }
    if (!items.length) return;
    if (items.some(x => !x.officer_id || !x.desa || !x.kecamatan)) {
        alert('Pastikan setiap kelompok laporan sudah memiliki Petugas, Desa, dan Kecamatan.');
        return;
    }

    const btn = document.getElementById(cfg.genBtnId);
    btn.disabled = true;
    btn.textContent = 'Menggenerate semua DOCX...';

    try {
        const res = await fetch("{{ route('reports.batch-store') }}", {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                surat_tugas_id: stId,
                tanggal_laporan_mode: document.getElementById(cfg.tglModeId).value,
                tanggal_laporan: document.getElementById(cfg.tglCustomId).value,
                tujuan_tugas_global: document.getElementById(cfg.tujuanGlobalId).value,
                items: items.map(x => ({
                    officer_id: x.officer_id,
                    allocation_id: x.allocation_id || null,
                    tanggal_tugas: x.tanggal,
                    desa: x.desa,
                    kecamatan: x.kecamatan,
                    petugas_didampingi: x.petugas_didampingi || '',
                    tujuan_tugas_custom: x.tujuan_tugas_custom || '',
                    geotag_temp_path: x.temp_path,
                }))
            })
        });
        const data = await res.json();
        const box = document.getElementById(cfg.finalBoxId);
        box.classList.remove('hidden');

        const createdHtml = (data.created || []).map(c =>
            `<li class="flex items-center justify-between bg-white rounded-lg px-3 py-2 border border-emerald-200">
                <span><strong>${c.nama}</strong> — Desa ${c.desa} (${c.tanggal})</span>
                <a href="${c.download_url}" class="px-3 py-1 rounded bg-emerald-600 text-white font-semibold text-xs">⬇ DOCX</a>
            </li>`
        ).join('');

        const skippedHtml = (data.skipped || []).map(s =>
            `<li class="bg-rose-50 border border-rose-200 text-rose-800 rounded-lg px-3 py-2 text-xs">
                Baris #${s.index + 1} (${s.desa || '-'}) dilewati: ${s.reason}
            </li>`
        ).join('');

        const idsInputs = (data.created || []).map(c => `<input type="hidden" name="ids[]" value="${c.id}">`).join('');

        box.innerHTML = `
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-sm font-bold text-emerald-900">Berhasil: ${(data.created || []).length} laporan DOCX digenerate, ${(data.skipped || []).length} ditolak anti-tabrakan.</div>
                ${(data.created || []).length ? `
                    <form method="POST" action="{{ route('reports.batch-zip') }}">
                        <input type="hidden" name="_token" value="${csrf}">
                        ${idsInputs}
                        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow">
                            ⬇ Download Semua (.zip)
                        </button>
                    </form>` : ''}
            </div>
            <ul class="space-y-1.5 text-xs">${createdHtml}</ul>
            ${skippedHtml ? `<div class="text-xs font-bold text-rose-800 pt-2">Ditolak Anti-Tabrakan:</div><ul class="space-y-1">${skippedHtml}</ul>` : ''}
        `;
    } finally {
        btn.disabled = false;
        btn.textContent = 'Generate Semua Laporan & Download ZIP';
    }
}

async function processWaExport() {
    const stId = document.getElementById('wa_st_id').value;
    const zipInput = document.getElementById('waZipInput');
    const filesInput = document.getElementById('waFilesInput');

    if (!zipInput.files.length && !filesInput.files.length) {
        alert('Pilih file ZIP ekspor WA atau pilih _chat.txt + foto-foto terlebih dahulu.');
        return;
    }

    const fd = new FormData();
    if (stId) fd.append('surat_tugas_id', stId);
    if (zipInput.files.length) fd.append('wa_zip', zipInput.files[0]);
    Array.from(filesInput.files || []).forEach(f => fd.append('wa_files[]', f));

    const btn = document.getElementById('waProcessBtn');
    const banner = document.getElementById('waStatusBanner');
    btn.disabled = true;
    btn.textContent = 'Sedang mengekstrak & memindai semua foto...';
    banner.className = 'text-xs font-semibold rounded-lg px-3 py-2 bg-indigo-50 text-indigo-800 border border-indigo-200';
    banner.textContent = 'Rust OCR sedang memilah screenshot FASIH/Excel, membaca timestamp/koordinat, dan mencocokkan pengirim WA ke Spaneng...';
    banner.classList.remove('hidden');

    try {
        const res = await fetch("{{ route('reports.import-wa') }}", {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            body: fd
        });
        const data = await res.json();
        if (!data.ok) {
            banner.className = 'text-xs font-semibold rounded-lg px-3 py-2 bg-rose-50 text-rose-800 border border-rose-200';
            banner.textContent = data.message || 'Gagal memproses paket WA.';
            return;
        }

        groupedBatches.wa = data.groups || [];
        document.getElementById('waResultsSection').classList.remove('hidden');
        banner.className = 'text-xs font-semibold rounded-lg px-3 py-2 bg-emerald-50 text-emerald-800 border border-emerald-200';
        banner.textContent = data.has_chat_txt
            ? '✓ File _chat.txt terbaca! Pengirim WA dicocokkan otomatis ke database Spaneng.'
            : 'Selesai memindai foto (tanpa _chat.txt — pencocokan memakai alokasi desa).';

        renderGroupedStats('wa', data.stats || {});
        renderGroupedTable('wa');
        renderGroupedIgnored('wa', data.ignored || []);
    } catch (err) {
        banner.className = 'text-xs font-semibold rounded-lg px-3 py-2 bg-rose-50 text-rose-800 border border-rose-200';
        banner.textContent = 'Terjadi kesalahan saat memproses paket WA.';
    } finally {
        btn.disabled = false;
        btn.textContent = 'Proses Paket Export WA (Auto-Filter Screenshot + Auto-Match Spaneng + Grouping)';
    }
}

function submitWaBatchReports() {
    return submitGroupedBatch('wa');
}

function onSelectGdriveSt() {
    const sel = document.getElementById('gdrive_st_id');
    const url = sel.selectedOptions[0]?.getAttribute('data-gdrive') || '';
    if (url) {
        document.getElementById('gdriveUrlInput').value = url;
    }
}

async function processGdriveSync() {
    const stId = document.getElementById('gdrive_st_id').value;
    const gdriveUrl = document.getElementById('gdriveUrlInput').value.trim();

    if (!gdriveUrl) {
        alert('Tempel link folder Google Drive terlebih dahulu.');
        return;
    }

    const btn = document.getElementById('gdriveProcessBtn');
    const banner = document.getElementById('gdriveStatusBanner');
    btn.disabled = true;
    btn.textContent = 'Sedang menyinkronkan folder Google Drive & memindai foto...';
    banner.className = 'text-xs font-semibold rounded-lg px-3 py-2 bg-sky-50 text-sky-800 border border-sky-200';
    banner.textContent = 'Mengunduh file gambar dari folder Google Drive lalu menjalankan Rust OCR + filter screenshot + pencocokan petugas...';
    banner.classList.remove('hidden');

    try {
        const res = await fetch("{{ route('reports.sync-gdrive') }}", {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                surat_tugas_id: stId || null,
                gdrive_url: gdriveUrl,
            })
        });
        const data = await res.json();
        if (!data.ok) {
            banner.className = 'text-xs font-semibold rounded-lg px-3 py-2 bg-rose-50 text-rose-800 border border-rose-200';
            banner.textContent = data.message || 'Gagal menyinkronkan folder Google Drive.';
            return;
        }

        groupedBatches.gdrive = data.groups || [];
        document.getElementById('gdriveResultsSection').classList.remove('hidden');
        banner.className = 'text-xs font-semibold rounded-lg px-3 py-2 bg-emerald-50 text-emerald-800 border border-emerald-200';
        banner.textContent = `✓ Sinkron GDrive selesai (${data.downloaded_count || 0} file diunduh${data.sync_mode ? ', mode: ' + data.sync_mode : ''}).`;

        renderGroupedStats('gdrive', data.stats || {});
        renderGroupedTable('gdrive');
        renderGroupedIgnored('gdrive', data.ignored || []);
    } catch (err) {
        banner.className = 'text-xs font-semibold rounded-lg px-3 py-2 bg-rose-50 text-rose-800 border border-rose-200';
        banner.textContent = 'Terjadi kesalahan saat menghubungi endpoint sinkron GDrive.';
    } finally {
        btn.disabled = false;
        btn.textContent = 'Sinkron & Pindai Foto Google Drive (Auto-Filter Screenshot + Auto-Match + Grouping)';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const mode = new URLSearchParams(window.location.search).get('mode');
    if (['single', 'batch', 'wa', 'gdrive'].includes(mode)) {
        switchInputMode(mode);
    }
    onSelectGdriveSt();
});
</script>
@endsection
