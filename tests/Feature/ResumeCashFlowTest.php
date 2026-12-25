<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\JournalEntry;
use App\Services\Ledger\ReversalService;
use App\Services\Modules\DashboardService;
use App\Services\Modules\OpeningBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Resume Cash Flow di dashboard hanya memuat uang yang benar-benar masuk/keluar:
 * neto per jurnal, tanpa void, tanpa saldo awal.
 */
class ResumeCashFlowTest extends TestCase
{
    use RefreshDatabase;

    private const KAS = '1.ZZCF.KAS';

    private const BANK = '1.ZZCF.BNK';

    private const PIUTANG = '1.ZZCF.PTG';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15');

        CoaGroup::create(['kode_grup' => '1', 'nama_grup' => 'Aset', 'level' => 1]);
        CoaGroup::create(['kode_grup' => 'G1', 'nama_grup' => 'Kas & Bank', 'kode_induk' => '1', 'level' => 3]);
        foreach ([self::KAS => 'Kas', self::BANK => 'Bank', self::PIUTANG => 'Piutang Karyawan'] as $kode => $nama) {
            CoaDetail::create(['kode_coa' => $kode, 'nama_coa' => $nama, 'kode_grup' => 'G1', 'jenis_saldo' => 'debet']);
        }
        BankAccount::create(['kode_coa' => self::KAS, 'nama_rekening' => 'Kas', 'jenis_rekening' => 'tunai', 'status' => 'aktif']);
        BankAccount::create(['kode_coa' => self::BANK, 'nama_rekening' => 'Bank', 'jenis_rekening' => 'bank', 'status' => 'aktif']);
        BusinessUnit::create(['kode_unit' => 'ZZA', 'nama_unit' => 'Unit A']);
        BusinessUnit::create(['kode_unit' => 'ZZB', 'nama_unit' => 'Unit B']);
    }

    /** @param  list<array{0:string,1:int,2:int,3?:string}>  $baris  [akun, debet, kredit, unit] */
    private function jurnal(string $sumber, array $baris, string $tanggal = '2026-12-10'): JournalEntry
    {
        $e = JournalEntry::create(['referensi' => 'UJI', 'tanggal' => $tanggal, 'sumber_modul' => $sumber]);
        foreach ($baris as $b) {
            $e->lines()->create(['kode_coa' => $b[0], 'debet' => $b[1], 'kredit' => $b[2], 'kode_unit' => $b[3] ?? 'ZZA']);
        }

        return $e;
    }

    /** @return array{0:string,1:string,2:string} */
    private function total(): array
    {
        $svc = new DashboardService;
        $r = $svc->cashFlow($svc->lines(), $svc->bankSet())['total'][0] ?? ['masuk' => '0.00', 'keluar' => '0.00', 'net' => '0.00'];

        return [$r['masuk'], $r['keluar'], $r['net']];
    }

    public function test_pindah_buku_bukan_kas_masuk_maupun_keluar(): void
    {
        $this->jurnal('PindahBuku', [[self::KAS, 100000, 0], [self::BANK, 0, 100000]]);

        $this->assertSame(['0.00', '0.00', '0.00'], $this->total());
    }

    public function test_pinjaman_dan_cicilannya_tidak_saling_menimpa(): void
    {
        $this->jurnal('PinjamanKaryawan', [[self::PIUTANG, 1000000, 0], [self::KAS, 0, 1000000]]);
        $this->jurnal('PinjamanKaryawan', [[self::KAS, 200000, 0], [self::PIUTANG, 0, 200000]]);

        $this->assertSame(['200000.00', '1000000.00', '-800000.00'], $this->total());
    }

    public function test_void_beserta_pembaliknya_tidak_dihitung(): void
    {
        $salah = $this->jurnal('KasKeluar', [[self::PIUTANG, 500000, 0], [self::KAS, 0, 500000]], '2026-11-20');
        ReversalService::reverseJournalEntry($salah->id, ['tanggal' => '2026-12-12']);
        $this->jurnal('KasKeluar', [[self::PIUTANG, 50000, 0], [self::KAS, 0, 50000]]);

        $this->assertSame(['0.00', '50000.00', '-50000.00'], $this->total());

        $svc = new DashboardService;
        $bulanan = $svc->cashFlow($svc->lines(), $svc->bankSet())['bulanan'];
        $this->assertSame(['2026-12'], array_column($bulanan, 'periode'));
    }

    public function test_saldo_awal_bukan_kas_masuk(): void
    {
        $this->jurnal(OpeningBalanceService::SUMBER, [[self::KAS, 700000, 0], [self::PIUTANG, 0, 700000]]);

        $this->assertSame(['0.00', '0.00', '0.00'], $this->total());
    }

    public function test_jurnal_bersisi_dua_hanya_menyisakan_selisihnya(): void
    {
        // Pencairan gateway: 100.000 keluar dari rekening penampung, 97.000 tiba di bank.
        $this->jurnal('SettlementDoku', [[self::BANK, 97000, 0], [self::PIUTANG, 3000, 0], [self::KAS, 0, 100000]]);

        $this->assertSame(['0.00', '3000.00', '-3000.00'], $this->total());
    }

    public function test_per_unit_dinetokan_di_dalam_unit_dan_antar_unit_tetap_tampil(): void
    {
        $this->jurnal('PindahBuku', [[self::KAS, 100000, 0, 'ZZA'], [self::BANK, 0, 100000, 'ZZA']]);
        $this->jurnal('JurnalUmum', [[self::KAS, 40000, 0, 'ZZB'], [self::BANK, 0, 40000, 'ZZA']]);

        $svc = new DashboardService;
        $unit = collect($svc->cashFlowUnit($svc->lines(), $svc->bankSet(), $svc->unitName())['total'])->keyBy('kode_unit');

        $this->assertSame(['0.00', '40000.00'], [$unit['ZZA']['masuk'], $unit['ZZA']['keluar']]);
        $this->assertSame(['40000.00', '0.00'], [$unit['ZZB']['masuk'], $unit['ZZB']['keluar']]);
        $this->assertSame(['0.00', '0.00', '0.00'], $this->total());
    }
}
