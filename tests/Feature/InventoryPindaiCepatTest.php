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
