<?php

namespace App\Http\Middleware;

use App\Models\Mitra;
use App\Models\RelaxToken;
use App\Models\User;
use App\Support\Instans;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi API Relax untuk akun mitra penyedia jasa (token Bearer dari POST /api/relax/masuk).
 * Akun mitra biasa (bukan penyedia jasa) & mitra nonaktif ditolak. Hanya hidup di instans Wafi Mart.
 */
class RelaxMitra
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Instans::adalah('wafimart')) {
            abort(404);
        }
        $token = $request->bearerToken();
        if (! $token) {
            return response()->json(['message' => 'Belum masuk — kirim token Relax.'], 401);
        }
        $baris = RelaxToken::where('token_hash', hash('sha256', $token))->first();
        if (! $baris) {
            return response()->json(['message' => 'Sesi sudah berakhir — silakan masuk lagi.'], 401);
        }
        $user = User::find($baris->id_pengguna);
        $mitra = $user?->id_mitra ? Mitra::find($user->id_mitra) : null;
        if (! $user || $user->status !== 'aktif' || ! $mitra || ! $mitra->aktif() || ! $mitra->penyedia_jasa) {
            return response()->json(['message' => 'Akun mitra ini tidak aktif atau bukan penyedia jasa Relax.'], 403);
        }
        $baris->forceFill(['terakhir_dipakai' => now()])->save();

        $request->attributes->set('relax_user', $user);
        $request->attributes->set('relax_mitra', $mitra);
        $request->attributes->set('relax_token', $baris);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
