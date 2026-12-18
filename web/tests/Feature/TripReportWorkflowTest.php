<?php

namespace Tests\Feature;

use App\Models\ActivityAllocation;
use App\Models\Officer;
use App\Models\SuratTugas;
use App\Models\TripReport;
use App\Services\AllocationImportService;
use App\Services\ConflictValidatorService;
use App\Services\RustEngineService;
use App\Services\SpanengSyncService;
use App\Services\WhatsAppExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class TripReportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Officer $mitra;
    private SuratTugas $st;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mitra = Officer::create([
            'nama' => 'Sari Mustifah',
            'tipe' => 'mitra',
            'identitas_nomor' => '150424010012',
            'jabatan' => 'Mitra Statistik (PCL)',
            'unit_kerja' => 'BPS Kabupaten Batang Hari',
        ]);

        $this->st = SuratTugas::create([
            'nomor_st' => 'B-2540/15040/KP.650/2026',
            'tanggal_st' => '2026-10-28',
            'tanggal_mulai' => '2026-11-01',
            'tanggal_selesai' => '2026-11-30',
            'nama_kegiatan' => 'Sakernas November 2026',
            'tujuan_tugas' => 'Melakukan Pengawasan dan Pemeriksaan Kegiatan Pendataan Rumah Tangga Sampel Sakernas November 2026',
            'pembebanan_pembiayaan' => 'DIPA BPS Batang Hari',
        ]);
    }

    public function test_pages_render_successfully(): void
    {
        $this->get('/')->assertOk();
        $this->get('/kegiatan')->assertOk();
        $this->get('/input')->assertOk();
        $this->get('/master')->assertOk();
        $this->get('/alokasi')->assertOk();
    }

    public function test_pdf_allocation_import_and_allocation_guard(): void
    {
        $pdfPath = 'C:\Users\Pandu\Downloads\Alokasi Petugas SPKRT TW 1 (1).pdf';
        if (!file_exists($pdfPath)) {
            $this->markTestSkipped('Sample SPKRT allocation PDF not present.');
        }

        $stSpkrt = SuratTugas::create([
            'nomor_st' => 'B-100/15040/KP.650/2026',
            'tanggal_st' => '2026-01-02',
            'tanggal_mulai' => '2026-01-05',
            'tanggal_selesai' => '2026-03-31',
            'nama_kegiatan' => 'SPKRT Triwulan I 2026',
            'tujuan_tugas' => 'Pendataan Survei Pola Konsumsi Rumah Tangga Triwulan I',
        ]);

        $importer = app(AllocationImportService::class);
        $res = $importer->importFromPdf($stSpkrt, $pdfPath, true);

        $this->assertSame(63, $res['rows_imported']);
        $this->assertSame(63, ActivityAllocation::where('surat_tugas_id', $stSpkrt->id)->count());

        // /alokasi shows activity list first (with link to detail), not the SLS table yet
        $this->get('/alokasi')
            ->assertOk()
            ->assertSee('Daftar Kegiatan')
            ->assertSee('SPKRT Triwulan I 2026')
            ->assertDontSee('PPL (Mitra) &amp; Status Visum/LPD', false);

        // Selecting a kegiatan shows its allocation & visum detail table
        $this->get('/alokasi?surat_tugas_id=' . $stSpkrt->id)
            ->assertOk()
            ->assertSee('Kembali ke Daftar Kegiatan')
            ->assertSee('Pariha');

        // Verify Sari Mustifah is not in SPKRT allocation
        $validator = new ConflictValidatorService();
        $out = $validator->validate([
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $stSpkrt->id,
            'tanggal_tugas' => '2026-01-15',
            'tanggal_laporan' => '2026-01-16',
            'desa' => 'Tapah Sari',
            'visum_date_input' => '2026-01-15',
        ]);
        $codes = collect($out['notes'])->pluck('code')->all();
        $this->assertContains('NOT_IN_ACTIVITY_ALLOCATION', $codes);

        // Verify Pariha is assigned to Simpang Sungai Rengas, so Desa Sridadi triggers ALLOCATION_DESA_MISMATCH
        $pariha = Officer::where('nama', 'Pariha')->first();
        $this->assertNotNull($pariha);
        $out2 = $validator->validate([
            'officer_id' => $pariha->id,
            'surat_tugas_id' => $stSpkrt->id,
            'tanggal_tugas' => '2026-01-15',
            'tanggal_laporan' => '2026-01-16',
            'desa' => 'Sridadi',
            'visum_date_input' => '2026-01-15',
        ]);
        $codes2 = collect($out2['notes'])->pluck('code')->all();
        $this->assertContains('ALLOCATION_DESA_MISMATCH', $codes2);
    }

    public function test_conflict_validator_detects_schedule_and_date_collisions(): void
    {
        TripReport::create([
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $this->st->id,
            'tanggal_tugas' => '2026-11-20',
            'tanggal_laporan' => '2026-11-23',
            'desa' => 'Belanti Jaya',
            'kecamatan' => 'Mersam',
            'kendala' => 'Responden di kebun.',
            'geotag_sha256' => str_repeat('a', 64),
            'visum_date_input' => '2026-11-20',
            'validation_status' => 'valid',
        ]);

        $stOther = SuratTugas::create([
            'nomor_st' => 'B-2541/15040/KP.650/2026',
            'tanggal_st' => '2026-10-28',
            'tanggal_mulai' => '2026-11-01',
            'tanggal_selesai' => '2026-11-30',
            'nama_kegiatan' => 'Susenas November 2026',
            'tujuan_tugas' => 'Pengawasan Susenas',
        ]);

        $validator = new ConflictValidatorService();
        $res = $validator->validate([
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $stOther->id,
            'tanggal_tugas' => '2026-11-20',
            'tanggal_laporan' => '2026-11-23',
            'desa' => 'Sridadi',
            'geotag_date' => '2026-11-19',
            'visum_date_input' => '2026-11-21',
            'geotag_sha256' => str_repeat('a', 64),
            'geo_detected_desa' => 'Belanti Jaya',
        ]);

        $codes = collect($res['notes'])->pluck('code')->all();
        $this->assertSame('conflict', $res['status']);
        $this->assertContains('SCHEDULE_COLLISION', $codes);
        $this->assertContains('GEOTAG_DATE_MISMATCH', $codes);
        $this->assertContains('VISUM_DATE_MISMATCH', $codes);
        $this->assertContains('PHOTO_VISUM_MISMATCH', $codes);
        $this->assertContains('GPS_DESA_MISMATCH', $codes);
        $this->assertContains('DUPLICATE_PHOTO_EXACT', $codes);
        $this->assertContains('MISSING_PEMBEBANAN', $codes);

        // Same ST + different desa on same day triggers warning SAME_ST_MULTI_DESA (not conflict)
        $sameStRes = $validator->validate([
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $this->st->id,
            'tanggal_tugas' => '2026-11-20',
            'tanggal_laporan' => '2026-11-21',
            'desa' => 'Sridadi',
            'visum_date_input' => '2026-11-20',
        ]);
        $sameStCodes = collect($sameStRes['notes'])->pluck('code')->all();
        $this->assertSame('warning', $sameStRes['status']);
        $this->assertContains('SAME_ST_MULTI_DESA', $sameStCodes);

        // National holiday (2026-08-17) + out-of-Batang-Hari GPS (-1.6101, 103.6131 Kota Jambi)
        $noIdOfficer = Officer::create([
            'nama' => 'Petugas Tanpa ID',
            'tipe' => 'mitra',
            'jabatan' => 'Mitra Statistik',
            'unit_kerja' => 'BPS Batang Hari',
        ]);
        $boundsRes = $validator->validate([
            'officer_id' => $noIdOfficer->id,
            'surat_tugas_id' => $this->st->id,
            'tanggal_tugas' => '2026-08-17',
            'tanggal_laporan' => '2026-08-18',
            'desa' => 'Sridadi',
            'visum_date_input' => '2026-08-17',
            'geotag_lat' => -1.610100,
            'geotag_lon' => 103.613100,
            'geo_polygon_desa' => '',
        ]);
        $boundsCodes = collect($boundsRes['notes'])->pluck('code')->all();
        $this->assertSame('conflict', $boundsRes['status']);
        $this->assertContains('NATIONAL_HOLIDAY_TRIP', $boundsCodes);
        $this->assertContains('OUT_OF_BATANGHARI_BOUNDS', $boundsCodes);
        $this->assertContains('MISSING_OFFICER_IDENTITY', $boundsCodes);
    }

    public function test_rust_engine_end_to_end_store_and_docx_generation(): void
    {
        $samplePhoto = base_path('../../../brain/a42e6673-87f1-411a-8d1c-b1dc597aeb7a/scratch/image2.png');
        if (!file_exists($samplePhoto)) {
            $this->markTestSkipped('Sample Timemark photo not present.');
        }

        $uploaded = new UploadedFile($samplePhoto, 'timemark.png', 'image/png', null, true);

        $response = $this->post('/reports', [
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $this->st->id,
            'tanggal_tugas' => '2026-11-20',
            'tanggal_laporan' => '2026-11-23',
            'desa' => 'Belanti Jaya',
            'kecamatan' => 'Mersam',
            'kendala' => 'Responden berkebun pagi hingga sore.',
            'geotag_photo' => $uploaded,
            'visum_date_input' => '2026-11-20',
            'visum_fisik_diserahkan' => '1',
        ]);

        $response->assertRedirect();
        $report = TripReport::first();
        $this->assertNotNull($report);
        $this->assertSame('2026-11-20', $report->geotag_date?->format('Y-m-d'));
        $this->assertSame('11:03', $report->geotag_time);
        $this->assertNotNull($report->docx_path);

        $dl = $this->get(route('reports.download', $report));
        $dl->assertOk();
    }

    public function test_spaneng_sync_enriches_existing_officers_and_creates_new(): void
    {
        $pariha = Officer::create([
            'nama' => 'Pariha',
            'tipe' => 'mitra',
            'jabatan' => 'Mitra Statistik (PPL)',
            'unit_kerja' => 'BPS Kabupaten Batang Hari',
        ]);

        Process::fake([
            '*' => Process::result(output: json_encode([
                'ok' => true,
                'tahun' => '2026',
                'mitra' => [
                    [
                        'id_mitra' => '999',
                        'nama' => 'Pariha',
                        'nik' => '1504010000000001',
                        'sobat_id' => '150424019999',
                        'posisi' => 'Mitra Pendataan',
                        'no_hp' => '6281234567890',
                        'kecamatan_nama' => 'MARO SEBO ULU',
                        'desa_nama' => 'SIMPANG SUNGAI RENGAS',
                    ],
                ],
                'pegawai' => [
                    [
                        'id_peg' => '340063308',
                        'nama' => 'Maulana Pandudinata, S.Tr.Stat.',
                        'nip' => '200006242024121001',
                        'jabatan' => 'Pranata Komputer Ahli Pertama',
                    ],
                ],
            ])),
        ]);

        $res = app(SpanengSyncService::class)->sync('2026');
        $this->assertSame(1, $res['updated']);
        $this->assertSame(1, $res['created']);

        $pariha->refresh();
        $this->assertSame('150424019999', $pariha->identitas_nomor);
        $this->assertSame('spaneng_mitra', $pariha->spaneng_source);
        $this->assertStringContainsString('Simpang Sungai Rengas', $pariha->alamat_wilayah);

        $peg = Officer::where('spaneng_ref_id', '340063308')->first();
        $this->assertNotNull($peg);
        $this->assertSame('20000624 202412 1 001', $peg->identitas_nomor);
    }

    public function test_simplified_one_photo_submit_and_allocation_match(): void
    {
        $samplePhoto = base_path('../../../brain/a42e6673-87f1-411a-8d1c-b1dc597aeb7a/scratch/image2.png');
        if (!file_exists($samplePhoto)) {
            $this->markTestSkipped('Sample Timemark photo not present.');
        }

        ActivityAllocation::create([
            'surat_tugas_id' => $this->st->id,
            'row_no' => 1,
            'nm_kec' => 'MERSAM',
            'nm_desa' => 'BELANTI JAYA',
            'ppl_officer_id' => $this->mitra->id,
            'ppl_name' => $this->mitra->nama,
        ]);

        // Match allocation endpoint by village name
        $matchRes = $this->getJson('/ajax/match-allocation?desa=Belanti+Jaya&surat_tugas_id=' . $this->st->id);
        $matchRes->assertOk()->assertJsonPath('matches.0.ppl_name', 'Sari Mustifah');

        // Submit with ONLY geotag photo + officer + ST + tanggal + desa/kecamatan (no visum photo/date, no kendala, no tanggal_laporan)
        $uploaded = new UploadedFile($samplePhoto, 'timemark.png', 'image/png', null, true);
        $res = $this->post('/reports', [
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $this->st->id,
            'tanggal_tugas' => '2026-11-20',
            'desa' => 'Belanti Jaya',
            'kecamatan' => 'Mersam',
            'geotag_photo' => $uploaded,
        ]);

        $res->assertRedirect(route('reports.create'));
        $res->assertSessionHas('generated_report_id');
        $rep = TripReport::first();
        $this->assertNotNull($rep);
        $this->assertSame('2026-11-20', $rep->visum_date_input?->format('Y-m-d'));
        $this->assertNotEmpty($rep->kendala);
        $this->assertNotNull($rep->docx_path);
    }

    public function test_ajax_analyze_photo_returns_clean_official_wilayah(): void
    {
        $visumSample = 'C:\Users\Pandu\Downloads\WhatsApp Image 2026-12-07 at 14.45.47.jpeg';
        if (!file_exists($visumSample)) {
            $this->markTestSkipped('Sample WhatsApp Timemark photo not present.');
        }

        $uploaded = new UploadedFile($visumSample, 'visum.jpg', 'image/jpeg', null, true);
        $res = $this->postJson('/ajax/analyze-photo', ['photo' => $uploaded]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('analysis.best_date', '2026-10-22')
            ->assertJsonPath('analysis.best_time', '16:38')
            ->assertJsonPath('analysis.resolved_desa', 'Tapah Sari')
            ->assertJsonPath('analysis.resolved_kecamatan', 'Mersam')
            ->assertJsonPath('analysis.clean_location', 'Tapah Sari, Kec. Mersam, Kab. Batang Hari')
            ->assertJsonPath('analysis.tanggal_hari_indo', 'Kamis, 22 Oktober 2026')
            ->assertJsonPath('analysis.detection_method', 'GeoJSON Point-in-Polygon');
    }

    public function test_whatsapp_export_zip_filters_screenshots_matches_phone_and_groups_photos(): void
    {
        $photo1 = 'C:\Users\Pandu\Downloads\WhatsApp Image 2026-12-07 at 14.45.47.jpeg';
        if (!file_exists($photo1)) {
            $this->markTestSkipped('Sample WhatsApp Timemark photo not present.');
        }

        // Give mitra a realistic phone number matching _chat.txt sender
        $this->mitra->update(['no_hp' => '6281343058292']);

        // Create a white Excel/FASIH-style screenshot (should be ignored automatically)
        $tmpDir = storage_path('app/tmp/test_wa_' . uniqid());
        mkdir($tmpDir, 0775, true);
        $screenPath = $tmpDir . '/IMG-SCREEN.png';
        $im = imagecreatetruecolor(800, 600);
        $white = imagecolorallocate($im, 255, 255, 255);
        $gray = imagecolorallocate($im, 210, 210, 210);
        imagefilledrectangle($im, 0, 0, 800, 600, $white);
        imagefilledrectangle($im, 20, 20, 780, 70, $gray);
        imagepng($im, $screenPath);
        imagedestroy($im);

        $chatTxt = "\u{200E}22/10/26, 16:38 - +62 813-4305-8292: \u{200E}IMG-20261022-WA0001.jpg (file attached)\n"
            . "22/10/26, 16:40 - +62 813-4305-8292: IMG-20261022-WA0002.jpg (file attached)\n"
            . "22/10/26, 17:00 - +62 813-4305-8292: IMG-SCREEN.png (file attached)\n";

        $zipPath = $tmpDir . '/wa_export.zip';
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('_chat.txt', $chatTxt);
        $zip->addFile($photo1, 'IMG-20261022-WA0001.jpg');
        $zip->addFile($photo1, 'IMG-20261022-WA0002.jpg');
        $zip->addFile($screenPath, 'IMG-SCREEN.png');
        $zip->close();

        $uploadedZip = new UploadedFile($zipPath, 'wa_export.zip', 'application/zip', null, true);

        $res = $this->postJson('/ajax/import-wa', [
            'surat_tugas_id' => $this->st->id,
            'wa_zip' => $uploadedZip,
        ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('has_chat_txt', true)
            ->assertJsonPath('stats.total_uploaded', 3)
            ->assertJsonPath('stats.field_photos', 2)
            ->assertJsonPath('stats.ignored_count', 1)
            ->assertJsonPath('stats.report_groups', 1)
            ->assertJsonPath('groups.0.officer_id', $this->mitra->id)
            ->assertJsonPath('groups.0.match_method', 'No. HP Spaneng')
            ->assertJsonPath('groups.0.photo_count', 2)
            ->assertJsonPath('groups.0.desa', 'Tapah Sari');

        @unlink($screenPath);
        @unlink($zipPath);
        @rmdir($tmpDir);
    }

    public function test_master_surat_tugas_saves_gdrive_folder_url(): void
    {
        $url = 'https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUvWxYz';
        $res = $this->post(route('master.st.store'), [
            'nomor_st' => 'B-9999/15040/KP.650/2026',
            'tanggal_st' => '2026-11-01',
            'tanggal_mulai' => '2026-11-10',
            'tanggal_selesai' => '2026-11-25',
            'nama_kegiatan' => 'Sakernas Sync GDrive',
            'tujuan_tugas' => 'Melakukan pengawasan lapangan Sakernas',
            'gdrive_folder_url' => $url,
        ]);

        $res->assertRedirect();
        $st = SuratTugas::where('nomor_st', 'B-9999/15040/KP.650/2026')->first();
        $this->assertNotNull($st);
        $this->assertSame($url, $st->gdrive_folder_url);

        $page = $this->get(route('master.index'));
        $page->assertOk()->assertSee($url, false);
    }

    public function test_ajax_sync_gdrive_groups_subfolder_photos_and_filters_screenshots(): void
    {
        $photo1 = 'C:\Users\Pandu\Downloads\WhatsApp Image 2026-12-07 at 14.45.47.jpeg';
        if (!file_exists($photo1)) {
            $this->markTestSkipped('Sample WhatsApp Timemark photo not present.');
        }

        // Write a tiny local python stub implementing sync_gdrive.py's JSON contract
        // while keeping the real Rust engine + WhatsAppExportService pipeline active.
        $stubDir = storage_path('app/tmp/test_gdrive_' . uniqid());
        mkdir($stubDir, 0775, true);

        $screenSrc = $stubDir . DIRECTORY_SEPARATOR . 'screen_src.png';
        $im = imagecreatetruecolor(800, 600);
        $white = imagecolorallocate($im, 255, 255, 255);
        $gray = imagecolorallocate($im, 210, 210, 210);
        imagefilledrectangle($im, 0, 0, 800, 600, $white);
        imagefilledrectangle($im, 20, 20, 780, 70, $gray);
        imagepng($im, $screenSrc);
        imagedestroy($im);

        $stubPy = $stubDir . DIRECTORY_SEPARATOR . 'stub_sync_gdrive.py';
        $stubCode = "import json, os, shutil, sys\n"
            . "dest = sys.argv[2]\n"
            . "os.makedirs(dest, exist_ok=True)\n"
            . "p1 = os.path.join(dest, 'foto1.jpg')\n"
            . "p2 = os.path.join(dest, 'screen.png')\n"
            . "shutil.copyfile(" . json_encode($photo1) . ", p1)\n"
            . "shutil.copyfile(" . json_encode($screenSrc) . ", p2)\n"
            . "print(json.dumps({\n"
            . "  'ok': True,\n"
            . "  'folder_id': '1FakeDriveFolderId123',\n"
            . "  'files': [\n"
            . "    {'path': p1, 'orig_name': 'foto_tapah_sari.jpg', 'sender_hint': 'Sari Mustifah'},\n"
            . "    {'path': p2, 'orig_name': 'screenshot_fasih.png', 'sender_hint': 'Sari Mustifah'},\n"
            . "  ],\n"
            . "  'chat_txt_path': None\n"
            . "}))\n";
        file_put_contents($stubPy, $stubCode);
        config(['lpd.sync_gdrive_script' => $stubPy]);

        $res = $this->postJson('/ajax/sync-gdrive', [
            'surat_tugas_id' => $this->st->id,
            'gdrive_url' => 'https://drive.google.com/drive/folders/1FakeDriveFolderId123',
        ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('folder_id', '1FakeDriveFolderId123')
            ->assertJsonPath('downloaded_count', 2)
            ->assertJsonPath('stats.total_uploaded', 2)
            ->assertJsonPath('stats.field_photos', 1)
            ->assertJsonPath('stats.ignored_count', 1)
            ->assertJsonPath('stats.report_groups', 1)
            ->assertJsonPath('groups.0.officer_id', $this->mitra->id)
            ->assertJsonPath('groups.0.sender_raw', 'Sari Mustifah')
            ->assertJsonPath('groups.0.desa', 'Tapah Sari');

        @unlink($screenSrc);
        @unlink($stubPy);
        @rmdir($stubDir);
    }

    public function test_page1_fields_mitra_tujuan_and_quick_edit_regenerate(): void
    {
        $samplePhoto = base_path('../../../brain/a42e6673-87f1-411a-8d1c-b1dc597aeb7a/scratch/image2.png');
        if (!file_exists($samplePhoto)) {
            $this->markTestSkipped('Sample Timemark photo not present.');
        }

        $this->st->update([
            'tujuan_tugas' => 'Melakukan Pengawasan Lapangan PML',
            'tujuan_tugas_mitra' => 'Melakukan Pendataan Rumah Tangga Sampel PPL',
        ]);

        $uploaded = new UploadedFile($samplePhoto, 'timemark.png', 'image/png', null, true);
        $res = $this->post('/reports', [
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $this->st->id,
            'tanggal_tugas' => '2026-11-20',
            'tanggal_laporan' => '2026-11-21',
            'desa' => 'Belanti Jaya',
            'kecamatan' => 'Mersam',
            'geotag_photo' => $uploaded,
        ]);
        $res->assertRedirect(route('reports.create'));

        $rep = TripReport::firstOrFail();
        $docxPath = storage_path('app/private/' . $rep->docx_path);
        if (!file_exists($docxPath)) {
            $docxPath = storage_path('app/' . $rep->docx_path);
        }
        $zip = new \ZipArchive();
        $zip->open($docxPath);
        $xml1 = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertStringContainsString('Melakukan Pendataan Rumah Tangga Sampel PPL', $xml1);
        $this->assertStringContainsString('21 November 2026', $xml1);

        // Quick edit Page 1 fields from dashboard & regenerate DOCX
        $upd = $this->patch(route('reports.update-page1', $rep), [
            'tanggal_tugas' => '2026-11-20',
            'tanggal_laporan' => '2026-11-25',
            'desa' => 'Tapah Sari',
            'kecamatan' => 'Mersam',
            'tujuan_tugas_custom' => 'Melaksanakan Pemutakhiran Blok Sensus Khusus',
            'visum_date_input' => '2026-11-20',
            'kendala' => 'Cuaca hujan deras di lokasi.',
        ]);
        $upd->assertRedirect();

        $rep->refresh();
        $this->assertSame('Tapah Sari', $rep->desa);
        $this->assertSame('2026-11-25', $rep->tanggal_laporan->format('Y-m-d'));

        $docxPath2 = storage_path('app/private/' . $rep->docx_path);
        if (!file_exists($docxPath2)) {
            $docxPath2 = storage_path('app/' . $rep->docx_path);
        }
        $zip2 = new \ZipArchive();
        $zip2->open($docxPath2);
        $xml2 = $zip2->getFromName('word/document.xml');
        $zip2->close();
        $this->assertStringContainsString('Melaksanakan Pemutakhiran Blok Sensus Khusus', $xml2);
        $this->assertStringContainsString('25 November 2026', $xml2);
    }

    public function test_dashboard_filters_and_search_work_cleanly(): void
    {
        $pegawai = Officer::create([
            'nama' => 'Maulana Pandudinata',
            'tipe' => 'pegawai',
            'identitas_nomor' => '20000624 202412 1 001',
            'jabatan' => 'Pranata Komputer',
            'unit_kerja' => 'BPS Kabupaten Batang Hari',
        ]);

        $stSecond = SuratTugas::create([
            'nomor_st' => 'B-2840/15040/KP.650/2026',
            'tanggal_st' => '2026-11-23',
            'tanggal_mulai' => '2026-11-24',
            'tanggal_selesai' => '2026-12-20',
            'nama_kegiatan' => 'Pengawasan SPKRT 2027',
            'tujuan_tugas' => 'Pengawasan lapangan SPKRT',
        ]);

        TripReport::create([
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $this->st->id,
            'tanggal_tugas' => '2026-11-20',
            'tanggal_laporan' => '2026-11-21',
            'desa' => 'Tapah Sari',
            'kecamatan' => 'Mersam',
            'kendala' => 'Lancar.',
            'visum_fisik_diserahkan' => true,
            'validation_status' => 'valid',
        ]);

        TripReport::create([
            'officer_id' => $pegawai->id,
            'surat_tugas_id' => $stSecond->id,
            'tanggal_tugas' => '2026-11-25',
            'tanggal_laporan' => '2026-11-26',
            'desa' => 'Kembang Seri Baru',
            'kecamatan' => 'Maro Sebo Ulu',
            'kendala' => 'Lancar.',
            'visum_fisik_diserahkan' => false,
            'validation_status' => 'warning',
        ]);

        $extractListHtml = function (string $html): string {
            $start = strpos($html, 'id="panelList"');
            $end = strpos($html, 'id="panelMatrix"');
            $this->assertNotFalse($start);
            $this->assertNotFalse($end);
            return substr($html, $start, $end - $start);
        };

        // Search by desa / ST / officer name
        $resQ = $this->get('/?month=2026-11&q=Kembang')->assertOk();
        $listQ = $extractListHtml($resQ->getContent());
        $this->assertStringContainsString('Kembang Seri Baru', $listQ);
        $this->assertStringNotContainsString('Tapah Sari', $listQ);

        // Filter by surat_tugas_id
        $resSt = $this->get('/?month=2026-11&surat_tugas_id=' . $this->st->id)->assertOk();
        $listSt = $extractListHtml($resSt->getContent());
        $this->assertStringContainsString('Tapah Sari', $listSt);
        $this->assertStringNotContainsString('Kembang Seri Baru', $listSt);

        // Filter by visum=ok vs visum=pending
        $resVisOk = $this->get('/?month=2026-11&visum=ok')->assertOk();
        $listVisOk = $extractListHtml($resVisOk->getContent());
        $this->assertStringContainsString('Tapah Sari', $listVisOk);
        $this->assertStringNotContainsString('Kembang Seri Baru', $listVisOk);

        $resVisPend = $this->get('/?month=2026-11&visum=pending')->assertOk();
        $listVisPend = $extractListHtml($resVisPend->getContent());
        $this->assertStringContainsString('Kembang Seri Baru', $listVisPend);
        $this->assertStringNotContainsString('Tapah Sari', $listVisPend);

        // Filter by status=attention (warning + conflict)
        $resAtt = $this->get('/?month=2026-11&status=attention')->assertOk();
        $listAtt = $extractListHtml($resAtt->getContent());
        $this->assertStringContainsString('Kembang Seri Baru', $listAtt);
        $this->assertStringNotContainsString('Tapah Sari', $listAtt);

        // Verify zero SIPANJAS branding and Daftar Kegiatan appears before Daftar Laporan
        $homeHtml = $this->get('/')->assertOk()->assertDontSee('SIPANJAS')->getContent();
        $posKegiatan = strpos($homeHtml, 'Daftar Kegiatan');
        $posLaporan = strpos($homeHtml, 'Daftar Laporan');
        $this->assertNotFalse($posKegiatan);
        $this->assertNotFalse($posLaporan);
        $this->assertLessThan($posLaporan, $posKegiatan);

        // Matrix view parameter renders cleanly
        $this->get('/?month=2026-11&view=matrix')
            ->assertOk()
            ->assertSee('Matriks Anti-Bentrok')
            ->assertSee('2 aktif');
    }

    public function test_ajax_parse_surat_tugas_detects_activity_name_and_metadata(): void
    {
        // 1. Build a synthetic DOCX Surat Tugas (always runs in CI/offline)
        $tmpDir = storage_path('app/tmp/test_st_docx_' . uniqid());
        mkdir($tmpDir, 0775, true);
        $docxPath = $tmpDir . '/surat_tugas_sample.docx';
        $pyBuild = "import docx\n"
            . "d = docx.Document()\n"
            . "d.add_paragraph('BADAN PUSAT STATISTIK KABUPATEN BATANG HARI')\n"
            . "d.add_paragraph('SURAT TUGAS')\n"
            . "d.add_paragraph('Nomor: B-3100/15040/KP.650/2026')\n"
            . "d.add_paragraph('Menimbang : Bahwa dalam rangka kegiatan Survei Ubinan Tanaman Pangan Subround III 2026, maka perlu menugaskan nama di bawah ini:')\n"
            . "d.add_paragraph('Untuk : Melakukan pendataan sampel ubinan padi di Kecamatan Mersam')\n"
            . "d.add_paragraph('Waktu : 10 - 15 Desember 2026')\n"
            . "d.add_paragraph('Muara Bulian, 8 Desember 2026')\n"
            . "d.save(" . json_encode($docxPath) . ")\n";
        $pyFile = $tmpDir . '/make_docx.py';
        file_put_contents($pyFile, $pyBuild);
        \Illuminate\Support\Facades\Process::run([config('lpd.python_bin', 'python'), $pyFile])->throw();

        $uploadedDocx = new UploadedFile($docxPath, 'st_ubinan.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
        $resDocx = $this->postJson(route('kegiatan.parse-st'), ['surat_tugas_file' => $uploadedDocx]);

        $resDocx->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('parsed.method', 'docx')
            ->assertJsonPath('parsed.nomor_st', 'B-3100/15040/KP.650/2026')
            ->assertJsonPath('parsed.tanggal_st', '2026-12-08')
            ->assertJsonPath('parsed.tanggal_mulai', '2026-12-10')
            ->assertJsonPath('parsed.tanggal_selesai', '2026-12-15')
            ->assertJsonPath('parsed.nama_kegiatan', 'Survei Ubinan Tanaman Pangan Subround III 2026');

        @unlink($docxPath);
        @unlink($pyFile);
        @rmdir($tmpDir);

        // 2. Also verify real BPS sample PDFs when present locally
        $pdfDigital = 'C:\Users\Pandu\Downloads\ST-B-782-15000-KP311-2026_Bintang-Izzatul-Fatah-STrStat+10.pdf';
        if (file_exists($pdfDigital)) {
            $upPdf1 = new UploadedFile($pdfDigital, basename($pdfDigital), 'application/pdf', null, true);
            $r1 = $this->postJson(route('kegiatan.parse-st'), ['surat_tugas_file' => $upPdf1]);
            $r1->assertOk()
                ->assertJsonPath('parsed.method', 'pdf_text')
                ->assertJsonPath('parsed.nomor_st', 'B-782/15000/KP.311/2026')
                ->assertJsonPath('parsed.tanggal_st', '2026-11-09');
            $this->assertStringContainsString('SPKRT', (string) $r1->json('parsed.nama_kegiatan'));
        }

        $pdfScan = 'C:\Users\Pandu\Downloads\Surat Tugas Pelatihan Petugas Pengolahan SPKRT 2027.PDF';
        if (file_exists($pdfScan)) {
            $upPdf2 = new UploadedFile($pdfScan, basename($pdfScan), 'application/pdf', null, true);
            $r2 = $this->postJson(route('kegiatan.parse-st'), ['surat_tugas_file' => $upPdf2]);
            $r2->assertOk()
                ->assertJsonPath('parsed.method', 'pdf_ocr')
                ->assertJsonPath('parsed.nomor_st', 'B-2865/15040/SS.400/2026')
                ->assertJsonPath('parsed.tanggal_st', '2026-11-23');
            $this->assertStringContainsString('SPKRT', (string) $r2->json('parsed.nama_kegiatan'));
        }
    }

    public function test_kegiatan_store_saves_surat_tugas_alokasi_and_redirects_to_input(): void
    {
        $stSample = 'C:\Users\Pandu\Downloads\Surat Tugas Pelatihan Petugas Pengolahan SPKRT 2027.PDF';
        $alokasiSample = 'C:\Users\Pandu\Downloads\Alokasi Petugas SPKRT TW 1 (1).pdf';

        $payload = [
            'nama_kegiatan' => 'Pelatihan & Pendataan SPKRT 2027',
            'nomor_st' => 'B-2865/15040/SS.400/2026',
            'tanggal_st' => '2026-11-23',
            'tanggal_mulai' => '2026-11-24',
            'tanggal_selesai' => '2026-12-20',
            'tujuan_tugas' => 'Pelatihan dan Pengawasan Lapangan SPKRT 2027',
            'tujuan_tugas_mitra' => 'Pendataan Rumah Tangga Sampel SPKRT 2027',
            'after_action' => 'input',
        ];

        if (file_exists($stSample)) {
            $payload['surat_tugas_file'] = new UploadedFile($stSample, basename($stSample), 'application/pdf', null, true);
        }
        if (file_exists($alokasiSample)) {
            $payload['alokasi_pdf'] = new UploadedFile($alokasiSample, basename($alokasiSample), 'application/pdf', null, true);
        }

        $res = $this->post(route('kegiatan.store'), $payload);

        $st = SuratTugas::where('nomor_st', 'B-2865/15040/SS.400/2026')->first();
        $this->assertNotNull($st);
        $this->assertSame('Pelatihan & Pendataan SPKRT 2027', $st->nama_kegiatan);

        if (file_exists($stSample)) {
            $this->assertNotNull($st->st_file_path);
            $this->assertTrue(\Illuminate\Support\Facades\Storage::disk('local')->exists($st->st_file_path));
        }
        if (file_exists($alokasiSample)) {
            $this->assertSame(63, ActivityAllocation::where('surat_tugas_id', $st->id)->count());
        }

        $res->assertRedirect(route('reports.create', ['surat_tugas_id' => $st->id]));

        $inputPage = $this->get(route('reports.create', ['surat_tugas_id' => $st->id]));
        $inputPage->assertOk()
            ->assertSee('value="' . $st->id . '" selected', false);
    }

    public function test_excel_surat_tugas_import_and_register_tab(): void
    {
        $tmpDir = storage_path('app/tmp/test_st_xlsx_' . uniqid());
        mkdir($tmpDir, 0775, true);
        $xlsxPath = $tmpDir . '/register_st.xlsx';
        $pyFile = $tmpDir . '/make_xlsx.py';

        $pyBuild = "import openpyxl\n"
            . "wb = openpyxl.Workbook()\n"
            . "ws1 = wb.active\n"
            . "ws1.title = 'Distribusi'\n"
            . "ws1.append(['No', 'NAMA', 'NIP', 'JABATAN', 'PANGKAT/GOL', 'TUGAS', 'TANGGAL SURTU DAN SPD', 'TANGGAL BERANGKAT', 'NO SURTU', 'NO SPD', 'BULAN SPD'])\n"
            . "ws1.append([1, 'Sari Mustifah', '-', 'Mitra Statistik', '-', 'Pendataan BoQ Kecamatan Mersam Tahun 2025', '11 Februari 2025', '11 Februari - April 2025', 303, None, 2])\n"
            . "ws2 = wb.create_sheet('SAPB')\n"
            . "ws2.append(['NAMA', 'NIP', 'JABATAN', 'JABATAN 1', 'PANGKAT/GOL', 'TUGAS', 'TANGGAL SURTU DAN SPD', 'TANGGAL BERANGKAT', 'NO SURTU', 'BULAN SPD'])\n"
            . "ws2.append(['Sari Mustifah', '-', 'Mitra Statistik', None, '-', 'Survei Angkutan Barang Juli 2025', '1 Juli 2025', '1 - 10 Juli2025', '1978', 7])\n"
            . "wb.save(" . json_encode($xlsxPath) . ")\n";
        file_put_contents($pyFile, $pyBuild);
        \Illuminate\Support\Facades\Process::run([config('lpd.python_bin', 'python'), $pyFile])->throw();

        $importer = app(\App\Services\SuratTugasExcelImportService::class);
        $firstRun = $importer->importFromExcel($xlsxPath);
        $this->assertSame(2, $firstRun['total_rows']);
        $this->assertSame(0, $firstRun['unparsed_dates']);
        $this->assertSame(2, $firstRun['created']);
        $this->assertSame(0, $firstRun['updated']);
        $this->assertSame(2, $firstRun['matched_officers']);

        // Idempotent second run updates rather than duplicating rows
        $secondRun = $importer->importFromExcel($xlsxPath);
        $this->assertSame(0, $secondRun['created']);
        $this->assertSame(2, $secondRun['updated']);
        $this->assertSame(2, \App\Models\SuratTugasEntry::count());

        $entry1 = \App\Models\SuratTugasEntry::where('no_surtu', '303')->firstOrFail();
        $this->assertSame('2025-02-11', $entry1->tanggal_mulai->format('Y-m-d'));
        $this->assertSame('2025-04-30', $entry1->tanggal_selesai->format('Y-m-d'));
        $this->assertSame($this->mitra->id, $entry1->officer_id);

        $entry2 = \App\Models\SuratTugasEntry::where('no_surtu', '1978')->firstOrFail();
        $this->assertSame('2025-07-01', $entry2->tanggal_mulai->format('Y-m-d'));
        $this->assertSame('2025-07-10', $entry2->tanggal_selesai->format('Y-m-d'));

        // Verify Register tab renders filtered 2025 entries
        $this->get('/?view=register&st_year=2025')
            ->assertOk()
            ->assertSee('Register Surat Tugas')
            ->assertSee('Pendataan BoQ Kecamatan Mersam Tahun 2025')
            ->assertSee('303');

        // Verify + Laporan from Register row prefills officer & tujuan_tugas_custom
        $this->get(route('reports.create', ['st_entry_id' => $entry1->id]))
            ->assertOk()
            ->assertSee('Pendataan BoQ Kecamatan Mersam Tahun 2025');

        @unlink($xlsxPath);
        @unlink($pyFile);
        @rmdir($tmpDir);
    }

    public function test_kegiatan_preview_page_and_per_officer_st_number_in_docx(): void
    {
        $samplePhoto = 'C:\Users\Pandu\Downloads\WhatsApp Image 2026-12-07 at 14.45.47.jpeg';
        if (!file_exists($samplePhoto)) {
            $samplePhoto = base_path('../../../brain/a42e6673-87f1-411a-8d1c-b1dc597aeb7a/scratch/image2.png');
        }
        if (!file_exists($samplePhoto)) {
            $this->markTestSkipped('Sample geotag photo not present.');
        }

        $entry = \App\Models\SuratTugasEntry::create([
            'source_key' => 'Distribusi:999',
            'sheet_name' => 'Distribusi',
            'row_no' => 999,
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $this->st->id,
            'nama_raw' => $this->mitra->nama,
            'tugas' => 'Identifikasi Sampel Rumah Tangga Survei Pola Konsumsi Rumah Tangga Tahun 2027',
            'tanggal_st' => '2026-11-23',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'no_surtu' => '2786',
            'tahun' => 2026,
        ]);

        // Seed persistent preview JSON
        \Illuminate\Support\Facades\Storage::disk('local')->put('previews/st_' . $this->st->id . '.json', json_encode([
            'ok' => true,
            'downloaded_count' => 1,
            'skipped_pdfs' => [['orig_name' => 'scan.pdf', 'sender_hint' => 'Zukni']],
            'ignored' => [],
            'stats' => ['total_uploaded' => 1, 'field_photos' => 1, 'ignored_count' => 0, 'report_groups' => 1],
            'groups' => [[
                'temp_path' => 'tmp/dummy.jpg',
                'preview_url' => '/temp-preview/dummy',
                'orig_name' => 'foto_tapah_sari.jpg',
                'photo_count' => 1,
                'officer_id' => $this->mitra->id,
                'officer_name' => $this->mitra->nama,
                'sender_raw' => $this->mitra->nama,
                'st_entry_id' => $entry->id,
                'no_surtu' => '2786',
                'nomor_st_formatted' => 'B-2786/15040/KP.650/2026',
                'role_register' => 'PPL',
                'tujuan_tugas_entry' => $entry->tugas,
                'tanggal' => '2026-12-09',
                'jam' => '09:30',
                'desa' => 'Tapah Sari',
                'kecamatan' => 'Mersam',
                'validation_status' => 'valid',
                'validation_notes' => [],
            ]],
        ]));

        // Preview page renders cleanly
        $this->get(route('kegiatan.preview', $this->st))
            ->assertOk()
            ->assertSee('B-2786/15040/KP.650/2026')
            ->assertSee('PPL')
            ->assertSee('Zukni');

        \Illuminate\Support\Facades\Storage::disk('local')->delete('previews/st_' . $this->st->id . '.json');

        // Store report for this officer under $this->st (within ST range & matching photo date) and verify per-officer ST number
        $this->st->update([
            'tanggal_st' => '2026-10-01',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-12-31',
        ]);
        $uploaded = new UploadedFile($samplePhoto, 'timemark.jpg', 'image/jpeg', null, true);
        $this->from(route('reports.create'))->post('/reports', [
            'officer_id' => $this->mitra->id,
            'surat_tugas_id' => $this->st->id,
            'tanggal_tugas' => str_ends_with($samplePhoto, 'image2.png') ? '2026-11-20' : '2026-10-22',
            'desa' => str_ends_with($samplePhoto, 'image2.png') ? 'Belanti Jaya' : 'Tapah Sari',
            'kecamatan' => 'Mersam',
            'geotag_photo' => $uploaded,
        ])->assertRedirect(route('reports.create'));

        $rep = TripReport::firstOrFail();
        $docxPath = storage_path('app/private/' . $rep->docx_path);
        if (!file_exists($docxPath)) {
            $docxPath = storage_path('app/' . $rep->docx_path);
        }
        $zip = new \ZipArchive();
        $zip->open($docxPath);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertStringContainsString('B-2786/15040/KP.650/2026', $xml);
    }

    public function test_ajax_analyze_photo_supports_pdf_geotag_upload(): void
    {
        $samplePhoto = 'C:\Users\Pandu\Downloads\WhatsApp Image 2026-12-07 at 14.45.47.jpeg';
        if (!file_exists($samplePhoto)) {
            $this->markTestSkipped('Sample geotag photo not present.');
        }

        $tmpDir = storage_path('app/tmp/test_pdf_photo_' . uniqid());
        mkdir($tmpDir, 0775, true);
        $pdfPath = $tmpDir . '/geotag_scan.pdf';
        $pyFile = $tmpDir . '/make_pdf.py';

        $pyBuild = "import fitz\n"
            . "doc = fitz.open()\n"
            . "img = fitz.open(" . json_encode($samplePhoto) . ")\n"
            . "rect = img[0].rect\n"
            . "pg = doc.new_page(width=rect.width, height=rect.height)\n"
            . "pg.insert_image(rect, filename=" . json_encode($samplePhoto) . ")\n"
            . "doc.save(" . json_encode($pdfPath) . ")\n";
        file_put_contents($pyFile, $pyBuild);
        \Illuminate\Support\Facades\Process::run([config('lpd.python_bin', 'python'), $pyFile])->throw();

        $uploadedPdf = new UploadedFile($pdfPath, 'geotag_scan.pdf', 'application/pdf', null, true);
        $res = $this->postJson('/ajax/analyze-photo', ['photo' => $uploadedPdf]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('analysis.best_date', '2026-10-22')
            ->assertJsonPath('analysis.resolved_desa', 'Tapah Sari');

        @unlink($pdfPath);
        @unlink($pyFile);
        @rmdir($tmpDir);
    }

    public function test_kegiatan_preview_upload_alokasi_imports_and_enriches_preview_desa(): void
    {
        $alokasiPdf = 'C:\Users\Pandu\Downloads\Alokasi Petugas SPKRT TW 1 (1).pdf';
        if (!file_exists($alokasiPdf)) {
            $this->markTestSkipped('Sample SPKRT allocation PDF not present.');
        }

        $pariha = Officer::create([
            'nama' => 'Pariha',
            'tipe' => 'mitra',
            'identitas_nomor' => '150424010099',
            'jabatan' => 'Mitra Statistik (PPL)',
            'unit_kerja' => 'BPS Kabupaten Batang Hari',
        ]);

        \Illuminate\Support\Facades\Storage::disk('local')->put('previews/st_' . $this->st->id . '.json', json_encode([
            'ok' => true,
            'downloaded_count' => 1,
            'ignored' => [],
            'skipped_pdfs' => [],
            'stats' => ['total_uploaded' => 1, 'field_photos' => 1, 'ignored_count' => 0, 'report_groups' => 1],
            'groups' => [[
                'temp_path' => 'tmp/dummy_pariha.jpg',
                'preview_url' => '/temp-preview/dG1wL2R1bW15X3BhcmloYS5qcGc',
                'orig_name' => 'IMG_pariha.jpg',
                'photo_count' => 1,
                'officer_id' => $pariha->id,
                'officer_name' => 'Pariha',
                'sender_raw' => 'Pariha',
                'tanggal' => '2026-12-11',
                'jam' => '16:38',
                'desa' => '',
                'kecamatan' => '',
                'validation_status' => 'valid',
                'validation_notes' => [],
            ]],
        ]));

        $uploadedAlokasi = new UploadedFile($alokasiPdf, 'Alokasi Petugas SPKRT TW 1 (1).pdf', 'application/pdf', null, true);
        $res = $this->post(route('kegiatan.upload-alokasi', $this->st), [
            'alokasi_pdf' => $uploadedAlokasi,
        ]);

        $res->assertRedirect(route('kegiatan.preview', $this->st));
        $this->st->refresh();
        $this->assertNotNull($this->st->alokasi_file_path);
        $this->assertSame(63, ActivityAllocation::where('surat_tugas_id', $this->st->id)->count());

        $updated = json_decode(\Illuminate\Support\Facades\Storage::disk('local')->get('previews/st_' . $this->st->id . '.json'), true);
        $this->assertSame('Simpang Sungai Rengas', $updated['groups'][0]['desa']);
        $this->assertSame('Maro Sebo Ulu', $updated['groups'][0]['kecamatan']);
        $this->assertNotEmpty($updated['groups'][0]['allocation_id']);

        \Illuminate\Support\Facades\Storage::disk('local')->delete('previews/st_' . $this->st->id . '.json');
    }

    public function test_fasih_excel_allocation_import_resolves_geojson_and_officer_emails(): void
    {
        $officerPpl = Officer::create([
            'nama' => 'Sello Mita Putri',
            'tipe' => 'mitra',
            'identitas_nomor' => '150424010077',
            'email' => 'sellomitaputri28@gmail.com',
            'jabatan' => 'Mitra Statistik',
            'unit_kerja' => 'BPS Kabupaten Batang Hari',
        ]);
        $officerPml = Officer::create([
            'nama' => 'Hendra Rusmanto, SE',
            'tipe' => 'pegawai',
            'identitas_nomor' => '19851017 201101 1 009',
            'email' => 'hrusmanto@bps.go.id',
            'jabatan' => 'Statistisi Ahli Muda',
            'unit_kerja' => 'BPS Kabupaten Batang Hari',
        ]);

        \Illuminate\Support\Facades\Storage::disk('local')->put('previews/st_' . $this->st->id . '.json', json_encode([
            'ok' => true,
            'downloaded_count' => 1,
            'ignored' => [],
            'skipped_pdfs' => [],
            'stats' => ['total_uploaded' => 1, 'field_photos' => 1, 'ignored_count' => 0, 'report_groups' => 1],
            'groups' => [[
                'temp_path' => 'tmp/dummy_sello.jpg',
                'preview_url' => '/temp-preview/dG1wL2R1bW15X3NlbGxvLmpwZw',
                'orig_name' => 'IMG_sello.jpg',
                'photo_count' => 1,
                'officer_id' => $officerPpl->id,
                'officer_name' => $officerPpl->nama,
                'sender_raw' => 'Sello Mita Putri',
                'tanggal' => '2026-12-14',
                'jam' => '09:44',
                'desa' => '',
                'kecamatan' => '',
                'validation_status' => 'valid',
                'validation_notes' => [],
            ]],
        ]));

        $tmpDir = storage_path('app/tmp/test_fasih_' . uniqid());
        mkdir($tmpDir, 0775, true);
        $xlsxPath = $tmpDir . '/fasih_alokasi.xlsx';
        $pyFile = $tmpDir . '/make_fasih.py';

        $pyBuild = "import openpyxl\n"
            . "wb = openpyxl.Workbook()\n"
            . "ws = wb.active\n"
            . "ws.append(['PROVINSI', 'KABUPATEN/KOTA', 'KECAMATAN', 'DESA', 'SLS', 'SUBSLS', 'Email PML', 'Email PPL'])\n"
            . "ws.append([15, '04', '010', '010', '0001', '00', 'hrusmanto@bps.go.id', 'sellomitaputri28@gmail.com'])\n"
            . "wb.save(" . json_encode($xlsxPath) . ")\n";
        file_put_contents($pyFile, $pyBuild);
        \Illuminate\Support\Facades\Process::run([config('lpd.python_bin', 'python'), $pyFile])->throw();

        $uploadedXlsx = new UploadedFile($xlsxPath, 'fasih_alokasi.xlsx', 'application/octet-stream', null, true);
        $res = $this->post(route('kegiatan.upload-alokasi', $this->st), [
            'alokasi_pdf' => $uploadedXlsx,
        ]);

        $res->assertRedirect(route('kegiatan.preview', $this->st));
        $al = ActivityAllocation::where('surat_tugas_id', $this->st->id)->firstOrFail();
        $this->assertSame('Mersam', $al->displayDesa());
        $this->assertSame('Mersam', $al->displayKecamatan());
        $this->assertSame($officerPpl->id, $al->ppl_officer_id);
        $this->assertSame($officerPml->id, $al->pml_officer_id);
        $this->assertSame('Sello Mita Putri', $al->ppl_name);
        $this->assertSame('Hendra Rusmanto, SE', $al->pml_name);

        $updated = json_decode(\Illuminate\Support\Facades\Storage::disk('local')->get('previews/st_' . $this->st->id . '.json'), true);
        $this->assertSame('Mersam', $updated['groups'][0]['desa']);
        $this->assertSame('Mersam', $updated['groups'][0]['kecamatan']);
        $this->assertSame($al->id, $updated['groups'][0]['allocation_id']);

        \Illuminate\Support\Facades\Storage::disk('local')->delete('previews/st_' . $this->st->id . '.json');
        @unlink($xlsxPath);
        @unlink($pyFile);
        @rmdir($tmpDir);
    }

    public function test_kegiatan_preview_jatah_update_and_visum_follows_photo_village(): void
    {
        $samplePhoto = 'C:\Users\Pandu\Downloads\WhatsApp Image 2026-12-07 at 14.45.47.jpeg';
        if (!file_exists($samplePhoto)) {
            $this->markTestSkipped('Sample geotag photo not present.');
        }

        $this->st->update([
            'tanggal_st' => '2026-10-01',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-11-30',
        ]);

        $pml = Officer::create([
            'nama' => 'Budi Pengawas',
            'tipe' => 'pegawai',
            'identitas_nomor' => '199001012015031001',
            'jabatan' => 'Statistisi Ahli Pertama',
            'unit_kerja' => 'BPS Kabupaten Batang Hari',
        ]);

        $allocA = ActivityAllocation::create([
            'surat_tugas_id' => $this->st->id,
            'kd_kec' => '010',
            'nm_kec' => 'MERSAM',
            'kd_desa' => '001',
            'nm_desa' => 'DESA ALPHA',
            'sls_code' => '000100',
            'ppl_name' => $this->mitra->nama,
            'ppl_officer_id' => $this->mitra->id,
            'pml_name' => $pml->nama,
            'pml_officer_id' => $pml->id,
        ]);

        $allocB = ActivityAllocation::create([
            'surat_tugas_id' => $this->st->id,
            'kd_kec' => '010',
            'nm_kec' => 'MERSAM',
            'kd_desa' => '011',
            'nm_desa' => 'TAPAH SARI',
            'sls_code' => '000200',
            'ppl_name' => 'Petugas Lain',
            'ppl_officer_id' => null,
            'pml_name' => $pml->nama,
            'pml_officer_id' => $pml->id,
        ]);

        $tmpPhotoRel = 'tmp/test_jatah_' . uniqid() . '.jpg';
        \Illuminate\Support\Facades\Storage::disk('local')->put($tmpPhotoRel, file_get_contents($samplePhoto));

        \Illuminate\Support\Facades\Storage::disk('local')->put('previews/st_' . $this->st->id . '.json', json_encode([
            'ok' => true,
            'downloaded_count' => 3,
            'ignored' => [],
            'skipped_pdfs' => [],
            'stats' => ['total_uploaded' => 3, 'field_photos' => 3, 'ignored_count' => 0, 'report_groups' => 3],
            'groups' => [
                [
                    'temp_path' => $tmpPhotoRel,
                    'preview_url' => '/temp-preview/dummy1',
                    'orig_name' => 'foto_ppl_1.jpg',
                    'photo_count' => 1,
                    'officer_id' => $this->mitra->id,
                    'officer_name' => $this->mitra->nama,
                    'sender_raw' => $this->mitra->nama,
                    'allocation_id' => $allocA->id,
                    'allocated_villages' => [[
                        'allocation_id' => $allocA->id,
                        'desa' => 'Desa Alpha',
                        'kecamatan' => 'Mersam',
                        'is_pml' => false,
                        'ppl_name' => $this->mitra->nama,
                    ]],
                    'tanggal' => '2026-10-22',
                    'jam' => '09:15',
                    'desa' => 'Tapah Sari',
                    'kecamatan' => 'Mersam',
                    'desa_source' => 'photo',
                    'validation_status' => 'valid',
                    'validation_notes' => [],
                ],
                [
                    'temp_path' => $tmpPhotoRel,
                    'preview_url' => '/temp-preview/dummy2',
                    'orig_name' => 'foto_ppl_2.jpg',
                    'photo_count' => 1,
                    'officer_id' => $this->mitra->id,
                    'officer_name' => $this->mitra->nama,
                    'sender_raw' => $this->mitra->nama,
                    'allocation_id' => $allocA->id,
                    'tanggal' => '2026-10-23',
                    'jam' => '10:00',
                    'desa' => 'Tapah Sari',
                    'kecamatan' => 'Mersam',
                    'desa_source' => 'photo',
                    'validation_status' => 'valid',
                    'validation_notes' => [],
                ],
                [
                    'temp_path' => $tmpPhotoRel,
                    'preview_url' => '/temp-preview/dummy3',
                    'orig_name' => 'foto_pml_1.jpg',
                    'photo_count' => 1,
                    'officer_id' => $pml->id,
                    'officer_name' => $pml->nama,
                    'sender_raw' => $pml->nama,
                    'allocation_id' => $allocB->id,
                    'tanggal' => '2026-10-22',
                    'jam' => '11:00',
                    'desa' => 'Tapah Sari',
                    'kecamatan' => 'Mersam',
                    'desa_source' => 'photo',
                    'validation_status' => 'valid',
                    'validation_notes' => [],
                ],
            ],
        ]));

        // 1. Update jatah_ppl & jatah_pml
        $this->patch(route('kegiatan.update-jatah', $this->st), [
            'jatah_ppl' => 2,
            'jatah_pml' => 3,
        ])->assertRedirect(route('kegiatan.preview', $this->st));

        $this->st->refresh();
        $this->assertSame(2, $this->st->jatah_ppl);
        $this->assertSame(3, $this->st->jatah_pml);

        // 2. Preview page renders quota controls and Visum recap
        $this->get(route('kegiatan.preview', $this->st))
            ->assertOk()
            ->assertSee('Rekap Visum per Desa')
            ->assertSee('Pilih Otomatis Sesuai Jatah')
            ->assertSee('value="2"', false)
            ->assertSee('value="3"', false);

        // 3. batchStore binds allocation_id to the photo's village (Tapah Sari / allocB), NOT mismatched allocA
        $batchRes = $this->postJson(route('reports.batch-store'), [
            'surat_tugas_id' => $this->st->id,
            'tanggal_laporan_mode' => 'same_as_tugas',
            'items' => [[
                'officer_id' => $this->mitra->id,
                'allocation_id' => $allocA->id,
                'tanggal_tugas' => '2026-10-22',
                'desa' => 'Tapah Sari',
                'kecamatan' => 'Mersam',
                'geotag_temp_path' => $tmpPhotoRel,
            ]],
        ]);

        $batchRes->assertOk()->assertJsonPath('ok', true);
        $rep = TripReport::latest('id')->firstOrFail();
        $this->assertSame('Tapah Sari', $rep->desa);
        $this->assertSame('2026-10-22', $rep->visum_date_input->format('Y-m-d'));
        $this->assertSame($allocB->id, $rep->allocation_id);

        \Illuminate\Support\Facades\Storage::disk('local')->delete('previews/st_' . $this->st->id . '.json');
        \Illuminate\Support\Facades\Storage::disk('local')->delete($tmpPhotoRel);
    }
}
