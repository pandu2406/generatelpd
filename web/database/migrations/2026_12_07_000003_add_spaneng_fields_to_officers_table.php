<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('officers', function (Blueprint $table) {
            $table->string('spaneng_source', 30)->nullable()->after('aktif');
            $table->string('spaneng_ref_id', 40)->nullable()->after('spaneng_source');
            $table->string('nik', 25)->nullable()->after('identitas_nomor');
            $table->string('sobat_id', 25)->nullable()->after('nik');
            $table->string('alamat_wilayah', 200)->nullable()->after('unit_kerja');
            $table->timestamp('last_synced_at')->nullable()->after('spaneng_ref_id');
            $table->index(['spaneng_source', 'spaneng_ref_id']);
        });
    }

    public function down(): void
    {
        Schema::table('officers', function (Blueprint $table) {
            $table->dropIndex(['spaneng_source', 'spaneng_ref_id']);
            $table->dropColumn([
                'spaneng_source',
                'spaneng_ref_id',
                'nik',
                'sobat_id',
                'alamat_wilayah',
                'last_synced_at',
            ]);
        });
    }
};
