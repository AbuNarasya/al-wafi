<?php

namespace App\Http\Controllers\Api\Relax;

use App\Http\Controllers\Controller;
use App\Services\Modules\RelaxService;
use App\Services\Modules\SaldoMitraService;
use App\Support\RelaxTampilan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Masuk / keluar / profil akun mitra di FE Relax (token Bearer). */
class AuthController extends Controller
{
    public function masuk(Request $request, RelaxService $relax): JsonResponse
    {
        $d = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
            'perangkat' => ['nullable', 'string', 'max:100'],
        ]);
        $h = $relax->masuk($d['username'], $d['password'], $d['perangkat'] ?? null);

        return response()->json([
            'token' => $h['token'],
            'pengguna' => ['id' => $h['pengguna']->id_pengguna, 'username' => $h['pengguna']->username, 'nama' => $h['pengguna']->nama],
            'mitra' => ['id' => $h['mitra']->id, 'kode' => $h['mitra']->kode, 'nama' => $h['mitra']->nama],
        ]);
    }

    public function keluar(Request $request, RelaxService $relax): JsonResponse
    {
        $relax->keluar($request->attributes->get('relax_token'));

        return response()->json(['ok' => true]);
    }

    public function saya(Request $request, SaldoMitraService $saldo): JsonResponse
    {
        $mitra = $request->attributes->get('relax_mitra');
        $u = $request->attributes->get('relax_user');

        return response()->json([
            'pengguna' => ['id' => $u->id_pengguna, 'username' => $u->username, 'nama' => $u->nama],
            'mitra' => ['id' => $mitra->id, 'kode' => $mitra->kode, 'nama' => $mitra->nama],
            'saldo' => RelaxTampilan::saldo($saldo->saldo($mitra->id)),
        ]);
    }
}
