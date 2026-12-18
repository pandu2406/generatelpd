<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuratTugasEntry extends Model
{
    protected $table = 'surat_tugas_entries';

    protected $fillable = [
        'source_key',
        'sheet_name',
        'row_no',
        'officer_id',
        'surat_tugas_id',
        'nama_raw',
        'nip_raw',
        'jabatan_raw',
        'pangkat_gol',
        'tugas',
        'tanggal_st',
        'tanggal_st_raw',
        'tanggal_mulai',
        'tanggal_selesai',
        'tanggal_berangkat_raw',
        'no_surtu',
        'no_spd',
        'bulan_spd',
        'tahun',
    ];

    protected $casts = [
        'tanggal_st' => 'date',
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'bulan_spd' => 'integer',
        'tahun' => 'integer',
        'row_no' => 'integer',
    ];

    public function officer(): BelongsTo
    {
        return $this->belongsTo(Officer::class);
    }

    public function suratTugas(): BelongsTo
    {
        return $this->belongsTo(SuratTugas::class);
    }
}
