<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pembungkus HTTP DOKU (non-SNAP) — DOKU Checkout (membuat pesanan), Cek Status, Pembatalan.
 * Tanpa SDK: tiga panggilan saja, dan Http::fake() membuatnya mudah diuji.
 *
 * Setiap permintaan ditandatangani HMAC-SHA256 dengan Secret Key (hanya hidup di `.env`, tak pernah
 * keluar ke peramban):
 *   Client-Id:…\nRequest-Id:…\nRequest-Timestamp:…\nRequest-Target:/jalur[\nDigest:base64(sha256(body))]
 *   Signature = "HMACSHA256=" . base64(hmac_sha256(komponen, secret))
 * Digest hanya untuk permintaan berbadan (POST). Notifikasi DOKU ke kita memakai rumus yang sama, dengan
 * Request-Target = jalur alamat notifikasi kita.
 */
class KlienDoku
{
    public static function siap(): bool
    {
        return filled(config('services.doku.client_id')) && filled(config('services.doku.secret_key'));
    }

    public static function produksi(): bool
    {
        return (bool) config('services.doku.production');
    }

    private static function dasar(): string
    {
        return self::produksi() ? 'https://api.doku.com' : 'https://api-sandbox.doku.com';
    }

    /** Komponen yang ditandatangani — satu baris per komponen, tanpa baris baru di ujung. */
    public static function tandaTangan(string $clientId, string $requestId, string $timestamp, string $target, ?string $body): string
    {
        $komponen = "Client-Id:{$clientId}\nRequest-Id:{$requestId}\nRequest-Timestamp:{$timestamp}\nRequest-Target:{$target}";
        if ($body !== null) {
            $komponen .= "\nDigest:".base64_encode(hash('sha256', $body, true));
        }

        return 'HMACSHA256='.base64_encode(hash_hmac('sha256', $komponen, (string) config('services.doku.secret_key'), true));
    }

    /**
     * Notifikasi sungguhan dari DOKU: tanda tangan dihitung ulang dari header + badan MENTAH.
     * Hanya penyaring murah — status yang DIPAKAI tetap ditanyakan ulang ke API Cek Status.
     */
    public static function notifikasiSah(?string $clientId, ?string $requestId, ?string $timestamp, ?string $signature, string $target, string $body): bool
    {
        if (! self::siap() || ! $clientId || ! $requestId || ! $timestamp || ! $signature
            || ! hash_equals((string) config('services.doku.client_id'), $clientId)) {
            return false;
        }

        return hash_equals(self::tandaTangan($clientId, $requestId, $timestamp, $target, $body), $signature);
    }

    /** @return array{0:PendingRequest,1:string} klien bertanda tangan + Request-Id yang dipakai */
    private function http(string $target, ?string $body): array
    {
        $clientId = (string) config('services.doku.client_id');
        $requestId = (string) Str::uuid();
        $ts = now()->utc()->format('Y-m-d\TH:i:s\Z');

        $http = Http::withHeaders([
            'Client-Id' => $clientId, 'Request-Id' => $requestId, 'Request-Timestamp' => $ts,
            'Signature' => self::tandaTangan($clientId, $requestId, $ts, $target, $body),
        ])->acceptJson()->timeout(20);

        return [$http, $requestId];
    }

    /**
     * Nama yang boleh dikirim ke DOKU. Checkout menolak SELURUH pesanan (400 "Invalid character") bila satu nama
     * saja memuat tanda di luar a-z A-Z 0-9 . - / + , = _ : ' @ % ( ) dan spasi — termasuk "·" & "—" yang dipakai
     * nama tagihan di layar (1 Jan 2027: semua bayar tagihan lewat VA DOKU gagal).
     */
    public static function teksAman(string $teks, string $cadangan = 'Pembayaran'): string
    {
        $teks = strtr($teks, ['·' => '-', '—' => '-', '–' => '-', '|' => '-', '&' => ' dan ']);
        $teks = (string) preg_replace("~[^a-zA-Z0-9./+,=_:'@%() -]+~", ' ', Str::ascii($teks));
        $teks = trim((string) preg_replace('/ {2,}/', ' ', $teks));

        return $teks === '' ? $cadangan : trim(mb_substr($teks, 0, 50));
    }

    /**
     * Buat pesanan DOKU Checkout.
     *
     * @param  array<string,mixed>  $payload
     * @return array{url:string, token:string, request_id:string}
     */
    public function buatCheckout(array $payload): array
    {
        $target = '/checkout/v1/payment';
        foreach ($payload['order']['line_items'] ?? [] as $i => $item) {
            $payload['order']['line_items'][$i]['name'] = self::teksAman((string) $item['name']);
        }
        if (isset($payload['customer']['name'])) {
            $payload['customer']['name'] = self::teksAman((string) $payload['customer']['name'], 'Wali santri');
        }
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        [$http, $requestId] = $this->http($target, $body);
        try {
            $res = $http->withBody($body, 'application/json')->post(self::dasar().$target);
        } catch (ConnectionException $e) {
            Log::warning('DOKU Checkout tak terjangkau', ['galat' => $e->getMessage()]);
            throw new AppException(502, __('Layanan pembayaran online sedang tidak bisa dihubungi. Coba lagi sebentar lagi.'));
        }
        if (! $res->successful() || ! $res->json('response.payment.url')) {
            Log::warning('DOKU Checkout menolak', ['status' => $res->status(), 'isi' => $res->json()]);
            throw new AppException(502, __('Pembayaran online belum bisa dibuat. Coba lagi sebentar lagi, atau pakai transfer bank.'));
        }

        return [
            'url' => (string) $res->json('response.payment.url'),
            'token' => (string) $res->json('response.payment.token_id'),
            'request_id' => $requestId,
        ];
    }

    /**
     * Status pesanan menurut DOKU. Pesanan yang belum dikenal (wali belum memilih bank) dijawab
     * 4xx — dikembalikan sebagai `[]`, bukan galat.
     *
     * @return array<string,mixed>
     */
    public function status(string $invoice): array
    {
        $target = '/orders/v1/status/'.rawurlencode($invoice);
        [$http, ] = $this->http($target, null);
        try {
            $res = $http->get(self::dasar().$target);
        } catch (ConnectionException) {
            throw new AppException(502, __('Status pembayaran belum bisa diperiksa. Coba lagi sebentar lagi.'));
        }
        if ($res->serverError()) {
            throw new AppException(502, __('Status pembayaran belum bisa diperiksa. Coba lagi sebentar lagi.'));
        }

        return $res->successful() ? (array) $res->json() : [];
    }

    /**
     * Batalkan VA yang belum dibayar (fitur "Order Cancellation" di Back Office DOKU harus dinyalakan).
     * Hasilnya tak dipercaya — status sesudahnya ditanyakan ulang.
     */
    public function batalkan(string $invoice, ?string $requestIdAsal, string $catatan): void
    {
        if (! $requestIdAsal) {
            return;
        }
        $target = '/checkout/v3/cancellations';
        $body = json_encode(['order' => ['invoice_number' => $invoice], 'payment' => ['original_request_id' => $requestIdAsal],
            'note' => mb_substr($catatan, 0, 100)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        [$http, ] = $this->http($target, $body);
        try {
            $http->withBody($body, 'application/json')->post(self::dasar().$target);
        } catch (ConnectionException) {
            // Diabaikan: pemeriksaan status sesudahnya yang menentukan.
        }
    }
}
