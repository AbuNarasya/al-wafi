<?php

namespace App\Http\Controllers;

use App\Models\TransaksiGateway;
use App\Services\PembayaranOnline\PembayaranOnline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi pembayaran VA BSI dari Maja. Tanpa sesi & CSRF (bootstrap/app.php).
 *
 * Maja TIDAK menandatangani notifikasinya, jadi siapa pun bisa mengirim kiriman palsu ke sini. Karena itu isinya
 * hanya dipakai untuk MENEMUKAN pesanan (nomor invoice + nomor VA harus cocok berdua); lunas-tidaknya selalu
 * ditanyakan ulang ke inquiry Maja. Belum terbaca lunas → dijawab 200 dan ditanyakan lagi oleh `bsi:periksa-va`.
 */
class BsiNotifikasiController extends Controller
{
    public function __invoke(Request $request, PembayaranOnline $layanan): JsonResponse
    {
        $isi = fn (string $k): string => is_scalar($v = $request->input($k)) ? mb_substr((string) $v, 0, 64) : '';
        $nomor = $isi('number');
        $va = $isi('virtualAccount');
        $t = $nomor !== '' && $va !== ''
            ? TransaksiGateway::where('penyedia', 'bsi')->where('nomor_invoice', $nomor)->where('nomor_va', $va)->first() : null;
        if (! $t && $nomor !== '' && $va !== '') {
            try {
                $t = $layanan->pasangkanYatim($nomor, $va);
            } catch (\Throwable $e) {
                Log::error('Notifikasi VA BSI tanpa pesanan gagal dicocokkan', ['nomor' => $nomor, 'pesan' => $e->getMessage()]);

                return response()->json(['code' => '99', 'message' => 'Gagal diproses, kirim ulang'], 500);
            }
        }
        if (! $t) {
            Log::warning('Notifikasi VA BSI tak dikenal', ['nomor' => $nomor, 'ip' => $request->ip()]);

            return response()->json(['code' => '14', 'message' => 'Tagihan tidak ditemukan'], 404);
        }
        Log::info('Notifikasi VA BSI diterima', ['order_id' => $t->order_id, 'ref' => $isi('ref'), 'kanal' => $isi('channel')]);
        if ($t->status === 'lunas') {
            return response()->json(['code' => '00', 'message' => 'OK']);
        }
        $t->update(['notifikasi_pada' => now()]);
        try {
            $layanan->sinkron($t->order_id, bukaUlang: true);
        } catch (\Throwable $e) {
            Log::error('Notifikasi VA BSI gagal diproses', ['order_id' => $t->order_id, 'pesan' => $e->getMessage()]);

            return response()->json(['code' => '99', 'message' => 'Gagal diproses, kirim ulang'], 500);
        }

        return response()->json(['code' => '00', 'message' => 'OK']);
    }
}
