<div id="createActivityModal"
     class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
     onclick="if (event.target === this) closeCreateActivityModal()">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-2xl w-full p-5 sm:p-6 space-y-4 max-h-[92vh] overflow-y-auto">
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
            <div>
                <h3 class="font-bold text-slate-900 text-base sm:text-lg">Buat Kegiatan Baru (Surat Tugas &amp; Alokasi)</h3>
                <p class="text-xs text-slate-500 mt-0.5">Unggah file Surat Tugas untuk deteksi otomatis nama kegiatan &amp; nomor ST, lalu lampirkan PDF alokasi bila tersedia.</p>
            </div>
            <button type="button" onclick="closeCreateActivityModal()"
                    class="text-slate-400 hover:text-slate-700 text-xl leading-none px-1" aria-label="Tutup">&times;</button>
        </div>

        <form id="createActivityForm" method="POST" action="{{ route('kegiatan.store') }}" enctype="multipart/form-data" class="space-y-4 text-xs">
            @csrf
            <input type="hidden" name="st_temp_path" id="ca_st_temp_path" value="{{ old('st_temp_path') }}">
            <input type="hidden" name="st_original_name" id="ca_st_original_name" value="{{ old('st_original_name') }}">
            <input type="hidden" name="after_action" id="ca_after_action" value="stay">

            {{-- Langkah 1: Upload Surat Tugas untuk Auto-Deteksi --}}
            <div class="rounded-xl border border-indigo-200/80 bg-indigo-50/40 p-3.5 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <div class="font-semibold text-indigo-950">1. Upload File Surat Tugas (Opsional · Auto-Deteksi Nama Kegiatan)</div>
                    <span id="caStSpinner" class="hidden text-[11px] font-semibold text-indigo-700 animate-pulse">Memindai Surat Tugas...</span>
                </div>

                <label for="ca_st_file" id="caStDropZone"
                       class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-indigo-300 hover:border-indigo-500 bg-white/80 hover:bg-white px-4 py-4 cursor-pointer transition text-center">
                    <div class="text-xs font-semibold text-indigo-800">Klik atau tarik file Surat Tugas ke sini</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Mendukung PDF teks, PDF hasil scan (OCR), Word (.docx), atau foto/scan ST (JPG/PNG)</div>
                    <input type="file" name="surat_tugas_file" id="ca_st_file" accept=".pdf,.docx,.jpg,.jpeg,.png,.webp" class="hidden">
                </label>

                <div id="caStStatus" class="hidden rounded-lg px-3 py-2 text-[11px]"></div>
            </div>

            {{-- Langkah 2: Identitas Kegiatan & ST --}}
            <div class="space-y-3">
                <div class="font-semibold text-slate-900">2. Rincian Kegiatan &amp; Surat Tugas</div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Kegiatan *</label>
                    <input type="text" name="nama_kegiatan" id="ca_nama_kegiatan" required maxlength="150"
                           value="{{ old('nama_kegiatan') }}"
                           placeholder="Otomatis terdeteksi dari Surat Tugas, atau ketik manual (cth: SPKRT 2027)"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:outline-none focus:border-emerald-500">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Nomor Surat Tugas *</label>
                        <input type="text" name="nomor_st" id="ca_nomor_st" required maxlength="100"
                               value="{{ old('nomor_st') }}"
                               placeholder="cth: B-2865/15040/SS.400/2026"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:outline-none focus:border-emerald-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tanggal Surat Tugas *</label>
                        <input type="date" name="tanggal_st" id="ca_tanggal_st" required
                               value="{{ old('tanggal_st') }}"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:outline-none focus:border-emerald-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tanggal Mulai Tugas *</label>
                        <input type="date" name="tanggal_mulai" id="ca_tanggal_mulai" required
                               value="{{ old('tanggal_mulai') }}"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:outline-none focus:border-emerald-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tanggal Selesai Tugas *</label>
                        <input type="date" name="tanggal_selesai" id="ca_tanggal_selesai" required
                               value="{{ old('tanggal_selesai') }}"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:outline-none focus:border-emerald-500">
                    </div>
                </div>
                <div id="caDateHint" class="hidden rounded-lg bg-amber-50 border border-amber-200 px-3 py-1.5 text-[11px] text-amber-800"></div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Uraian / Tujuan Tugas (Halaman 1) *</label>
                    <textarea name="tujuan_tugas" id="ca_tujuan_tugas" rows="2" required maxlength="500"
                              placeholder="Otomatis terisi dari bagian Untuk/Menimbang ST, misal: Melaksanakan Pengawasan Lapangan..."
                              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:outline-none focus:border-emerald-500">{{ old('tujuan_tugas') }}</textarea>
                </div>

                <details class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2">
                    <summary class="cursor-pointer font-semibold text-slate-700 select-none">Pengaturan Tambahan (Uraian Mitra, DIPA, Link GDrive)</summary>
                    <div class="pt-3 space-y-2.5">
                        <div>
                            <label class="block font-medium text-slate-600 mb-1">Uraian Khusus Mitra / PPL (Opsional)</label>
                            <textarea name="tujuan_tugas_mitra" id="ca_tujuan_mitra" rows="2" maxlength="500"
                                      placeholder="Jika berbeda dari uraian Pegawai/PML, misal: Melakukan Pendataan Rumah Tangga Sampel..."
                                      class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">{{ old('tujuan_tugas_mitra') }}</textarea>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block font-medium text-slate-600 mb-1">Pembebanan Pembiayaan</label>
                                <input type="text" name="pembebanan_pembiayaan" id="ca_pembebanan" maxlength="200"
                                       value="{{ old('pembebanan_pembiayaan', 'DIPA BPS Kabupaten Batang Hari TA 2026') }}"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-medium text-slate-600 mb-1">Link Folder Google Drive (Opsional)</label>
                                <input type="url" name="gdrive_folder_url" id="ca_gdrive" maxlength="500"
                                       value="{{ old('gdrive_folder_url') }}"
                                       placeholder="https://drive.google.com/drive/folders/..."
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block font-medium text-slate-600 mb-1">Jatah Laporan per PPL</label>
                                <input type="number" name="jatah_ppl" id="ca_jatah_ppl" min="1" max="31"
                                       value="{{ old('jatah_ppl', 1) }}"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block font-medium text-slate-600 mb-1">Jatah Laporan per PML</label>
                                <input type="number" name="jatah_pml" id="ca_jatah_pml" min="1" max="31"
                                       value="{{ old('jatah_pml', 1) }}"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                            </div>
                        </div>
                    </div>
                </details>
            </div>

            {{-- Langkah 3: File Alokasi Petugas (PDF / Excel FASIH — Opsional) --}}
            <div class="rounded-xl border border-emerald-200/80 bg-emerald-50/30 p-3.5 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <div class="font-semibold text-emerald-950">3. Upload File Alokasi Petugas (PDF / Excel FASIH &middot; Opsional)</div>
                    <span id="caAlokasiSpinner" class="hidden text-[11px] font-semibold text-emerald-700 animate-pulse">Membaca file alokasi...</span>
                </div>
                <label for="ca_alokasi_pdf" id="caAlokasiDropZone"
                       class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-emerald-300 hover:border-emerald-500 bg-white/80 hover:bg-white px-4 py-3 cursor-pointer transition text-center">
                    <div class="text-xs font-semibold text-emerald-800">Klik atau tarik file PDF / Excel FASIH (.xlsx) Alokasi ke sini</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Mendukung PDF Alokasi SPKRT maupun Excel ekspor FASIH (kolom Email PML/PPL &amp; kode wilayah)</div>
                    <input type="file" name="alokasi_pdf" id="ca_alokasi_pdf" accept=".pdf,.xlsx" class="hidden">
                </label>
                <div id="caAlokasiStatus" class="hidden rounded-lg px-3 py-1.5 text-[11px]"></div>
            </div>

            {{-- Footer Modal --}}
            <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onclick="closeCreateActivityModal()"
                        class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold transition">
                    Batal
                </button>
                <button type="submit" onclick="document.getElementById('ca_after_action').value='stay'"
                        class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 font-semibold transition">
                    Simpan Kegiatan
                </button>
                <button type="submit" onclick="document.getElementById('ca_after_action').value='input'"
                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold shadow-sm transition">
                    Simpan &amp; Buat Laporan &rarr;
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openCreateActivityModal() {
    document.getElementById('createActivityModal')?.classList.remove('hidden');
}

