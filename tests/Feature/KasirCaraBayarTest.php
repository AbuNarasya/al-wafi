<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\DompetSantri;
use App\Models\HakAksesModul;
use App\Models\Inventory;
use App\Models\Jenjang;
use App\Models\JournalLine;
use App\Models\Level;
use App\Models\LokasiPersediaan;
use App\Models\Penjualan;
use App\Models\PinPengawas;
use App\Models\Santri;
use App\Models\ShiftKasir;
use App\Models\TagihanTempo;
use App\Models\User;
use App\Models\Wali;
use App\Services\Ledger\InventoryMovement;
use App\Services\Modules\KartuSantriService;
use App\Services\Modules\KasirService;
use App\Services\Modules\SaldoPelangganService;
use App\Services\Modules\TempoService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Cara bayar kasir 3 Des 2026: QRIS statis, TEMPO (+ tagihan bulanan & pelunasan), KARTU SALDO pelanggan
 * (top-up tunai di kasir), dan CEK SALDO kartu tanpa PIN.
 */
class KasirCaraBayarTest extends TestCase
{
    use RefreshDatabase;

    private const QRIS = '1.ZZCB.QRS';

    private const PIUTANG = '1.ZZCB.PIU';

    private const TITIPAN = '2.ZZCB.TSP';

    private const LACI = '1.ZZCB.LCI';

    private const JUAL = '4.ZZCB.JUAL';

    private const UID_KARYAWAN = 'AB12CD34';

    private User $kasir;

    private User $pengawas;

    private KasirService $k;

    private ShiftKasir $shift;

