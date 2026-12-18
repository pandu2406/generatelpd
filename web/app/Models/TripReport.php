<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripReport extends Model
{
    protected $fillable = [
        'officer_id',
        'surat_tugas_id',
        'allocation_id',
        'tanggal_tugas',
        'tanggal_laporan',
        'desa',
        'kecamatan',
        'petugas_didampingi',
        'tujuan_tugas_custom',
        'waktu_berangkat',
        'waktu_lapor',
        'waktu_kegiatan',
        'waktu_kembali',
        'resume_custom',
        'kendala',
        'geotag_photo_path',
        'geotag_sha256',
        'geotag_dhash',
        'geotag_date',
        'geotag_time',
        'geotag_lat',
        'geotag_lon',
        'geotag_app',
        'geotag_raw_ocr',
        'visum_photo_path',
        'visum_date_input',
        'visum_date_ocr',
        'visum_fisik_diserahkan',
        'visum_raw_ocr',
        'validation_status',
        'validation_notes',
        'override_conflict',
        'docx_path',
    ];

    protected $casts = [
        'tanggal_tugas' => 'date',
        'tanggal_laporan' => 'date',
        'geotag_date' => 'date',
        'visum_date_input' => 'date',
        'visum_date_ocr' => 'date',
        'visum_fisik_diserahkan' => 'boolean',
        'override_conflict' => 'boolean',
        'validation_notes' => 'array',
    ];

    public function officer(): BelongsTo
    {
        return $this->belongsTo(Officer::class);
    }

    public function suratTugas(): BelongsTo
    {
        return $this->belongsTo(SuratTugas::class);
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(ActivityAllocation::class, 'allocation_id');
    }
}
