<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\DompetWali;
use App\Models\HakAksesModul;
use App\Models\JenisBiaya;
use App\Models\Jenjang;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Level;
use App\Models\MutasiDompet;
use App\Models\PembayaranSantri;
use App\Models\PengaturanVaBsi;
use App\Models\Santri;
use App\Models\SettlementGateway;
use App\Models\TagihanSantri;
use App\Models\TahunAjaran;
use App\Models\TipeBiaya;
use App\Models\TransaksiGateway;
use App\Models\User;
use App\Models\Wali;
use App\Services\PembayaranOnline\KlienMaja;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\Ppsb\DompetPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * VA BSI HOST-TO-HOST LEWAT MAJA (24 Des 2026) — diuji dengan Maja TIRUAN menurut dokumen API v2.2.
 *
 * Yang dijaga: saklar bawaan mati; notifikasi Maja (tanpa tanda tangan) tak pernah dipercaya; satu pembayaran
 * dibukukan sekali; VA lewat batas bayar dibatalkan di Maja; pencairan memindahkan penampung ke bank.
 */
class PembayaranVaBsiTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\NyalakanAutoDebet;

    private const TA = '2026/2027';

    private const PENAMPUNG = '1.1.01.009';

    private const BANK = '1.1.01.003';

    private const TITIPAN = '2.1.01.010';

    private const SELISIH = '4.ZZBS.9';

    private Wali $wali;

    private User $admin;

    /** @var array<string,array<string,mixed>> invoice di Maja tiruan, per nomor */
    private array $maja = [];

    private bool $majaMati = false;

    private bool $batalMacet = false;

    /** @var array<string,mixed>|null jawaban inquiry yang dipaksakan */
    private ?array $jawabInquiry = null;

    private int $tokenDiminta = 0;

    protected function setUp(): void
    {
        parent::setUp();
        TipeBiaya::lupakan();
        Cache::flush();
        config(['services.doku.client_id' => null, 'services.doku.secret_key' => null, 'services.doku.akun_biaya' => self::TITIPAN,
            'services.maja' => ['client_id' => 'UJI', 'client_secret' => 'rahasia-uji', 'grant' => 'client_credentials', 'username' => null,
                'password' => null, 'url' => 'https://maja.test', 'token_url' => 'https://token.test/token', 'production' => false]]);

        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'zzbs_keu', 'nama' => 'Keuangan', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true, 'status' => 'aktif']);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        TahunAjaran::create(['kode' => self::TA, 'nama' => 'TA Uji']);
        BusinessUnit::create(['kode_unit' => 'ZZBSU', 'nama_unit' => 'Unit']);
        CoaGroup::create(['kode_grup' => 'ZZBS', 'nama_grup' => 'Uji']);
        foreach ([['4.ZZBS.1', 'Pendapatan', 'kredit'], ['1.ZZBS.2', 'Piutang', 'debet'], [self::PENAMPUNG, 'VA BSI dalam proses', 'debet'],
            [self::BANK, 'Bank BSI', 'debet'], [self::TITIPAN, 'Titipan Biaya Admin', 'kredit'], [self::SELISIH, 'Pendapatan Selisih', 'kredit'],
            [DompetPolicy::COA_TITIPAN['wali'], 'Titipan Wali', 'kredit']] as [$k, $n, $s]) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => 'ZZBS', 'jenis_saldo' => $s]);
        }
        // PENAMPUNG sengaja TIDAK didaftarkan: ia uang dalam perjalanan, bukan rekening (30 Des 2026).
        foreach ([[self::BANK, 'Bank BSI']] as [$k, $n]) {
            BankAccount::create(['kode_coa' => $k, 'nama_rekening' => $n, 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);
        }
        TipeBiaya::firstOrCreate(['kode' => 'registrasi'], ['nama' => 'Registrasi', 'perilaku' => 'registrasi', 'urutan' => 1, 'bawaan' => true, 'status' => 'aktif']);
        JenisBiaya::create(['kode' => 'REGISTRASI', 'nama' => 'Registrasi', 'tipe' => 'registrasi', 'kode_coa_pendapatan' => '4.ZZBS.1',
            'kode_coa_piutang' => '1.ZZBS.2', 'kode_unit' => 'ZZBSU', 'status' => 'aktif']);
        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '0811',
            'email_ibu' => 'aminah@contoh.id', 'nama' => 'Ibu Aminah', 'telepon' => '0811', 'status' => 'aktif']);
        PengaturanVaBsi::create(['kode_coa_penampung' => self::PENAMPUNG, 'kode_coa_selisih' => self::SELISIH,
            'menit_kedaluwarsa' => 60, 'awalan_va' => '88', 'panjang_va' => 12, 'awalan_tampil' => '3513', 'petunjuk_bayar' => 'Buka BYOND lalu pilih Institusi.']);
        DB::table('tarif_va_bsi')->insert(['jenis' => 'biaya', 'nominal' => 3000, 'berlaku_mulai' => now()->subYear()]);
        $this->saklar(true);

        Http::preventStrayRequests();
        Http::fake(fn (PermintaanHttp $r) => $this->jawabanMaja($r));
    }

    private function jawabanMaja(PermintaanHttp $r)
    {
        if ($r->url() === 'https://token.test/token') {
            $this->tokenDiminta++;

            return Http::response(['access_token' => 'TOK-'.$this->tokenDiminta, 'expires_in' => 300]);
        }
        if ($this->majaMati) {
            return Http::response('Bad gateway', 502);
        }
        $d = $r->data();
        if (str_ends_with($r->url(), '/api/v2/register')) {
            $nomor = (string) (8000 + count($this->maja) + 1);
            $this->maja[$nomor] = ['va' => $d['va'], 'amount' => $d['amount'], 'paid' => false, 'remainingAmount' => $d['amount'], 'canceled' => false];

            return Http::response(['code' => '00', 'message' => 'Sukses', 'success' => true, 'data' => ['number' => $nomor] + $this->maja[$nomor]]);
        }
        $inv = $this->maja[$d['invoiceNumber']] ?? null;
        if (! $inv || $inv['va'] !== $d['va']) {
            return Http::response(['code' => '14', 'message' => 'Tidak ditemukan']);
        }
        if (str_ends_with($r->url(), '/api/v2/cancel')) {
            $this->maja[$d['invoiceNumber']]['canceled'] = ! $this->batalMacet;

            return Http::response(['code' => '00', 'message' => 'Tagihan dibatalkan']);
        }

        // Jawaban nyata akun produksi Maja 30 Des 2026: dibatalkan → ND tanpa data; lunas → 01, bukan 00.
        if ($this->jawabInquiry) {
            return Http::response($this->jawabInquiry);
        }
        if ($inv['canceled'] && ! $inv['paid']) {
            return Http::response(['code' => 'ND', 'message' => '14: Invoice tidak ditemukan']);
        }

        return Http::response(['code' => $inv['paid'] ? '01' : '00', 'message' => $inv['paid'] ? 'Tagihan sudah terbayar' : 'Inquiry Sukses', 'data' => $inv]);
    }

    private function saklar(bool $bsi): void
    {
        DB::table('pengaturan_metode_bayar')->updateOrInsert(['id' => DB::table('pengaturan_metode_bayar')->value('id') ?? 1],
            ['online' => true, 'transfer' => true, 'bsi' => $bsi]);
    }

    private function santri(string $status): Santri
    {
        static $n = 0;

        return Santri::create(['no_pendaftaran' => 'ZZBS-'.(++$n), 'nama' => 'AHMAD', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'tingkat' => 1, 'tahun_ajaran' => self::TA, 'jalur' => 'reguler', 'status' => $status, 'id_wali' => $this->wali->id]);
    }

    private function tagihan(int $nominal): TagihanSantri
    {
        return TagihanSantri::create(['id_santri' => $this->santri('calon')->id, 'kode_jenis' => 'REGISTRASI', 'perilaku' => 'registrasi',
            'kode_jenjang' => 'SMP', 'tahun_ajaran' => self::TA, 'periode' => 'P1', 'nominal' => $nominal, 'sisa' => $nominal, 'status' => 'belum_bayar']);
    }

    private function sebagaiIbu(): static
    {
        return $this->actingAs($this->wali, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true]);
    }

    private function isiDompet(int $nominal = 100000): TransaksiGateway
    {
        if (! Santri::where('status', 'aktif')->exists()) {
            $this->santri('aktif');
        }
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => $nominal, 'penyedia' => 'bsi'])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return TransaksiGateway::latest('id')->first();
    }

    private function dibayarDiMaja(TransaksiGateway $t): void
    {
        $this->maja[$t->nomor_invoice] = ['paid' => true, 'remainingAmount' => 0] + $this->maja[$t->nomor_invoice];
    }

    private function notifikasi(TransaksiGateway $t, array $ganti = [])
    {
        return $this->postJson('/bsi/notifikasi', $ganti + ['code' => '00', 'message' => 'Transaksi berhasil', 'type' => 'payment', 'id' => 1,
            'number' => (int) $t->nomor_invoice, 'amount' => (int) $t->total, 'remainingAmount' => 0, 'virtualAccount' => $t->nomor_va,
            'ref' => 'REF-1', 'channel' => 'ATM']);
    }

    /** @return array<string,float> kode akun => debet − kredit */
    private function saldo(string ...$kode): array
    {
        return array_map(fn ($k) => round((float) JournalLine::where('kode_coa', $k)->sum('debet') - (float) JournalLine::where('kode_coa', $k)->sum('kredit'), 2), $kode);
    }

    private function dibatalkanDiMaja(TransaksiGateway $t): bool
    {
        return $this->maja[$t->nomor_invoice]['canceled'];
    }

    // ---- Pesanan ----

    public function test_isi_dompet_menerbitkan_va_tanpa_menyentuh_buku_besar(): void
    {
        $t = $this->isiDompet();

        $this->assertSame(['bsi', 'menunggu', '100000.00', '3000.00', '103000.00', '8001'],
            [$t->penyedia, $t->status, (string) $t->nominal, (string) $t->biaya, (string) $t->total, $t->nomor_invoice]);
        $this->assertMatchesRegularExpression('/^88\d{10}$/', $t->nomor_va);
        $this->assertSame(0, JournalEntry::count());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/register') && $r->hasHeader('Authorization', 'Bearer TOK-1')
            && $r['amount'] === 103000 && $r['openPayment'] === false && $r['va'] === $t->nomor_va && $r['attribute1'] === $t->order_id
            && array_sum(array_column($r['items'], 'amount')) === 103000);

        $this->sebagaiIbu()->get(route('portal.online.lihat', $t->order_id))->assertOk()
            ->assertSee('3513'.$t->nomor_va)->assertSee('Buka BYOND lalu pilih Institusi.')->assertSee('Bayar tepat Rp 103.000')
            ->assertDontSee('Pilih bank');
    }

    public function test_saklar_mati_va_bsi_tak_ditawarkan_dan_ditolak_server(): void
    {
        $this->saklar(false);
        $this->santri('aktif');

        $this->sebagaiIbu()->get(route('portal.dompet.isi'))->assertOk()->assertDontSee('Bayar online (VA)');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 50000, 'penyedia' => 'bsi'])->assertSessionHas('error');
        $this->assertSame(0, TransaksiGateway::count());
        Http::assertNothingSent();
    }

    public function test_bawaan_migrasi_saklar_mati(): void
    {
        DB::table('pengaturan_metode_bayar')->delete();
        $this->assertFalse(\App\Support\MetodeBayar::aktif('bsi'), 'tanpa baris pengaturan');
        DB::table('pengaturan_metode_bayar')->insert(['online' => true, 'transfer' => true]);
        $this->assertFalse(\App\Support\MetodeBayar::aktif('bsi'), 'bawaan kolom');
    }

    public function test_dua_penyedia_nyala_wali_memilih_dan_biayanya_masing_masing(): void
    {
        config(['services.doku.client_id' => 'BRN', 'services.doku.secret_key' => 'SK', 'services.doku.kode_rekening' => self::BANK,
            'services.doku.metode_va' => ['VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI', 'VIRTUAL_ACCOUNT_BRI'], 'services.doku.biaya_va' => 4440]);
        $this->santri('aktif');

        $this->assertSame([['bsi', 3000], ['doku', 4440]], array_map(fn ($p) => [$p['kode'], $p['biaya']], PembayaranOnline::pilihan()));
        $this->sebagaiIbu()->get(route('portal.dompet.isi'))->assertOk()->assertSee('Pilih Virtual Account')
            ->assertSee('VA bank lain')->assertSee('Bayar lewat Virtual Account BRI.')->assertSee('Biaya Rp 3.000')->assertSee('Biaya Rp 4.440');
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 50000, 'penyedia' => 'lain'])->assertSessionHasErrors('penyedia');
    }

    public function test_maja_tak_terjangkau_pesanan_gagal_tanpa_va_hidup(): void
    {
        $this->santri('aktif');
        $this->majaMati = true;

        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 50000, 'penyedia' => 'bsi'])->assertSessionHas('error');
        $this->assertSame('gagal', TransaksiGateway::sole()->status);
    }

    public function test_token_dipakai_ulang_dan_diperbarui_saat_ditolak(): void
    {
        $t = $this->isiDompet();
        (new KlienMaja)->status($t);
        $this->assertSame(1, $this->tokenDiminta);
        $this->assertStringNotContainsString('TOK-1', (string) Cache::get('maja:token'), 'token di cache terenkripsi');

        // Token dicabut Maja: 401 → minta baru, permintaannya diulang.
        $ditolak = 0;
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (PermintaanHttp $r) use (&$ditolak) {
            if ($r->hasHeader('Authorization', 'Bearer TOK-1')) {
                $ditolak++;

                return Http::response(['error' => 'invalid_token'], 401);
            }

            return $this->jawabanMaja($r);
        });
        $this->assertSame('PENDING', (new KlienMaja)->status($t)['transaction']['status']);
        $this->assertSame([1, 2], [$ditolak, $this->tokenDiminta]);
    }

    public function test_cara_token_password_mengikuti_pengaturan(): void
    {
        config(['services.maja.grant' => 'password']);
        $this->assertFalse(KlienMaja::siap(), 'username & password belum ada');
        config(['services.maja.username' => 'u', 'services.maja.password' => 'p']);
        $this->isiDompet();
        Http::assertSent(fn ($r) => $r->url() === 'https://token.test/token' && $r['grant_type'] === 'password' && $r['username'] === 'u' && $r['client_id'] === 'UJI');
    }

    // ---- Notifikasi & pembukuan ----

    public function test_notifikasi_lunas_membukukan_ke_penampung_sekali_saja(): void
    {
        $t = $this->isiDompet();
        $this->dibayarDiMaja($t);

        $this->notifikasi($t)->assertOk()->assertJson(['code' => '00']);
        $this->notifikasi($t)->assertOk();

        $t->refresh();
        $this->assertSame(['lunas', 'bsi', 'MAJA-8001'], [$t->status, $t->bank, $t->ref_penyedia]);
        $this->assertSame(1, JournalEntry::count());
        $this->assertSame([103000.0, -100000.0, -3000.0, 0.0], $this->saldo(self::PENAMPUNG, DompetPolicy::COA_TITIPAN['wali'], self::TITIPAN, self::BANK));
        $this->assertSame('100000.00', (string) DompetWali::where('id_wali', $this->wali->id)->value('saldo'));
        $m = MutasiDompet::sole();
        $this->assertSame('bsi', $m->sumber);
        $this->assertStringContainsString('VA BSI', $m->keterangan);
    }

    /** Siapa pun bisa mengirim notifikasi palsu (tanpa tanda tangan) — inquiry Maja yang menentukan. */
    public function test_notifikasi_palsu_tak_membukukan_apa_pun(): void
    {
        $t = $this->isiDompet();

        $this->notifikasi($t)->assertOk();
        $this->assertSame(['menunggu', 0], [$t->fresh()->status, JournalEntry::count()]);

        $this->notifikasi($t, ['virtualAccount' => '880000000999'])->assertNotFound();
        $this->notifikasi($t, ['number' => ['x']])->assertNotFound();
        $this->postJson('/bsi/notifikasi', [])->assertNotFound();
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_maja_mati_saat_notifikasi_dijawab_500_lalu_dilunasi_jadwal(): void
    {
        $t = $this->isiDompet();
        $this->dibayarDiMaja($t);
        $this->majaMati = true;
        $this->notifikasi($t)->assertStatus(500);
        $this->assertSame('menunggu', $t->fresh()->status);

        $this->majaMati = false;
        $this->artisan('bsi:periksa-va')->assertSuccessful();
        $this->assertSame('lunas', $t->fresh()->status);
    }

    public function test_nominal_berbeda_tak_dibukukan_dan_tak_dibatalkan(): void
    {
        $t = $this->isiDompet();
        $this->dibayarDiMaja($t);
        $this->maja[$t->nomor_invoice]['amount'] = 50000;

        $this->notifikasi($t);
        $this->travel(3)->days();
        $this->artisan('bsi:periksa-va');

        $t->refresh();
        $this->assertSame(0, JournalEntry::count());
        $this->assertStringContainsString('tidak cocok', (string) $t->catatan);
        $this->assertFalse($this->dibatalkanDiMaja($t), 'uangnya sudah diterima Maja');
    }

    public function test_bayar_tagihan_calon_melunasi_dan_jurnalnya_benar(): void
    {
        $tag = $this->tagihan(250000);
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $tag->id), ['nominal' => 250000, 'penyedia' => 'bsi'])->assertSessionMissing('error');
        $t = TransaksiGateway::sole();
        $this->dibayarDiMaja($t);

        // Tanpa notifikasi pun: halaman pesanan menanyakan statusnya.
        $this->sebagaiIbu()->get(route('portal.online.lihat', $t->order_id))->assertOk()->assertSee('Alhamdulillah');

        $p = PembayaranSantri::sole();
        $this->assertSame(['bsi', 'va_bsi', 'terverifikasi', '250000.00'], [$p->sumber, $p->metode, $p->status, (string) $p->nominal]);
        $this->assertSame('lunas', $tag->fresh()->status);
        $this->assertSame([253000.0, -250000.0, -3000.0], $this->saldo(self::PENAMPUNG, '4.ZZBS.1', self::TITIPAN));
        // Uji-diri Laporan Penerimaan tak menghitung biaya VA.
        $lap = (new \App\Services\Reports\PenerimaanKesantrianService);
        $m = new \ReflectionMethod($lap, 'pembandingBukuBesar');
        $this->assertTrue($m->invoke($lap, now()->subDay()->toDateString(), now()->addDay()->toDateString(), '250000', false)['cocok']);
    }

    // ---- Batas bayar & pembatalan ----

    public function test_lewat_batas_bayar_dibatalkan_di_maja_oleh_jadwal(): void
    {
        $t = $this->isiDompet();
        $this->artisan('bsi:periksa-va');
        $this->assertFalse($this->dibatalkanDiMaja($t), 'belum lewat batas');

        $this->travel(61)->minutes();
        $this->artisan('bsi:periksa-va')->assertSuccessful();

        $this->assertSame('kedaluwarsa', $t->fresh()->status);
        $this->assertTrue($this->dibatalkanDiMaja($t));
    }

    public function test_dibayar_tepat_sebelum_batas_tetap_dibukukan_bukan_dibatalkan(): void
    {
        $t = $this->isiDompet();
        $this->dibayarDiMaja($t);
        $this->travel(61)->minutes();
        $this->artisan('bsi:periksa-va');

        $this->assertSame('lunas', $t->fresh()->status);
        $this->assertFalse($this->dibatalkanDiMaja($t));
    }

    public function test_maja_mengabari_bayar_tapi_inquiry_belum_lunas_va_tak_dibatalkan_dulu(): void
    {
        $t = $this->isiDompet();
        $this->travel(61)->minutes();
        $this->notifikasi($t)->assertOk();
        $this->assertSame('menunggu', $t->fresh()->status);
        $this->assertFalse($this->dibatalkanDiMaja($t));

        $this->travel(25)->hours();
        $this->artisan('bsi:periksa-va');
        $this->assertSame('kedaluwarsa', $t->fresh()->status);
    }

    public function test_wali_membatalkan_dan_va_yang_telanjur_dibayar_tetap_diterima(): void
    {
        $t = $this->isiDompet();
        $this->sebagaiIbu()->post(route('portal.online.batal', $t->order_id));
        $this->assertSame('batal', $t->fresh()->status);
        $this->assertTrue($this->dibatalkanDiMaja($t));

        $this->dibayarDiMaja($t);
        $this->notifikasi($t)->assertOk();
        $this->assertSame('lunas', $t->fresh()->status);
    }

    // ---- Nomor tetap per keluarga (30 Des 2026) ----

    public function test_nomor_va_tetap_untuk_satu_keluarga_dan_beda_antar_keluarga(): void
    {
        $a = $this->isiDompet();
        $this->dibayarDiMaja($a);
        $this->notifikasi($a);
        PengaturanVaBsi::query()->update(['awalan_va' => '99']);
        $b = $this->isiDompet(50000);

        $this->assertSame($a->nomor_va, $b->nomor_va, 'nomornya tak ikut berubah walau pengaturannya diganti');
        $this->assertNotSame($a->nomor_invoice, $b->nomor_invoice);
        $this->assertSame($a->nomor_va, $this->wali->fresh()->nomor_va_bsi);
        $this->assertSame(['lunas', 'menunggu'], [$a->fresh()->status, $b->status]);

        // Notifikasi pesanan lama (nomor VA sama) tak mengenai pesanan yang baru.
        $this->notifikasi($a)->assertOk();
        $this->assertSame('menunggu', $b->fresh()->status);

        $lain = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu B', 'telepon_ibu' => '0812', 'nama' => 'Ibu B', 'telepon' => '0812', 'status' => 'aktif']);
        $n = KlienMaja::nomorVa($lain);
        $this->assertNotSame($a->nomor_va, $n);
        $this->assertSame(12, strlen($n));
        $this->assertSame(substr($n, -1), KlienMaja::angkaPemeriksa(substr($n, 0, -1)));
        $this->assertSame('3', KlienMaja::angkaPemeriksa('7992739871'), 'contoh baku Luhn');
    }

    public function test_pembayaran_kedua_ditolak_sampai_yang_pertama_dibatalkan(): void
    {
        $tag = $this->tagihan(250000);
        $a = $this->isiDompet();

        $this->sebagaiIbu()->post(route('portal.online.tagihan', $tag->id), ['nominal' => 250000, 'penyedia' => 'bsi'])
            ->assertRedirect(route('portal.online.lihat', $a->order_id))->assertSessionHas('error');
        $this->assertSame([1, 'menunggu'], [TransaksiGateway::count(), $a->fresh()->status], 'yang lama tak dibatalkan diam-diam');
        $this->assertFalse($this->dibatalkanDiMaja($a));

        $this->sebagaiIbu()->post(route('portal.online.batal', $a->order_id));
        $this->sebagaiIbu()->post(route('portal.online.tagihan', $tag->id), ['nominal' => 250000, 'penyedia' => 'bsi'])->assertSessionMissing('error');
        $b = TransaksiGateway::latest('id')->first();
        $this->assertSame([$a->nomor_va, 'bayar_tagihan', 'menunggu'], [$b->nomor_va, $b->jenis, $b->status]);
    }

    public function test_yang_lama_ternyata_lunas_atau_lewat_batas_tak_menghalangi(): void
    {
        $a = $this->isiDompet();
        $this->dibayarDiMaja($a); // notifikasinya belum sampai
        $b = $this->isiDompet(50000);
        $this->assertSame(['lunas', 'menunggu'], [$a->fresh()->status, $b->status]);

        $this->travel(61)->minutes();
        $c = $this->isiDompet(70000);
        $this->assertSame(['kedaluwarsa', 'menunggu'], [$b->fresh()->status, $c->status]);
        $this->assertTrue($this->dibatalkanDiMaja($b));
    }

    public function test_maja_belum_menutup_tagihannya_nomor_va_tak_dilepas(): void
    {
        $t = $this->isiDompet();
        $this->batalMacet = true;
        $this->sebagaiIbu()->post(route('portal.online.batal', $t->order_id))->assertSessionHas('error');
        $this->assertSame('menunggu', $t->fresh()->status);

        $this->batalMacet = false;
        $this->sebagaiIbu()->post(route('portal.online.batal', $t->order_id));
        $this->assertSame('batal', $t->fresh()->status);
    }

    public function test_jawaban_maja_yang_tak_dikenal_bukan_bukti_belum_dibayar(): void
    {
        $t = $this->isiDompet();
        $this->jawabInquiry = ['code' => '99', 'message' => 'Galat'];
        $this->sebagaiIbu()->post(route('portal.online.batal', $t->order_id))->assertSessionHas('error');
        $this->assertSame('menunggu', $t->fresh()->status);

        $this->travel(4)->days();
        $this->artisan('bsi:periksa-va');
        $this->assertSame('kedaluwarsa', $t->fresh()->status, 'tak terkunci selamanya');
    }

    public function test_database_menolak_dua_pesanan_menunggu_di_nomor_yang_sama(): void
    {
        $t = $this->isiDompet();
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $t->replicate()->fill(['order_id' => 'AW-LAIN', 'nomor_invoice' => '9999'])->save();
    }

    public function test_layar_menampilkan_nomor_keluarga_dan_nomor_untuk_bank_lain(): void
    {
        $t = $this->isiDompet();
        $this->sebagaiIbu()->get(route('portal.online.lihat', $t->order_id))->assertOk()
            ->assertSee('9003513'.$t->nomor_va)->assertSee('Ubah nominal atau cara bayar')->assertSee('Nomor VA-nya tetap sama', false);
        $this->sebagaiIbu()->get(route('portal.dompet'))->assertOk()->assertSee('Nomor VA BSI keluarga Anda')->assertSee('3513'.$t->nomor_va);
        $this->actingAs($this->admin)->get(route('wali.edit', $this->wali->id))->assertOk()->assertSee('3513'.$t->nomor_va);

        $this->saklar(false);
        $this->sebagaiIbu()->get(route('portal.dompet'))->assertOk()->assertDontSee('Nomor VA BSI keluarga Anda');
    }

    // ---- Pencairan ----

    public function test_pencairan_memindahkan_penampung_ke_bank_dan_bisa_divoid(): void
    {
        [$a, $b] = array_map(function (int $n) {
            $t = $this->isiDompet($n);
            $this->dibayarDiMaja($t);
            $this->notifikasi($t);

            return $t;
        }, [100000, 200000]);
        // Total 306.000; potongan 4.000 dari biaya 6.000 → selisih 2.000.
        $isi = ['transaksi' => [$a->id, $b->id], 'dana_masuk' => 302000, 'tanggal_cair' => now()->toDateString(), 'kode_rekening_tujuan' => self::BANK];
        $this->actingAs($this->admin)->get(route('pencairan_bsi.index'))->assertOk()->assertSee($a->order_id);
        $this->actingAs($this->admin)->post(route('pencairan_bsi.simpan'), $isi)->assertSessionMissing('error')->assertSessionHasNoErrors();

        $this->assertSame([0.0, 302000.0, 0.0, -2000.0], $this->saldo(self::PENAMPUNG, self::BANK, self::TITIPAN, self::SELISIH));
        $batch = SettlementGateway::sole();
        $this->assertSame(['bsi', '4000.00', $batch->id], [$batch->kanal, (string) $batch->total_fee, $a->fresh()->id_settlement]);

        $this->actingAs($this->admin)->post(route('pencairan_bsi.simpan'), $isi)->assertSessionHas('error');
        $this->assertSame(1, SettlementGateway::count(), 'tak bisa dicairkan dua kali');
        $this->actingAs($this->admin)->get(route('settlement_doku.index'))->assertOk()->assertDontSee($batch->batch_id);

        $this->actingAs($this->admin)->delete(route('pencairan_bsi.void', $batch->id), ['alasan' => 'salah pilih'])->assertSessionMissing('error');
        $this->assertSame([306000.0, 0.0, -6000.0, 0.0], $this->saldo(self::PENAMPUNG, self::BANK, self::TITIPAN, self::SELISIH));
        $this->assertNull($a->fresh()->id_settlement);
    }

    /** Penampung diganti di tengah jalan: tiap pembayaran dikosongkan dari akun tempat ia dulu dicatat. */
    public function test_pencairan_sesudah_akun_penampung_diganti_mengosongkan_akun_asalnya(): void
    {
        $lama = $this->lunas(100000);
        CoaDetail::create(['kode_coa' => '1.ZZBS.7', 'nama_coa' => 'VA BSI Baru', 'kode_grup' => 'ZZBS', 'jenis_saldo' => 'debet']);
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), ['kode_coa_penampung' => '1.ZZBS.7', 'kode_coa_selisih' => self::SELISIH,
            'awalan_va' => '88', 'panjang_va' => 12])->assertSessionHasNoErrors();
        $baru = $this->lunas(200000);
        $this->assertSame([103000.0, 203000.0], $this->saldo(self::PENAMPUNG, '1.ZZBS.7'));

        $this->actingAs($this->admin)->post(route('pencairan_bsi.simpan'), ['transaksi' => [$lama->id, $baru->id], 'dana_masuk' => 306000,
            'tanggal_cair' => now()->toDateString(), 'kode_rekening_tujuan' => self::BANK, 'catatan' => 'uji'])->assertSessionMissing('error');
        $this->assertSame([0.0, 0.0, 306000.0], $this->saldo(self::PENAMPUNG, '1.ZZBS.7', self::BANK));
    }

    /** Rekening pencairan ditetapkan sekali di pengaturan, lalu terisi sendiri di layar settlement. */
    public function test_rekening_pencairan_dari_pengaturan_mengisi_layar_settlement(): void
    {
        $this->lunas(100000);
        $this->actingAs($this->admin)->get(route('pencairan_bsi.index'))->assertOk()->assertViewHas('bawaanTujuan', null);

        $isi = ['kode_coa_penampung' => self::PENAMPUNG, 'awalan_va' => '88', 'panjang_va' => 12];
        // Hanya kas/rekening terdaftar yang aktif; akun penampung bukan salah satunya.
        $this->put(route('pg_bsi.simpan'), $isi + ['kode_coa_pencairan' => self::PENAMPUNG])->assertSessionHasErrors('kode_coa_pencairan');
        $this->put(route('pg_bsi.simpan'), $isi + ['kode_coa_pencairan' => self::BANK])->assertSessionHasNoErrors();
        $this->get(route('pg_bsi.edit'))->assertOk()->assertSee('Rekening pencairan (kas/bank)');
        $this->get(route('pencairan_bsi.index'))->assertOk()->assertViewHas('bawaanTujuan', self::BANK);

        BankAccount::whereKey(self::BANK)->update(['status' => 'nonaktif']);
        $this->get(route('pencairan_bsi.index'))->assertOk()->assertViewHas('bawaanTujuan', null);
    }

    public function test_rekening_koran_dari_bank_lain_diperingatkan(): void
    {
        CoaDetail::create(['kode_coa' => '1.1.01.004', 'nama_coa' => 'BSI SPP', 'kode_grup' => 'ZZBS', 'jenis_saldo' => 'debet']);
        BankAccount::create(['kode_coa' => '1.1.01.004', 'nama_rekening' => 'BSI SPP', 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);
        PengaturanVaBsi::kini()->update(['kode_coa_pencairan' => '1.1.01.004']);
        $t = $this->lunas(100000);
        $kirim = fn () => $this->actingAs($this->admin)->post(route('pencairan_bsi.pratinjau'), ['berkas' => $this->koran([
            [now()->addDay()->format('Y-m-d').' 23:15:03', 'FT26999AAAAA\\N10', "MB - BPI 3513{$t->nomor_va} Trf Dari - IBU A", 10000000, 'CR'],
        ])])->assertOk();
        $nomor = $kirim()->assertDontSee('bukan dari Rekening pencairan')->viewData('koran')['rekening'];

        BankAccount::whereKey(self::BANK)->update(['no_rekening' => $nomor]);
        $kirim()->assertSee('bukan dari Rekening pencairan')->assertViewHas('bawaanTujuan', self::BANK);
    }

    /** Pilihan penampung hanya dari grup Money In Transit; setelan yang sedang dipakai di luar grup tetap termuat. */
    public function test_pilihan_penampung_hanya_grup_money_in_transit(): void
    {
        $penampung = fn () => $this->actingAs($this->admin)->get(route('pg_bsi.edit'))->assertOk()->viewData('penampung');
        $this->assertArrayHasKey('1.ZZBS.2', $penampung(), 'belum ada grupnya: semua akun aset non-rekening');

        CoaGroup::create(['kode_grup' => 'ZZMIT', 'nama_grup' => 'Money In Transit']);
        CoaDetail::create(['kode_coa' => '1.ZZMIT.1', 'nama_coa' => 'VA BSI', 'kode_grup' => 'ZZMIT', 'jenis_saldo' => 'debet']);
        $this->assertSame([self::PENAMPUNG, '1.ZZMIT.1'], array_keys($penampung()));
        $this->put(route('pg_bsi.simpan'), ['kode_coa_penampung' => '1.ZZBS.2'])->assertSessionHasErrors('kode_coa_penampung');
        $this->put(route('pg_bsi.simpan'), ['kode_coa_penampung' => '1.ZZMIT.1'])->assertSessionHasNoErrors();
        $this->assertSame(['1.ZZMIT.1'], array_keys($penampung()));
    }

    /** Setelan lama menunjuk rekening bank: VA tetap jalan dan isian lain tetap bisa disimpan, tetapi layar memperingatkan. */
    public function test_penampung_lama_yang_masih_rekening_tetap_jalan_dengan_peringatan(): void
    {
        BankAccount::create(['kode_coa' => self::PENAMPUNG, 'nama_rekening' => 'BSI Lama', 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);
        $this->assertTrue(PembayaranOnline::siap('bsi'));
        $layar = $this->actingAs($this->admin)->get(route('pg_bsi.edit'))->assertOk()->assertSee('Akun penampungnya masih sebuah rekening');
        $this->assertStringContainsString('perlu diganti', $layar->viewData('penampung')[self::PENAMPUNG]);
        $this->assertArrayNotHasKey(self::BANK, $layar->viewData('penampung'));

        $isi = ['awalan_va' => '88', 'panjang_va' => 12];
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), $isi + ['kode_coa_penampung' => self::PENAMPUNG])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), $isi + ['kode_coa_penampung' => self::BANK])->assertSessionHasErrors('kode_coa_penampung');
        $this->lunas(100000);
        $this->assertSame([103000.0], $this->saldo(self::PENAMPUNG));
    }

    /** Penampung bukan kas, tetapi tetap milik unit neraca pusat; petugas tak bisa mencatat setoran ke sana. */
    public function test_penampung_di_unit_neraca_dan_tertutup_untuk_petugas(): void
    {
        BusinessUnit::create(['kode_unit' => 'YYS', 'nama_unit' => 'Yayasan', 'status' => 'aktif']);
        \App\Models\CompanySettings::create(['id' => 1, 'nama_perusahaan' => 'Uji', 'periode_awal_pembukuan' => '2026-01-01', 'kode_unit_neraca' => 'YYS']);
        \App\Services\Ledger\PostingService::lupakanKonteksNeraca();
        $this->lunas(100000);
        $this->assertSame('YYS', JournalLine::where('kode_coa', self::PENAMPUNG)->sole()->kode_unit);

        $this->expectException(\App\Exceptions\AppException::class);
        (new \App\Services\Modules\DompetService)->topUp(['id_wali' => $this->wali->id, 'kode_rekening' => self::PENAMPUNG,
            'nominal' => 1000, 'tanggal' => now()->toDateString()], $this->admin->id_pengguna);
    }

    /** Migrasi mengisi akun asal pembayaran yang sudah ada: dari mutasi dompetnya, atau dari jurnalnya (donasi). */
    public function test_migrasi_mengisi_akun_asal_pembayaran_lama(): void
    {
        $a = $this->lunas(100000);
        $b = $this->lunas(200000);
        DB::table('journal_entries')->where('id', $b->mutasi->journal_entry_id)->update(['referensi' => $b->order_id]);
        $b->update(['id_mutasi' => null]);

        $m = require database_path('migrations/2025_01_10_000165_akun_penampung_va_bukan_rekening.php');
        $m->down();
        $m->up();
        $this->assertSame([self::PENAMPUNG, self::PENAMPUNG], [$a->fresh()->kode_coa_penampung, $b->fresh()->kode_coa_penampung]);
    }

    public function test_pencairan_menolak_dana_melebihi_total(): void
    {
        $t = $this->isiDompet();
        $this->dibayarDiMaja($t);
        $this->notifikasi($t);
        $this->actingAs($this->admin)->post(route('pencairan_bsi.simpan'), ['transaksi' => [$t->id], 'dana_masuk' => 103001,
            'tanggal_cair' => now()->toDateString(), 'kode_rekening_tujuan' => self::BANK])->assertSessionHas('error');
        $this->assertSame(0, SettlementGateway::count());
    }

    public function test_pencairan_manual_yang_tak_sesuai_tarif_wajib_beralasan(): void
    {
        $this->tarifPotongan(3000);
        $t = $this->lunas(100000);
        $isi = ['transaksi' => [$t->id], 'dana_masuk' => 90000, 'tanggal_cair' => now()->toDateString(), 'kode_rekening_tujuan' => self::BANK];
        $this->actingAs($this->admin)->post(route('pencairan_bsi.simpan'), $isi)->assertSessionHas('error');
        $this->assertSame(0, SettlementGateway::count());
        $this->actingAs($this->admin)->post(route('pencairan_bsi.simpan'), $isi + ['catatan' => 'kurang, ditanyakan ke Maja'])->assertSessionMissing('error');
        $this->assertSame(1, SettlementGateway::count());
    }

    // ---- Impor rekening koran ----

    public function test_impor_rekening_koran_mencocokkan_dan_membukukan_per_tanggal(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        $this->tarifPotongan(3000);
        $a = $this->lunas(1500000);
        $b = $this->lunas(4200000);      // keluarga (dan nomor VA) yang sama, hari yang sama
        $this->travelTo('2026-12-23 09:00:00');
        $c = $this->lunas(200000);
        $this->travelTo('2026-12-23 23:30:00');
        $belum = $this->lunas(70000);
        $this->travelTo('2026-12-24 08:00:00');
        $va = $a->nomor_va;
        $this->assertSame($va, $c->nomor_va);

        $berkas = fn () => $this->koran([
            ['2026-12-22 08:26:56', 'FT26356AAAAA', 'BIFAST - TRF Dari - Bank BCA SESEORANG', 450000, 'CR'],
            ['2026-12-22 16:02:11', 'FT26356BBBBB\\BNK', 'pindah buku operasional', 36000000, 'DB'],
            ['2026-12-22 23:15:03', 'FT26356CCCCC\\N10', "MB - BPI 3513{$va} Trf Dari - IBU A", 4200000, 'CR'],
            ['2026-12-22 23:15:03', 'FT26356DDDDD\\B31', "MB - BPI 3513{$va} Trf Dari - IBU A", 1500000, 'CR'],
            ['2026-12-22 23:15:03', 'FT26356EEEEE\\N10', 'MB - BPI 35139999999999999 Trf Dari - WAFI PAY LAMA', 4200000, 'CR'],
            ['2026-12-23 23:15:03', 'FT26357FFFFF\\N10', "MB - BPI 3513{$va} Trf Dari - IBU A", 200000, 'CR'],
            ['2026-12-23 23:15:03', 'FT26357GGGGG\\N10', "MB - BPI 3513{$va} Trf Dari - IBU A", 999000, 'CR'],
        ]);
        $p = $this->actingAs($this->admin)->post(route('pencairan_bsi.pratinjau'), ['berkas' => $berkas()])->assertOk();
        $cek = $p->viewData('cek');
        $this->assertSame(['cocok' => 3, 'sudah' => 0, 'periksa' => 1, 'asing' => 1], $cek['jumlah']);
        $this->assertSame([$b->id, $a->id, null, $c->id, null], array_column($cek['baris'], 'id_transaksi'));
        $this->assertSame(0, $cek['beda']);
        $this->assertSame([], $cek['belum']->pluck('id')->all(), 'yang dibayar sesudah pencairan terakhir belum waktunya cair');
        $this->assertSame(0, SettlementGateway::count(), 'pratinjau tak membukukan apa pun');

        $this->actingAs($this->admin)->post(route('pencairan_bsi.impor'), ['token' => $p->viewData('token'), 'kode_rekening_tujuan' => self::BANK])
            ->assertSessionMissing('error')->assertSessionHas('status');
        $this->assertSame([['2026-12-22', 2, '6000.00', '5700000.00'], ['2026-12-23', 1, '3000.00', '200000.00']],
            SettlementGateway::orderBy('tanggal_cair')->get()->map(fn ($s) => [$s->tanggal_cair->toDateString(), $s->jumlah_transaksi, (string) $s->total_fee, (string) $s->total_cair])->all());
        // Biaya wali = potongan Maja → tak ada selisih; penampung tinggal yang belum cair.
        $this->assertSame([73000.0, 5900000.0, -3000.0, 0.0], $this->saldo(self::PENAMPUNG, self::BANK, self::TITIPAN, self::SELISIH));
        $this->assertSame('FT26356DDDDD', $a->fresh()->ft_bank);
        // Baris bank per transaksi, sama dengan rekening koran; penampung tetap satu baris kredit.
        $jurnal = \App\Models\JournalEntry::with('lines')->find(SettlementGateway::orderBy('tanggal_cair')->first()->journal_entry_id);
        $this->assertSame(['1500000.00', '4200000.00'], $jurnal->lines->where('kode_coa', self::BANK)->pluck('debet')->map(fn ($n) => (string) $n)->sort()->values()->all());
        $this->assertCount(1, $jurnal->lines->where('kode_coa', self::PENAMPUNG));
        $rekon = app(\App\Services\Modules\BankReconciliationService::class);
        $draf = $rekon->create(['kode_coa' => self::BANK, 'tanggal' => '2026-12-23', 'saldo_bank' => '5900000'], $this->admin->id_pengguna);
        $this->assertCount(3, $draf['items']);
        $this->assertTrue(collect($draf['items'])->contains(fn ($i) => str_contains($i['keterangan'], 'FT26356DDDDD') && $i['rincian'] === []));
        $rekon->remove($draf['id'], $this->admin->id_pengguna);
        // Jurnal lama (satu baris total) menampilkan rinciannya.
        $jurnal->lines->where('kode_coa', self::BANK)->each->delete();
        $jurnal->lines()->create(['kode_coa' => self::BANK, 'debet' => 5700000, 'kredit' => 0]);
        $lama = collect($rekon->create(['kode_coa' => self::BANK, 'tanggal' => '2026-12-22', 'saldo_bank' => '5700000'], $this->admin->id_pengguna)['items'])->sole();
        $this->assertSame([['FT26356CCCCC', '4200000.00'], ['FT26356DDDDD', '1500000.00']], array_map(fn ($r) => [$r['ft'], $r['nominal']], $lama['rincian']));
        $this->assertNull($belum->fresh()->id_settlement);

        // Diunggah lagi: semuanya sudah dibukukan.
        $p2 = $this->actingAs($this->admin)->post(route('pencairan_bsi.pratinjau'), ['berkas' => $berkas()])->assertOk();
        $this->assertSame(['cocok' => 0, 'sudah' => 3, 'periksa' => 1, 'asing' => 1], $p2->viewData('cek')['jumlah']);
        $this->actingAs($this->admin)->post(route('pencairan_bsi.impor'), ['token' => $p2->viewData('token'), 'kode_rekening_tujuan' => self::BANK])->assertSessionHas('error');
        $this->assertSame(2, SettlementGateway::count());

        // Void melepas nomor FT-nya, jadi bisa diimpor ulang.
        $this->actingAs($this->admin)->delete(route('pencairan_bsi.void', $c->fresh()->id_settlement), ['alasan' => 'uji']);
        $this->assertSame(1, $this->actingAs($this->admin)->post(route('pencairan_bsi.pratinjau'), ['berkas' => $berkas()])->viewData('cek')['jumlah']['cocok']);
    }

    public function test_impor_memperingatkan_potongan_berbeda_dan_yang_belum_masuk(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        $this->tarifPotongan(3000);
        $a = $this->lunas(100000);
        $b = $this->lunas(500000);
        $this->travelTo('2026-12-23 08:00:00');
        $p = $this->actingAs($this->admin)->post(route('pencairan_bsi.pratinjau'), ['berkas' => $this->koran([
            ['2026-12-22 23:15:03', 'FT1\\N10', "MB - BPI 3513{$a->nomor_va} Trf Dari - IBU", 99000, 'CR']])])->assertOk()->assertSee('Potongan Maja berubah?');
        $cek = $p->viewData('cek');
        $this->assertSame([1, 1, [$b->id]], [$cek['jumlah']['cocok'], $cek['beda'], $cek['belum']->pluck('id')->all()]);
        $this->actingAs($this->admin)->post(route('pencairan_bsi.impor'), ['token' => $p->viewData('token'), 'kode_rekening_tujuan' => self::BANK])->assertSessionMissing('error');
        // Potongan 4.000 > biaya 3.000: kurangnya 1.000 jadi beban.
        $this->assertSame([503000.0, 99000.0, -3000.0, 1000.0], $this->saldo(self::PENAMPUNG, self::BANK, self::TITIPAN, self::SELISIH));
    }

    public function test_pencairan_yang_dicatat_manual_tak_diimpor_lagi(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        $a = $this->lunas(100000);
        $this->actingAs($this->admin)->post(route('pencairan_bsi.simpan'), ['transaksi' => [$a->id], 'dana_masuk' => 100000,
            'tanggal_cair' => '2026-12-22', 'kode_rekening_tujuan' => self::BANK])->assertSessionMissing('error');
        $p = $this->actingAs($this->admin)->post(route('pencairan_bsi.pratinjau'), ['berkas' => $this->koran([
            ['2026-12-22 23:15:03', 'FT1\\N10', "MB - BPI 3513{$a->nomor_va} Trf Dari - IBU", 100000, 'CR']])]);
        $this->assertSame(1, $p->viewData('cek')['jumlah']['sudah']);
    }

    public function test_rekening_penerima_harus_sesuai_nomor_rekening_koran(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        CoaDetail::create(['kode_coa' => '1.1.01.004', 'nama_coa' => 'BSI SPP', 'kode_grup' => 'ZZBS', 'jenis_saldo' => 'debet']);
        BankAccount::create(['kode_coa' => '1.1.01.004', 'nama_rekening' => 'BSI SPP', 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'no_rekening' => '7000-000-001', 'status' => 'aktif']);
        $a = $this->lunas(100000);
        $p = $this->actingAs($this->admin)->post(route('pencairan_bsi.pratinjau'), ['berkas' => $this->koran([
            ['2026-12-22 23:15:03', 'FT1\\N10', "MB - BPI 3513{$a->nomor_va} Trf Dari - IBU", 100000, 'CR']])]);
        $this->assertSame('1.1.01.004', $p->viewData('bawaanTujuan'));
        $this->actingAs($this->admin)->post(route('pencairan_bsi.impor'), ['token' => $p->viewData('token'), 'kode_rekening_tujuan' => self::BANK])->assertSessionHas('error');
        $this->assertSame(0, SettlementGateway::count());
    }

    public function test_berkas_yang_bukan_rekening_koran_ditolak(): void
    {
        $this->actingAs($this->admin)->post(route('pencairan_bsi.pratinjau'), ['berkas' => $this->koran([], 'Bukan FT')])->assertSessionHas('error');
    }

    private function tarifPotongan(int $n): void
    {
        DB::table('tarif_va_bsi')->insert(['jenis' => 'potongan', 'nominal' => $n, 'berlaku_mulai' => now()->subYear()]);
    }

    private function lunas(int $nominal): TransaksiGateway
    {
        $t = $this->isiDompet($nominal);
        $this->dibayarDiMaja($t);
        $this->notifikasi($t);

        return $t->fresh();
    }

    /** Tiruan Account Statement BSI. @param list<array{0:string,1:string,2:string,3:int,4:string}> $baris */
    private function koran(array $baris, string $judulFt = 'FT Number'): \Illuminate\Http\UploadedFile
    {
        $data = [['PESANTREN UJI / IDR'], ['Account', "'7000000001"], ['Date Period', '22 Dec 2026 - 23 Dec 2026'],
            ['Date', $judulFt, 'Description', 'Currency', 'Amount', 'DB', 'CR', 'Balance']];
        foreach ($baris as [$w, $ft, $k, $n, $dk]) {
            $data[] = [$w, $ft, $k, 'IDR', number_format($n, 2), $dk === 'DB' ? 'DB' : '', $dk === 'CR' ? 'CR' : '', '1.00'];
        }
        $xml = '';
        foreach ($data as $r => $sel) {
            $xml .= '<row r="'.($r + 1).'">';
            foreach ($sel as $c => $v) {
                $xml .= $v === '' ? '' : '<c r="'.chr(65 + $c).($r + 1).'" t="inlineStr"><is><t>'.htmlspecialchars($v).'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $path = tempnam(sys_get_temp_dir(), 'krn').'.xlsx';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
        $zip->close();

        return new \Illuminate\Http\UploadedFile($path, 'Account Statement.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_tarif_berjadwal_berlaku_pada_waktunya_dan_bisa_dibatalkan(): void
    {
        $lama = $this->isiDompet(100000);
        $besok = now()->addDay()->toDateString();
        $this->actingAs($this->admin)->post(route('pg_bsi.tarif', 'biaya'), ['nominal_biaya' => 5000, 'mulai_biaya' => $besok, 'catatan_biaya' => 'naik'])->assertSessionHasNoErrors();
        $this->assertSame('3000.00', PembayaranOnline::biaya('bsi'));
        $this->actingAs($this->admin)->get(route('pg_bsi.edit'))->assertOk()->assertSee('Terjadwal:');
        $this->travelTo(now()->addDay()->startOfDay()->addHour());
        $this->assertSame('5000.00', PembayaranOnline::biaya('bsi'));
        $this->assertSame('3000.00', (string) $lama->fresh()->biaya);

        $id = DB::table('tarif_va_bsi')->where('nominal', 5000)->value('id');
        $this->actingAs($this->admin)->delete(route('pg_bsi.tarif.batal', $id))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('pg_bsi.tarif', 'potongan'), ['nominal_potongan' => 6000, 'mulai_potongan' => now()->addDays(2)->toDateString()]);
        $this->actingAs($this->admin)->delete(route('pg_bsi.tarif.batal', DB::table('tarif_va_bsi')->where('jenis', 'potongan')->value('id')))->assertSessionMissing('error');
        $this->assertSame(0, DB::table('tarif_va_bsi')->where('jenis', 'potongan')->count());
        $this->actingAs($this->admin)->post(route('pg_bsi.tarif', 'biaya'), ['nominal_biaya' => 1, 'mulai_biaya' => now()->subDay()->toDateString()])->assertSessionHasErrors('mulai_biaya');
    }

    // ---- Layar & hak ----

    public function test_layar_pengaturan_menyimpan_dan_menyebut_yang_kurang(): void
    {
        PengaturanVaBsi::query()->delete();
        DB::table('tarif_va_bsi')->delete();
        $this->actingAs($this->admin)->get(route('pg_bsi.edit'))->assertOk()->assertSee('Akun penampung VA BSI, Panjang nomor VA, Biaya layanan VA BSI')
            ->assertSee(route('bsi.notifikasi'))->assertDontSee('rahasia-uji');
        $this->assertFalse(PembayaranOnline::siap('bsi'));

        $isi = ['kode_coa_penampung' => self::PENAMPUNG, 'awalan_va' => '8808', 'panjang_va' => 12];
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), ['panjang_va' => 8] + $isi)->assertSessionHasErrors('panjang_va');
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), $isi)->assertSessionHasNoErrors();
        $this->assertFalse(PembayaranOnline::siap('bsi'), 'biaya harus ditetapkan, walau nol');
        $this->actingAs($this->admin)->post(route('pg_bsi.tarif', 'biaya'), ['nominal_biaya' => 0, 'mulai_biaya' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertTrue(PembayaranOnline::siap('bsi'));
        $this->assertSame('0.00', (string) PembayaranOnline::biaya('bsi'));
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), $isi);
        $this->assertSame(1, PengaturanVaBsi::count());

        $this->actingAs($this->admin)->get(route('metode_pembayaran.edit'))->assertOk()->assertSee('VA BSI');
    }

    public function test_kedua_settlement_ada_di_sub_grup_settlement_mit(): void
    {
        $this->actingAs($this->admin);
        $isi = collect(\App\Support\Navigation::items())->where('sub', 'Settlement MIT');
        $this->assertSame([['/settlement-doku', 'Settlement DOKU'], ['/pencairan-va-bsi', 'Settlement VA BSI']],
            $isi->map(fn ($n) => [$n['url'], $n['label']])->values()->all());
        $this->get(route('pencairan_bsi.index'))->assertOk()->assertSee('Settlement MIT');
    }

    public function test_tanpa_hak_tak_bisa_membuka(): void
    {
        $staf = User::create(['username' => 'zzbs_staf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'status' => 'aktif']);
        HakAksesModul::create(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => 'pg-doku', 'lihat' => true, 'ubah' => true]);
        $this->assertNotSame(200, $this->actingAs($staf)->get(route('pg_bsi.edit'))->getStatusCode());
        $this->assertNotSame(200, $this->actingAs($staf)->get(route('pencairan_bsi.index'))->getStatusCode());
    }

    // ---- Audit SANAD 31 Des 2026 ----

    /** Isi dompet lewat transfer + bukti. */
    private function transferDompet(string $nominal, string $tanggal)
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        BankAccount::query()->update(['tampil_di_portal' => true, 'no_rekening' => '123']);

        return $this->sebagaiIbu()->post(route('portal.dompet.isi'), ['nominal' => $nominal, 'tanggal' => $tanggal, 'kode_rekening' => self::BANK,
            'bukti' => \Illuminate\Http\UploadedFile::fake()->image('b.jpg')]);
    }

    private function mulaiPembukuan2027(): void
    {
        CompanySettings::query()->delete();
        CompanySettings::create(['nama_perusahaan' => 'Uji', 'periode_awal_pembukuan' => '2027-01-01']);
    }

    public function test_transfer_sebelum_pembukuan_dicatat_hari_pertama_dengan_tanggal_asli_di_catatan(): void
    {
        $this->mulaiPembukuan2027();
        $this->santri('aktif');
        $this->travelTo('2027-01-05 09:00:00');
        $this->transferDompet('50000', '2026-12-20')->assertSessionHasNoErrors()->assertSessionMissing('error');
        $m = MutasiDompet::latest('id')->first();
        $this->assertSame('2027-01-01', $m->tanggal->toDateString());
        $this->assertStringContainsString('Tanggal transfer sebenarnya 20/12/2026.', $m->keterangan);

        app(\App\Services\Modules\DompetService::class)->verifikasiTopup($m->id, $this->admin->id_pengguna);
        $this->assertSame(0, JournalEntry::where('tanggal', '<', '2027-01-01')->count());
        $this->assertSame(1, JournalEntry::where('tanggal', '2027-01-01')->count());

        // Tanggal yang sudah di dalam masa pembukuan tak disentuh.
        $this->transferDompet('50000', '2027-01-03')->assertSessionMissing('error');
        $m = MutasiDompet::latest('id')->first();
        $this->assertSame('2027-01-03', $m->tanggal->toDateString());
        $this->assertStringNotContainsString('sebenarnya', $m->keterangan);
    }

    public function test_tagihan_lewat_transfer_membawa_tanggal_asli_di_catatan(): void
    {
        $this->mulaiPembukuan2027();
        $this->travelTo('2027-01-05 09:00:00');
        \Illuminate\Support\Facades\Storage::fake('local');
        BankAccount::query()->update(['tampil_di_portal' => true, 'no_rekening' => '123']);
        $isi = fn () => ['nominal' => '100000.00', 'tanggal' => '2026-12-30', 'kode_rekening' => self::BANK, 'bukti' => \Illuminate\Http\UploadedFile::fake()->image('b.jpg')];
        $t = $this->tagihan(100000);
        $this->sebagaiIbu()->post(route('portal.bayar.transfer', $t->id), $isi())->assertSessionHasNoErrors()->assertSessionMissing('error');
        $p = PembayaranSantri::latest('id')->first();
        $this->assertSame('2027-01-01', \Illuminate\Support\Carbon::parse($p->tanggal)->toDateString());
        $this->assertStringContainsString('Tanggal transfer sebenarnya 30/12/2026.', $p->catatan);

        // Satu bukti untuk banyak tagihan: aturannya sama.
        [$a, $b] = [$this->tagihan(100000), $this->tagihan(150000)];
        $this->sebagaiIbu()->post(route('portal.bayar_banyak.transfer'), ['pilih' => [$a->id, $b->id], 'nominal' => [$a->id => 100000, $b->id => 150000]] + $isi())
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $k = PembayaranSantri::whereIn('id_tagihan', [$a->id, $b->id])->get();
        $this->assertSame(['2027-01-01'], $k->map(fn ($x) => \Illuminate\Support\Carbon::parse($x->tanggal)->toDateString())->unique()->values()->all());
        $this->assertCount(2, $k->filter(fn ($x) => str_contains($x->catatan, 'sebenarnya 30/12/2026')));
    }

    public function test_memantau_status_va_tak_menghabiskan_jatah_tombol_lain(): void
    {
        $t = $this->isiDompet();
        Cache::flush();
        for ($i = 0; $i < 15; $i++) {
            $this->sebagaiIbu()->getJson(route('portal.online.status', $t->order_id))->assertOk();
        }
        $this->sebagaiIbu()->post(route('portal.online.batal', $t->order_id))->assertRedirect()->assertSessionMissing('error');
        $this->assertSame('batal', $t->fresh()->status);
    }

    public function test_tombol_ditekan_terlalu_sering_kembali_dengan_pesan_dan_tanpa_menyimpan_pin(): void
    {
        $this->santri('aktif');
        Cache::flush();
        for ($i = 0; $i < 60; $i++) {
            $r = $this->sebagaiIbu()->from(route('portal.dompet'))->post(route('portal.online.dompet'), ['nominal' => 'x', 'pin' => '123456']);
            if (session('error')) {
                break;
            }
        }
        $r->assertRedirect(route('portal.dompet'))->assertSessionHas('error', 'Terlalu sering menekan tombol. Tunggu satu menit, lalu coba lagi.');
        $this->assertArrayNotHasKey('pin', session()->getOldInput());
    }

    public function test_halaman_kode_email_tanpa_sesi_kembali_ke_data(): void
    {
        $this->santri('aktif');
        $this->sebagaiIbu()->get(route('portal.data.email.kode'))->assertRedirect(route('portal.data', ['tab' => 'wali']));
    }

    public function test_email_kode_gagal_dikirim_boleh_langsung_diulang(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
        for ($i = 0; $i < 5; $i++) { // lebih dari jatah 3 per email: kegagalan server tak memakan jatah
            $this->from(route('portal.masuk'))->post(route('portal.masuk'), ['email' => 'aminah@contoh.id', 'lewat_kode' => 1])
                ->assertRedirect()->assertSessionHas('error', fn ($p) => str_contains($p, 'gangguan server email'));
        }
        $this->assertSame(0, \App\Models\OtpWali::count());
    }

    public function test_nominal_bukan_rupiah_bulat_ditolak(): void
    {
        $this->santri('aktif');
        foreach (['1e3', '1000.55', '99999999999999999999', '-5', '0'] as $n) {
            $this->transferDompet($n, now()->toDateString())->assertSessionHasErrors('nominal');
        }
        $this->transferDompet('1000.00', now()->toDateString())->assertSessionHasNoErrors();
        $this->assertSame(1, MutasiDompet::count());
    }

    public function test_nomor_mutasi_dompet_tak_macet_sesudah_9999(): void
    {
        DB::statement("SELECT setval('nomor_mutasi_dompet_seq', 9998)");
        $n = array_map(fn () => MutasiDompet::nomorBaru('2027-01-31'), range(1, 3));
        $this->assertSame(['DMP-2701-9999', 'DMP-2701-10000', 'DMP-2701-10001'], $n);
        $this->assertSame('DMP-2702-10002', MutasiDompet::nomorBaru('2027-02-01'));
    }

    /** Register sampai di Maja, jawabannya putus. */
    private function pesananYatim(bool $dibayar, int $total = 53000): TransaksiGateway
    {
        $this->santri('aktif');
        $putus = true;
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (PermintaanHttp $r) use (&$putus) {
            $j = $this->jawabanMaja($r);
            if ($putus && str_ends_with($r->url(), '/api/v2/register')) {
                throw new \Illuminate\Http\Client\ConnectionException('timed out');
            }

            return $j;
        });
        $this->sebagaiIbu()->post(route('portal.online.dompet'), ['nominal' => 50000, 'penyedia' => 'bsi']);
        $putus = false;
        $t = TransaksiGateway::latest('id')->first();
        $this->assertSame(['gagal', null], [$t->status, $t->nomor_invoice]);
        $this->maja['8001'] = ['amount' => $total] + ($dibayar ? ['paid' => true, 'remainingAmount' => 0] : []) + $this->maja['8001'];

        return $t;
    }

    private function kabarYatim(TransaksiGateway $t)
    {
        return $this->postJson('/bsi/notifikasi', ['code' => '00', 'type' => 'payment', 'number' => 8001, 'amount' => 53000, 'virtualAccount' => $t->nomor_va]);
    }

    public function test_tagihan_yatim_di_maja_dibukukan_saat_notifikasinya_datang(): void
    {
        $t = $this->pesananYatim(true);
        $this->kabarYatim($t)->assertOk();
        $this->kabarYatim($t)->assertOk(); // kiriman ulang tak membukukan dua kali
        $this->assertSame(['lunas', '8001'], [$t->fresh()->status, $t->fresh()->nomor_invoice]);
        $this->assertSame('50000.00', (string) DompetWali::where('id_wali', $this->wali->id)->value('saldo'));
        $this->assertSame(1, MutasiDompet::count());
    }

    public function test_tagihan_yatim_tak_pernah_dipercaya_dari_isi_notifikasi(): void
    {
        // Belum dibayar menurut Maja → dipasangkan, tetapi tak dibukukan.
        $t = $this->pesananYatim(false);
        $this->majaMati = true;
        $this->kabarYatim($t)->assertStatus(500);
        $this->assertSame('gagal', $t->fresh()->status);
        $this->majaMati = false;
        $this->kabarYatim($t)->assertOk();
        $this->assertNotSame('lunas', $t->fresh()->status);
        $this->assertSame(0, MutasiDompet::count());

        // Baru lunas belakangan → dibereskan pemeriksaan berkala.
        $this->dibayarDiMaja($t->fresh());
        app(PembayaranOnline::class)->periksaBsi();
        $this->assertSame('lunas', $t->fresh()->status);
    }

    public function test_tagihan_yatim_beda_nominal_tak_dipasangkan(): void
    {
        $t = $this->pesananYatim(true, 77000);
        $this->kabarYatim($t)->assertStatus(404);
        $this->assertSame(['gagal', null], [$t->fresh()->status, $t->fresh()->nomor_invoice]);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_autodebet_memotong_tunggakan_pindahan_sebelum_tagihan_baru(): void
    {
        $this->travelTo('2027-01-15 09:00:00');
        $s = $this->santri('aktif');
        TipeBiaya::firstOrCreate(['kode' => 'spp'], ['nama' => 'SPP', 'perilaku' => 'spp', 'urutan' => 2, 'bawaan' => true, 'status' => 'aktif']);
        TipeBiaya::lupakan();
        JenisBiaya::create(['kode' => 'SPP', 'nama' => 'SPP', 'tipe' => 'spp', 'kode_coa_pendapatan' => '4.ZZBS.1',
            'kode_coa_piutang' => '1.ZZBS.2', 'kode_unit' => 'ZZBSU', 'status' => 'aktif']);
        [$baru, $lama] = array_map(fn ($b) => TagihanSantri::create(['id_santri' => $s->id, 'kode_jenis' => 'SPP', 'perilaku' => 'spp', 'kode_jenjang' => 'SMP',
            'tahun_ajaran' => self::TA, 'periode' => $b[0], 'nominal' => 100000, 'sisa' => 100000, 'status' => 'belum_bayar', 'jatuh_tempo' => $b[1]]),
            [['2027-01', '2027-01-10'], ['2025-08', null]]);
        DompetWali::updateOrCreate(['id_wali' => $this->wali->id], ['saldo' => 100000]);
        $this->nyalakanAutoDebet();
        $this->wali->update(['auto_debet' => true]);
        app(\App\Services\Modules\AutoDebetService::class)->jalankan($this->admin->id_pengguna);
        $this->assertSame(['lunas', 'belum_bayar'], [$lama->fresh()->status, $baru->fresh()->status]);
    }
}