    protected function setUp(): void
    {
        parent::setUp();
        CoaGroup::create(['kode_grup' => 'ZZCB', 'nama_grup' => 'Cara bayar']);
        foreach ([['1.ZZCB.PRS', 'debet'], [self::LACI, 'debet'], ['1.ZZCB.BNK', 'debet'], [self::QRIS, 'debet'], [self::PIUTANG, 'debet'],
            [self::TITIPAN, 'kredit'], [self::JUAL, 'kredit'], ['5.ZZCB.HPP', 'debet'], ['5.ZZCB.SKS', 'debet']] as [$kd, $s]) {
            CoaDetail::create(['kode_coa' => $kd, 'nama_coa' => $kd, 'kode_grup' => 'ZZCB', 'jenis_saldo' => $s]);
        }
        BankAccount::create(['kode_coa' => self::LACI, 'nama_rekening' => 'Laci', 'jenis_rekening' => 'tunai', 'status' => 'aktif']);
        BankAccount::create(['kode_coa' => '1.ZZCB.BNK', 'nama_rekening' => 'Bank', 'jenis_rekening' => 'bank', 'status' => 'aktif']);
        BusinessUnit::create(['kode_unit' => 'ZZCBU', 'nama_unit' => 'Wafi Mart']);
        Bagian::create(['kode_bagian' => 'BZZCB', 'nama_bagian' => 'Koperasi', 'level' => 3]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        CompanySettings::updateOrCreate(['id' => 1], ['nama_perusahaan' => 'Wafi Mart', 'periode_awal_pembukuan' => '2026-01-01', 'kode_unit_neraca' => 'ZZCBU']);
        LokasiPersediaan::create([
            'kode' => 'L002', 'nama' => 'Koperasi Banat', 'jenis' => 'toko', 'kode_unit' => 'ZZCBU', 'status' => 'aktif',
            'kode_coa_kas' => self::LACI, 'kode_coa_pendapatan' => self::JUAL, 'kode_coa_hpp' => '5.ZZCB.HPP',
            'kode_coa_selisih_kas' => '5.ZZCB.SKS', 'kode_bagian' => 'BZZCB',
        ]);
        Inventory::create(['kode_persediaan' => 'BRG0001', 'nama_persediaan' => 'Teh Kotak', 'satuan' => 'pcs', 'harga_perolehan' => '0',
            'harga_jual' => '4000', 'dijual_di_toko' => true, 'kode_coa' => '1.ZZCB.PRS', 'status' => 'aktif']);
        InventoryMovement::masuk(['kode_persediaan' => 'BRG0001', 'kode_lokasi' => 'L002', 'kuantiti' => '100', 'nilai' => '300000',
            'sumber_modul' => 'JurnalUmum', 'sumber_ref' => 'AWAL']);

        CustomerType::create(['kode_jenis_customer' => 'UNIT', 'nama' => 'Unit Al Wafi', 'status' => 'aktif']);
        CustomerType::create(['kode_jenis_customer' => 'KRY', 'nama' => 'Karyawan', 'status' => 'aktif']);

        $this->kasir = $this->pengguna('kasir', ['pos' => ['buat']]);
        $this->pengawas = $this->pengguna('spv', ['shift-kasir' => ['ubah'], 'tagihan-tempo' => ['buat', 'ubah']]);
        PinPengawas::create(['id_pengguna' => $this->pengawas->id_pengguna, 'pin_hash' => Hash::make('482915')]);

        $this->k = new KasirService;
        $this->shift = $this->k->bukaShift('L002', 100000, $this->kasir->id_pengguna);
    }

    private function pengguna(string $u, array $hak): User
    {
        $user = User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        foreach ($hak as $modul => $aksi) {
            HakAksesModul::create(['id_pengguna' => $user->id_pengguna, 'kode_modul' => $modul, 'lihat' => true,
                'buat' => in_array('buat', $aksi, true), 'ubah' => in_array('ubah', $aksi, true), 'hapus' => false, 'menu' => true]);
        }
        Akses::lupakan();

        return $user;
    }

    private function jual(int $qty, ?array $lain = null, ?array $kartu = null): Penjualan
    {
        return $this->k->jual($this->shift->id_shift, [['kode_persediaan' => 'BRG0001', 'kuantiti' => $qty]], 0, $this->kasir->id_pengguna, [], $kartu, null, $lain);
    }

    private function saldoAkun(string $coa): string
    {
        $l = JournalLine::where('kode_coa', $coa)->selectRaw('COALESCE(SUM(debet),0) - COALESCE(SUM(kredit),0) AS s')->first();

        return number_format((float) $l->s, 2, '.', '');
    }

    private function gagal(callable $f, string $potongan): void
    {
        try {
            $f();
            $this->fail("Seharusnya ditolak: {$potongan}");
        } catch (AppException $e) {
            $this->assertStringContainsString($potongan, $e->getMessage());
        }
    }

    public function test_qris_tanpa_akun_ditolak_lalu_tersimpan_tak_masuk_laci_dan_retur_dikembalikan_tunai(): void
    {
        $this->gagal(fn () => $this->jual(2, ['metode' => 'qris', 'ref' => 'R1']), 'Akun penampung QRIS belum diatur');
        CompanySettings::whereKey(1)->update(['kode_coa_qris' => self::QRIS]);
        $this->gagal(fn () => $this->jual(2, ['metode' => 'qris', 'ref' => ' ']), 'nomor referensi');

        $j = $this->jual(3, ['metode' => 'qris', 'ref' => 'QR-0001']);
        $this->assertSame(['qris', 'QR-0001', '12000.00', '0.00'], [$j->metode, $j->ref_bayar, $j->total, $j->kembalian]);
        $this->gagal(fn () => $this->jual(1, ['metode' => 'qris', 'ref' => 'QR-0001']), 'sudah dipakai struk');
        // Batal ditolak: uangnya sudah di rekening — pakai retur.
        $this->gagal(fn () => $this->k->batalPenjualan($j->id_penjualan, 'salah', $this->pengawas->id_pengguna), 'Pakai Retur');

        $r = $this->k->retur($this->shift->id_shift, $j->nomor, [['id_penjualan_detail' => $j->details[0]->id, 'kuantiti' => 1, 'kondisi' => 'layak']],
            'rusak', $this->pengawas->id_pengguna, '482915', $this->kasir->id_pengguna);
        $this->assertSame('tunai', $r->metode);

        // Laci: modal 100.000 − retur tunai 4.000 = 96.000 (QRIS tak masuk laci).
        $t = $this->k->tutupShift($this->shift->id_shift, null, 96000, null, $this->kasir->id_pengguna);
        $this->assertSame(['12000.00', '0.00', '0.00'], [$t->total_qris, $t->total_tunai, $t->selisih]);
        $this->assertSame('12000.00', $this->saldoAkun(self::QRIS));
        $this->assertSame('-8000.00', $this->saldoAkun(self::JUAL));   // 12.000 − retur 4.000
        // Modal tak dijurnal ulang; yang menyentuh kas laci hanya retur tunai 4.000.
        $this->assertSame('-4000.00', $this->saldoAkun(self::LACI));
    }

    public function test_tempo_batas_piutang_tagihan_bulanan_dan_pelunasan_cicil(): void
    {
        $unit = Customer::create(['kode_customer' => 'C-DAPUR', 'nama_customer' => 'Dapur Al Wafi', 'kode_jenis_customer' => 'UNIT', 'status' => 'aktif',
            'boleh_tempo' => true, 'batas_tempo' => 30000, 'kode_coa_piutang' => self::PIUTANG]);
        Customer::create(['kode_customer' => 'C-LAIN', 'nama_customer' => 'Umum', 'kode_jenis_customer' => 'UNIT', 'status' => 'aktif']);

        $this->gagal(fn () => $this->jual(1, ['metode' => 'tempo', 'kode_customer' => 'C-DAPUR', 'pengambil' => '']), 'nama orang yang mengambil');
        $this->gagal(fn () => $this->jual(1, ['metode' => 'tempo', 'kode_customer' => 'C-LAIN', 'pengambil' => 'Ust. A']), 'tidak diizinkan belanja tempo');

        $j1 = $this->jual(5, ['metode' => 'tempo', 'kode_customer' => 'C-DAPUR', 'pengambil' => 'Bu Siti']);   // 20.000
        $this->assertSame(['tempo', 'C-DAPUR', 'Bu Siti'], [$j1->metode, $j1->kode_customer, $j1->nama_pengambil]);
        $this->gagal(fn () => $this->jual(3, ['metode' => 'tempo', 'kode_customer' => 'C-DAPUR', 'pengambil' => 'Bu Siti']), 'batas piutang');
        $j2 = $this->jual(2, ['metode' => 'tempo', 'kode_customer' => 'C-DAPUR', 'pengambil' => 'Pak Umar']);  // 8.000 → 28.000
        $this->k->retur($this->shift->id_shift, $j2->nomor, [['id_penjualan_detail' => $j2->details[0]->id, 'kuantiti' => 1, 'kondisi' => 'layak']],
            'kelebihan', $this->pengawas->id_pengguna, '482915', $this->kasir->id_pengguna);   // −4.000
        $this->assertSame('24000.00', TempoService::piutang('C-DAPUR'));

        // Shift masih buka → belum bisa ditagih.
        $this->gagal(fn () => (new TempoService)->terbitkan(now()->format('Y-m-01'), null, null, $this->pengawas->id_pengguna), 'shift yang masih buka');

        $t = $this->k->tutupShift($this->shift->id_shift, null, 100000, null, $this->kasir->id_pengguna);
        $this->assertSame(['28000.00', '0.00'], [$t->total_tempo, $t->selisih]);
        $this->assertSame('24000.00', $this->saldoAkun(self::PIUTANG));   // 28.000 − retur 4.000

        $this->actingAs($this->pengawas)->post(route('tagihan_tempo.store'), ['periode' => now()->format('Y-m')])->assertSessionHas('status');
        $tag = TagihanTempo::sole();
        $this->assertSame(['C-DAPUR', '24000.00', 'terbit'], [$tag->kode_customer, $tag->total, $tag->status]);
        $this->assertSame(2, Penjualan::where('id_tagihan_tempo', $tag->id)->count());

        // Struk yang sudah ditagih tak bisa diretur lagi.
        $shift2 = $this->k->bukaShift('L002', 100000, $this->kasir->id_pengguna);
        $this->gagal(fn () => $this->k->retur($shift2->id_shift, $j1->nomor, [['id_penjualan_detail' => $j1->details[0]->id, 'kuantiti' => 1, 'kondisi' => 'layak']],
            'x', $this->pengawas->id_pengguna, '482915', $this->kasir->id_pengguna), 'sudah masuk tagihan');

        $this->actingAs($this->pengawas)->get(route('tagihan_tempo.show', $tag->id))->assertOk()->assertSee('Bu Siti');
        $this->actingAs($this->pengawas)->get(route('tagihan_tempo.cetak', $tag->id))->assertOk()->assertSee('TAGIHAN BELANJA TEMPO')->assertSee('Dapur Al Wafi');

        $this->actingAs($this->pengawas)->post(route('tagihan_tempo.bayar', $tag->id), ['tanggal' => today()->toDateString(), 'nominal' => 30000, 'kode_coa_kas' => '1.ZZCB.BNK'])
            ->assertSessionHas('error');
        $this->actingAs($this->pengawas)->post(route('tagihan_tempo.bayar', $tag->id), ['tanggal' => today()->toDateString(), 'nominal' => 10000, 'kode_coa_kas' => '1.ZZCB.BNK'])
            ->assertSessionHas('status');
        $this->assertSame(['terbit', '10000.00'], [$tag->fresh()->status, $tag->fresh()->terbayar]);
        $this->actingAs($this->pengawas)->post(route('tagihan_tempo.bayar', $tag->id), ['tanggal' => today()->toDateString(), 'nominal' => 14000, 'kode_coa_kas' => '1.ZZCB.BNK']);
        $this->assertSame('lunas', $tag->fresh()->status);
        $this->assertSame('0.00', $this->saldoAkun(self::PIUTANG));
        $this->assertSame('24000.00', $this->saldoAkun('1.ZZCB.BNK'));
        $this->assertSame('0.00', TempoService::piutang('C-DAPUR'));
    }

    public function test_kartu_saldo_karyawan_topup_tunai_belanja_pin_batal_retur_dan_jurnal(): void
    {
        $kry = Customer::create(['kode_customer' => 'K-001', 'nama_customer' => 'Ustadz Hasan', 'kode_jenis_customer' => 'KRY', 'status' => 'aktif',
            'uid_kartu' => self::UID_KARYAWAN, 'batas_harian' => 20000]);
        (new SaldoPelangganService)->aturPin('K-001', '135790');

        // Top-up sebelum akun titipan diatur → ditolak.
        $this->actingAs($this->kasir)->postJson(route('pos.topup'), ['uid' => self::UID_KARYAWAN, 'nominal' => 50000])->assertStatus(422);
        CompanySettings::whereKey(1)->update(['kode_coa_saldo_pelanggan' => self::TITIPAN]);
        $this->actingAs($this->kasir)->postJson(route('pos.topup'), ['uid' => 'ab 12 cd 34', 'nominal' => 50000])->assertOk()
            ->assertJsonPath('saldo', 50000)->assertJsonPath('nama', 'Ustadz Hasan');
        $this->actingAs($this->kasir)->get(route('pos.struk_topup', ['mutasi' => \App\Models\MutasiSaldoPelanggan::sole()->id]))->assertOk()->assertSee('TOP-UP KARTU SALDO');

        // Tap kartu: dikenali sebagai kartu saldo, saldonya boleh tampil.
        $this->actingAs($this->kasir)->getJson(route('pos.kartu', ['uid' => self::UID_KARYAWAN, 'total' => 12000]))->assertOk()
            ->assertJsonPath('jenis', 'saldo')->assertJsonPath('saldo', 50000)->assertJsonPath('perlu_pin', false);

        $j = $this->jual(3, null, ['uid' => self::UID_KARYAWAN]);   // 12.000
        $this->assertSame(['saldo', 'K-001', '38000.00'], [$j->metode, $j->kode_customer, $j->sisa_saldo_kartu]);
        $this->assertSame('38000.00', $kry->fresh()->saldo);

        // 12.000 + 12.000 > batas 20.000 → PIN; salah → ditolak, benar → lolos.
        $this->gagal(fn () => $this->jual(3, null, ['uid' => self::UID_KARYAWAN, 'pin' => '000000']), 'PIN salah');
        $j2 = $this->jual(3, null, ['uid' => self::UID_KARYAWAN, 'pin' => '135790']);
        $this->assertSame('26000.00', $kry->fresh()->saldo);
        $this->gagal(fn () => $this->jual(10, null, ['uid' => self::UID_KARYAWAN, 'pin' => '135790']), 'tidak cukup');

        // Batal → saldo kembali; retur → saldo kembali.
        $this->k->batalPenjualan($j2->id_penjualan, 'salah', $this->pengawas->id_pengguna);
        $this->assertSame('38000.00', $kry->fresh()->saldo);
        $this->k->retur($this->shift->id_shift, $j->nomor, [['id_penjualan_detail' => $j->details[0]->id, 'kuantiti' => 1, 'kondisi' => 'layak']],
            'rusak', $this->pengawas->id_pengguna, '482915', $this->kasir->id_pengguna);
        $this->assertSame('42000.00', $kry->fresh()->saldo);

        // Kartu diblokir → ditolak.
        $kry->update(['kartu_diblokir' => true]);
        $this->gagal(fn () => $this->jual(1, null, ['uid' => self::UID_KARYAWAN]), 'DIBLOKIR');
        $kry->update(['kartu_diblokir' => false]);

        // Laci: modal 100.000 + top-up 50.000 = 150.000 (belanja kartu & retur ke saldo tak menyentuh laci).
        $t = $this->k->tutupShift($this->shift->id_shift, null, 150000, null, $this->kasir->id_pengguna);
        $this->assertSame(['50000.00', '12000.00', '0.00'], [$t->total_topup, $t->total_saldo, $t->selisih]);
        // Titipan: +50.000 top-up − 12.000 belanja + 4.000 retur = 42.000 = saldo kartu.
        $this->assertSame('-42000.00', $this->saldoAkun(self::TITIPAN));
        $this->assertSame('-8000.00', $this->saldoAkun(self::JUAL));
        $this->actingAs($this->pengawas)->get(route('shift_kasir.show', $this->shift->id_shift))->assertOk()
            ->assertSee('Top-up kartu saldo')->assertSee('Ustadz Hasan');
    }

    public function test_cek_saldo_kartu_tanpa_pin_santri_dan_karyawan(): void
    {
        Customer::create(['kode_customer' => 'K-002', 'nama_customer' => 'Ustadzah Fatimah', 'kode_jenis_customer' => 'KRY', 'status' => 'aktif',
            'uid_kartu' => 'FF0011AA']);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        $wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu A', 'telepon_ibu' => '0811', 'nama' => 'Ibu A', 'telepon' => '0811', 'status' => 'aktif']);
        $s = Santri::create(['no_pendaftaran' => 'ZZCB-1', 'nis' => '242501009', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $wali->id]);
        DompetSantri::create(['id_santri' => $s->id, 'saldo' => 35000]);
        (new KartuSantriService)->pasang($s->id, '00112233', $this->kasir->id_pengguna);

        $this->actingAs($this->kasir)->getJson(route('pos.cek_saldo', ['uid' => '00112233']))->assertOk()
            ->assertJsonPath('jenis', 'Santri')->assertJsonPath('nama', 'AHMAD')->assertJsonPath('saldo', 35000)->assertJsonPath('kartu_saldo', false);
        $this->actingAs($this->kasir)->getJson(route('pos.cek_saldo', ['uid' => 'FF0011AA']))->assertOk()
            ->assertJsonPath('jenis', 'Karyawan')->assertJsonPath('saldo', 0)->assertJsonPath('kartu_saldo', true);
        $this->actingAs($this->kasir)->getJson(route('pos.cek_saldo', ['uid' => '99999999']))->assertNotFound();

        // Kartu santri tak boleh didaftarkan sebagai kartu saldo pelanggan.
        $admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif'])->fresh();
        $this->actingAs($admin)->put(route('customers.update', 'K-002'), ['nama_customer' => 'Ustadzah Fatimah', 'kode_jenis_customer' => 'KRY',
            'status' => 'aktif', 'isian_kasir' => 1, 'uid_kartu' => '00 11 22 33'])->assertSessionHasErrors('uid_kartu');
        $this->assertSame('FF0011AA', Customer::find('K-002')->uid_kartu);
    }
}
