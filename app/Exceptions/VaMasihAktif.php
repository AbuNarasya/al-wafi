<?php

namespace App\Exceptions;

use App\Models\TransaksiGateway;
use Illuminate\Http\RedirectResponse;

/** Keluarga ini masih punya pembayaran VA BSI yang belum dibayar: satu nomor VA hanya memuat satu tagihan aktif. */
class VaMasihAktif extends AppException
{
    public function __construct(public readonly TransaksiGateway $pesanan)
    {
        parent::__construct(409, __('Nomor VA BSI keluarga Anda masih dipakai pembayaran ini. Bayar dulu, atau batalkan bila ingin mengubah nominal atau tagihannya.'));
    }

    /** Bawa wali ke pembayaran yang masih aktif; galat lain → null, ditangani pemanggilnya seperti biasa. */
    public static function arahkan(AppException $e): ?RedirectResponse
    {
        return $e instanceof self
            ? redirect()->route('portal.online.lihat', $e->pesanan->order_id)->with('error', $e->getMessage()) : null;
    }
}
