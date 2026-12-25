<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Models\PengaturanVaBsi;
use App\Models\TransaksiGateway;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pembungkus HTTP Maja — VA BSI host-to-host ("BSI Pembayaran Institusi BPI – MAJA", dokumen v2.2).
 *
 * Token OAuth → `register` (terbitkan invoice ber-VA) · `inquiry` (status) · `cancel`. Kunci hanya di `.env`.
 * Notifikasi Maja TIDAK bertanda tangan, jadi satu-satunya sumber kebenaran status = inquiry().
 *
 * BELUM DIUJI dengan sandbox Maja (24 Des 2026). Dokumennya sendiri berselisih di dua tempat: cara mengambil
 * token (PDF: client_credentials; Postman: password) → `MAJA_GRANT`; alamat inquiry (PDF salah cetak sebagai
 * /update/{nomor}; Postman: /inquiry) → yang dipakai /inquiry, sebab /update akan MENGUBAH tagihan.
 */
class KlienMaja
{
    private const SIMPAN_TOKEN = 'maja:token';

    public static function siap(): bool
    {
        $c = config('services.maja');

        return filled($c['client_id']) && filled($c['client_secret']) && filled($c['url']) && filled($c['token_url'])
            && ($c['grant'] !== 'password' || (filled($c['username']) && filled($c['password'])));
    }

    public static function produksi(): bool
    {
        return (bool) config('services.maja.production');
    }

    /**
     * Terbitkan invoice dengan nominal pasti (bukan open payment).
     *
     * @param  list<array{description:string,qty:int,unitPrice:int,amount:int}>  $item
     * @return string nomor invoice di Maja
     */
    public function daftar(TransaksiGateway $t, string $nama, string $email, array $item): string
    {
        $data = $this->panggil('/api/v2/register', [
            'date' => now('Asia/Jakarta')->toDateString(),
            'amount' => (int) $t->total,
            'name' => $nama, 'email' => $email, 'va' => $t->nomor_va,
            'openPayment' => false,
            'attribute1' => $t->order_id,
            'activeDate' => now('Asia/Jakarta')->toDateString(),
            // Maja hanya mengenal TANGGAL. Batas jam & menitnya ditegakkan ERP dengan membatalkan invoice
            // (PembayaranOnline::sinkron); tanggal ini jaring pengaman, diberi jeda sehari.
            'inactiveDate' => Carbon::parse($t->kedaluwarsa_pada)->timezone('Asia/Jakarta')->addDay()->toDateString(),
            'items' => $item, 'attributes' => [],
        ]);
        $nomor = (string) ($data['data']['number'] ?? '');
        if (! self::sukses($data) || $nomor === '') {
            Log::warning('Maja menolak pendaftaran invoice', ['order_id' => $t->order_id, 'kode' => $data['code'] ?? null, 'pesan' => $data['message'] ?? null]);
            throw new AppException(502, __('Pembayaran online belum bisa dibuat. Coba lagi sebentar lagi, atau pakai transfer bank.'));
        }
        if ((string) ($data['data']['va'] ?? $t->nomor_va) !== $t->nomor_va
            || ! Money::eq((string) ($data['data']['amount'] ?? $t->total), $t->total)) {
            Log::error('Maja: jawaban register tak cocok dengan pesanan', ['order_id' => $t->order_id, 'nomor' => $nomor]);
            throw new AppException(502, __('Jawaban penyedia pembayaran tidak cocok dengan pesanan.'));
        }

        return $nomor;
    }

    /**
     * Status pesanan, DISUSUN dalam bentuk jawaban Cek Status DOKU supaya PembayaranOnline::terapkan() sama
     * untuk kedua penyedia. Invoice tak dikenal Maja → `[]`.
     *
     * @return array<string,mixed>
     */
    public function status(TransaksiGateway $t): array
    {
        if (! $t->nomor_invoice) {
            return [];
        }
        $j = $this->panggil('/api/v2/inquiry', $this->kunciInvoice($t));
        $d = $j['data'] ?? null;
        if (! self::sukses($j) || ! is_array($d)) {
            Log::info('Maja: inquiry tanpa data', ['order_id' => $t->order_id, 'kode' => $j['code'] ?? null, 'pesan' => $j['message'] ?? null]);

            return [];
        }
        $cocok = (string) ($d['va'] ?? '') === (string) $t->nomor_va
            && (! isset($d['number']) || (string) $d['number'] === (string) $t->nomor_invoice);
        // Lunas hanya bila Maja menyatakannya TEGAS dan tak ada sisa.
        $lunas = ($d['paid'] ?? false) === true && Money::lte((string) ($d['remainingAmount'] ?? '0'), '0');

        return [
            'order' => ['invoice_number' => $cocok ? $t->order_id : '', 'amount' => $d['amount'] ?? '0'],
            'transaction' => array_filter([
                'status' => match (true) {
                    $lunas => 'SUCCESS',
                    ($d['canceled'] ?? false) === true => 'CANCELLED',
                    default => 'PENDING',
                },
                'date' => $lunas ? ($d['lastPaymentDate'] ?? null) : null,
                'original_request_id' => $lunas ? 'MAJA-'.$t->nomor_invoice : null,
            ]),
            'channel' => ['id' => 'BSI_MAJA'],
        ];
    }

