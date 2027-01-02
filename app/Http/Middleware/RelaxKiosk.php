<?php

namespace App\Http\Middleware;

use App\Models\RelaxPerangkat;
use App\Models\User;
use App\Support\Instans;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi API Relax untuk perangkat KIOSK (header X-Kiosk-Token dari hasil pemasangan kode).
 * Kiosk hanya boleh: melihat layanan/kursi, cek kartu, & memulai sesi — tidak bisa menarik saldo.
 */
class RelaxKiosk
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Instans::adalah('wafimart')) {
            abort(404);
        }
        $token = (string) $request->header('X-Kiosk-Token', '');
        if ($token === '') {
            return response()->json(['message' => 'Kiosk belum dipasangkan — masukkan kode pasang dulu.'], 401);
        }
        $perangkat = RelaxPerangkat::where('token_hash', hash('sha256', $token))->first();
        if (! $perangkat) {
            return response()->json(['message' => 'Kiosk ini sudah dicabut atau tokennya tidak dikenal.'], 401);
        }
        $mitra = $perangkat->mitra;
        if (! $mitra || ! $mitra->aktif() || ! $mitra->penyedia_jasa) {
            return response()->json(['message' => 'Mitra kiosk ini tidak aktif atau bukan penyedia jasa Relax.'], 403);
        }
        // Pencatat sesi: akun mitra yang memasangkan kiosk; bila sudah nonaktif → akun mitra aktif mana pun.
        $operator = $perangkat->dibuat_oleh ? User::find($perangkat->dibuat_oleh) : null;
        $idKasir = ($operator && $operator->status === 'aktif') ? $operator->id_pengguna
            : User::where('id_mitra', $mitra->id)->where('status', 'aktif')->orderBy('id_pengguna')->value('id_pengguna');
        if (! $idKasir) {
            return response()->json(['message' => 'Belum ada akun mitra aktif untuk mencatat sesi Relax.'], 403);
        }
        $perangkat->forceFill(['terakhir_dipakai' => now()])->save();

        $request->attributes->set('relax_mitra', $mitra);
        $request->attributes->set('relax_perangkat', $perangkat);
        $request->attributes->set('relax_kasir', (int) $idKasir);

        return $next($request);
    }
}
