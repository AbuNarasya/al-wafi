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
        foreach ([[self::PENAMPUNG, 'VA BSI dalam proses'], [self::BANK, 'Bank BSI']] as [$k, $n]) {
            BankAccount::create(['kode_coa' => $k, 'nama_rekening' => $n, 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);
        }
        TipeBiaya::firstOrCreate(['kode' => 'registrasi'], ['nama' => 'Registrasi', 'perilaku' => 'registrasi', 'urutan' => 1, 'bawaan' => true, 'status' => 'aktif']);
        JenisBiaya::create(['kode' => 'REGISTRASI', 'nama' => 'Registrasi', 'tipe' => 'registrasi', 'kode_coa_pendapatan' => '4.ZZBS.1',
            'kode_coa_piutang' => '1.ZZBS.2', 'kode_unit' => 'ZZBSU', 'status' => 'aktif']);
        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '0811',
            'email_ibu' => 'aminah@contoh.id', 'nama' => 'Ibu Aminah', 'telepon' => '0811', 'status' => 'aktif']);
        PengaturanVaBsi::create(['kode_coa_penampung' => self::PENAMPUNG, 'kode_coa_selisih' => self::SELISIH, 'biaya' => 3000,
            'menit_kedaluwarsa' => 60, 'awalan_va' => '88', 'panjang_va' => 12, 'awalan_tampil' => '3513', 'petunjuk_bayar' => 'Buka BYOND lalu pilih Institusi.']);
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
            $this->maja[$d['invoiceNumber']]['canceled'] = true;

            return Http::response(['code' => '00', 'message' => 'Tagihan dibatalkan']);
        }

        return Http::response(['code' => '00', 'message' => 'Inquiry Berhasil', 'data' => $inv]);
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

    // ---- Pencairan ----

    public function test_pencairan_memindahkan_penampung_ke_bank_dan_bisa_divoid(): void
    {
        $a = $this->isiDompet(100000);
        $b = $this->isiDompet(200000);
        foreach ([$a, $b] as $t) {
            $this->dibayarDiMaja($t);
            $this->notifikasi($t);
        }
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

    public function test_pencairan_menolak_dana_melebihi_total(): void
    {
        $t = $this->isiDompet();
        $this->dibayarDiMaja($t);
        $this->notifikasi($t);
        $this->actingAs($this->admin)->post(route('pencairan_bsi.simpan'), ['transaksi' => [$t->id], 'dana_masuk' => 103001,
            'tanggal_cair' => now()->toDateString(), 'kode_rekening_tujuan' => self::BANK])->assertSessionHas('error');
        $this->assertSame(0, SettlementGateway::count());
    }

    // ---- Layar & hak ----

    public function test_layar_pengaturan_menyimpan_dan_menyebut_yang_kurang(): void
    {
        PengaturanVaBsi::query()->delete();
        $this->actingAs($this->admin)->get(route('pg_bsi.edit'))->assertOk()->assertSee('Rekening penampung VA BSI, Panjang nomor VA')
            ->assertSee(route('bsi.notifikasi'))->assertDontSee('rahasia-uji');
        $this->assertFalse(PembayaranOnline::siap('bsi'));

        $isi = ['kode_coa_penampung' => self::PENAMPUNG, 'biaya' => 0, 'awalan_va' => '8808', 'panjang_va' => 12];
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), ['panjang_va' => 8] + $isi)->assertSessionHasErrors('panjang_va');
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), $isi)->assertSessionHasNoErrors();
        $this->assertTrue(PembayaranOnline::siap('bsi'));
        $this->assertSame('0.00', (string) PembayaranOnline::biaya('bsi'));
        $this->actingAs($this->admin)->put(route('pg_bsi.simpan'), $isi);
        $this->assertSame(1, PengaturanVaBsi::count());

        $this->actingAs($this->admin)->get(route('metode_pembayaran.edit'))->assertOk()->assertSee('VA BSI');
    }

    public function test_tanpa_hak_tak_bisa_membuka(): void
    {
        $staf = User::create(['username' => 'zzbs_staf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'status' => 'aktif']);
        HakAksesModul::create(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => 'pg-doku', 'lihat' => true, 'ubah' => true]);
        $this->assertNotSame(200, $this->actingAs($staf)->get(route('pg_bsi.edit'))->getStatusCode());
        $this->assertNotSame(200, $this->actingAs($staf)->get(route('pencairan_bsi.index'))->getStatusCode());
    }
}
