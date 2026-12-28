<?php

namespace Tests\Feature;

use App\Models\BarcodePersediaan;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Inventory;
use App\Models\Level;
use App\Models\User;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 30 Nov 2026 — formulir PO & Kas Keluar: pindai barcode (barcode dus = isi dus, satuan dasar) dan jendela
 * "Inventory baru" (aturan validasi sama dengan formulir lengkap, akun bawaan dari barang yang sudah ada).
 */
class InventoryPindaiCepatTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\MembuatKelompokAkun;

    private User $admin;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        CoaGroup::create(['kode_grup' => 'ZZPC', 'nama_grup' => 'Uji']);
        foreach (['1.ZZPC.PRS' => 'Persediaan', '5.ZZPC.BBN' => 'Beban', '5.ZZPC.SLS' => 'Selisih'] as $k => $n) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => 'ZZPC', 'jenis_saldo' => 'debet']);
        }
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true])->fresh();
        // Staf Kas Keluar tanpa hak Inventory: boleh memindai, tak boleh membuat barang.
        $this->kasir = User::create(['username' => 'kk', 'nama' => 'Staf Kas', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->kasir->id_pengguna, 'kode_modul' => 'cash-out', 'lihat' => true, 'buat' => true, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();

        $this->kelompokAkun('1.ZZPC.PRS', '5.ZZPC.BBN', '5.ZZPC.SLS', true);
        $air = Inventory::create(['kode_persediaan' => 'BRG0001', 'nama_persediaan' => 'Air Mineral', 'satuan' => 'botol', 'harga_perolehan' => '0',
            'kode_coa' => '1.ZZPC.PRS', 'kode_coa_beban' => '5.ZZPC.BBN', 'kode_coa_selisih' => '5.ZZPC.SLS', 'status' => 'aktif']);
        $air->satuanLain()->create(['satuan' => 'Dus', 'isi' => 24]);
        BarcodePersediaan::create(['barcode' => '0899100', 'kode_persediaan' => 'BRG0001', 'satuan' => null]);
        BarcodePersediaan::create(['barcode' => '0899124', 'kode_persediaan' => 'BRG0001', 'satuan' => 'Dus']);
    }

    public function test_pindai_barcode_satuan_dasar_dus_dan_tak_dikenal(): void
    {
        $this->actingAs($this->kasir)->getJson(route('inventory.barcode', ['barcode' => '0899100']))->assertOk()
            ->assertJson(['kode' => 'BRG0001', 'nama' => 'Air Mineral', 'satuan' => 'botol', 'isi' => 1, 'coa' => '1.ZZPC.PRS']);
        $this->actingAs($this->kasir)->getJson(route('inventory.barcode', ['barcode' => '0899124.00']))->assertOk()
            ->assertJson(['kode' => 'BRG0001', 'satuan' => 'Dus', 'satuan_dasar' => 'botol', 'isi' => 24]);
        $this->actingAs($this->kasir)->getJson(route('inventory.barcode', ['barcode' => '123']))->assertNotFound()
            ->assertJson(['message' => 'Barcode "123" belum terdaftar pada barang aktif.']);
    }

    public function test_formulir_barang_baru_memilih_kelompok_bukan_akun(): void
    {
        $this->actingAs($this->admin)->get(route('inventory.create'))->assertOk()->assertSee('Kelompok Uji 1')
            ->assertDontSee('name="kode_coa"', false)->assertDontSee('name="kode_coa_selisih"', false);
        $this->assertSame('UJI1', $this->actingAs($this->admin)->get(route('inventory.create'))->viewData('item')->kode_kelompok);
        $isi = ['nama_persediaan' => 'Sabun', 'satuan' => 'pcs', 'harga_perolehan' => 0, 'status' => 'aktif'];
        $this->actingAs($this->admin)->post(route('inventory.store'), $isi)->assertSessionHasErrors('kode_kelompok');
        // Akun yang diselipkan ke kiriman diabaikan: hanya kelompok yang menentukan.
        $this->actingAs($this->admin)->post(route('inventory.store'), [...$isi, 'kode_kelompok' => 'UJI1', 'kode_coa' => '5.ZZPC.BBN'])->assertSessionHasNoErrors();
        $b = Inventory::where('nama_persediaan', 'Sabun')->sole();
        $this->assertSame(['UJI1', '1.ZZPC.PRS', '5.ZZPC.BBN', '5.ZZPC.SLS'], [$b->kode_kelompok, $b->kode_coa, $b->kode_coa_beban, $b->kode_coa_selisih]);
    }

    public function test_lembar_opname_membawa_barcode_dan_hanya_menyentuh_yang_dikirim(): void
    {
        Inventory::create(['kode_persediaan' => 'BRG0002', 'nama_persediaan' => 'Roti', 'satuan' => 'pcs', 'harga_perolehan' => '0',
            'kode_coa' => '1.ZZPC.PRS', 'kode_coa_beban' => '5.ZZPC.BBN', 'kode_coa_selisih' => '5.ZZPC.SLS', 'status' => 'aktif']);
        $lokasi = array_key_first(\App\Models\LokasiPersediaan::pilihan());
        $doc = app(\App\Services\Modules\OpnamePersediaanService::class)->buat(['tanggal' => '2026-12-28', 'kode_lokasi' => $lokasi, 'cakupan' => 'semua'], $this->admin->id_pengguna);

        $peta = $this->actingAs($this->admin)->get(route('opname_persediaan.show', $doc->id_opname))->assertOk()->assertSee('Scan barcode')->viewData('barcode');
        $this->assertSame(['k' => 'BRG0001', 's' => null, 'i' => null], $peta['0899100']);
        $this->assertSame(['k' => 'BRG0001', 's' => 'Dus', 'i' => 24.0], $peta['0899124']);

        // Dua penghitung bergantian: masing-masing hanya mengirim barang yang diubahnya. Tanpa perubahan pun tetap sah.
        foreach (['{"BRG0001":"10"}', '{"BRG0002":"0"}', '{}'] as $kiriman) {
            $this->actingAs($this->admin)->post(route('opname_persediaan.hitung', $doc->id_opname), ['hitungan' => $kiriman])->assertSessionHasNoErrors()->assertSessionHas('status');
        }
        $isi = $doc->details()->pluck('stok_fisik', 'kode_persediaan');
        $this->assertEquals([10, 0], [(float) $isi['BRG0001'], (float) $isi['BRG0002']]);
        $this->assertNotNull($isi['BRG0002']);

        // Sesudah diajukan, kotak pindai hilang.
        $doc->update(['status' => 'diajukan']);
        $this->actingAs($this->admin)->get(route('opname_persediaan.show', $doc->id_opname))->assertOk()->assertDontSee('Scan barcode');
    }

    public function test_inventory_baru_dari_jendela_kecil(): void
    {
        // Tanpa hak Inventory: tombol tak tampil, rutenya ditolak.
        $this->actingAs($this->kasir)->get(route('cash_out.create'))->assertOk()->assertSee('Scan barcode')->assertDontSee('+ Inventory baru');
        $this->actingAs($this->kasir)->postJson(route('inventory.cepat'), ['nama_persediaan' => 'X', 'satuan' => 'pcs'])->assertForbidden();

        $this->actingAs($this->admin)->get(route('purchase_orders.create'))->assertOk()->assertSee('+ Inventory baru')->assertSee('x-data="inventoryCepat(', false);

        // Galat validasi dijawab JSON (bukan redirect) — barang toko wajib harga jual, barcode tak boleh kembar.
        $this->actingAs($this->admin)->postJson(route('inventory.cepat'), ['nama_persediaan' => 'Teh Botol', 'satuan' => 'botol', 'dijual_di_toko' => true])
            ->assertStatus(422)->assertJsonValidationErrors('harga_jual');
        $this->actingAs($this->admin)->postJson(route('inventory.cepat'), ['nama_persediaan' => 'Teh Botol', 'satuan' => 'botol',
            'barcode' => [['barcode' => '0899100', 'satuan' => '']]])->assertStatus(422)->assertJsonValidationErrors('barcode');

        // Akun tak diisi → pasangan akun barang yang sudah ada.
        $this->actingAs($this->admin)->postJson(route('inventory.cepat'), ['nama_persediaan' => 'Teh Botol', 'satuan' => 'botol', 'dijual_di_toko' => true,
            'harga_jual' => 5000, 'barcode' => [['barcode' => '0899200', 'satuan' => '']]])
            ->assertCreated()->assertJson(['kode' => 'BRG0002', 'nama' => 'Teh Botol', 'coa' => '1.ZZPC.PRS']);
        $teh = Inventory::find('BRG0002');
        $this->assertSame(['5.ZZPC.BBN', '5.ZZPC.SLS', 'aktif', true], [$teh->kode_coa_beban, $teh->kode_coa_selisih, $teh->status, (bool) $teh->dijual_di_toko]);
        $this->actingAs($this->kasir)->getJson(route('inventory.barcode', ['barcode' => '0899200']))->assertOk()->assertJson(['kode' => 'BRG0002']);
    }
}
