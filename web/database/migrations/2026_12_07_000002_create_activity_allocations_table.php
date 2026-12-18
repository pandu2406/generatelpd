<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('activity_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('surat_tugas_id')->constrained('surat_tugas')->cascadeOnDelete();
            $table->unsignedInteger('row_no')->default(0);
            $table->string('kd_kab', 10)->nullable();
            $table->string('nm_kab', 100)->nullable();
            $table->string('kd_kec', 10)->nullable();
            $table->string('nm_kec', 120);
            $table->string('kd_desa', 10)->nullable();
            $table->string('nm_desa', 120);
            $table->string('kd_sls', 10)->nullable();
            $table->string('kd_subsls', 10)->nullable();
            $table->string('nm_sls', 180)->nullable();
            $table->string('nks', 30)->nullable();
            $table->foreignId('ppl_officer_id')->nullable()->constrained('officers')->nullOnDelete();
            $table->foreignId('pml_officer_id')->nullable()->constrained('officers')->nullOnDelete();
            $table->string('ppl_name', 150)->nullable();
            $table->string('pml_name', 150)->nullable();
            $table->timestamps();

            $table->index(['surat_tugas_id', 'nm_desa']);
        });

        Schema::table('trip_reports', function (Blueprint $table) {
            $table->foreignId('allocation_id')->nullable()->after('surat_tugas_id')
                ->constrained('activity_allocations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trip_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('allocation_id');
        });
        Schema::dropIfExists('activity_allocations');
    }
};
