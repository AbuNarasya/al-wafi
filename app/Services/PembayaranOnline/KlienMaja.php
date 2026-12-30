<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Models\PengaturanVaBsi;
use App\Models\TransaksiGateway;
use App\Models\Wali;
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
 * DIUJI di akun produksi Maja 30 Des 2026 (grant `password`, pembayaran sungguhan dari bank lain):
 *  • nomor VA yang sudah lunas / dibatalkan boleh didaftarkan ulang, mendapat nomor invoice baru;
 *  • inquiry tagihan LUNAS berkode `01` (bukan `00`) dengan data lengkap `paid: true`; dibatalkan → `ND`;
 *  • openPayment=false: nominal yang berbeda ditolak bank; tanpa tagihan aktif, transfernya ditolak.
 * Alamat inquiry di PDF salah cetak sebagai /update/{nomor} — jangan dipakai, itu MENGUBAH tagihan.
 */
class KlienMaja
{
    private const SIMPAN_TOKEN = 'maja:token';

    /** Kode inquiry yang membawa data tagihan: 00 = belum dibayar, 01 = sudah terbayar. */
    private const INQUIRY_BERISI = ['00', '01'];

    /** Tagihan tak ada (lagi) di Maja, mis. sudah dibatalkan. */
    private const INQUIRY_TAK_ADA = ['ND', '14'];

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
        $kode = (string) ($j['code'] ?? '');
        if (! in_array($kode, self::INQUIRY_BERISI, true) || ! is_array($d)) {
            Log::info('Maja: inquiry tanpa data', ['order_id' => $t->order_id, 'kode' => $kode, 'pesan' => $j['message'] ?? null]);
            // Jawaban yang tak dikenal BUKAN bukti tagihannya sudah tak ada: jangan sampai pesanan yang dibayar ikut
            // ditutup. Lewat dua hari dari batas bayar barulah dilepas, supaya nomor VA keluarga tak terkunci selamanya.
            if (! in_array($kode, self::INQUIRY_TAK_ADA, true) && ! $t->kedaluwarsa_pada?->lt(now()->subDays(2))) {
                throw self::takTerjangkau();
            }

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
     * Nomor VA TETAP milik satu keluarga (keputusan user 30 Des 2026): awalan + nomor keluarga (dipadatkan nol) + satu
     * angka pemeriksa, supaya salah ketik satu angka tak jatuh ke nomor keluarga lain. Dibuat sekali lalu disimpan —
     * mengganti awalan/panjang di pengaturan hanya mengenai keluarga yang belum punya nomor.
     */
    public static function nomorVa(Wali $wali): string
    {
        if ($wali->nomor_va_bsi) {
            return $wali->nomor_va_bsi;
        }
        // Dua permintaan serentak menghasilkan nomor yang sama, jadi cukup diisi bila masih kosong.
        Wali::whereKey($wali->id)->whereNull('nomor_va_bsi')->toBase()->update(['nomor_va_bsi' => self::susunNomor($wali->id)]);
        $nomor = (string) Wali::whereKey($wali->id)->value('nomor_va_bsi');
        $wali->setAttribute('nomor_va_bsi', $nomor)->syncOriginalAttribute('nomor_va_bsi');

        return $nomor;
    }

    /** Seperti yang diketik wali: didahului kode institusi bila diatur. */
    public static function nomorVaTampil(Wali $wali): string
    {
        return PengaturanVaBsi::kini()->awalan_tampil.self::nomorVa($wali);
    }

    /** Angka pemeriksa Luhn. */
    public static function angkaPemeriksa(string $angka): string
    {
        $jumlah = 0;
        foreach (array_reverse(str_split($angka)) as $i => $a) {
            $a = (int) $a * ($i % 2 === 0 ? 2 : 1);
            $jumlah += $a > 9 ? $a - 9 : $a;
        }

        return (string) ((10 - $jumlah % 10) % 10);
    }

    private static function susunNomor(int $idWali): string
    {
        $p = PengaturanVaBsi::kini();
        $awalan = (string) $p->awalan_va;
        $ruang = (int) $p->panjang_va - strlen($awalan) - 1;
        if ($ruang < strlen((string) $idWali)) {
            Log::error('Panjang nomor VA BSI terlalu pendek', ['id_wali' => $idWali, 'panjang' => $p->panjang_va]);
            throw new AppException(422, __('Pembayaran online belum tersedia. Silakan pakai transfer bank.'));
        }

        $nomor = $awalan.str_pad((string) $idWali, $ruang, '0', STR_PAD_LEFT);

        return $nomor.self::angkaPemeriksa($nomor);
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
