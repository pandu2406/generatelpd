<?php

use App\Http\Controllers\AllocationController;
use App\Http\Controllers\KegiatanController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\TripReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', [TripReportController::class, 'index'])->name('reports.index');
Route::get('/kegiatan', [KegiatanController::class, 'index'])->name('kegiatan.index');
Route::post('/kegiatan', [KegiatanController::class, 'store'])->name('kegiatan.store');
Route::get('/kegiatan/{suratTugas}/preview', [KegiatanController::class, 'preview'])->name('kegiatan.preview');
Route::post('/kegiatan/{suratTugas}/sync-preview', [KegiatanController::class, 'syncPreview'])->name('kegiatan.sync-preview');
Route::post('/kegiatan/{suratTugas}/upload-alokasi', [KegiatanController::class, 'uploadAlokasi'])->name('kegiatan.upload-alokasi');
Route::patch('/kegiatan/{suratTugas}/jatah', [KegiatanController::class, 'updateJatah'])->name('kegiatan.update-jatah');
Route::post('/ajax/parse-surat-tugas', [KegiatanController::class, 'ajaxParseSuratTugas'])->name('kegiatan.parse-st');
Route::post('/ajax/preview-alokasi', [KegiatanController::class, 'ajaxPreviewAlokasi'])->name('kegiatan.preview-alokasi');
Route::get('/input', [TripReportController::class, 'create'])->name('reports.create');
Route::post('/reports', [TripReportController::class, 'store'])->name('reports.store');
Route::post('/reports/batch-store', [TripReportController::class, 'batchStore'])->name('reports.batch-store');

Route::get('/alokasi', [AllocationController::class, 'index'])->name('allocations.index');
Route::post('/alokasi/import', [AllocationController::class, 'import'])->name('allocations.import');

Route::post('/ajax/analyze-photo', [TripReportController::class, 'ajaxAnalyzePhoto'])->name('reports.analyze-photo');
Route::post('/ajax/analyze-visum', [TripReportController::class, 'ajaxAnalyzeVisum'])->name('reports.analyze-visum');
Route::post('/ajax/check-conflicts', [TripReportController::class, 'ajaxCheckConflicts'])->name('reports.check-conflicts');
Route::post('/ajax/import-wa', [TripReportController::class, 'ajaxImportWaExport'])->name('reports.import-wa');
Route::post('/ajax/sync-gdrive', [TripReportController::class, 'ajaxSyncGdrive'])->name('reports.sync-gdrive');
Route::get('/ajax/match-allocation', [TripReportController::class, 'ajaxMatchAllocation'])->name('reports.match-allocation');
Route::get('/ajax/st-allocations/{suratTugas}', [TripReportController::class, 'ajaxStAllocations'])->name('reports.st-allocations');
Route::get('/temp-preview/{path}', [TripReportController::class, 'tempPreview'])->where('path', '.*')->name('reports.temp-preview');

Route::post('/reports/{tripReport}/toggle-visum', [TripReportController::class, 'toggleVisumFisik'])->name('reports.toggle-visum');
Route::patch('/reports/{tripReport}/page1', [TripReportController::class, 'updatePage1'])->name('reports.update-page1');
Route::post('/reports/{tripReport}/regenerate', [TripReportController::class, 'regenerateDocx'])->name('reports.regenerate');
Route::get('/reports/{tripReport}/download', [TripReportController::class, 'downloadDocx'])->name('reports.download');
Route::post('/reports/batch-zip', [TripReportController::class, 'downloadBatchZip'])->name('reports.batch-zip');
Route::delete('/reports/{tripReport}', [TripReportController::class, 'destroy'])->name('reports.destroy');

Route::get('/master', [MasterDataController::class, 'index'])->name('master.index');
Route::post('/master/sync-spaneng', [MasterDataController::class, 'syncSpaneng'])->name('master.spaneng.sync');
Route::post('/master/officers', [MasterDataController::class, 'storeOfficer'])->name('master.officers.store');
Route::delete('/master/officers/{officer}', [MasterDataController::class, 'destroyOfficer'])->name('master.officers.destroy');
Route::post('/master/surat-tugas', [MasterDataController::class, 'storeSuratTugas'])->name('master.st.store');
Route::delete('/master/surat-tugas/{suratTugas}', [MasterDataController::class, 'destroySuratTugas'])->name('master.st.destroy');
Route::post('/master/import-st-excel', [MasterDataController::class, 'importStExcel'])->name('master.st-excel.import');
Route::post('/master/geojson', [MasterDataController::class, 'uploadGeojson'])->name('master.geojson.upload');
