<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_tugas', function (Blueprint $table) {
            $table->string('alokasi_file_path')->nullable()->after('st_original_name');
            $table->string('alokasi_original_name')->nullable()->after('alokasi_file_path');
        });
    }

    public function down(): void
    {
        Schema::table('surat_tugas', function (Blueprint $table) {
            $table->dropColumn(['alokasi_file_path', 'alokasi_original_name']);
        });
    }
};
