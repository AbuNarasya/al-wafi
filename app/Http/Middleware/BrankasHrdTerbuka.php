<?php

namespace App\Http\Middleware;

use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\BrankasTerkunci;
use App\Support\Instans;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang halaman DATA GAJI HRD: ->middleware('brankas.hrd'), dipasang setelah `auth`.
 *
 * Bukan matriks hak akses: yang lolos hanya pemegang kunci yang brankasnya SEDANG TERBUKA pada sesi ini
 * (anggota HRD, atau IT dengan izin pemeliharaan yang masih berlaku). Admin tak punya jalan pintas.
 * Terkunci → dialihkan ke layar Brankas Gaji untuk membuka, lalu kembali ke alamat semula.
 */
class BrankasHrdTerbuka
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Instans::modulHidup(BrankasHrd::MODUL)) {
            abort(404);
        }

        try {
            BrankasHrd::kunciData();
        } catch (BrankasTerkunci $e) {
            if ($request->isMethod('GET')) {
                session()->put('hrd_tujuan', $request->fullUrl());
            }

            return redirect()->route('hrd.brankas.index')->with('error', $e->getMessage());
        }

        return $next($request);
    }
}
