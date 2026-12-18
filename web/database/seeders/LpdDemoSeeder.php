<?php

namespace Database\Seeders;

use App\Models\Officer;
use App\Models\SuratTugas;
use Illuminate\Database\Seeder;

class LpdDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Officer::count() === 0) {
            Officer::insert([
                [
                    'nama' => 'Maulana Pandudinata, S.Tr.Stat.',
                    'tipe' => 'pegawai',
                    'identitas_nomor' => '20000624 202412 1 001',
                    'jabatan' => 'Pranata Komputer Ahli Pertama',
                    'unit_kerja' => 'BPS Kabupaten Batang Hari',
                    'no_hp' => '081200000001',
                    'aktif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'nama' => 'Sari Mustifah',
                    'tipe' => 'mitra',
                    'identitas_nomor' => '150424010012',
                    'jabatan' => 'Mitra Statistik (PCL)',
                    'unit_kerja' => 'BPS Kabupaten Batang Hari',
                    'no_hp' => '081200000002',
                    'aktif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'nama' => 'Budi Santoso',
                    'tipe' => 'mitra',
                    'identitas_nomor' => '150424010035',
                    'jabatan' => 'Mitra Statistik (PCL)',
                    'unit_kerja' => 'BPS Kabupaten Batang Hari',
                    'no_hp' => '081200000003',
                    'aktif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        if (SuratTugas::count() === 0) {
            SuratTugas::insert([
                [
                    'nomor_st' => 'B-2540/15040/KP.650/2026',
                    'tanggal_st' => '2026-10-28',
                    'tanggal_mulai' => '2026-11-01',
                    'tanggal_selesai' => '2026-11-30',
                    'nama_kegiatan' => 'Sakernas November 2026',
                    'tujuan_tugas' => 'Melakukan Pengawasan dan Pemeriksaan Kegiatan Pendataan Rumah Tangga Sampel Sakernas November 2026',
                    'pembebanan_pembiayaan' => 'DIPA BPS Kabupaten Batang Hari TA 2026',
                    'default_kendala' => 'kesulitan menemui beberapa responden sebab sebagian besar merupakan petani yang kerja di kebun dari pagi sampai sore dan kembali besok paginya lagi. Sehingga petugas perlu melakukan probing dan mencocokkan jadwal dengan calon responden.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'nomor_st' => 'B-2610/15040/KP.650/2026',
                    'tanggal_st' => '2026-11-25',
                    'tanggal_mulai' => '2026-12-01',
                    'tanggal_selesai' => '2026-12-20',
                    'nama_kegiatan' => 'Pemutakhiran Wilkerstat / Lapangan Desember 2026',
                    'tujuan_tugas' => 'Melakukan Pendataan dan Pemutakhiran Muatan Lapangan di Wilayah Desa/Kelurahan Kabupaten Batang Hari',
                    'pembebanan_pembiayaan' => 'DIPA BPS Kabupaten Batang Hari TA 2026',
                    'default_kendala' => 'beberapa rumah tangga sedang tidak berada di tempat pada jam kerja dan akses jalan dusun agak licin akibat hujan. Petugas melakukan kunjungan ulang serta konfirmasi ke ketua RT setempat.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }
    }
}
