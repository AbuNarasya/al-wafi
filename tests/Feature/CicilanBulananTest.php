<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BankLoan;
use App\Models\BusinessUnit;
use App\Models\CashOut;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\JournalEntry;
use App\Models\Level;
use App\Models\User;
use App\Services\Modules\BankLoanService;
use App\Services\Modules\CashOutService;
use App\Services\Modules\CicilanService;
use App\Support\TugasSaya;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Cicilan rutin bulanan (Register Kewajiban + Pengingat Cicilan Bulanan).
 * Aturan user: tagihan bulanan tetap; kekurangan ditumpuk ke termin terakhir;
 * kelebihan memangkas termin dari belakang.
 */
class CicilanBulananTest extends TestCase
{
    use RefreshDatabase;

    private const GRP = 'ZZCI';
    private const KAS = 'ZZCI.KAS';
    private const HUTANG = 'ZZCI.HUTANG';
    private const MARGIN = 'ZZCI.MARGIN';
    private const UNIT = 'ZZCIU';

    private CicilanService $svc;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = new CicilanService;
        CoaGroup::create(['kode_grup' => self::GRP, 'nama_grup' => 'Cicilan Test']);
        foreach ([[self::KAS, 'Kas', 'debet'], [self::HUTANG, 'Hutang Pembiayaan', 'kredit'], [self::MARGIN, 'Beban Margin', 'debet']] as [$k, $n, $s]) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => self::GRP, 'jenis_saldo' => $s]);
        }
        BankAccount::create(['kode_coa' => self::KAS, 'nama_rekening' => 'Kas', 'jenis_rekening' => 'bank']);
        BusinessUnit::create(['kode_unit' => self::UNIT, 'nama_unit' => 'Unit Cicilan']);
        Bagian::create(['kode_bagian' => 'BCI', 'nama_bagian' => 'Keuangan', 'level' => 3]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'admin', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);
    }

    /** Pokok 10 jt, 12 × 900 rb (margin 800 rb), jatuh tempo tiap tgl 10 mulai Jan 2027. */
    private function kewajiban(): BankLoan
    {
        $loan = (new BankLoanService)->create([
            'nama_bank' => 'Bank Uji', 'nomor_kontrak' => 'K-1', 'jenis_akad' => 'murabahah',
            'pokok_awal' => '10000000', 'tanggal_mulai' => '2026-12-01',
            'kode_coa_hutang' => self::HUTANG, 'kode_coa_beban_bunga' => self::MARGIN,
            'kode_rekening' => self::KAS, 'posting_pencairan' => true,
        ], $this->admin->id_pengguna);

        return $this->svc->simpanJadwal($loan, [
            'tenor' => 12, 'cicilan_per_bulan' => '900000', 'hari_jatuh_tempo' => 10, 'bulan_pertama' => '2027-01',
            'kode_rekening_bayar' => self::KAS, 'kode_unit_bayar' => self::UNIT, 'kode_bagian_bayar' => 'BCI',
        ]);
    }

    private function bayar(BankLoan $loan, string $tanggal, int $termin, string $nominal): CashOut
    {
        $k = $this->svc->keadaan($loan->refresh(), Carbon::parse($tanggal));
        $jadwal = $loan->jadwal()->where('termin_ke', $termin)->first();
        $usul = $this->svc->usulPembagian($loan, $jadwal, $nominal, (int) round(((float) $k['sisa_pokok']) * 100));

        return $this->svc->bayar($loan, [
            'tanggal' => $tanggal, 'termin_ke' => $termin, 'pokok' => $usul['pokok'], 'margin' => $usul['margin'],
            'kode_rekening' => self::KAS, 'kode_unit' => self::UNIT,
        ], $this->admin->id_pengguna);
    }

    public function test_jadwal_bawaan_nominal_sama_dan_pokok_utuh(): void
    {
        $loan = $this->kewajiban();
        $jadwal = $loan->jadwal;

        $this->assertCount(12, $jadwal);
        foreach ($jadwal as $j) {
            $this->assertSame('900000.00', $j->nominal());
        }
        $this->assertSame(10000000.0, (float) $jadwal->sum('pokok'));
        $this->assertSame('800000.00', $loan->margin);
        $this->assertSame('2027-01-10', $jadwal->first()->jatuh_tempo->toDateString());
        $this->assertSame('2027-12-10', $loan->tanggal_jatuh_tempo->toDateString());

        // Hari 31 dipangkas ke akhir bulan pendek.
        $this->assertSame('2027-02-28', CicilanService::tanggalTermin('2027-01', 31, 1)->toDateString());
    }

    public function test_pokok_jadwal_harus_sama_dengan_pokok_kewajiban(): void
    {
        $loan = $this->kewajiban();
        $this->expectException(AppException::class);
        $this->svc->simpanJadwal($loan, [
            'tenor' => 2, 'cicilan_per_bulan' => '900000', 'hari_jatuh_tempo' => 10, 'bulan_pertama' => '2027-01',
            'kode_rekening_bayar' => self::KAS, 'kode_unit_bayar' => self::UNIT,
            'termin' => [['pokok' => '5000000', 'margin' => '0'], ['pokok' => '4000000', 'margin' => '0']],
        ]);
    }

    public function test_bayar_sebagian_kekurangan_ditumpuk_ke_termin_terakhir(): void
    {
        $loan = $this->kewajiban();

        $k = $this->svc->keadaan($loan, Carbon::parse('2027-01-05'));
        $this->assertSame(1, $k['termin_ke']);
        $this->assertSame('900000.00', $k['kurang']);

        $this->bayar($loan, '2027-01-06', 1, '500000');

        $k = $this->svc->keadaan($loan->refresh(), Carbon::parse('2027-01-20'));
        $this->assertSame('400000.00', $k['kurang']);
        $this->assertTrue($k['terlambat']);

        // Februari: tetap 900 rb, kekurangan Januari menunggu di Desember.
        $k = $this->svc->keadaan($loan, Carbon::parse('2027-02-01'));
        $this->assertSame(2, $k['termin_ke']);
        $this->assertSame('900000.00', $k['kurang']);
        $this->assertSame('400000.00', $k['tumpukan_akhir']);
        $this->assertSame('1300000.00', $k['rincian'][11]['harus']);
        $this->assertSame('0.00', $k['rincian'][0]['harus']);
    }

    public function test_bayar_lebih_memangkas_termin_dari_belakang(): void
    {
        $loan = $this->kewajiban();
        $this->bayar($loan, '2027-01-06', 1, '1500000');

        $k = $this->svc->keadaan($loan->refresh(), Carbon::parse('2027-01-20'));
        $this->assertSame('0.00', $k['kurang']);

        $k = $this->svc->keadaan($loan, Carbon::parse('2027-02-01'));
        $this->assertSame('900000.00', $k['kurang']);
        $this->assertSame('300000.00', $k['rincian'][11]['harus']);
        $this->assertSame('-600000.00', $k['tumpukan_akhir']);
        $this->assertSame('9300000.00', $k['sisa']);
    }

    public function test_pembayaran_membuat_kas_keluar_berjurnal_dan_void_mengembalikan(): void
    {
        $loan = $this->kewajiban();
        $kk = $this->bayar($loan, '2027-01-06', 1, '900000');

        $entry = JournalEntry::with('lines')->where('sumber_modul', 'KasKeluar')->where('id_sumber', (string) $kk->kode_transaksi)->first();
        $pokok = (float) $entry->lines->firstWhere('kode_coa', self::HUTANG)->debet;
        $margin = (float) $entry->lines->firstWhere('kode_coa', self::MARGIN)->debet;
        $this->assertSame('BCI', $entry->lines->firstWhere('kode_coa', self::MARGIN)->kode_bagian);
        $this->assertSame(0.0, fmod($margin, 1.0));  // usulan dibulatkan ke rupiah penuh
        $this->assertSame(900000.0, $pokok + $margin);
        $this->assertSame(900000.0, (float) $entry->lines->where('kode_coa', self::KAS)->sum('kredit'));
        $this->assertSame((string) number_format($pokok, 2, '.', ''), $loan->refresh()->pokok_terbayar);

        (new CashOutService)->void($kk->kode_transaksi, ['alasan' => 'uji'], $this->admin->id_pengguna, 'Admin');
        $k = $this->svc->keadaan($loan->refresh(), Carbon::parse('2027-01-20'));
        $this->assertSame('900000.00', $k['kurang']);
        $this->assertSame('0.00', $loan->pokok_terbayar);
    }

    public function test_kas_keluar_manual_dihitung_ke_termin_bulannya(): void
    {
        $loan = $this->kewajiban();
        (new CashOutService)->create([
            'tanggal' => '2027-03-02', 'kode_unit' => self::UNIT, 'kode_rekening' => self::KAS, 'keterangan' => 'Angsuran manual',
            'id_bank_loan' => $loan->id,
            'details' => [['tipe' => 'lainnya', 'kode_coa' => self::HUTANG, 'nominal' => '900000']],
        ], $this->admin->id_pengguna);

        $k = $this->svc->keadaan($loan->refresh(), Carbon::parse('2027-03-15'));
        $this->assertSame(3, $k['termin_ke']);
        $this->assertSame('0.00', $k['kurang']);
    }

    public function test_halaman_pengingat_lonceng_dan_bayar_lewat_http(): void
    {
        $loan = $this->kewajiban();
        $this->travelTo('2027-01-05 09:00:00');
        $this->actingAs($this->admin);
        TugasSaya::lupakan();  // memo statis bisa terbawa dari test sebelumnya dalam satu proses

        $this->assertSame(1, TugasSaya::untukUrl('/cicilan-bulanan'));
        TugasSaya::lupakan();

        $this->get('/cicilan-bulanan')->assertOk()->assertSee('Bank Uji')->assertSee('data-lonceng-cicilan', false);

        $this->post("/cicilan-bulanan/{$loan->id}/bayar", [
            'tanggal' => '2027-01-05', 'termin_ke' => 1, 'pokok' => '833333', 'margin' => '66667',
            'kode_rekening' => self::KAS, 'kode_unit' => self::UNIT,
        ])->assertRedirect('/cicilan-bulanan')->assertSessionHas('status');

        TugasSaya::lupakan();
        $this->assertSame(0, TugasSaya::untukUrl('/cicilan-bulanan'));
        $this->get('/cicilan-bulanan')->assertOk()->assertDontSee('data-lonceng-cicilan', false);
    }

    public function test_atur_jadwal_lewat_register_kewajiban(): void
    {
        $loan = (new BankLoanService)->create([
            'nama_bank' => 'Leasing Mobil', 'jenis_akad' => 'lainnya', 'pokok_awal' => '1200000',
            'tanggal_mulai' => '2026-12-01', 'kode_coa_hutang' => self::HUTANG, 'kode_rekening' => self::KAS,
            'posting_pencairan' => false,
        ], $this->admin->id_pengguna);
        $this->actingAs($this->admin);

        $this->get("/bank-loans/{$loan->id}/jadwal")->assertOk()->assertSee('Atur Jadwal Cicilan');
        $this->post("/bank-loans/{$loan->id}/jadwal", [
            'tenor' => 3, 'cicilan_per_bulan' => '400000', 'hari_jatuh_tempo' => 25, 'bulan_pertama' => '2027-01',
            'kode_rekening_bayar' => self::KAS, 'kode_unit_bayar' => self::UNIT,
        ])->assertRedirect("/bank-loans/{$loan->id}");

        $this->assertCount(3, $loan->jadwal()->get());
        $this->get("/bank-loans/{$loan->id}")->assertOk()->assertSee('Jadwal Cicilan')->assertSee('25 Jan 2027');
    }
}
