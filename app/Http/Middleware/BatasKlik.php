<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;

/**
 * Pengganti `throttle:X,Y` bawaan Laravel: jatahnya dihitung PER ALAMAT RUTE dan PER ORANG.
 *
 * Bawaannya memakai satu hitungan untuk SEMUA rute ber-throttle, dan wali (guard `wali`) dikenali sebagai tamu — jadi
 * per IP. Akibatnya (audit SANAD 31 Des 2026): halaman VA yang memantau status tiap 5 detik menghabiskan jatah tombol
 * Batal & Bayar dalam semenit, dan wali yang berbagi jaringan (Wi-Fi asrama, operator seluler) saling menghabiskan jatah.
 */
class BatasKlik extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $rute = $request->route();
        $wali = Auth::guard('wali')->user();
        $orang = match (true) {
            (bool) ($staf = $request->user()) => 'staf|'.$staf->getAuthIdentifier(),
            // Ayah & ibu berbagi satu akun keluarga, tetapi jatahnya sendiri-sendiri.
            (bool) $wali => 'wali|'.$wali->getAuthIdentifier().'|'.($request->hasSession() ? $request->session()->get('portal.peran') : ''),
            default => 'ip|'.$request->ip(),
        };

        return sha1(implode('|', [$rute?->getDomain(), implode(',', $rute?->methods() ?? []), $rute?->uri(), $orang]));
    }
}
