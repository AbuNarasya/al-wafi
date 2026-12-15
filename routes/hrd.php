<?php

use App\Http\Controllers\Hrd\BrankasController;
use Illuminate\Support\Facades\Route;

/*
| Rute modul HRD (cabang fitur/hrd — rencana di docs/rencana-modul-hrd.md). Dimuat dari routes/web.php
| di dalam grup `auth`. Seluruhnya 404 selama HRD_AKTIF mati (Instans::modulHidup menutup modul hrd-*).
| Halaman DATA GAJI kelak memakai ->middleware('brankas.hrd'): hanya pemegang yang brankasnya terbuka.
*/

Route::prefix('hrd/brankas')->name('hrd.brankas.')->controller(BrankasController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/siapkan', 'siapkan')->name('siapkan')->middleware('throttle:5,1');
    Route::post('/daftar', 'daftar')->name('daftar')->middleware('throttle:5,1');
    Route::post('/pemeliharaan', 'ajukanPemeliharaan')->name('pemeliharaan')->middleware('throttle:5,1');
    Route::post('/buka', 'buka')->name('buka')->middleware('throttle:10,1');
    Route::post('/kunci', 'kunci')->name('kunci');
    Route::post('/pemegang/{id}/setujui', 'setujui')->name('setujui')->whereNumber('id');
    Route::post('/pemegang/{id}/tolak', 'tolak')->name('tolak')->whereNumber('id');
    Route::post('/pemegang/{id}/cabut', 'cabut')->name('cabut')->whereNumber('id');
    Route::post('/ganti-sandi', 'gantiSandi')->name('ganti_sandi')->middleware('throttle:5,1');
    Route::post('/ganti-kode-cadangan', 'gantiKodeCadangan')->name('ganti_cadangan')->middleware('throttle:5,1');
    Route::post('/rotasi', 'rotasi')->name('rotasi')->middleware('throttle:3,1');
    Route::get('/pulihkan', 'formPulihkan')->name('pulihkan.form');
    Route::post('/pulihkan', 'pulihkan')->name('pulihkan')->middleware('throttle:5,1');
});
