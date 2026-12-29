<?php

namespace App\Http\Middleware;

use App\Support\Instans;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pintu penerima kiriman ISE (absensi asrama, dst.): header `Authorization: Bearer <ISE_TOKEN>`.
 * Mati (404) bila ISE_TOKEN belum dipasang di .env, dan di instans Wafi Mart. Batasan IP opsional (`ISE_IP`).
 *
 * `TokenIse:walsan` = pintu data wali santri (29 Des 2026) dengan kunci & batasan IP SENDIRI (ISE_KUNCI_WALSAN,
 * ISE_IP_WALSAN): token absensi tak bisa membuka data wali, dan sebaliknya.
 */
class TokenIse
{
    public function handle(Request $request, Closure $next, string $pintu = ''): Response
    {
        $token = (string) config($pintu === 'walsan' ? 'services.ise.kunci_walsan' : 'services.ise.token');
        if ($token === '' || Instans::adalah('wafimart')) {
            abort(404);
        }
        $ip = array_filter(array_map('trim', explode(',', (string) config($pintu === 'walsan' ? 'services.ise.ip_walsan' : 'services.ise.ip'))));
        // Pintu walsan memakai alamat KONEKSI: ip() membaca X-Forwarded-For (trustProxies '*'), dan di VPS nginx
        // meneruskan header itu apa adanya — pengirim bisa memalsukannya.
        $pengirim = $pintu === 'walsan' ? $request->server->get('REMOTE_ADDR') : $request->ip();
        if ($ip !== [] && ! in_array($pengirim, $ip, true)) {
            return response()->json(['message' => 'Alamat pengirim tidak diizinkan.'], 403);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Token tidak sah.'], 401);
        }

        return $next($request);
    }
}