function closeCreateActivityModal() {
    document.getElementById('createActivityModal')?.classList.add('hidden');
}

(function initCreateActivityModal() {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const stInput = document.getElementById('ca_st_file');
    const stDrop = document.getElementById('caStDropZone');
    const alokasiInput = document.getElementById('ca_alokasi_pdf');

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeCreateActivityModal();
        }
    });

    if (stDrop && stInput) {
        ['dragover', 'dragenter'].forEach((ev) => stDrop.addEventListener(ev, (e) => {
            e.preventDefault();
            stDrop.classList.add('bg-indigo-50', 'border-indigo-500');
        }));
        ['dragleave', 'drop'].forEach((ev) => stDrop.addEventListener(ev, (e) => {
            e.preventDefault();
            stDrop.classList.remove('bg-indigo-50', 'border-indigo-500');
        }));
        stDrop.addEventListener('drop', (e) => {
            if (e.dataTransfer?.files?.length) {
                const file = e.dataTransfer.files[0];
                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    stInput.files = dt.files;
                } catch (_) {}
                parseSuratTugasFile(file);
            }
        });
        stInput.addEventListener('change', () => {
            if (stInput.files?.length) {
                parseSuratTugasFile(stInput.files[0]);
            }
        });
    }

    if (alokasiInput) {
        const alDrop = document.getElementById('caAlokasiDropZone');
        if (alDrop) {
            ['dragover', 'dragenter'].forEach((ev) => alDrop.addEventListener(ev, (e) => {
                e.preventDefault();
                alDrop.classList.add('bg-emerald-50', 'border-emerald-500');
            }));
            ['dragleave', 'drop'].forEach((ev) => alDrop.addEventListener(ev, (e) => {
                e.preventDefault();
                alDrop.classList.remove('bg-emerald-50', 'border-emerald-500');
            }));
            alDrop.addEventListener('drop', (e) => {
                if (e.dataTransfer?.files?.length) {
                    const file = e.dataTransfer.files[0];
                    try {
                        const dt = new DataTransfer();
                        dt.items.add(file);
                        alokasiInput.files = dt.files;
                    } catch (_) {}
                    previewAlokasiFile(file);
                }
            });
        }
        alokasiInput.addEventListener('change', () => {
            if (alokasiInput.files?.length) {
                previewAlokasiFile(alokasiInput.files[0]);
            }
        });
    }

    async function parseSuratTugasFile(file) {
        const spinner = document.getElementById('caStSpinner');
        const statusEl = document.getElementById('caStStatus');
        const dateHint = document.getElementById('caDateHint');
        spinner?.classList.remove('hidden');
        statusEl?.classList.add('hidden');
        dateHint?.classList.add('hidden');

        const fd = new FormData();
        fd.append('surat_tugas_file', file);

        try {
            const res = await fetch(@json(route('kegiatan.parse-st')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                statusEl.className = 'rounded-lg px-3 py-2 text-[11px] bg-rose-50 text-rose-800 border border-rose-200';
                statusEl.textContent = data.message || 'Gagal memindai Surat Tugas. Silakan isi form secara manual.';
                statusEl.classList.remove('hidden');
                return;
            }

            document.getElementById('ca_st_temp_path').value = data.temp_path || '';
            document.getElementById('ca_st_original_name').value = data.original_name || file.name;

            const p = data.parsed || {};
            if (p.nama_kegiatan) document.getElementById('ca_nama_kegiatan').value = p.nama_kegiatan;
            if (p.nomor_st) document.getElementById('ca_nomor_st').value = p.nomor_st;
            if (p.tanggal_st) document.getElementById('ca_tanggal_st').value = p.tanggal_st;

            if (p.tanggal_mulai) {
                document.getElementById('ca_tanggal_mulai').value = p.tanggal_mulai;
                document.getElementById('ca_tanggal_selesai').value = p.tanggal_selesai || p.tanggal_mulai;
            } else if (p.tanggal_st) {
                document.getElementById('ca_tanggal_mulai').value = p.tanggal_st;
                document.getElementById('ca_tanggal_selesai').value = p.tanggal_st;
                dateHint.textContent = 'Rentang tanggal pelaksanaan tidak tercantum di ST; sementara disamakan dengan Tanggal ST, silakan sesuaikan bila berbeda.';
                dateHint.classList.remove('hidden');
            }

            if (p.tujuan_tugas) document.getElementById('ca_tujuan_tugas').value = p.tujuan_tugas;
            if (p.pembebanan_pembiayaan) document.getElementById('ca_pembebanan').value = p.pembebanan_pembiayaan;

            const methodLabelMap = {
                pdf_text: 'PDF Teks',
                pdf_ocr: 'PDF OCR',
                docx: 'Word (.docx)',
                image_ocr: 'Gambar OCR',
            };
            const methodLabel = methodLabelMap[p.method] || p.method || 'Otomatis';
            const fields = Array.isArray(p.detected_fields) && p.detected_fields.length
                ? p.detected_fields.join(', ')
                : 'file tersimpan';

            statusEl.className = 'rounded-lg px-3 py-2 text-[11px] bg-emerald-50 text-emerald-900 border border-emerald-200';
            statusEl.textContent = `✓ File "${file.name}" terbaca (${methodLabel}). Terdeteksi: ${fields}.`;
            statusEl.classList.remove('hidden');
        } catch (err) {
            statusEl.className = 'rounded-lg px-3 py-2 text-[11px] bg-rose-50 text-rose-800 border border-rose-200';
            statusEl.textContent = 'Terjadi gangguan koneksi saat memindai file Surat Tugas.';
            statusEl.classList.remove('hidden');
        } finally {
            spinner?.classList.add('hidden');
        }
    }

    async function previewAlokasiFile(file) {
        const spinner = document.getElementById('caAlokasiSpinner');
        const statusEl = document.getElementById('caAlokasiStatus');
        spinner?.classList.remove('hidden');
        statusEl?.classList.add('hidden');

        const fd = new FormData();
        fd.append('alokasi_pdf', file);

        try {
            const res = await fetch(@json(route('kegiatan.preview-alokasi')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: fd,
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                statusEl.className = 'rounded-lg px-3 py-1.5 text-[11px] bg-rose-50 text-rose-800 border border-rose-200';
                statusEl.textContent = data.message || 'Format PDF alokasi tidak terbaca.';
                statusEl.classList.remove('hidden');
                return;
            }

            const namaInput = document.getElementById('ca_nama_kegiatan');
            if (namaInput && !namaInput.value.trim() && data.title) {
                namaInput.value = data.title.slice(0, 150);
            }

            statusEl.className = 'rounded-lg px-3 py-1.5 text-[11px] bg-emerald-50 text-emerald-900 border border-emerald-200 font-medium';
            statusEl.textContent = `✓ ${data.rows_count} target SLS (${data.desa_count} desa) siap diimpor.`;
            statusEl.classList.remove('hidden');
        } catch (err) {
            statusEl.className = 'rounded-lg px-3 py-1.5 text-[11px] bg-rose-50 text-rose-800 border border-rose-200';
            statusEl.textContent = 'Gagal membaca preview PDF alokasi.';
            statusEl.classList.remove('hidden');
        } finally {
            spinner?.classList.add('hidden');
        }
    }
})();
</script>

@if ($errors->any() && old('after_action') !== null)
<script>
document.addEventListener('DOMContentLoaded', openCreateActivityModal);
</script>
@endif
