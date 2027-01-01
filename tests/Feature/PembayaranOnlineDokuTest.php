<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\DompetWali;
use App\Models\JenisBiaya;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Jenjang;
use App\Models\Level;
use App\Models\MutasiDompet;
use App\Models\PembayaranSantri;
use App\Models\Santri;
use App\Models\TagihanSantri;
use App\Models\TahunAjaran;
use App\Models\TipeBiaya;
use App\Models\TransaksiGateway;
use App\Models\User;
use App\Models\Wali;
use App\Services\PembayaranOnline\KlienDoku;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\Ppsb\DompetPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * PAYMENT GATEWAY DOKU (DOKU Checkout, Virtual Account) — keputusan user 16 Des 2026, menggantikan Midtrans.
 *
 * Yang dijaga: pesanan tak menyentuh buku besar; hanya status yang ditanyakan ulang ke API Cek Status
 * (bukan isi notifikasi) yang membukukan; notifikasi ganda tak membukukan dua kali; biaya VA ditanggung
 * wali; potongan admin DOKU dijurnal saat impor laporan settlement; permintaan ke DOKU bertanda tangan HMAC-SHA256.
 */
class PembayaranOnlineDokuTest extends TestCase
{
    use RefreshDatabase;

    private const TA = '2026/2027';

    private const GRP = 'ZZMT';

    private const CLIENT = 'BRN-0000-UJI';

    private const RAHASIA = 'SK-UJI-rahasia';

    private const REK = '1.1.01.003';

    private const BIAYA = '2.1.01.010';

    private Wali $wali;

    /** @var array<string,array<string,mixed>> jawaban API Cek Status per invoice */
    private array $statusApi = [];

