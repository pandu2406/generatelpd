<?php

namespace App\Services;

use Carbon\Carbon;

class IndonesianDateHelper
{
    private const DAYS = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jum’at',
        'Saturday' => 'Sabtu',
    ];

    private const MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public static function formatTanggal(Carbon|string $date): string
    {
        $c = $date instanceof Carbon ? $date : Carbon::parse($date);
        $bulan = self::MONTHS[$c->month] ?? $c->format('F');
        return "{$c->day} {$bulan} {$c->year}";
    }

    public static function formatHari(Carbon|string $date): string
    {
        $c = $date instanceof Carbon ? $date : Carbon::parse($date);
        return self::DAYS[$c->format('l')] ?? $c->format('l');
    }

    public static function formatHariTanggal(Carbon|string $date): string
    {
        return self::formatHari($date) . '/ ' . self::formatTanggal($date);
    }

    /**
     * Derive natural schedule blocks around the geotag photo time (e.g. "11:03").
     */
    public static function buildScheduleTimes(?string $photoTime): array
    {
        if (!$photoTime || !preg_match('/^(\d{1,2}):(\d{2})$/', $photoTime, $m)) {
            return [
                'berangkat' => '07.30 – 10.00',
                'lapor' => '10.00 – 11.00',
                'kegiatan' => '11.00 – 14.30',
                'kembali' => '14.30 – 16.00',
            ];
        }

        $hour = (int) $m[1];
        $min = (int) $m[2];
        $photoMinutes = $hour * 60 + $min;

        // Ensure photoMinutes always falls strictly inside [kegiatanStart, kegiatanEnd]
        $departStart = 7 * 60 + 30;
        $kegiatanStart = max(9 * 60, min($photoMinutes - ($photoMinutes % 30), 13 * 60));
        $laporStart = max($departStart + 60, $kegiatanStart - 60);
        $minEndForPhoto = (int) (ceil(($photoMinutes + 15) / 30) * 30);
        $kegiatanEnd = min(18 * 60, max($kegiatanStart + 180, $minEndForPhoto));
        $kegiatanEnd -= ($kegiatanEnd % 30);
        $returnEnd = min(19 * 60, $kegiatanEnd + 60);

        $fmt = fn (int $mins) => sprintf('%02d.%02d', intdiv($mins, 60), $mins % 60);

        return [
            'berangkat' => $fmt($departStart) . ' – ' . $fmt($laporStart),
            'lapor' => $fmt($laporStart) . ' – ' . $fmt($kegiatanStart),
            'kegiatan' => $fmt($kegiatanStart) . ' – ' . $fmt($kegiatanEnd),
            'kembali' => $fmt($kegiatanEnd) . ' – ' . $fmt($returnEnd),
        ];
    }
}
