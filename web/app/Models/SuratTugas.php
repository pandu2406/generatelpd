<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuratTugas extends Model
{
    protected $table = 'surat_tugas';

    protected $fillable = [
        'nomor_st',
        'tanggal_st',
        'tanggal_mulai',
        'tanggal_selesai',
        'nama_kegiatan',
        'tujuan_tugas',
        'tujuan_tugas_mitra',
        'pembebanan_pembiayaan',
        'default_kendala',
        'gdrive_folder_url',
        'st_file_path',
        'st_original_name',
        'alokasi_file_path',
        'alokasi_original_name',
        'jatah_ppl',
        'jatah_pml',
    ];

    protected $casts = [
        'tanggal_st' => 'date',
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'jatah_ppl' => 'integer',
        'jatah_pml' => 'integer',
    ];

    public function tripReports(): HasMany
    {
        return $this->hasMany(TripReport::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ActivityAllocation::class);
    }
}
