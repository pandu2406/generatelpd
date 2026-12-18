@extends('layouts.app')

@section('title', 'Master Petugas, Surat Tugas & Peta GeoJSON')

@section('content')
<div class="space-y-6">
    <h1 class="text-xl font-bold text-slate-900">Master Data &amp; Peta Batas Desa</h1>

    {{-- Sinkronisasi Database Mitra & Pegawai dari Spaneng --}}
    <div class="bg-white rounded-xl border border-indigo-200 shadow-sm p-5">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h2 class="font-semibold text-slate-900 text-sm">Sinkronisasi Database Mitra &amp; Pegawai dari Spaneng</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Menarik data aktif Mitra (ID Sobat, NIK, Posisi, No. HP, Wilayah Desa/Kecamatan) &amp; Pegawai (NIP, Jabatan) langsung dari
                    <span class="font-medium text-indigo-700">https://bps-batanghari.com/spaneng/</span>, dan otomatis melengkapi identitas petugas dari hasil impor PDF Alokasi.
                </p>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <span class="px-2.5 py-1 rounded bg-indigo-50 text-indigo-800 border border-indigo-200">
                        Tersinkron dari Spaneng: <strong>{{ $spanengCount }} orang</strong>
                    </span>
                    @if($lastSync)
                        <span class="text-slate-500">Terakhir sinkron: {{ \Carbon\Carbon::parse($lastSync)->format('d/m/Y H:i') }}</span>
                    @endif
                </div>
            </div>
            <form method="POST" action="{{ route('master.spaneng.sync') }}" class="flex items-center gap-2">
                @csrf
                <select name="tahun" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                    <option value="2026" selected>Mitra Aktif 2026 + Pegawai</option>
                    <option value="2025">Mitra Aktif 2025 + Pegawai</option>
                    <option value="all">Semua Mitra Aktif + Pegawai</option>
                </select>
                <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold shadow-sm">
                    Sinkronkan Sekarang
                </button>
            </form>
        </div>
    </div>

    {{-- Impor Register Surat Tugas Excel (.xlsx) --}}
    <div class="bg-white rounded-xl border border-emerald-200 shadow-sm p-5">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h2 class="font-semibold text-slate-900 text-sm">Impor Register Surat Tugas Excel (.xlsx)</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Memasukkan seluruh daftar penugasan per petugas (sheet Distribusi / SAPB), mencocokkan NIP/Nama ke Master Petugas, dan menampilkannya di tab <strong>Register Surat Tugas</strong>.
                </p>
                <div class="mt-2 inline-flex items-center gap-2 text-xs px-2.5 py-1 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                    Tersimpan di Register: <strong>{{ number_format($stRegisterCount ?? 0) }} baris ST</strong>
                </div>
            </div>
            <form method="POST" action="{{ route('master.st-excel.import') }}" enctype="multipart/form-data" class="flex items-center gap-2">
                @csrf
                <input type="file" name="st_excel" accept=".xlsx" required class="text-xs text-slate-600 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:text-emerald-800 file:font-medium">
                <button type="submit" class="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Impor Excel ST</button>
            </form>
        </div>
    </div>

    {{-- Upload GeoJSON --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h2 class="font-semibold text-slate-900 text-sm">Peta Poligon Batas Desa (GeoJSON) untuk Point-in-Polygon Otomatis</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Saat foto geotagging memiliki koordinat GPS, Rust engine mencocokkan titik langsung ke poligon desa/kecamatan resmi BPS.
                </p>
                @if($geojsonInfo)
                    <div class="mt-2 inline-flex items-center gap-2 text-xs px-2.5 py-1 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                        Aktif: <strong>{{ $geojsonInfo['features'] }} poligon</strong> ({{ $geojsonInfo['size_kb'] }} KB)
                    </div>
                @else
                    <div class="mt-2 inline-flex items-center gap-2 text-xs px-2.5 py-1 rounded bg-amber-50 text-amber-800 border border-amber-200">
                        Belum ada file GeoJSON terpasang.
                    </div>
                @endif
            </div>
            <form method="POST" action="{{ route('master.geojson.upload') }}" enctype="multipart/form-data" class="flex items-center gap-2">
                @csrf
                <input type="file" name="geojson_file" accept=".geojson,.json" required class="text-xs text-slate-600 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-slate-100 file:font-medium">
                <button type="submit" class="px-3.5 py-2 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-700">Pasang GeoJSON</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Pegawai & Mitra --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4">
            <h2 class="font-semibold text-slate-900 text-sm">Daftar Pegawai &amp; Mitra Statistik</h2>
            <form method="POST" action="{{ route('master.officers.store') }}" class="grid grid-cols-2 gap-2.5 bg-slate-50 p-3 rounded-lg border border-slate-200">
                @csrf
                <input type="text" name="nama" placeholder="Nama lengkap &amp; gelar" required class="col-span-2 rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                <select name="tipe" required class="rounded border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
                    <option value="mitra">Mitra Statistik</option>
                    <option value="pegawai">Pegawai (PNS/PPPK)</option>
                </select>
                <input type="text" name="identitas_nomor" placeholder="NIP / ID Sobat / NIK" class="rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                <input type="text" name="jabatan" placeholder="Jabatan (cth: Mitra Statistik)" required class="rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                <input type="text" name="unit_kerja" value="BPS Kabupaten Batang Hari" required class="rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                <button type="submit" class="col-span-2 py-1.5 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold">+ Tambah Petugas / Mitra</button>
            </form>

            <div class="divide-y divide-slate-100 max-h-96 overflow-y-auto text-xs">
                @foreach($officers as $off)
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-semibold text-slate-800 flex items-center gap-1.5">
                                <span>{{ $off->nama }}</span>
                                @if($off->spaneng_source)
                                    <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-medium">Spaneng</span>
                                @endif
                            </div>
                            <div class="text-slate-500">
                                {{ strtoupper($off->tipe) }} &bull; {{ $off->identitas_nomor ?: '-' }} &bull; {{ $off->jabatan }}
                                @if($off->alamat_wilayah) &bull; {{ $off->alamat_wilayah }} @endif
                            </div>
                        </div>
                        <form method="POST" action="{{ route('master.officers.destroy', $off) }}" onsubmit="return confirm('Hapus petugas ini?')">
                            @csrf @method('DELETE')
                            <button class="text-rose-600 hover:underline">Hapus</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Surat Tugas --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4">
            <h2 class="font-semibold text-slate-900 text-sm">Master Kegiatan &amp; Surat Tugas (ST)</h2>
            <form method="POST" action="{{ route('master.st.store') }}" class="grid grid-cols-2 gap-2.5 bg-slate-50 p-3 rounded-lg border border-slate-200">
                @csrf
                <input type="text" name="nama_kegiatan" placeholder="Nama singkat kegiatan (cth: Sakernas Nov 2026)" required class="col-span-2 rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                <input type="text" name="nomor_st" placeholder="No. ST (cth: B-2540/15040/KP.650/2026)" required class="rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                <div>
                    <label class="block text-[10px] text-slate-500">Tgl Terbit ST</label>
                    <input type="date" name="tanggal_st" required class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
                </div>
                <div>
                    <label class="block text-[10px] text-slate-500">Mulai Tugas</label>
                    <input type="date" name="tanggal_mulai" required class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
                </div>
                <div>
                    <label class="block text-[10px] text-slate-500">Selesai Tugas</label>
                    <input type="date" name="tanggal_selesai" required class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
                </div>
                <input type="text" name="pembebanan_pembiayaan" placeholder="Pembebanan Pembiayaan (opsional)" class="col-span-2 rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                <input type="url" name="gdrive_folder_url" placeholder="Link Folder Google Drive Dokumentasi (opsional, cth: https://drive.google.com/drive/folders/...)" class="col-span-2 rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                <textarea name="tujuan_tugas" rows="2" placeholder="Tujuan Tugas lengkap sesuai ST (Pegawai / Umum)" required class="col-span-2 rounded border border-slate-300 px-2.5 py-1.5 text-xs"></textarea>
                <textarea name="tujuan_tugas_mitra" rows="2" placeholder="Tujuan Tugas khusus Mitra/PPL (opsional jika berbeda dengan PML/Pegawai)" class="col-span-2 rounded border border-slate-300 px-2.5 py-1.5 text-xs"></textarea>
                <textarea name="default_kendala" rows="2" placeholder="Template kendala default (opsional)" class="col-span-2 rounded border border-slate-300 px-2.5 py-1.5 text-xs"></textarea>
                <button type="submit" class="col-span-2 py-1.5 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold">+ Tambah Surat Tugas</button>
            </form>

            <div class="divide-y divide-slate-100 max-h-96 overflow-y-auto text-xs">
                @foreach($suratTugas as $st)
                    <div class="py-2.5 flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-slate-800">{{ $st->nama_kegiatan }}</div>
                            <div class="text-slate-500">{{ $st->nomor_st }} &bull; Tgl ST {{ $st->tanggal_st->format('d/m/Y') }} &bull; Berlaku {{ $st->tanggal_mulai->format('d/m/Y') }} - {{ $st->tanggal_selesai->format('d/m/Y') }}</div>
                            <div class="text-[11px] text-slate-600 line-clamp-2 mt-0.5">{{ $st->tujuan_tugas }}</div>
                            @if($st->tujuan_tugas_mitra)
                                <div class="text-[11px] text-emerald-700 line-clamp-1">Khusus Mitra: {{ $st->tujuan_tugas_mitra }}</div>
                            @endif
                            @if($st->gdrive_folder_url)
                                <a href="{{ $st->gdrive_folder_url }}" target="_blank" rel="noopener" class="inline-block mt-0.5 text-[11px] text-sky-600 hover:underline">Folder GDrive Terhubung</a>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('master.st.destroy', $st) }}" onsubmit="return confirm('Hapus ST ini?')">
                            @csrf @method('DELETE')
                            <button class="text-rose-600 hover:underline">Hapus</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
