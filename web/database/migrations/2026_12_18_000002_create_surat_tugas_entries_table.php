<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surat_tugas_entries', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->unique();
            $table->string('sheet_name', 60);
            $table->unsignedInteger('row_no');
            $table->foreignId('officer_id')->nullable()->constrained('officers')->nullOnDelete();
            $table->foreignId('surat_tugas_id')->nullable()->constrained('surat_tugas')->nullOnDelete();
            $table->string('nama_raw', 180);
            $table->string('nip_raw', 60)->nullable();
            $table->string('jabatan_raw', 180)->nullable();
            $table->string('pangkat_gol', 80)->nullable();
            $table->text('tugas');
            $table->date('tanggal_st')->nullable();
            $table->string('tanggal_st_raw', 80)->nullable();
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_selesai')->nullable();
            $table->string('tanggal_berangkat_raw', 100)->nullable();
            $table->string('no_surtu', 40)->nullable()->index();
            $table->string('no_spd', 60)->nullable();
            $table->unsignedTinyInteger('bulan_spd')->nullable();
            $table->unsignedSmallInteger('tahun')->nullable()->index();
            $table->timestamps();

            $table->index(['officer_id', 'tanggal_mulai', 'tanggal_selesai'], 'st_entries_officer_dates_idx');
            $table->index(['tahun', 'bulan_spd'], 'st_entries_tahun_bulan_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surat_tugas_entries');
    }
};
