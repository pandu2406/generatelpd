<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('officers', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->enum('tipe', ['pegawai', 'mitra'])->default('mitra');
            $table->string('identitas_nomor')->nullable(); // NIP for pegawai, ID Sobat / NIK for mitra
            $table->string('jabatan')->default('Mitra Statistik');
            $table->string('unit_kerja')->default('BPS Kabupaten Batang Hari');
            $table->string('no_hp')->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('surat_tugas', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_st');
            $table->date('tanggal_st');
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('nama_kegiatan');
            $table->text('tujuan_tugas');
            $table->string('pembebanan_pembiayaan')->nullable();
            $table->text('default_kendala')->nullable();
            $table->timestamps();
        });

        Schema::create('trip_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('officer_id')->constrained('officers')->cascadeOnDelete();
            $table->foreignId('surat_tugas_id')->constrained('surat_tugas')->cascadeOnDelete();
            $table->date('tanggal_tugas');
            $table->date('tanggal_laporan');

            $table->string('desa');
            $table->string('kecamatan');
            $table->string('petugas_didampingi')->nullable();

            $table->string('waktu_berangkat')->default('07.30 – 10.00');
            $table->string('waktu_lapor')->default('10.00 – 11.00');
            $table->string('waktu_kegiatan')->default('11.00 – 14.30');
            $table->string('waktu_kembali')->default('14.30 – 16.00');

            $table->text('resume_custom')->nullable();
            $table->text('kendala');

            // Geotag photo & extracted metadata
            $table->string('geotag_photo_path')->nullable();
            $table->string('geotag_sha256', 64)->nullable()->index();
            $table->string('geotag_dhash', 16)->nullable();
            $table->date('geotag_date')->nullable();
            $table->string('geotag_time', 10)->nullable();
            $table->decimal('geotag_lat', 10, 7)->nullable();
            $table->decimal('geotag_lon', 10, 7)->nullable();
            $table->string('geotag_app')->nullable();
            $table->text('geotag_raw_ocr')->nullable();

            // Physical Visum proof photo & date consistency
            $table->string('visum_photo_path')->nullable();
            $table->date('visum_date_input')->nullable();
            $table->date('visum_date_ocr')->nullable();
            $table->boolean('visum_fisik_diserahkan')->default(false);
            $table->text('visum_raw_ocr')->nullable();

            // Validation & output
            $table->enum('validation_status', ['valid', 'warning', 'conflict'])->default('valid');
            $table->json('validation_notes')->nullable();
            $table->boolean('override_conflict')->default(false);
            $table->string('docx_path')->nullable();

            $table->timestamps();
            $table->index(['officer_id', 'tanggal_tugas']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_reports');
        Schema::dropIfExists('surat_tugas');
        Schema::dropIfExists('officers');
    }
};
