<?php

namespace Tests\Feature;

use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\DokumenTitipan;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Level;
use App\Models\LokasiPersediaan;
use App\Models\SetoranKonsinyasi;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorType;
use App\Services\Ledger\InventoryMovement;
use App\Services\Modules\InvoiceService;
use App\Services\Modules\KasirService;
use App\Services\Modules\KonsinyasiService;
use App\Services\Modules\PersediaanService;
use App\Services\Modules\PurchaseOrderService;
use App\Support\TugasPersetujuan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * KONSINYASI Wafi Mart (30 Nov 2026): harga titip tetap; titipan masuk/kembali tanpa jurnal; laku → D HPP / K Hutang
 * Konsinyasi; hilang → D Selisih / K Hutang Konsinyasi; setoran otomatis (jadwal penitip) & manual → invoice vendor.
 */
class KonsinyasiTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\MembuatKelompokAkun;

    private const HUTANG_KONS = '2.ZZKN.KNS';

    private const HUTANG_USAHA = '2.ZZKN.HUS';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['instans.kode' => 'wafimart']);
        CoaGroup::create(['kode_grup' => 'ZZKN', 'nama_grup' => 'Uji']);
        foreach ([['1.ZZKN.PRS', 'Persediaan', 'debet'], ['1.ZZKN.LCI', 'Laci', 'debet'], ['4.ZZKN.JUAL', 'Penjualan', 'kredit'], ['5.ZZKN.HPP', 'HPP', 'debet'],
            ['5.ZZKN.SKS', 'Selisih Kas', 'debet'], ['5.ZZKN.SLS', 'Selisih Persediaan', 'debet'], ['5.ZZKN.BBN', 'Beban', 'debet'],
            [self::HUTANG_KONS, 'Hutang Konsinyasi', 'kredit'], [self::HUTANG_USAHA, 'Hutang Usaha', 'kredit']] as [$k, $n, $s]) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => 'ZZKN', 'jenis_saldo' => $s]);
        }
        BankAccount::create(['kode_coa' => '1.ZZKN.LCI', 'nama_rekening' => 'Laci', 'jenis_rekening' => 'tunai', 'status' => 'aktif']);
        BusinessUnit::create(['kode_unit' => 'ZZKNU', 'nama_unit' => 'Wafi Mart']);
        Bagian::create(['kode_bagian' => 'BZZKN', 'nama_bagian' => 'Toko', 'level' => 3]);
        CompanySettings::updateOrCreate(['id' => 1], ['nama_perusahaan' => 'Wafi Mart', 'periode_awal_pembukuan' => '2026-01-01', 'kode_unit_neraca' => 'ZZKNU', 'kode_coa_hutang_konsinyasi' => self::HUTANG_KONS]);
        LokasiPersediaan::create(['kode' => 'L002', 'nama' => 'Koperasi Banat', 'jenis' => 'toko', 'kode_unit' => 'ZZKNU', 'status' => 'aktif',
            'kode_coa_kas' => '1.ZZKN.LCI', 'kode_coa_pendapatan' => '4.ZZKN.JUAL', 'kode_coa_hpp' => '5.ZZKN.HPP',
            'kode_coa_selisih_kas' => '5.ZZKN.SKS', 'kode_bagian' => 'BZZKN']);
        VendorType::create(['kode_jenis_vendor' => 'JV1', 'nama' => 'Pemasok']);
        Vendor::create(['kode_vendor' => 'V001', 'nama_vendor' => 'Bu Siti (Kue)', 'kode_jenis_vendor' => 'JV1', 'metode_pembayaran' => 'termin', 'termin_hari' => 7, 'status' => 'aktif']);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true])->fresh();
    }

    private function saldo(string $coa): string
    {
        $l = JournalLine::where('kode_coa', $coa)->selectRaw('COALESCE(SUM(kredit),0) - COALESCE(SUM(debet),0) AS s')->first();

        return number_format((float) $l->s, 2, '.', '');
    }

    public function test_form_terima_titipan_memberi_petunjuk_saat_belum_ada_barang_titipan(): void
    {
        $this->actingAs($this->admin)->get(route('konsinyasi.dokumen.create'))
            ->assertOk()->assertSee('Belum ada barang titipan.');

        $this->actingAs($this->admin)->post(route('inventory.store'), [
            'nama_persediaan' => 'Kue Lapis', 'satuan' => 'pcs', 'harga_perolehan' => 0, 'dijual_di_toko' => 1, 'harga_jual' => 6000,
            'kode_kelompok' => $this->kelompokAkun('1.ZZKN.PRS', '5.ZZKN.BBN', '5.ZZKN.SLS'), 'status' => 'aktif',
            'konsinyasi' => 1, 'kode_vendor_penitip' => 'V001', 'harga_titip' => 4000,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('konsinyasi.dokumen.create'))
            ->assertOk()->assertDontSee('Belum ada barang titipan.')->assertSee('<option value="V001">Bu Siti (Kue)</option>', false);
    }

    public function test_alur_titipan_jual_hilang_kembali_setoran_dan_void(): void
    {
        // Barang titipan dari formulir: akun persediaan dipaksa Hutang Konsinyasi.
        $this->actingAs($this->admin)->post(route('inventory.store'), [
            'nama_persediaan' => 'Kue Lapis', 'satuan' => 'pcs', 'harga_perolehan' => 0, 'dijual_di_toko' => 1, 'harga_jual' => 6000,
            'kode_kelompok' => $this->kelompokAkun('1.ZZKN.PRS', '5.ZZKN.BBN', '5.ZZKN.SLS'), 'status' => 'aktif',
            'konsinyasi' => 1, 'kode_vendor_penitip' => 'V001', 'harga_titip' => 4000,
        ])->assertSessionHasNoErrors();
        $kue = Inventory::where('nama_persediaan', 'Kue Lapis')->sole();
        $this->assertSame([true, self::HUTANG_KONS, 'V001', '4000.00'], [$kue->konsinyasi, $kue->kode_coa, $kue->kode_vendor_penitip, (string) $kue->harga_titip]);

        // Tak bisa dibeli lewat PO.
        try {
            (new PurchaseOrderService)->create(['tanggal_po' => today()->toDateString(), 'kode_vendor' => 'V001', 'kode_unit' => 'ZZKNU',
                'details' => [['kode_persediaan' => $kue->kode_persediaan, 'kuantiti' => 1, 'harga_satuan' => 4000]]], $this->admin->id_pengguna);
            $this->fail('PO barang titipan seharusnya ditolak.');
        } catch (\App\Exceptions\AppException $e) {
            $this->assertStringContainsString('barang titipan', $e->getMessage());
        }

        // Terima 10 titipan: stok bertambah, TANPA jurnal.
        $this->actingAs($this->admin)->post(route('konsinyasi.dokumen.store'), ['jenis' => 'terima', 'kode_vendor' => 'V001', 'kode_lokasi' => 'L002',
            'tanggal' => today()->toDateString(), 'details' => [['kode_persediaan' => $kue->kode_persediaan, 'kuantiti' => 10]]])->assertSessionHas('status');
        $this->assertSame('10.0000', InventoryMovement::stok($kue->kode_persediaan, 'L002'));
        $this->assertSame(0, JournalEntry::count());
        $this->assertMatchesRegularExpression('/^TTP-\d{4}-0001$/', DokumenTitipan::sole()->nomor);

        // Status titipan tak bisa dicabut selama berstok.
        $this->actingAs($this->admin)->put(route('inventory.update', $kue->kode_persediaan), [
            'nama_persediaan' => 'Kue Lapis', 'satuan' => 'pcs', 'harga_perolehan' => 0, 'dijual_di_toko' => 1, 'harga_jual' => 6000,
            'kode_kelompok' => $this->kelompokAkun('1.ZZKN.PRS', '5.ZZKN.BBN', '5.ZZKN.SLS'), 'status' => 'aktif', 'konsinyasi' => 0,
        ])->assertSessionHasErrors('konsinyasi');

        // Terjual 3 @6.000 → tutup shift: pendapatan bruto 18.000, D HPP / K Hutang Konsinyasi 12.000.
        $kasir = new KasirService;
        $shift = $kasir->bukaShift('L002', 0, $this->admin->id_pengguna);
        $kasir->jual($shift->id_shift, [['kode_persediaan' => $kue->kode_persediaan, 'kuantiti' => 3]], 18000, $this->admin->id_pengguna);
        $kasir->tutupShift($shift->id_shift, null, 18000, null, $this->admin->id_pengguna);
        $this->assertSame(['18000.00', '12000.00', '-12000.00'], [$this->saldo('4.ZZKN.JUAL'), $this->saldo(self::HUTANG_KONS), $this->saldo('5.ZZKN.HPP')]);

        // Hilang 1 saat opname → toko menanggung: D Selisih / K Hutang Konsinyasi 4.000.
        (new PersediaanService)->sesuaikan(['kode_persediaan' => $kue->kode_persediaan, 'kode_lokasi' => 'L002', 'tanggal' => today()->toDateString(),
            'selisih' => -1, 'sumber_modul' => 'Opname', 'sumber_ref' => 'UJI-OP', 'kode_bagian' => 'BZZKN'], $this->admin->id_pengguna);
        $this->assertSame('16000.00', $this->saldo(self::HUTANG_KONS));

        // Kembalikan 2 ke penitip: stok berkurang, tanpa jurnal baru.
        $jurnal = JournalEntry::count();
        $this->actingAs($this->admin)->post(route('konsinyasi.dokumen.store'), ['jenis' => 'kembali', 'kode_vendor' => 'V001', 'kode_lokasi' => 'L002',
            'tanggal' => today()->toDateString(), 'details' => [['kode_persediaan' => $kue->kode_persediaan, 'kuantiti' => 2]]])->assertSessionHas('status');
        $this->assertSame(['4.0000', $jurnal], [InventoryMovement::stok($kue->kode_persediaan, 'L002'), JournalEntry::count()]);

        // Setoran manual: 3 terjual + 1 hilang = 4 × 4.000. Draf kedua ditolak selama draf pertama ada.
        $svc = new KonsinyasiService;
        $this->assertSame('16000.00', $svc->belumDisetor('V001', today()->toDateString()));
        $this->actingAs($this->admin)->get(route('konsinyasi.index'))->assertOk()->assertSee('Bu Siti (Kue)')->assertSee('Rp 16.000');
        $this->actingAs($this->admin)->post(route('konsinyasi.susun'), ['kode_vendor' => 'V001', 'sampai' => today()->toDateString()])->assertSessionHas('status');
        $s = SetoranKonsinyasi::sole();
        $this->assertSame(['draf', '16000.00', '4.0000', false], [$s->status, (string) $s->total, (string) $s->details->sole()->kuantiti, $s->otomatis]);
        $this->assertSame('0.00', $svc->belumDisetor('V001', today()->toDateString()));
        $this->actingAs($this->admin)->post(route('konsinyasi.susun'), ['kode_vendor' => 'V001', 'sampai' => today()->toDateString()])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Masih ada draf'));
        $this->assertSame(1, collect(TugasPersetujuan::sumber($this->admin))->firstWhere(2, 'draf setoran konsinyasi menunggu diterbitkan')[1]);

        // Terbit → invoice vendor (jatuh tempo ikut termin 7 hari): Hutang Konsinyasi nol, pindah ke Hutang Usaha.
        $this->actingAs($this->admin)->get(route('konsinyasi.setoran', $s->id))->assertOk()->assertSee('Terbitkan');
        $this->actingAs($this->admin)->post(route('konsinyasi.terbitkan', $s->id), ['tanggal' => today()->toDateString(), 'kode_coa_hutang' => self::HUTANG_USAHA])
            ->assertSessionHas('status');
        $inv = Invoice::sole();
        $this->assertSame(['terbit', $inv->id_invoice], [$s->fresh()->status, $s->fresh()->id_invoice]);
        $this->assertSame(['16000.00', '0.00', '16000.00'], [(string) $inv->total, $this->saldo(self::HUTANG_KONS), $this->saldo(self::HUTANG_USAHA)]);
        $this->assertSame(today()->addDays(7)->toDateString(), \Illuminate\Support\Carbon::parse($inv->tanggal_jatuh_tempo)->toDateString());

        // Void invoice → setoran batal, penjualannya kembali bisa disetor.
        (new InvoiceService)->void($inv->id_invoice, 'salah tanggal', $this->admin->id_pengguna);
        $this->assertSame('batal', $s->fresh()->status);
        $this->assertSame('16000.00', $svc->belumDisetor('V001', today()->toDateString()));

        // Jadwal otomatis: penitip mingguan; pada hari setornya draf tersusun s.d. kemarin (= hari ini di sini).
        $besok = today()->addDay();
        Vendor::whereKey('V001')->update(['konsinyasi_periode' => 'mingguan', 'konsinyasi_hari' => $besok->dayOfWeekIso]);
        $this->assertSame([], $svc->jalankanJadwal(today()), 'bukan hari setor');
        $nomor = $svc->jalankanJadwal($besok);
        $this->assertCount(1, $nomor);
        $otomatis = SetoranKonsinyasi::where('nomor', $nomor[0])->sole();
        $this->assertSame([true, '16000.00', null], [$otomatis->otomatis, (string) $otomatis->total, $otomatis->dibuat_oleh]);
        $this->assertSame([], $svc->jalankanJadwal($besok), 'draf masih ada — tak disusun lagi');
    }

    /** Audit 31 Des 2026: transfer beda unit berjurnal, dan dulu mengurangi hak penitip (laku 6 → minus 16.000). */
    public function test_titipan_yang_ditransfer_antar_unit_tetap_dibayar_penuh(): void
    {
        BusinessUnit::create(['kode_unit' => 'ZZKNG', 'nama_unit' => 'Gudang']);
        LokasiPersediaan::whereKey('L001')->exists()
            ? LokasiPersediaan::whereKey('L001')->update(['kode_unit' => 'ZZKNG'])
            : LokasiPersediaan::create(['kode' => 'L001', 'nama' => 'Gudang', 'jenis' => 'gudang', 'kode_unit' => 'ZZKNG', 'status' => 'aktif']);
        Inventory::create(['kode_persediaan' => 'KUE1', 'nama_persediaan' => 'Kue', 'satuan' => 'pcs', 'harga_perolehan' => 0, 'harga_jual' => 6000,
            'dijual_di_toko' => true, 'kode_coa' => self::HUTANG_KONS, 'kode_coa_selisih' => '5.ZZKN.SLS', 'status' => 'aktif',
            'konsinyasi' => true, 'kode_vendor_penitip' => 'V001', 'harga_titip' => 4000]);
        $svc = new KonsinyasiService;
        $hari = today()->toDateString();
        $svc->catatDokumen(['jenis' => 'terima', 'kode_vendor' => 'V001', 'kode_lokasi' => 'L001', 'tanggal' => $hari,
            'details' => [['kode_persediaan' => 'KUE1', 'kuantiti' => 10]]], $this->admin->id_pengguna);
        $t = new \App\Services\Modules\TransferPersediaanService;
        $doc = $t->kirim(['tanggal_kirim' => $hari, 'kode_lokasi_asal' => 'L001', 'kode_lokasi_tujuan' => 'L002',
            'details' => [['kode_persediaan' => 'KUE1', 'kuantiti' => 10]]], $this->admin->id_pengguna);
        $t->terima($doc->getKey(), $hari, [], null, $this->admin->id_pengguna);
        $this->assertSame(1, JournalEntry::count(), 'pindah unit dijurnal');
        $this->assertSame('0.00', $svc->belumDisetor('V001', $hari));

        $k = new KasirService;
        $shift = $k->bukaShift('L002', 0, $this->admin->id_pengguna);
        $k->jual($shift->id_shift, [['kode_persediaan' => 'KUE1', 'kuantiti' => 6]], 36000, $this->admin->id_pengguna);
        $k->tutupShift($shift->id_shift, null, 36000, null, $this->admin->id_pengguna);
        $this->assertSame(['24000.00', '24000.00'], [$svc->belumDisetor('V001', $hari), $this->saldo(self::HUTANG_KONS)]);
        $this->assertSame('24000.00', (string) $svc->susunSetoran('V001', $hari, $this->admin->id_pengguna)->total);
    }

    public function test_tak_tersedia_di_instans_al_wafi(): void
    {
        config(['instans.kode' => 'alwafi']);
        $this->actingAs($this->admin)->get(route('konsinyasi.index'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('inventory.create'))->assertOk()->assertDontSee('Barang titipan (konsinyasi)');
    }
}