    /** Batalkan invoice. Hasilnya tak dipercaya — status sesudahnya ditanyakan ulang. */
    public function batalkan(TransaksiGateway $t): void
    {
        if (! $t->nomor_invoice) {
            return;
        }
        try {
            $j = $this->panggil('/api/v2/cancel', $this->kunciInvoice($t));
            if (! self::sukses($j)) {
                Log::warning('Maja menolak pembatalan', ['order_id' => $t->order_id, 'kode' => $j['code'] ?? null, 'pesan' => $j['message'] ?? null]);
            }
        } catch (AppException $e) {
            Log::warning('Pembatalan di Maja gagal', ['order_id' => $t->order_id, 'pesan' => $e->getMessage()]);
        }
    }

    /**
     * Nomor VA untuk satu pesanan: awalan + nomor urut pesanan, dipadatkan nol sampai panjang yang ditetapkan Maja.
     * Unik karena id pesanan tak pernah dipakai ulang.
     */
    public static function nomorVa(int $idPesanan): string
    {
        $p = PengaturanVaBsi::kini();
        $awalan = (string) $p->awalan_va;
        $ruang = (int) $p->panjang_va - strlen($awalan);
        if ($ruang < strlen((string) $idPesanan)) {
            Log::error('Nomor VA BSI habis: panjang VA terlalu pendek', ['id' => $idPesanan, 'panjang' => $p->panjang_va]);
            throw new AppException(422, __('Pembayaran online belum tersedia. Silakan pakai transfer bank.'));
        }

        return $awalan.str_pad((string) $idPesanan, $ruang, '0', STR_PAD_LEFT);
    }

    // ---- HTTP ----

    /** @return array{va:string,invoiceNumber:string,amount:int} */
    private function kunciInvoice(TransaksiGateway $t): array
    {
        return ['va' => (string) $t->nomor_va, 'invoiceNumber' => (string) $t->nomor_invoice, 'amount' => (int) $t->total];
    }

    private static function sukses(array $jawaban): bool
    {
        return ($jawaban['code'] ?? null) === '00';
    }

    /**
     * POST bertoken. Token ditolak (401) → diambil baru, sekali. Tak terjangkau, galat server, atau jawaban
     * yang bukan bentuk Maja (ada `code`) → AppException, TAK PERNAH dianggap "belum dibayar".
     *
     * @param  array<string,mixed>  $isi
     * @return array<string,mixed>
     */
    private function panggil(string $jalur, array $isi): array
    {
        $res = $this->kirim($jalur, $isi, $this->token());
        if ($res->status() === 401) {
            Cache::forget(self::SIMPAN_TOKEN);
            $res = $this->kirim($jalur, $isi, $this->token());
        }
        $j = $res->json();
        if ($res->serverError() || ! is_array($j) || ! isset($j['code'])) {
            Log::warning('Maja: jawaban tak terbaca', ['jalur' => $jalur, 'status' => $res->status()]);
            throw self::takTerjangkau();
        }

        return $j;
    }

    private function kirim(string $jalur, array $isi, string $token): Response
    {
        try {
            return Http::withToken($token)->acceptJson()->asJson()->connectTimeout(10)->timeout(20)
                ->post(rtrim((string) config('services.maja.url'), '/').$jalur, $isi);
        } catch (ConnectionException $e) {
            Log::warning('Maja tak terjangkau', ['jalur' => $jalur, 'galat' => $e->getMessage()]);
            throw self::takTerjangkau();
        }
    }

    /** Token disimpan TERENKRIPSI di cache sampai sesaat sebelum kedaluwarsa. */
    private function token(): string
    {
        if ($simpanan = Cache::get(self::SIMPAN_TOKEN)) {
            return Crypt::decryptString($simpanan);
        }
        $c = config('services.maja');
        $isi = ['grant_type' => $c['grant']];
        if ($c['grant'] === 'password') {
            $isi += ['client_id' => $c['client_id'], 'client_secret' => $c['client_secret'], 'username' => $c['username'], 'password' => $c['password']];
        }
        try {
            $http = Http::asForm()->acceptJson()->connectTimeout(10)->timeout(20);
            if ($c['grant'] !== 'password') {
                $http = $http->withBasicAuth((string) $c['client_id'], (string) $c['client_secret']);
            }
            $res = $http->post((string) $c['token_url'], $isi);
        } catch (ConnectionException) {
            Log::warning('Maja: layanan token tak terjangkau');
            throw self::takTerjangkau();
        }
        $token = (string) $res->json('access_token');
        if (! $res->successful() || $token === '') {
            // `error` saja (mis. invalid_client) — isi jawaban lain tak ditulis ke log.
            Log::error('Maja menolak permintaan token', ['status' => $res->status(), 'galat' => $res->json('error')]);
            throw self::takTerjangkau();
        }
        $umur = (int) ($res->json('expires_in') ?: 60) - 30;
        if ($umur > 0) {
            Cache::put(self::SIMPAN_TOKEN, Crypt::encryptString($token), $umur);
        }

        return $token;
    }

    private static function takTerjangkau(): AppException
    {
        return new AppException(502, __('Layanan pembayaran online sedang tidak bisa dihubungi. Coba lagi sebentar lagi.'));
    }
}
