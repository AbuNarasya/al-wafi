<?php

namespace App\Http\Controllers;

use App\Services\PembayaranOnline\KlienDoku;
use App\Services\PembayaranOnline\PembayaranOnline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi HTTP dari DOKU (Back Office → Settings → Payment Settings → Virtual Account → Notification URL).
 *
 * Tanpa sesi & tanpa CSRF (bootstrap/app.php). Dua lapis: tanda tangan HMAC-SHA256 (header + badan mentah)
 * menyaring kiriman palsu, lalu status YANG DIPAKAI ditanyakan ulang ke API Cek Status DOKU — isi notifikasi
 * sendiri tak pernah dipercaya untuk membukukan. Galat → 500, supaya DOKU mengirim ulang (pembukuannya
 * idempoten). DOKU berhenti mengirim ulang begitu menerima jawaban 2xx.
 */
class DokuNotifikasiController extends Controller
{
    public function __invoke(Request $request, PembayaranOnline $layanan): JsonResponse
    {
        $body = $request->getContent();
        $sah = KlienDoku::notifikasiSah($request->header('Client-Id'), $request->header('Request-Id'),
            $request->header('Request-Timestamp'), $request->header('Signature'), '/'.ltrim($request->path(), '/'), $body);
        $invoice = (string) data_get(json_decode($body, true), 'order.invoice_number', '');
        if (! $sah) {
            Log::warning('Notifikasi DOKU ditolak: tanda tangan tidak sah', ['invoice' => $invoice, 'ip' => $request->ip()]);

            return response()->json(['pesan' => 'Tanda tangan tidak sah.'], 403);
        }
        if ($invoice === '') {
            return response()->json(['pesan' => 'Nomor invoice kosong.'], 422);
        }

        Log::info('Notifikasi DOKU diterima', ['invoice' => $invoice, 'status' => data_get(json_decode($body, true), 'transaction.status')]);
        try {
            $t = $layanan->sinkron($invoice, bukaUlang: true);
        } catch (\Throwable $e) {
            Log::error('Notifikasi DOKU gagal diproses', ['invoice' => $invoice, 'pesan' => $e->getMessage()]);

            return response()->json(['pesan' => 'Gagal diproses, kirim ulang.'], 500);
        }

        return response()->json(['ok' => true, 'status' => $t?->status]);
    }
}
