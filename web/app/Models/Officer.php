<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Officer extends Model
{
    protected $fillable = [
        'nama',
        'tipe',
        'identitas_nomor',
        'email',
        'nik',
        'sobat_id',
        'jabatan',
        'unit_kerja',
        'alamat_wilayah',
        'no_hp',
        'aktif',
        'spaneng_source',
        'spaneng_ref_id',
        'last_synced_at',
    ];

    protected $casts = [
        'aktif' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function tripReports(): HasMany
    {
        return $this->hasMany(TripReport::class);
    }

    public function labelIdentitas(): string
    {
        return $this->tipe === 'pegawai' ? 'NIP' : 'ID Sobat / NIK';
    }

    public function labelIdentitasTtd(): string
    {
        $prefix = $this->tipe === 'pegawai' ? 'NIP.' : 'ID Sobat.';
        $num = $this->identitas_nomor ?: '-';
        return "{$prefix} {$num}";
    }
}
