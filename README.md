# Aplikasi Otomasi LPD & Validasi Visum Fisik (Laravel + Rust)

Sistem untuk mempercepat input berkas perjalanan dinas (pegawai & mitra), memvalidasi kesesuaian tanggal foto geotagging dengan bukti fisik visum desa agar tidak bertabrakan, memantau kalender petugas, dan men-generate otomatis dokumen `.docx` sesuai format BPS Kabupaten Batang Hari.

## Arsitektur
- **`rust-engine/`** (`lpd-engine.exe`): CLI engine berkecepatan tinggi berbasis Rust untuk:
  - Membaca metadata EXIF (`DateTimeOriginal`, koordinat GPS)
  - OCR watermark foto geotagging (Timemark, GPS Map Camera, Timestamp Camera) & OCR tanggal pada foto bukti fisik visum menggunakan Tesseract
  - Pencocokan titik GPS (*Point-in-Polygon*) ke file batas desa GeoJSON
  - Deteksi foto duplikat/daur ulang (`SHA-256` & `dHash`)
  - Generator `.docx` langsung dari master template dengan auto-crop margin foto putih & penyesuaian aspek rasio Word
- **`web/`** (Laravel 12 + SQLite):
  - Portal input foto *Photo-First* dengan live pre-check anti-tabrakan
  - Matriks Kalender (`Petugas × Tanggal 1–31`)
  - Master Data Pegawai/Mitra, Surat Tugas, dan Upload GeoJSON Batas Desa
  - Export batch `.zip` seluruh dokumen `.docx`

## Menjalankan Secara Lokal
1. Pastikan `rust-engine` sudah dikompilasi:
   ```powershell
   cd rust-engine
   cargo build --release
   ```
2. Jalankan server Laravel:
   ```powershell
   cd ..\web
   php artisan serve
   ```
3. Buka `http://127.0.0.1:8000` di browser.