    protected function setUp(): void
    {
        parent::setUp();
        TipeBiaya::lupakan();
        config(['services.doku.client_id' => self::CLIENT, 'services.doku.secret_key' => self::RAHASIA,
            'services.doku.production' => false, 'services.doku.biaya_va' => 4440]);

        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        User::create(['username' => 'zzmt_keu', 'nama' => 'Keuangan', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true, 'status' => 'aktif']);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        TahunAjaran::create(['kode' => self::TA, 'nama' => 'TA Uji']);
        BusinessUnit::create(['kode_unit' => 'ZZMTU', 'nama_unit' => 'Unit']);
        CoaGroup::create(['kode_grup' => self::GRP, 'nama_grup' => 'Gateway']);
        foreach ([['4.ZZMT.1', 'Pendapatan', 'kredit'], ['1.ZZMT.2', 'Piutang', 'debet'], [self::REK, 'Rekening DOKU', 'debet'],
            [self::BIAYA, 'Titipan Biaya Admin PG', 'kredit'], [DompetPolicy::COA_TITIPAN['wali'], 'Titipan Wali', 'kredit']] as [$k, $n, $s]) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => self::GRP, 'jenis_saldo' => $s]);
        }
        BankAccount::create(['kode_coa' => self::REK, 'nama_rekening' => 'Rekening DOKU', 'jenis_rekening' => 'bank',
            'nama_bank' => 'DOKU', 'status' => 'aktif']);
        foreach ([['spp', 'SPP'], ['registrasi', 'Registrasi']] as [$kode, $nama]) {
            TipeBiaya::firstOrCreate(['kode' => $kode], ['nama' => $nama, 'perilaku' => $kode, 'urutan' => 1, 'bawaan' => true, 'status' => 'aktif']);
            JenisBiaya::create(['kode' => strtoupper($kode), 'nama' => $nama, 'tipe' => $kode, 'kode_coa_pendapatan' => '4.ZZMT.1',
                'kode_coa_piutang' => '1.ZZMT.2', 'kode_unit' => 'ZZMTU', 'status' => 'aktif']);
        }

        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '0811',
            'email_ibu' => 'aminah@contoh.id', 'nama' => 'Ibu Aminah', 'telepon' => '0811', 'status' => 'aktif']);

        Http::fake(function (PermintaanHttp $r) {
            if (str_ends_with($r->url(), '/checkout/v1/payment')) {
                // Seperti DOKU sungguhan: satu nama bertanda terlarang menggagalkan seluruh pesanan.
                foreach ([...array_column($r['order']['line_items'], 'name'), $r['customer']['name']] as $nama) {
                    if (! preg_match("~^[a-zA-Z0-9./+,=_:'@%() -]{1,50}$~", $nama)) {
                        return Http::response(['message' => ['Invalid character']], 400);
                    }
                }
                $inv = $r['order']['invoice_number'];

                return Http::response(['message' => ['SUCCESS'], 'response' => [
                    'order' => ['invoice_number' => $inv, 'amount' => $r['order']['amount']],
                    'payment' => ['token_id' => 'TOKEN-'.$inv, 'url' => 'https://sandbox.doku.com/checkout-link-v2/TOKEN-'.$inv,
                        'expired_date' => '20261017100000'],
                ]]);
            }
            if (preg_match('#/orders/v1/status/([^/]+)$#', $r->url(), $m)) {
                $s = $this->statusApi[urldecode($m[1])] ?? null;

                return $s ? Http::response($s) : Http::response(['error' => ['message' => 'Invoice not found']], 404);
            }

            return Http::response(['message' => ['SUCCESS']]);
        });
    }

    private function santri(string $nama, string $status): Santri
    {
        static $n = 0;

        return Santri::create(['no_pendaftaran' => 'ZZMT-'.(++$n), 'nama' => $nama, 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'SMP', 'tingkat' => 1, 'tahun_ajaran' => self::TA, 'jalur' => 'reguler',
            'status' => $status, 'id_wali' => $this->wali->id]);
    }

    private function tagihan(Santri $s, string $perilaku, int $nominal): TagihanSantri
    {
        return TagihanSantri::create(['id_santri' => $s->id, 'kode_jenis' => strtoupper($perilaku), 'perilaku' => $perilaku,
            'kode_jenjang' => 'SMP', 'tahun_ajaran' => self::TA, 'periode' => 'P1',
            'nominal' => $nominal, 'sisa' => $nominal, 'status' => 'belum_bayar']);
    }

    private function sebagaiIbu(): static
    {
        return $this->actingAs($this->wali, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true]);
    }

    /** DOKU mencatat status ini untuk pesanan tsb (yang dijawab API Cek Status). */
    private function apiMenjawab(TransaksiGateway $t, string $status, array $tambahan = []): void
    {
        $this->statusApi[$t->order_id] = array_replace_recursive([
            'order' => ['invoice_number' => $t->order_id, 'amount' => (int) $t->total],
            'transaction' => ['status' => $status, 'date' => '2026-10-13T03:00:00Z', 'original_request_id' => 'REQ-'.$t->order_id],
            'service' => ['id' => 'VIRTUAL_ACCOUNT'], 'channel' => ['id' => 'VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI'],
            'virtual_account_info' => ['virtual_account_number' => '6059000012345678'],
        ], $tambahan);
    }

    /** Notifikasi bertanda tangan sah — isinya boleh saja berbohong. */
    private function notifikasi(TransaksiGateway|string $t, string $statusDiKlaim = 'SUCCESS', ?string $tandaTangan = null)
    {
        $inv = is_string($t) ? $t : $t->order_id;
        $body = json_encode(['order' => ['invoice_number' => $inv, 'amount' => 1], 'transaction' => ['status' => $statusDiKlaim]]);
        $rid = 'NOTIF-'.uniqid();
        $ts = '2026-10-13T03:00:01Z';

        return $this->call('POST', route('doku.notifikasi'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_CLIENT_ID' => self::CLIENT, 'HTTP_REQUEST_ID' => $rid, 'HTTP_REQUEST_TIMESTAMP' => $ts,
            'HTTP_SIGNATURE' => $tandaTangan ?? KlienDoku::tandaTangan(self::CLIENT, $rid, $ts, '/doku/notifikasi', $body),
        ], $body);
    }

    private function saldoAkun(string $kode): float
    {
        return (float) JournalLine::where('kode_coa', $kode)->sum('debet') - (float) JournalLine::where('kode_coa', $kode)->sum('kredit');
    }

    // ---- Tanda tangan ----

    /** Rumus DOKU non-SNAP, dihitung manual: komponen per baris, Digest = base64(sha256(badan)). */
    public function test_tanda_tangan_sesuai_rumus_doku(): void
    {
        $body = '{"order":{"amount":20000}}';
        $komponen = "Client-Id:C\nRequest-Id:R\nRequest-Timestamp:2020-08-11T08:45:42Z\nRequest-Target:/checkout/v1/payment\nDigest:"
            .base64_encode(hash('sha256', $body, true));
        $this->assertSame('HMACSHA256='.base64_encode(hash_hmac('sha256', $komponen, self::RAHASIA, true)),
            KlienDoku::tandaTangan('C', 'R', '2020-08-11T08:45:42Z', '/checkout/v1/payment', $body));

        // GET (Cek Status) tanpa Digest.
        $tanpa = "Client-Id:C\nRequest-Id:R\nRequest-Timestamp:T\nRequest-Target:/orders/v1/status/INV";
        $this->assertSame('HMACSHA256='.base64_encode(hash_hmac('sha256', $tanpa, self::RAHASIA, true)),
            KlienDoku::tandaTangan('C', 'R', 'T', '/orders/v1/status/INV', null));
    }

    // ---- Isi dompet ----

    public function test_isi_dompet_online_membuat_pesanan_tanpa_menyentuh_buku_besar(): void
    {
        $this->santri('Ahmad', 'aktif');

        $res = $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);

        $t = TransaksiGateway::sole();
        $res->assertRedirect(route('portal.online.lihat', $t->order_id));
        $this->assertSame(['isi_dompet', 'menunggu', '100000.00', '4440.00', '104440.00'],
            [$t->jenis, $t->status, (string) $t->nominal, (string) $t->biaya, (string) $t->total]);
        $this->assertSame('https://sandbox.doku.com/checkout-link-v2/TOKEN-'.$t->order_id, $t->url_bayar);
        $this->assertNotEmpty($t->request_id);
        Http::assertSent(function (PermintaanHttp $r) use ($t) {
            if (! str_starts_with($r->url(), 'https://api-sandbox.doku.com/checkout/v1/payment')) {
                return false;
            }
            $harap = KlienDoku::tandaTangan(self::CLIENT, $r->header('Request-Id')[0], $r->header('Request-Timestamp')[0],
                '/checkout/v1/payment', $r->body());

            return $r['order']['amount'] === 104440 && $r['order']['invoice_number'] === $t->order_id
                && $r['payment']['payment_method_types'] === config('services.doku.metode_va')
                && $r['payment']['payment_due_date'] === 24 * 60
                && array_sum(array_column($r['order']['line_items'], 'price')) === 104440
                && $r->header('Client-Id')[0] === self::CLIENT && $r->header('Signature')[0] === $harap
                && $r->header('Request-Id')[0] === $t->request_id;
        });
        $this->assertSame(0, JournalEntry::count());
        $this->assertSame(0, MutasiDompet::count());

        $this->sebagaiIbu()->get(route('portal.online.lihat', $t->order_id))->assertOk()
            ->assertSee('Rp 104.440')->assertSee('Pilih bank &amp; bayar', false)->assertSee($t->url_bayar, false);
    }

    public function test_lunas_menambah_saldo_utuh_dan_menjurnal_potongan_admin(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'SUCCESS');

        $this->notifikasi($t)->assertOk();
        $this->notifikasi($t)->assertOk(); // notifikasi ganda

        $t->refresh();
        $this->assertSame('lunas', $t->status);
        $this->assertSame(['bsi', '6059000012345678', 'SUCCESS'], [$t->bank, $t->nomor_va, $t->status_penyedia]);
        $this->assertSame('100000.00', (string) DompetWali::where('id_wali', $this->wali->id)->value('saldo'));

        $m = MutasiDompet::sole();
        $this->assertSame(['topup', 'terverifikasi', 'doku', self::REK, '2026-10-13'],
            [$m->jenis, $m->status, $m->sumber, $m->kode_rekening, $m->tanggal->toDateString()]);
        $this->assertSame($this->wali->id, $m->dicatat_oleh_wali);

        // Satu jurnal penerimaan (potongan DOKU baru dijurnal saat settlement). Tak berlipat walau notifikasinya dua kali.
        $this->assertSame(1, JournalEntry::count());
        $this->assertEqualsWithDelta(104440, $this->saldoAkun(self::REK), 0.001, 'Rekening DOKU = dana penuh, sama dengan saldo dashboard DOKU');
        $this->assertEqualsWithDelta(-4440, $this->saldoAkun(self::BIAYA), 0.001, 'biaya dari wali menunggu settlement');
        $this->assertEqualsWithDelta(-100000, $this->saldoAkun(DompetPolicy::COA_TITIPAN['wali']), 0.001);
    }

    /** Akun DOKU dipilih di layar DOKU (Pengaturan Payment Gateway): pembayaran berikutnya ke akun baru, tanpa menyentuh `.env`. */
    public function test_akun_doku_dari_layar_pengaturan_doku(): void
    {
        CoaDetail::create(['kode_coa' => '1.ZZMT.9', 'nama_coa' => 'DOKU Baru', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        CoaDetail::create(['kode_coa' => '2.ZZMT.9', 'nama_coa' => 'Titipan VA Baru', 'kode_grup' => self::GRP, 'jenis_saldo' => 'kredit']);
        $staf = User::where('username', 'zzmt_keu')->sole();
        CompanySettings::create(['id' => 1, 'nama_perusahaan' => 'Al Wafi', 'periode_awal_pembukuan' => '2026-01-01']);

        // Akun penampung = akun aset yang BUKAN rekening (keputusan user 30 Des 2026): rekening bank tak ditawarkan & ditolak.
        $opsi = $this->actingAs($staf)->get(route('pg_doku.edit'))->assertOk()->assertSee('Akun penampungnya masih sebuah rekening')->viewData('penampung');
        $this->assertArrayHasKey('1.ZZMT.9', $opsi);
        $this->assertArrayNotHasKey(self::REK, $opsi);
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['kode_coa_doku' => self::REK])->assertSessionHasErrors('kode_coa_doku');

        // Akun kewajiban saja untuk titipan biaya; penampung harus akun aset.
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['kode_coa_doku' => '4.ZZMT.1',
            'kode_coa_titipan_biaya_va' => '1.ZZMT.9'])->assertSessionHasErrors(['kode_coa_doku', 'kode_coa_titipan_biaya_va']);
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['kode_coa_doku' => '1.ZZMT.9',
            'kode_coa_titipan_biaya_va' => '2.ZZMT.9'])->assertSessionHasNoErrors();
        $this->assertSame(['1.ZZMT.9', '2.ZZMT.9'], [PembayaranOnline::kodeRekening(), PembayaranOnline::akunBiaya()]);

        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'SUCCESS');
        $this->notifikasi($t)->assertOk();

        $this->assertSame('1.ZZMT.9', MutasiDompet::sole()->kode_rekening);
        $this->assertEqualsWithDelta(104440, $this->saldoAkun('1.ZZMT.9'), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::REK), 0.001, 'akun lama tak tersentuh');
        $this->assertEqualsWithDelta(-4440, $this->saldoAkun('2.ZZMT.9'), 0.001);
        $this->assertTrue(\App\Models\ActivityLog::where('ref_jenis', 'CompanySettings')->exists(), 'perubahan akun berjejak');

        // Sudah jadi penampung → tak bisa didaftarkan sebagai kas/rekening; peringatannya hilang.
        $this->actingAs($staf)->get(route('pg_doku.edit'))->assertDontSee('Akun penampungnya masih sebuah rekening');
        $this->actingAs($staf)->post(route('bank_accounts.store'), ['kode_coa' => '1.ZZMT.9', 'nama_rekening' => 'DOKU',
            'jenis_rekening' => 'bank', 'status' => 'aktif'])->assertSessionHasErrors('kode_coa');

        // Akunnya dinonaktifkan → VA tak siap (pilihan hilang dari portal), tak salah catat.
        CoaDetail::whereKey('1.ZZMT.9')->update(['status' => 'nonaktif']);
        $this->assertFalse(PembayaranOnline::siap());

        // Dikosongkan → kembali ke pengaturan server.
        CompanySettings::whereKey(1)->update(['kode_coa_doku' => null, 'kode_coa_titipan_biaya_va' => null]);
        $this->assertSame([self::REK, self::BIAYA], [PembayaranOnline::kodeRekening(), PembayaranOnline::akunBiaya()]);
        $this->assertTrue(PembayaranOnline::siap());
    }

    /** Jam bayar dari DOKU (UTC) dibukukan pada tanggal WIB. */
    public function test_tanggal_pembukuan_mengikuti_wib(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'SUCCESS', ['transaction' => ['date' => '2026-10-13T18:30:00Z']]); // 01.30 WIB tgl 14

        $this->notifikasi($t)->assertOk();

        $this->assertSame('2026-10-14', MutasiDompet::sole()->tanggal->toDateString());
    }

    public function test_tanda_tangan_palsu_ditolak(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'SUCCESS');

        $this->notifikasi($t, 'SUCCESS', 'HMACSHA256='.base64_encode(str_repeat('a', 32)))->assertForbidden();

        $this->assertSame('menunggu', $t->refresh()->status);
        $this->assertSame(0, JournalEntry::count());
    }

    /** Notifikasi bertanda tangan sah yang MENGAKU lunas tak cukup: API-lah yang menentukan. */
    public function test_status_dari_api_bukan_dari_isi_notifikasi(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'PENDING');

        $this->notifikasi($t, 'SUCCESS')->assertOk();

        $t->refresh();
        $this->assertSame('menunggu', $t->status);
        $this->assertSame('6059000012345678', $t->nomor_va, 'nomor VA tetap dicatat untuk ditampilkan ke wali');
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_nominal_berbeda_tidak_dibukukan(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'SUCCESS', ['order' => ['amount' => 1000]]);

        $this->notifikasi($t)->assertOk();

        $this->assertSame('menunggu', $t->refresh()->status);
        $this->assertStringContainsString('tidak cocok', (string) $t->catatan);
        $this->assertSame(0, JournalEntry::count());
    }

    /** Alamat pantauan halaman pesanan: berganti sendiri begitu lunas; pesanan keluarga lain tak terlihat. */
    public function test_pemantau_status_halaman_pesanan(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();

        $this->sebagaiIbu()->getJson(route('portal.online.status', $t->order_id))->assertExactJson(['status' => 'menunggu']);
        $this->sebagaiIbu()->get(route('portal.online.lihat', $t->order_id))->assertSee('diperbarui otomatis')
            ->assertSee('Pembayaran sedang diproses');

        $this->apiMenjawab($t, 'SUCCESS');
        $this->notifikasi($t)->assertOk();
        $this->sebagaiIbu()->getJson(route('portal.online.status', $t->order_id))->assertExactJson(['status' => 'lunas']);

        $lain = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Lain', 'telepon_ayah' => '0822', 'nama' => 'Lain',
            'telepon' => '0822', 'status' => 'aktif']);
        $this->actingAs($lain, 'wali')->withSession(['portal.peran' => 'ayah', 'portal.punya_sandi' => true])
            ->getJson(route('portal.online.status', $t->order_id))->assertNotFound();
    }

    public function test_kedaluwarsa_ditutup_tanpa_jurnal(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'EXPIRED');

        $this->sebagaiIbu()->get(route('portal.online.lihat', $t->order_id))->assertOk()->assertSee('Kedaluwarsa');

        $this->assertSame('kedaluwarsa', $t->refresh()->status);
        $this->assertSame(0, JournalEntry::count());
    }

    /** Bank tak pernah dipilih (DOKU tak mengenal invoice-nya): lewat batas bayar + 1 jam → ditutup di sisi kita. */
    public function test_pesanan_tanpa_bank_ditutup_sesudah_batas_bayar(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();

        $this->sebagaiIbu()->get(route('portal.online.lihat', $t->order_id))->assertOk();
        $this->assertSame('menunggu', $t->refresh()->status, 'belum lewat batas');

        $this->travel(26)->hours();
        $this->sebagaiIbu()->get(route('portal.online.lihat', $t->order_id))->assertOk();
        $this->assertSame('kedaluwarsa', $t->refresh()->status);
    }

    /** VA dibatalkan di sisi kita tapi ternyata tetap dibayar: uangnya sudah diterima → tetap dibukukan. */
    public function test_va_batal_yang_tetap_dibayar_dibukukan_lewat_notifikasi(): void
    {
        $reg = $this->tagihan($this->santri('Calon', 'calon'), 'registrasi', 500000);
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $reg->id), ['nominal' => 500000]);
        $t = TransaksiGateway::sole();
        $this->sebagaiIbu()->post(route('portal.online.batal', $t->order_id));
        $this->assertSame('batal', $t->refresh()->status);
        Http::assertSent(fn (PermintaanHttp $r) => str_ends_with($r->url(), '/checkout/v3/cancellations')
            && $r['order']['invoice_number'] === $t->order_id && $r['payment']['original_request_id'] === $t->request_id);

        $this->apiMenjawab($t, 'SUCCESS');
        $this->notifikasi($t)->assertOk();

        $this->assertSame('lunas', $t->refresh()->status);
        $this->assertSame('lunas', $reg->refresh()->status);
    }

    public function test_belum_dikonfigurasi_pilihan_online_tak_tampil(): void
    {
        $this->santri('Ahmad', 'aktif');
        config(['services.doku.secret_key' => null]);

        $this->sebagaiIbu()->get(route('portal.dompet.isi'))->assertOk()->assertDontSee('Bayar online (VA)');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000])->assertSessionHas('error');
        $this->assertSame(0, TransaksiGateway::count());
    }

    // ---- Saklar metode pembayaran (MetodeBayar, 9 Nov 2026) ----

    private function saklar(bool $online, bool $transfer, ?string $pengumuman = null): void
    {
        \Illuminate\Support\Facades\DB::table('pengaturan_metode_bayar')->update(['online' => $online, 'transfer' => $transfer, 'pengumuman' => $pengumuman]);
    }

    public function test_va_dimatikan_pesanan_baru_ditolak_tapi_va_lama_tetap_bisa_dibuka_dan_dibatalkan(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $lama = TransaksiGateway::sole();

        $this->saklar(false, true, 'VA sedang gangguan, pakai transfer dulu.');

        $this->sebagaiIbu()->get(route('portal.dompet.isi'))->assertOk()
            ->assertDontSee('Bayar online (VA)')->assertSee('Kirim bukti transfer')
            ->assertSee('Pengumuman pembayaran')->assertSee('VA sedang gangguan, pakai transfer dulu.');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 50000])
            ->assertSessionHas('error', 'Metode pembayaran ini sedang tidak tersedia. Silakan pilih cara bayar lain.');
        $this->assertSame(1, TransaksiGateway::count());

        // VA yang sudah terbit tak terganggu saklar.
        $this->sebagaiIbu()->get(route('portal.online.lihat', $lama->order_id))->assertOk();
        $this->sebagaiIbu()->post(route('portal.online.batal', $lama->order_id))->assertSessionHasNoErrors();
        $this->assertSame('batal', $lama->fresh()->status);
    }

    /** Keterangan bank di portal mengikuti DOKU_METODE_VA — wali tak dijanjikan bank yang belum aktif. */
    public function test_keterangan_bank_va_mengikuti_pengaturan(): void
    {
        $this->santri('Ahmad', 'aktif');
        $this->saklar(true, false);
        config(['services.doku.metode_va' => ['VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI', 'VIRTUAL_ACCOUNT_BRI', 'VIRTUAL_ACCOUNT_DOKU']]);

        $this->assertSame(['BSI', 'BRI', 'DOKU'], PembayaranOnline::namaBank());
        $this->sebagaiIbu()->get(route('portal.dompet.isi'))->assertOk()
            ->assertSee('Bayar lewat Virtual Account BSI, BRI, DOKU.')->assertDontSee('Mandiri,');
    }

    public function test_transfer_dimatikan_formulir_bukti_hilang_dan_kiriman_ditolak(): void
    {
        $this->santri('Ahmad', 'aktif');
        BankAccount::whereKey(self::REK)->update(['tampil_di_portal' => true, 'no_rekening' => '123']);
        $this->saklar(true, false);

        $this->sebagaiIbu()->get(route('portal.dompet.isi'))->assertOk()
            ->assertSee('Bayar online lewat Virtual Account.')->assertDontSee('Kirim bukti transfer');
        $this->sebagaiIbu()->post(route('portal.dompet.isi'), ['kode_rekening' => self::REK, 'nominal' => 100000,
            'tanggal' => now()->toDateString(), 'bukti' => \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg')])
            ->assertSessionHas('error', 'Metode pembayaran ini sedang tidak tersedia. Silakan pilih cara bayar lain.');
        $this->assertSame(0, MutasiDompet::count());
    }

    public function test_layar_admin_menyimpan_saklar_dengan_jejak_dan_menolak_semua_mati(): void
    {
        $admin = User::where('username', 'zzmt_keu')->sole();

        $this->actingAs($admin)->get(route('metode_pembayaran.edit'))->assertOk()->assertSee('Selalu nyala')
            ->assertSee('Online (VA DOKU)');
        $this->actingAs($admin)->put(route('metode_pembayaran.update'), ['aktif' => ['online' => '0', 'transfer' => '0']])
            ->assertSessionHas('error');
        $this->assertTrue(\App\Support\MetodeBayar::aktif('transfer'), 'ditolak: tak boleh semua mati');

        $this->actingAs($admin)->put(route('metode_pembayaran.update'), ['aktif' => ['online' => '1', 'transfer' => '0'], 'pengumuman' => 'Uji'])
            ->assertRedirect(route('metode_pembayaran.edit'));
        $this->assertFalse(\App\Support\MetodeBayar::aktif('transfer'));
        $this->assertSame('Uji', \App\Support\MetodeBayar::pengumuman());
        $this->assertSame(1, \App\Models\ActivityLog::where('aksi', 'ubah_metode_pembayaran')->count());

        // VA DOKU yang belum terpasang tak dihitung "bisa dipakai": transfer jadi satu-satunya → tak boleh dimatikan.
        config(['services.doku.secret_key' => null]);
        $this->actingAs($admin)->put(route('metode_pembayaran.update'), ['aktif' => ['online' => '1', 'transfer' => '0']])
            ->assertSessionHas('error');
    }

    public function test_catatan_layar_transfer_bawaan_bisa_diubah_dan_dikembalikan(): void
    {
        $this->santri('Ahmad', 'aktif');
        \App\Models\BankAccount::query()->update(['status' => 'aktif']);
        $admin = User::where('username', 'zzmt_keu')->sole();
        $bawaan = \App\Support\MetodeBayar::CATATAN_TRANSFER;
        $simpan = fn (?string $isi) => $this->actingAs($admin)->put(route('metode_pembayaran.update'),
            ['aktif' => ['online' => '1', 'transfer' => '1'], 'catatan_transfer' => $isi])->assertSessionHasNoErrors();
        $layar = fn () => view('portal._transfer', ['rekening' => [['kode' => 'x', 'nama' => 'Bank', 'bank' => 'Bank', 'nomor' => '1', 'atas_nama' => 'A']], 'errors' => new \Illuminate\Support\ViewErrorBag])->render();

        $this->actingAs($admin)->get(route('metode_pembayaran.edit'))->assertSee($bawaan);
        $this->assertStringContainsString($bawaan, $layar());
        $simpan('Diperiksa hari Senin <b>saja</b>');
        $this->assertStringContainsString('Diperiksa hari Senin &lt;b&gt;saja', $layar());
        $this->assertStringNotContainsString($bawaan, $layar());
        // Mengirim kalimat bawaan / kosong = kembali ke bawaan, dan terjemahannya ikut lagi.
        foreach ([$bawaan, ''] as $isi) {
            $simpan($isi);
            $this->assertNull(\Illuminate\Support\Facades\DB::table('pengaturan_metode_bayar')->value('catatan_transfer'));
        }
        app()->setLocale('en');
        $this->assertStringContainsString('Manual bank transfers must be verified', $layar());
    }

    public function test_tanpa_hak_metode_pembayaran_tak_bisa_membuka_layar(): void
    {
        $staf = User::create(['username' => 'zzmt_staf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif']);
        $this->actingAs($staf)->get(route('metode_pembayaran.edit'))->assertForbidden();

        \App\Models\HakAksesModul::create(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => 'metode-pembayaran',
            'lihat' => true, 'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        $this->actingAs($staf)->get(route('metode_pembayaran.edit'))->assertOk()->assertDontSee('>Simpan<', false);
        $this->actingAs($staf)->put(route('metode_pembayaran.update'), ['aktif' => ['online' => '1', 'transfer' => '1']])->assertForbidden();
    }

    // ---- Tagihan calon ----

    public function test_calon_bayar_registrasi_online_lunas_dan_maju_tahap(): void
    {
        $calon = $this->santri('Calon', 'calon');
        $reg = $this->tagihan($calon, 'registrasi', 500000);

        $this->sebagaiIbu()->get(route('portal.bayar', $reg->id))->assertOk()->assertSee('Online (VA)');
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $reg->id), ['nominal' => 500000]);
        $t = TransaksiGateway::sole();
        $this->assertSame(['bayar_tagihan', $reg->id], [$t->jenis, $t->id_tagihan]);
        $this->apiMenjawab($t, 'SUCCESS');

        $this->notifikasi($t)->assertOk();

        $p = PembayaranSantri::sole();
        $this->assertSame(['terverifikasi', 'doku', $t->order_id, 'REQ-'.$t->order_id, '500000.00', 'va_bsi'],
            [$p->status, $p->sumber, $p->external_id, $p->provider_ref, (string) $p->nominal, $p->metode]);
        $this->assertSame('lunas', $reg->refresh()->status);
        $this->assertSame('terbayar', $calon->refresh()->status, 'registrasi lunas memajukan tahap seperti verifikasi biasa');
        $this->assertEqualsWithDelta(-500000, $this->saldoAkun('4.ZZMT.1'), 0.001);
        $this->assertEqualsWithDelta(504440, $this->saldoAkun(self::REK), 0.001);
        $this->assertSame(0, MutasiDompet::count());
    }

    /** Sejak 21 Okt 2026 santri aktif boleh VA — SPP tetap harus lunas sekaligus (sama dengan dompet). */
    public function test_tagihan_santri_aktif_bisa_dibayar_online_lunas_sekaligus(): void
    {
        $spp = $this->tagihan($this->santri('Ahmad', 'aktif'), 'spp', 300000);

        $this->sebagaiIbu()->post(route('portal.online.tagihan', $spp->id), ['nominal' => 100000])->assertSessionHas('error');
        $this->assertSame(0, TransaksiGateway::count());
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $spp->id), ['nominal' => 300000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'SUCCESS');
        $this->notifikasi($t)->assertOk();
        $this->assertSame('lunas', $spp->refresh()->status);
    }

    /** Nama tagihan di layar memakai "·" dan "—", yang ditolak DOKU — harus dibersihkan sebelum dikirim. */
    public function test_nama_tagihan_dan_wali_dibersihkan_sebelum_dikirim_ke_doku(): void
    {
        $this->wali->update(['nama_ibu' => 'Siti Nur’aini & Co; "Ummu"']);
        $spp = $this->tagihan($this->santri('Muhammad Zharif', 'aktif'), 'spp', 300000);
        $spp->update(['periode' => '2027-01']);

        $this->sebagaiIbu()->post(route('portal.online.tagihan', $spp->id), ['nominal' => 300000])->assertSessionMissing('error');

        $this->assertSame('menunggu', TransaksiGateway::sole()->status);
        Http::assertSent(fn (PermintaanHttp $r) => str_ends_with($r->url(), '/checkout/v1/payment')
            && str_contains($r['order']['line_items'][0]['name'], 'SPP - Januari 2027')
            && $r['customer']['name'] === "Siti Nur'aini dan Co Ummu");
        $this->assertSame('Pembayaran', KlienDoku::teksAman('؟؟'));
    }

    public function test_pesanan_baru_membatalkan_va_lama_tagihan_yang_sama(): void
    {
        $reg = $this->tagihan($this->santri('Calon', 'calon'), 'registrasi', 500000);
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $reg->id), ['nominal' => 500000]);
        $lama = TransaksiGateway::sole();
        $this->apiMenjawab($lama, 'PENDING'); // VA sudah terbit, belum dibayar

        $this->sebagaiIbu()->post(route('portal.online.tagihan', $reg->id), ['nominal' => 500000]);

        $this->assertSame('batal', $lama->refresh()->status);
        $this->assertSame(1, TransaksiGateway::where('status', 'menunggu')->count());
        Http::assertSent(fn (PermintaanHttp $r) => str_ends_with($r->url(), '/checkout/v3/cancellations')
            && $r['order']['invoice_number'] === $lama->order_id);
    }

    /** Audit PPSB 22 Des 2026: pesanan baru yang DITOLAK tak boleh ikut membatalkan VA lama yang sah. */
    public function test_pesanan_baru_ditolak_va_lama_tetap_hidup(): void
    {
        $reg = $this->tagihan($this->santri('Calon', 'calon'), 'registrasi', 500000);
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $reg->id), ['nominal' => 500000]);
        $lama = TransaksiGateway::sole();
        $this->apiMenjawab($lama, 'PENDING');

        $this->sebagaiIbu()->post(route('portal.online.tagihan', $reg->id), ['nominal' => 900000])->assertSessionHas('error');

        $this->assertSame('menunggu', $lama->refresh()->status);
        Http::assertNotSent(fn (PermintaanHttp $r) => str_ends_with($r->url(), '/checkout/v3/cancellations'));
    }

    /** Sisa tagihan berkurang sebelum VA dibayar: kelebihannya dititipkan ke Dompet Wali, bukan hilang. */
    public function test_kelebihan_bayar_masuk_dompet_wali(): void
    {
        $reg = $this->tagihan($this->santri('Calon', 'calon'), 'registrasi', 500000);
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $reg->id), ['nominal' => 500000]);
        $t = TransaksiGateway::sole();
        $reg->update(['sisa' => 200000, 'status' => 'sebagian']); // setoran lain keburu diverifikasi
        $this->apiMenjawab($t, 'SUCCESS');

        $this->notifikasi($t)->assertOk();

        $this->assertSame('200000.00', (string) PembayaranSantri::sole()->nominal);
        $this->assertSame('lunas', $reg->refresh()->status);
        $this->assertSame('300000.00', (string) DompetWali::where('id_wali', $this->wali->id)->value('saldo'));
        $this->assertEqualsWithDelta(504440, $this->saldoAkun(self::REK), 0.001, 'biaya VA dipungut sekali');
        $this->assertEqualsWithDelta(-4440, $this->saldoAkun(self::BIAYA), 0.001);
    }

    public function test_notifikasi_invoice_tak_dikenal_dijawab_ok(): void
    {
        $this->notifikasi('AW-TIDAK-ADA')->assertOk()->assertJson(['ok' => true, 'status' => null]);
    }

    // ---- Settlement DOKU dari laporan XLSX (17 Des 2026) ----

    private const SELISIH = '4.ZZMT.9';

    private const BSI = '1.ZZMT.BSI';

    /** Biaya ke wali 5.000; akun pendapatan selisih dipilih; rekening BSI penerima settlement. */
    private function siapkanSettlement(bool $akunSelisih = true): User
    {
        config(['services.doku.biaya_va' => 5000]);
        CoaDetail::create(['kode_coa' => self::SELISIH, 'nama_coa' => 'Pendapatan Selisih Admin PG', 'kode_grup' => self::GRP, 'jenis_saldo' => 'kredit']);
        CoaDetail::create(['kode_coa' => self::BSI, 'nama_coa' => 'Bank BSI', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        BankAccount::create(['kode_coa' => self::BSI, 'nama_rekening' => 'Bank BSI', 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);
        CompanySettings::updateOrCreate(['id' => 1], ['nama_perusahaan' => 'Al Wafi', 'periode_awal_pembukuan' => '2026-01-01',
            'kode_coa_selisih_biaya_va' => $akunSelisih ? self::SELISIH : null]);

        return User::where('username', 'zzmt_keu')->sole();
    }

    private function lunasIsiDompet(int $nominal = 100000): TransaksiGateway
    {
        if (! Santri::where('nama', 'Ahmad')->exists()) {
            $this->santri('Ahmad', 'aktif');
        }
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => $nominal]);
        $t = TransaksiGateway::latest('id')->first();
        $this->apiMenjawab($t, 'SUCCESS');
        $this->notifikasi($t)->assertOk();

        return $t->refresh();
    }

    /**
     * Laporan settlement tiruan dengan tata letak asli DOKU (ringkasan A/B, lalu tabel berkepala "DOKU INVOICE").
     *
     * @param  list<array{0:string,1:int,2:int}>  $baris  [invoice, amount, fee]
     */
    private function laporan(array $baris, string $batch = 'B-BSN-UJI-1', string $tipe = 'Purchase'): \Illuminate\Http\UploadedFile
    {
        $rp = fn (int $n) => number_format($n, 0, '.', ',');
        $data = [['Total Amount Purchase', $rp(array_sum(array_column($baris, 1)))], ['Total Fee', $rp(array_sum(array_column($baris, 2)))], ['Batch ID', $batch], [],
            ['No', 'MERCHANT NAME', 'PAYMENT CHANNEL NAME', 'TRANSACTION DATE', 'DOKU INVOICE', 'ISSUER NAME', 'DOKUID', 'AMOUNT', 'APPROVAL CODE', 'FEE',
                'PAY TO MERCHANT', 'PAY OUT DATE', 'TRANSACTION TYPE']];
        foreach ($baris as $i => [$inv, $amount, $fee]) {
            $data[] = [(string) ($i + 1), 'Al Wafi', 'Virtual Account BSI', '13-10-2026', $inv, 'Ibu', '', $rp($amount), '123', $rp($fee), $rp($amount - $fee), '14-10-2026', $tipe];
        }
        $xml = '';
        foreach ($data as $r => $sel) {
            $xml .= '<row r="'.($r + 1).'">';
            foreach (array_values($sel) as $c => $v) {
                $xml .= '<c r="'.chr(65 + $c).($r + 1).'" t="inlineStr"><is><t>'.htmlspecialchars($v).'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $path = tempnam(sys_get_temp_dir(), 'stl').'.xlsx';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
        $zip->close();

        return new \Illuminate\Http\UploadedFile($path, 'Settlement BNK-UJI.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** Unggah → pratinjau → bukukan. Mengembalikan respons pratinjau. */
    private function imporSettlement(User $staf, \Illuminate\Http\UploadedFile $berkas, bool $bukukan = true): \Illuminate\Testing\TestResponse
    {
        $p = $this->actingAs($staf)->post(route('settlement_doku.pratinjau'), ['berkas' => $berkas]);
        $p->assertOk();
        if ($bukukan) {
            $this->actingAs($staf)->post(route('settlement_doku.simpan'), ['token' => $p->viewData('token'), 'kode_rekening_tujuan' => self::BSI])
                ->assertRedirect(route('settlement_doku.index'));
        }

        return $p;
    }

    public function test_rekening_pencairan_doku_mengisi_pratinjau_settlement(): void
    {
        $staf = $this->siapkanSettlement();
        CoaDetail::create(['kode_coa' => '1.ZZMT.9', 'nama_coa' => 'DOKU Transit', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['kode_coa_doku' => '1.ZZMT.9', 'kode_coa_pencairan_doku' => '1.ZZMT.9'])
            ->assertSessionHasErrors('kode_coa_pencairan_doku');
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['kode_coa_doku' => '1.ZZMT.9', 'kode_coa_pencairan_doku' => self::BSI,
            'kode_coa_selisih_biaya_va' => self::SELISIH])->assertSessionHasNoErrors();
        $a = $this->lunasIsiDompet(100000);
        $this->imporSettlement($staf, $this->laporan([[$a->order_id, 105000, 4440]]), false)->assertViewHas('bawaanTujuan', self::BSI);
    }

    /** Penampung DOKU diganti sebelum dana cair: satu batch mengosongkan akun lama dan akun baru sekaligus. */
    public function test_settlement_mengosongkan_akun_asal_tiap_pembayaran(): void
    {
        $staf = $this->siapkanSettlement();
        $a = $this->lunasIsiDompet(100000);
        CoaDetail::create(['kode_coa' => '1.ZZMT.9', 'nama_coa' => 'DOKU Transit', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        CompanySettings::whereKey(1)->update(['kode_coa_doku' => '1.ZZMT.9']);
        $b = $this->lunasIsiDompet(300000);
        $this->assertEqualsWithDelta(305000, $this->saldoAkun('1.ZZMT.9'), 0.001);

        $this->imporSettlement($staf, $this->laporan([[$a->order_id, 105000, 4440], [$b->order_id, 305000, 4440]]))->assertSee('DOKU Transit');

        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::REK), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun('1.ZZMT.9'), 0.001);
        $this->assertEqualsWithDelta(401120, $this->saldoAkun(self::BSI), 0.001);
    }

    public function test_settlement_membukukan_fee_aktual_dan_selisih(): void
    {
        $staf = $this->siapkanSettlement();
        $a = $this->lunasIsiDompet(100000);
        $b = $this->lunasIsiDompet(300000);
        $this->assertEqualsWithDelta(410000, $this->saldoAkun(self::REK), 0.001, 'sebelum settlement = saldo dashboard DOKU');
        $this->assertNull($a->potongan);

        $this->imporSettlement($staf, $this->laporan([[$a->order_id, 105000, 4440], [$b->order_id, 305000, 4440]]))
            ->assertSee('Cocok')->assertSee('Bukukan settlement');

        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::REK), 0.001, 'Rekening DOKU kosong sesudah cair');
        $this->assertEqualsWithDelta(401120, $this->saldoAkun(self::BSI), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BIAYA), 0.001);
        $this->assertEqualsWithDelta(-1120, $this->saldoAkun(self::SELISIH), 0.001, 'selisih 2 × 560 di sisi kredit');

        $batch = \App\Models\SettlementGateway::sole();
        $this->assertSame(['aktif', 2, '2026-10-14', '401120.00'], [$batch->status, $batch->jumlah_transaksi, $batch->tanggal_cair->toDateString(), (string) $batch->total_cair]);
        $this->assertSame(['4440.00', $batch->id], [(string) $a->refresh()->potongan, $a->id_settlement]);
        $this->assertSame('2026-10-14', JournalEntry::find($batch->journal_entry_id)->tanggal->toDateString());
        $this->actingAs($staf)->get(route('settlement_doku.index'))->assertOk()->assertSee('B-BSN-UJI-1')->assertSee('Rp&nbsp;401.120', false);
    }

    /** Pilihan A (21 Des 2026): DOKU memotong fee seketika — potongan dijurnal saat VA lunas dari tarif potongan. */
    public function test_potongan_doku_dijurnal_saat_lunas_dan_settlement_mengoreksi_tarif_basi(): void
    {
        $staf = $this->siapkanSettlement();
        \App\Models\HakAksesModul::updateOrCreate(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => 'pg-doku'], ['lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        \App\Support\Akses::lupakan();
        $this->actingAs($staf)->post(route('pg_doku.potongan'), ['potongan_doku' => '4440', 'potongan_mulai' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->actingAs($staf)->get(route('pg_doku.edit'))->assertOk()->assertSee('Potongan DOKU per transaksi VA')->assertSee('Rp&nbsp;4.440', false);

        // Lunas: Rek DOKU = 105.000 − 4.440 (= Ready to Settle DOKU), selisih 560 langsung ke pendapatan, titipan tak dipakai.
        $a = $this->lunasIsiDompet(100000);
        $this->assertSame('4440.00', (string) $a->potongan_lunas);
        $this->assertEqualsWithDelta(100560, $this->saldoAkun(self::REK), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BIAYA), 0.001);
        $this->assertEqualsWithDelta(-560, $this->saldoAkun(self::SELISIH), 0.001);
        $this->assertSame('100560.00', \App\Services\PembayaranOnline\SettlementGateway::saldoDitahan());

        // Settlement sesuai tarif: tanpa selisih tambahan, Rek DOKU nol.
        $this->imporSettlement($staf, $this->laporan([[$a->order_id, 105000, 4440]]))->assertSee('Cocok')->assertDontSee('Potongan DOKU berubah?');
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::REK), 0.001);
        $this->assertEqualsWithDelta(100560, $this->saldoAkun(self::BSI), 0.001);
        $this->assertEqualsWithDelta(-560, $this->saldoAkun(self::SELISIH), 0.001);

        // DOKU menaikkan fee ke 4.500 tapi tarif di ERP lupa diubah → koreksi 60 di settlement + peringatan + lonceng.
        $b = $this->lunasIsiDompet(100000);
        $p = $this->imporSettlement($staf, $this->laporan([[$b->order_id, 105000, 4500]], 'B-BSN-UJI-2'))
            ->assertSee('Potongan DOKU berubah?')->assertSee('perbarui tarif potongan');
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::REK), 0.001);
        $this->assertEqualsWithDelta(201060, $this->saldoAkun(self::BSI), 0.001);
        $this->assertEqualsWithDelta(-1060, $this->saldoAkun(self::SELISIH), 0.001, '560 + 560 − 60');
        $this->assertDatabaseHas('notifications', ['id_pengguna' => $staf->id_pengguna, 'jenis' => 'tarif_potongan_doku']);
        $this->actingAs($staf)->get(route('pg_doku.edit', ['potongan' => 4500]))->assertOk()->assertSee('value="4.500"', false);
    }

    public function test_campuran_cara_titipan_dan_potongan_dalam_satu_batch(): void
    {
        $staf = $this->siapkanSettlement();
        $lama = $this->lunasIsiDompet(100000);   // tarif potongan belum ada → cara titipan
        $this->assertNull($lama->potongan_lunas);
        \App\Services\PembayaranOnline\TarifPotonganDoku::simpan('4440', now()->toDateString(), null, $staf->id_pengguna);
        $baru = $this->lunasIsiDompet(200000);
        $this->assertEqualsWithDelta(105000 + 200560, $this->saldoAkun(self::REK), 0.001);

        $this->imporSettlement($staf, $this->laporan([[$lama->order_id, 105000, 4440], [$baru->order_id, 205000, 4440]]));
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::REK), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BIAYA), 0.001);
        $this->assertEqualsWithDelta(301120, $this->saldoAkun(self::BSI), 0.001);
        $this->assertEqualsWithDelta(-1120, $this->saldoAkun(self::SELISIH), 0.001);
    }

    public function test_fee_lebih_besar_dari_biaya_selisihnya_di_debet(): void
    {
        $staf = $this->siapkanSettlement();
        $t = $this->lunasIsiDompet();
        $this->imporSettlement($staf, $this->laporan([[$t->order_id, 105000, 6000]]));

        $this->assertEqualsWithDelta(99000, $this->saldoAkun(self::BSI), 0.001);
        $this->assertEqualsWithDelta(1000, $this->saldoAkun(self::SELISIH), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::REK), 0.001);
    }

    public function test_batch_sama_tak_bisa_diimpor_dua_kali_dan_void_membukanya_lagi(): void
    {
        $staf = $this->siapkanSettlement();
        $t = $this->lunasIsiDompet();
        $this->imporSettlement($staf, $this->laporan([[$t->order_id, 105000, 4440]]));

        $this->imporSettlement($staf, $this->laporan([[$t->order_id, 105000, 4440]]), false)
            ->assertSee('Batch ini sudah pernah diimpor.')->assertSee('Sudah pernah di-settle.')->assertDontSee('Bukukan settlement');
        $this->assertSame(1, \App\Models\SettlementGateway::count());

        $batch = \App\Models\SettlementGateway::sole();
        $this->actingAs($staf)->delete(route('settlement_doku.void', $batch->id), ['alasan' => 'salah rekening'])->assertSessionMissing('error');
        $this->assertSame('void', $batch->refresh()->status);
        $this->assertNull($t->refresh()->id_settlement);
        $this->assertEqualsWithDelta(105000, $this->saldoAkun(self::REK), 0.001, 'jurnal dibalik');
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BSI), 0.001);

        $this->imporSettlement($staf, $this->laporan([[$t->order_id, 105000, 4440]]));
        $this->assertSame(1, \App\Models\SettlementGateway::where('status', 'aktif')->count());
        $this->assertEqualsWithDelta(100560, $this->saldoAkun(self::BSI), 0.001);
    }

    public function test_laporan_bermasalah_ditolak_seluruhnya(): void
    {
        $staf = $this->siapkanSettlement();
        $t = $this->lunasIsiDompet();
        $p = $this->imporSettlement($staf, $this->laporan([[$t->order_id, 105000, 4440], ['AW-ASING', 50000, 4440], [$t->order_id.'X', 1, 0]]), false);
        $p->assertSee('Invoice tidak dikenal di ERP.')->assertDontSee('Bukukan settlement');
        // Nominal berbeda pun ditolak.
        $this->imporSettlement($staf, $this->laporan([[$t->order_id, 104000, 4440]], 'B-2'), false)->assertSee('Nominal berbeda');

        // Memaksa simpan dengan token pratinjau yang bermasalah tetap ditolak.
        $this->actingAs($staf)->post(route('settlement_doku.simpan'), ['token' => $p->viewData('token'), 'kode_rekening_tujuan' => self::BSI])
            ->assertSessionHas('error');
        $this->assertSame(0, \App\Models\SettlementGateway::count());
        $this->assertEqualsWithDelta(105000, $this->saldoAkun(self::REK), 0.001);
    }

    public function test_transaksi_cara_lama_dan_tanpa_akun_selisih_ditolak(): void
    {
        $staf = $this->siapkanSettlement(akunSelisih: false);
        $t = $this->lunasIsiDompet();
        $this->imporSettlement($staf, $this->laporan([[$t->order_id, 105000, 4440]]), false)
            ->assertSee('Akun Pendapatan Selisih Biaya Layanan belum dipilih');

        $t->update(['potongan' => 5000]); // dibukukan dengan cara lama (potongan sudah dijurnal saat lunas)
        $this->imporSettlement($staf, $this->laporan([[$t->order_id, 105000, 5000]]), false)->assertSee('cara lama');
        $this->assertSame(0, \App\Models\SettlementGateway::count());
    }

    public function test_berkas_bukan_laporan_doku_dan_tanpa_hak(): void
    {
        $staf = $this->siapkanSettlement();
        $palsu = \Illuminate\Http\UploadedFile::fake()->createWithContent('a.xlsx', 'bukan zip');
        $this->actingAs($staf)->post(route('settlement_doku.pratinjau'), ['berkas' => $palsu])->assertSessionHas('error');

        $biasa = User::create(['username' => 'zzmt_biasa', 'nama' => 'Biasa', 'password_hash' => 'x', 'kode_level' => 'L1', 'status' => 'aktif']);
        $this->actingAs($biasa)->get(route('settlement_doku.index'))->assertForbidden();
    }

    /** Batas bayar VA diatur dalam menit dari layar DOKU; kosong = `.env` (jam). */
    public function test_batas_bayar_va_dari_layar_doku(): void
    {
        $staf = User::where('username', 'zzmt_keu')->sole();
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['menit_kedaluwarsa_va' => 30])->assertSessionHas('error');
        CompanySettings::create(['id' => 1, 'nama_perusahaan' => 'Al Wafi', 'periode_awal_pembukuan' => '2026-01-01']);
        $this->actingAs($staf)->get(route('pg_doku.edit'))->assertOk()->assertSee('Batas bayar VA')->assertSee('24 jam')
            ->assertSee(route('doku.notifikasi'));
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['menit_kedaluwarsa_va' => 10])->assertSessionHasErrors('menit_kedaluwarsa_va');
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['menit_kedaluwarsa_va' => 20000])->assertSessionHasErrors('menit_kedaluwarsa_va');
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['menit_kedaluwarsa_va' => 30])->assertSessionHasNoErrors();
        $this->assertSame(30, PembayaranOnline::menitKedaluwarsa());

        $this->santri('Ahmad', 'aktif');
        $this->travelTo(now()->startOfMinute());
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->assertSame(now()->addMinutes(30)->toDateTimeString(), $t->kedaluwarsa_pada->toDateTimeString());
        Http::assertSent(fn (PermintaanHttp $r) => str_contains($r->url(), '/checkout/v1/payment') && $r['payment']['payment_due_date'] === 30);

        // Dikosongkan → kembali ke pengaturan server (jam).
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['menit_kedaluwarsa_va' => ''])->assertSessionHasNoErrors();
        $this->assertSame(24 * 60, PembayaranOnline::menitKedaluwarsa());
    }

    /** Layar DOKU butuh hak pg-doku; Pengaturan Perusahaan tak lagi memuat isian DOKU. */
    public function test_hak_pg_doku_dan_pengaturan_perusahaan_bersih(): void
    {
        $staf = User::create(['username' => 'zzmt_stf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif']);
        $this->actingAs($staf)->get(route('pg_doku.edit'))->assertForbidden();
        \App\Models\HakAksesModul::create(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => 'pg-doku', 'lihat' => true, 'buat' => false,
            'ubah' => false, 'hapus' => false, 'menu' => true]);
        \App\Support\Akses::lupakan();
        $this->actingAs($staf)->get(route('pg_doku.edit'))->assertOk()->assertDontSee('Simpan biaya VA');
        $this->actingAs($staf)->put(route('pg_doku.simpan'), ['menit_kedaluwarsa_va' => 30])->assertForbidden();

        $this->actingAs(User::where('username', 'zzmt_keu')->sole())->get(route('company_settings.edit'))->assertOk()
            ->assertDontSee('name="kode_coa_doku"', false)->assertDontSee('Virtual Account DOKU');
    }

    /** Isi saldo: nominal tak lagi berisi angka awal — wali mengetik sendiri. */
    public function test_isi_saldo_nominal_kosong(): void
    {
        $this->santri('Ahmad', 'aktif');
        $html = $this->sebagaiIbu()->get(route('portal.dompet.isi'))->assertOk()->getContent();
        $this->assertStringContainsString("nominal: '', daftarVa:", $html);
        $this->assertStringNotContainsString('nominal: 100000', $html);
    }

    /** Notifikasi DOKU tak pernah sampai → pemeriksaan berkala yang membukukan; galat sambungan berhenti sesudah tiga kali. */
    public function test_pemeriksaan_berkala_membukukan_va_yang_notifikasinya_hilang(): void
    {
        $this->santri('Ahmad', 'aktif');
        $pesan = function (): TransaksiGateway {
            $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 50000]);

            return TransaksiGateway::latest('id')->first();
        };
        $a = $pesan();
        $b = $pesan();
        $this->assertNotSame($a->id, $b->id);
        $this->apiMenjawab($a, 'SUCCESS');

        $this->assertSame(0, app(PembayaranOnline::class)->periksaDoku()['diperiksa']); // baru saja dibuat: biarkan notifikasinya datang
        $this->travel(6)->minutes();
        $this->artisan('doku:periksa-va')->assertSuccessful();
        $this->assertSame(['lunas', 'menunggu'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertSame('50000.00', (string) \App\Models\DompetWali::where('id_wali', $this->wali->id)->value('saldo'));

        // Sudah kita tutup, tetapi ternyata dibayar tepat sebelum batas: tetap dibukukan.
        $b->update(['status' => 'batal']);
        $this->apiMenjawab($b, 'SUCCESS');
        app(PembayaranOnline::class)->periksaDoku();
        $this->assertSame('lunas', $b->fresh()->status);
    }
}
