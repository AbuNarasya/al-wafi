<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'hakakses' => \App\Http\Middleware\HakAksesModul::class,
            'portal.wali' => \App\Http\Middleware\PortalWali::class,
            'mitra.saja' => \App\Http\Middleware\MitraSaja::class,
            // Jatah klik per rute & per orang, bukan satu hitungan bersama per IP (audit SANAD 31 Des 2026).
            'throttle' => \App\Http\Middleware\BatasKlik::class,
            // API Relax (kursi pijat): token Bearer akun mitra penyedia jasa & token perangkat kiosk.
            'relax.mitra' => \App\Http\Middleware\RelaxMitra::class,
            'relax.kiosk' => \App\Http\Middleware\RelaxKiosk::class,
        ]);

        // Di belakang proxy/tunnel (Render, Cloudflare Tunnel, Nginx) TLS diputus
        // di depan, sehingga PHP melihat koneksi HTTP biasa. Tanpa ini Laravel
        // membangun URL http:// di halaman https:// → aset diblokir browser
        // sebagai mixed content dan redirect login berputar.
        // Aman dipakai di localhost: header X-Forwarded-* hanya ada bila memang
        // ada proxy di depannya.
        $middleware->trustProxies(at: '*');

        // Rute yang tak berlaku di instans ini (Portal Wali di Wafi Mart, dst.) → 404.
        $middleware->web(append: [\App\Http\Middleware\SaklarInstans::class, \App\Http\Middleware\BahasaPortal::class,
            // Akun mitra kantin Wafi Mart hanya ke /mitra (9 Nov 2026).
            \App\Http\Middleware\AkunMitra::class,
            // Sandi buatan admin wajib diganti sendiri dulu (12 Nov 2026).
            \App\Http\Middleware\WajibGantiSandi::class]);

        // Domain portal wali sendiri (config/portal.php): di sana hanya /wali/…; /wali/… di domain staf dialihkan.
        // Paling depan — pengalihan tak perlu membuka sesi.
        $middleware->web(prepend: [\App\Http\Middleware\DomainPortal::class]);

        // Notifikasi DOKU datang dari server DOKU, tanpa sesi & token CSRF.
        // Pengamannya tanda tangan SHA-512 + status yang ditanyakan ulang ke API.
        // Penghubung dompet toko: pengamannya tanda tangan HMAC (TandaTanganToko).
        // wawancara/* (audit PPSB 22 Des 2026): form pewawancara dilindungi kode rahasia 40 karakter di alamat + cookie
        // perangkat; token sesi (120 menit) hanya membuat isian wawancara panjang hilang dengan galat 419.
        // POST /wawancara (tukar kode masuk) TIDAK termasuk pola ini — tetap berjaga CSRF.
        $middleware->validateCsrfTokens(except: ['doku/notifikasi', 'bsi/notifikasi', 'api/dompet-toko/*', 'api/ise/*', 'wawancara/*']);

        // Rute web belum ditemukan / tamu diarahkan ke halaman login.
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
        // Portal wali: terlalu sering menekan tombol → kembali ke halamannya dengan pesan, bukan halaman galat berbahasa Inggris.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if (! $request->is('wali/*') || $request->isMethod('GET') || $request->expectsJson()) {
                return null;
            }

            return redirect()->back(fallback: route('portal.masuk'))
                ->withInput(collect($request->input())->reject(fn ($v, $k) => $k === 'kode' || preg_match('/pin|sandi|password/i', (string) $k))->all())
                ->with('error', __('Terlalu sering menekan tombol. Tunggu satu menit, lalu coba lagi.'));
        });
    })->create();
