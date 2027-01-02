<?php

use App\Http\Controllers\Api\Relax\AuthController;
use App\Http\Controllers\Api\Relax\KioskController;
use App\Http\Controllers\Api\Relax\MitraController;
use Illuminate\Support\Facades\Route;

/*
 * API RELAX — POS layanan kursi pijat untuk mitra penyedia jasa (instans Wafi Mart).
 * FE-nya terpisah di folder `relax/` (React + Vite) dan memanggil /api/relax/*.
 * Autentikasi: Bearer token (akun mitra) atau header X-Kiosk-Token (perangkat kiosk).
 */
Route::prefix('relax')->name('api.relax.')->group(function () {
    Route::post('/masuk', [AuthController::class, 'masuk'])->middleware('throttle:10,1');
    Route::post('/kiosk/pasang', [KioskController::class, 'pasang'])->middleware('throttle:20,1');

    Route::middleware('relax.mitra')->group(function () {
        Route::get('/saya', [AuthController::class, 'saya']);
        Route::post('/keluar', [AuthController::class, 'keluar']);

        Route::get('/layanan', [MitraController::class, 'layanan']);
        // Kelola layanan & harga milik mitra sendiri dari FE Relax (tab Layanan).
        Route::get('/kelola/layanan', [MitraController::class, 'semuaLayanan']);
        Route::post('/kelola/layanan', [MitraController::class, 'tambahLayanan'])->middleware('throttle:30,1');
        Route::put('/kelola/layanan/{id}', [MitraController::class, 'ubahLayanan'])->middleware('throttle:30,1')->whereNumber('id');
        Route::get('/kursi', [MitraController::class, 'kursi']);
        Route::post('/kartu', [MitraController::class, 'kartu'])->middleware('throttle:60,1');
        Route::get('/sesi', [MitraController::class, 'sesi']);
        Route::post('/sesi', [MitraController::class, 'mulai'])->middleware('throttle:60,1');
        Route::post('/sesi/{id}/cek', [MitraController::class, 'cekSesi'])->whereNumber('id');
        Route::post('/sesi/{id}/hentikan', [MitraController::class, 'hentikanSesi'])->whereNumber('id');
        Route::post('/sesi/{id}/batal', [MitraController::class, 'batalSesi'])->middleware('throttle:20,1')->whereNumber('id');
        Route::get('/riwayat', [MitraController::class, 'riwayat']);
        Route::get('/laporan', [MitraController::class, 'laporan']);

        Route::get('/saldo', [MitraController::class, 'saldo']);
        Route::post('/saldo/tarik', [MitraController::class, 'ajukanTarik'])->middleware('throttle:10,1');
        Route::post('/saldo/tarik/{id}/batal', [MitraController::class, 'batalTarik'])->whereNumber('id');
        Route::get('/saldo/tarik/{id}/bukti', [MitraController::class, 'buktiTarik'])->whereNumber('id');

        Route::get('/kiosk', [MitraController::class, 'perangkat']);
        Route::post('/kiosk/kode', [MitraController::class, 'kodeKiosk']);
        Route::delete('/kiosk/{id}', [MitraController::class, 'cabutPerangkat'])->whereNumber('id');
    });

    Route::prefix('kiosk')->middleware('relax.kiosk')->group(function () {
        Route::get('/info', [KioskController::class, 'info']);
        Route::get('/sesi', [KioskController::class, 'sesi']);
        Route::post('/kartu', [KioskController::class, 'kartu'])->middleware('throttle:60,1');
        Route::post('/sesi', [KioskController::class, 'mulai'])->middleware('throttle:60,1');
        Route::post('/sesi/{id}/cek', [KioskController::class, 'cekSesi'])->whereNumber('id');
    });
});
