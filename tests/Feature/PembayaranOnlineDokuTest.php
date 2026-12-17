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
 * wali & potongan admin DOKU dijurnal otomatis; permintaan ke DOKU bertanda tangan HMAC-SHA256.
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

        // Dua jurnal: penerimaan + potongan admin. Tak berlipat walau notifikasinya dua kali.
        $this->assertSame(2, JournalEntry::count());
        $this->assertEqualsWithDelta(100000, $this->saldoAkun(self::REK), 0.001, 'yang menunggu cair = nominal');
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BIAYA), 0.001, 'biaya dari wali habis dipotong DOKU');
        $this->assertEqualsWithDelta(-100000, $this->saldoAkun(DompetPolicy::COA_TITIPAN['wali']), 0.001);
    }

    /** Akun DOKU dipilih di Pengaturan Perusahaan: pembayaran berikutnya ke akun baru, tanpa menyentuh `.env`. */
    public function test_akun_doku_dari_pengaturan_perusahaan(): void
    {
        CoaDetail::create(['kode_coa' => '1.ZZMT.9', 'nama_coa' => 'DOKU Baru', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        CoaDetail::create(['kode_coa' => '2.ZZMT.9', 'nama_coa' => 'Titipan VA Baru', 'kode_grup' => self::GRP, 'jenis_saldo' => 'kredit']);
        BankAccount::create(['kode_coa' => '1.ZZMT.9', 'nama_rekening' => 'DOKU Baru', 'jenis_rekening' => 'bank',
            'nama_bank' => 'DOKU', 'status' => 'aktif']);
        $staf = User::where('username', 'zzmt_keu')->sole();

        // Akun kewajiban saja untuk titipan biaya; rekening harus rekening bank aktif.
        $isian = ['nama_perusahaan' => 'Al Wafi', 'jenis_perusahaan' => 'Yayasan', 'mata_uang' => 'IDR',
            'periode_awal_pembukuan' => '2026-01-01', 'bulan_awal_anggaran' => 1];
        $this->actingAs($staf)->put(route('company_settings.update'), $isian + ['kode_coa_doku' => '4.ZZMT.1',
            'kode_coa_titipan_biaya_va' => '1.ZZMT.9'])->assertSessionHasErrors(['kode_coa_doku', 'kode_coa_titipan_biaya_va']);
        $this->actingAs($staf)->put(route('company_settings.update'), $isian + ['kode_coa_doku' => '1.ZZMT.9',
            'kode_coa_titipan_biaya_va' => '2.ZZMT.9'])->assertSessionHasNoErrors();
        $this->assertSame(['1.ZZMT.9', '2.ZZMT.9'], [PembayaranOnline::kodeRekening(), PembayaranOnline::akunBiaya()]);

        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 100000]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'SUCCESS');
        $this->notifikasi($t)->assertOk();

        $this->assertSame('1.ZZMT.9', MutasiDompet::sole()->kode_rekening);
        $this->assertEqualsWithDelta(100000, $this->saldoAkun('1.ZZMT.9'), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::REK), 0.001, 'akun lama tak tersentuh');
        $this->assertEqualsWithDelta(0, $this->saldoAkun('2.ZZMT.9'), 0.001);
        $this->assertTrue(\App\Models\ActivityLog::where('ref_jenis', 'CompanySettings')->exists(), 'perubahan akun berjejak');

        // Rekening dinonaktifkan → VA tak siap (pilihan hilang dari portal), tak salah catat.
        BankAccount::whereKey('1.ZZMT.9')->update(['status' => 'nonaktif']);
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
        $this->assertEqualsWithDelta(500000, $this->saldoAkun(self::REK), 0.001);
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
        $this->assertEqualsWithDelta(500000, $this->saldoAkun(self::REK), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BIAYA), 0.001);
    }

    public function test_notifikasi_invoice_tak_dikenal_dijawab_ok(): void
    {
        $this->notifikasi('AW-TIDAK-ADA')->assertOk()->assertJson(['ok' => true, 'status' => null]);
    }

    // ---- Potongan aktual DOKU & selisih biaya layanan (17 Des 2026) ----

    private const SELISIH = '4.ZZMT.9';

    /** Biaya ke wali 5.000; akun pendapatan selisih dipilih; staf mencatat potongan aktual lewat layar. */
    private function siapkanSelisih(string|int $potongan = 4440, ?string $bank = null): User
    {
        config(['services.doku.biaya_va' => 5000]);
        CoaDetail::create(['kode_coa' => self::SELISIH, 'nama_coa' => 'Pendapatan Selisih Biaya Layanan', 'kode_grup' => self::GRP, 'jenis_saldo' => 'kredit']);
        CompanySettings::updateOrCreate(['id' => 1], ['nama_perusahaan' => 'Al Wafi', 'periode_awal_pembukuan' => '2026-01-01', 'kode_coa_selisih_biaya_va' => self::SELISIH]);
        $staf = User::where('username', 'zzmt_keu')->sole();
        $this->actingAs($staf)->post(route('company_settings.potongan_va'), ['potongan' => $potongan, 'bank' => $bank,
            'berlaku_mulai_potongan' => now()->toDateString(), 'catatan_potongan' => 'kontrak DOKU'])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return $staf;
    }

    private function lunasIsiDompet(int $nominal = 100000): TransaksiGateway
    {
        $this->santri('Ahmad', 'aktif');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => $nominal]);
        $t = TransaksiGateway::sole();
        $this->apiMenjawab($t, 'SUCCESS');
        $this->notifikasi($t)->assertOk();

        return $t->refresh();
    }

    public function test_potongan_aktual_lebih_kecil_selisihnya_menjadi_pendapatan(): void
    {
        $this->siapkanSelisih(4440);
        $t = $this->lunasIsiDompet();

        $this->assertSame(['105000.00', '5000.00', '4440.00'], [(string) $t->total, (string) $t->biaya, (string) $t->potongan]);
        $this->assertEqualsWithDelta(100560, $this->saldoAkun(self::REK), 0.001, 'penampung = dana yang ditransfer DOKU saat settlement');
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BIAYA), 0.001, 'titipan biaya habis');
        $this->assertEqualsWithDelta(-560, $this->saldoAkun(self::SELISIH), 0.001, 'selisih 560 di sisi kredit pendapatan');
        $this->assertEqualsWithDelta(-100000, $this->saldoAkun(DompetPolicy::COA_TITIPAN['wali']), 0.001);
        $this->assertSame(2, JournalEntry::count());
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta((float) $e->lines->sum('debet'), (float) $e->lines->sum('kredit'), 0.001, 'jurnal seimbang');
        }
    }

    public function test_potongan_per_bank_mengalahkan_semua_bank(): void
    {
        $staf = $this->siapkanSelisih(4440);
        $this->actingAs($staf)->post(route('company_settings.potongan_va'), ['potongan' => 4000, 'bank' => 'bsi',
            'berlaku_mulai_potongan' => now()->toDateString()])->assertSessionMissing('error');

        $t = $this->lunasIsiDompet(); // dibayar lewat VA BSI (apiMenjawab)

        $this->assertSame('4000.00', (string) $t->potongan);
        $this->assertEqualsWithDelta(101000, $this->saldoAkun(self::REK), 0.001);
        $this->assertEqualsWithDelta(-1000, $this->saldoAkun(self::SELISIH), 0.001);
    }

    public function test_potongan_lebih_besar_dari_biaya_selisihnya_di_sisi_debet(): void
    {
        $this->siapkanSelisih(6000);
        $this->lunasIsiDompet();

        $this->assertEqualsWithDelta(99000, $this->saldoAkun(self::REK), 0.001);
        $this->assertEqualsWithDelta(1000, $this->saldoAkun(self::SELISIH), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BIAYA), 0.001);
    }

    public function test_tanpa_akun_selisih_potongan_tak_bisa_dicatat_dan_tak_dipakai(): void
    {
        config(['services.doku.biaya_va' => 5000]);
        $staf = User::where('username', 'zzmt_keu')->sole();
        $this->actingAs($staf)->post(route('company_settings.potongan_va'), ['potongan' => 4440,
            'berlaku_mulai_potongan' => now()->toDateString()])->assertSessionHas('error');
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('potongan_gateway')->count());

        // Baris yang terlanjur ada sementara akun selisihnya dikosongkan: diabaikan, jurnal tetap seimbang (perilaku lama).
        \Illuminate\Support\Facades\DB::table('potongan_gateway')->insert(['kanal' => 'doku', 'potongan' => 4440, 'berlaku_mulai' => now()->subDay(), 'created_at' => now()]);
        $t = $this->lunasIsiDompet();
        $this->assertSame('5000.00', (string) $t->potongan);
        $this->assertEqualsWithDelta(100000, $this->saldoAkun(self::REK), 0.001);
    }

    public function test_bayar_tagihan_dengan_kelebihan_biaya_dipotong_sekali(): void
    {
        $this->siapkanSelisih(4440);
        $reg = $this->tagihan($this->santri('Calon', 'calon'), 'registrasi', 500000);
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $reg->id), ['nominal' => 500000]);
        $t = TransaksiGateway::sole();
        $reg->update(['sisa' => 200000, 'status' => 'sebagian']);
        $this->apiMenjawab($t, 'SUCCESS');
        $this->notifikasi($t)->assertOk();

        $this->assertEqualsWithDelta(500560, $this->saldoAkun(self::REK), 0.001, 'potongan & selisih hanya sekali walau ada dua pembukuan');
        $this->assertEqualsWithDelta(-560, $this->saldoAkun(self::SELISIH), 0.001);
        $this->assertEqualsWithDelta(0, $this->saldoAkun(self::BIAYA), 0.001);
    }

    public function test_layar_pengaturan_menampilkan_dan_membatalkan_potongan_terjadwal(): void
    {
        $staf = $this->siapkanSelisih(4440);
        $this->actingAs($staf)->post(route('company_settings.potongan_va'), ['potongan' => 4500, 'bank' => 'bca',
            'berlaku_mulai_potongan' => now()->addDays(5)->toDateString()])->assertSessionMissing('error');
        $this->actingAs($staf)->get(route('company_settings.edit'))->assertOk()
            ->assertSee('Potongan aktual DOKU')->assertSee('Akun Pendapatan Selisih Biaya Layanan')->assertSee('Semua bank')->assertSee('BCA');

        $id = \Illuminate\Support\Facades\DB::table('potongan_gateway')->where('bank', 'bca')->value('id');
        $this->actingAs($staf)->delete(route('company_settings.potongan_va.batal', $id))->assertSessionMissing('error');
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('potongan_gateway')->count());
        $lama = \Illuminate\Support\Facades\DB::table('potongan_gateway')->value('id');
        $this->actingAs($staf)->delete(route('company_settings.potongan_va.batal', $lama))->assertSessionHas('error');
    }
}
