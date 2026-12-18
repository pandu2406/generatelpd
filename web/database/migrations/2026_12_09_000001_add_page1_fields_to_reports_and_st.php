<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_tugas', function (Blueprint $table) {
            $table->text('tujuan_tugas_mitra')->nullable()->after('tujuan_tugas');
        });

        Schema::table('trip_reports', function (Blueprint $table) {
            $table->text('tujuan_tugas_custom')->nullable()->after('petugas_didampingi');
        });
    }

    public function down(): void
    {
        Schema::table('surat_tugas', function (Blueprint $table) {
            $table->dropColumn('tujuan_tugas_mitra');
        });

        Schema::table('trip_reports', function (Blueprint $table) {
            $table->dropColumn('tujuan_tugas_custom');
        });
    }
};
