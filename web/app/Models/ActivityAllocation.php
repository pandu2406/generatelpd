<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityAllocation extends Model
{
    protected $fillable = [
        'surat_tugas_id',
        'row_no',
        'kd_kab',
        'nm_kab',
        'kd_kec',
        'nm_kec',
        'kd_desa',
        'nm_desa',
        'kd_sls',
        'kd_subsls',
        'nm_sls',
        'nks',
        'ppl_officer_id',
        'pml_officer_id',
        'ppl_name',
        'pml_name',
    ];

    public function suratTugas(): BelongsTo
    {
        return $this->belongsTo(SuratTugas::class);
    }

    public function pplOfficer(): BelongsTo
    {
        return $this->belongsTo(Officer::class, 'ppl_officer_id');
    }

    public function pmlOfficer(): BelongsTo
    {
        return $this->belongsTo(Officer::class, 'pml_officer_id');
    }

    public function tripReports(): HasMany
    {
        return $this->hasMany(TripReport::class, 'allocation_id');
    }

    public function displayDesa(): string
    {
        return ucwords(strtolower(trim($this->nm_desa)));
    }

    public function displayKecamatan(): string
    {
        return ucwords(strtolower(trim($this->nm_kec)));
    }
}
