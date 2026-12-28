<?php

namespace Tests\Feature;

use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\Inventory;
use App\Models\KelompokAkunBarang;
use App\Models\Level;
use App\Models\User;
use App\Services\Ledger\InventoryMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 28 Des 2026 — akun barang diatur per kelompok, sekali; barang hanya memilih kelompoknya. */
class KelompokAkunBarangTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CoaGroup::create(['kode_grup' => 'ZZKA', 'nama_grup' => 'Uji']);
        foreach (['1.ZZKA.DAG' => 'Persediaan Barang Dagang', '1.ZZKA.ATK' => 'Persediaan ATK', '2.ZZKA.HTG' => 'Hutang', '5.ZZKA.BBN' => 'Beban',
            '5.ZZKA.SLS' => 'Selisih', '5.ZZKA.LAN' => 'Selisih Lain'] as $k => $n) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => 'ZZKA', 'jenis_saldo' => 'debet']);
        }
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true])->fresh();
        $this->actingAs($this->admin);
    }

    private function isi(array $ganti = []): array
    {
        return ['nama' => 'Barang Dagang', 'kode_coa' => '1.ZZKA.DAG', 'kode_coa_beban' => '5.ZZKA.BBN', 'kode_coa_selisih' => '5.ZZKA.SLS',
            'bawaan' => 0, 'status' => 'aktif', ...$ganti];
    }

    private function barang(string $kode, ?string $kelompok, array $ganti = []): Inventory
    {
        return Inventory::create(['kode_persediaan' => $kode, 'nama_persediaan' => $kode, 'satuan' => 'pcs', 'harga_perolehan' => 0, 'kode_kelompok' => $kelompok,
            'kode_coa' => '1.ZZKA.DAG', 'kode_coa_beban' => '5.ZZKA.BBN', 'kode_coa_selisih' => '5.ZZKA.SLS', 'status' => 'aktif', ...$ganti]);
    }

    public function test_bawaan_selalu_satu_dan_akun_diperiksa(): void
    {
        $this->post(route('kelompok_akun_barang.store'), $this->isi(['kode_coa' => '2.ZZKA.HTG']))->assertSessionHasErrors('kode_coa');
        $this->post(route('kelompok_akun_barang.store'), $this->isi(['kode_coa_beban' => '1.ZZKA.ATK']))->assertSessionHasErrors('kode_coa_beban');

        // Kelompok pertama otomatis bawaan; kelompok kedua yang ditandai bawaan mengambil alih.
        $this->post(route('kelompok_akun_barang.store'), $this->isi())->assertSessionHasNoErrors();
        $this->assertSame('KAB001', KelompokAkunBarang::kodeBawaan());
        $this->post(route('kelompok_akun_barang.store'), $this->isi(['nama' => 'barang dagang']))->assertSessionHasErrors('nama');
        $this->post(route('kelompok_akun_barang.store'), $this->isi(['nama' => 'ATK', 'kode_coa' => '1.ZZKA.ATK', 'bawaan' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(['KAB002'], KelompokAkunBarang::where('bawaan', true)->pluck('kode')->all());

        $this->put(route('kelompok_akun_barang.update', 'KAB002'), $this->isi(['nama' => 'ATK']))->assertSessionHasErrors('bawaan');
        $this->put(route('kelompok_akun_barang.update', 'KAB002'), $this->isi(['nama' => 'ATK', 'bawaan' => 1, 'status' => 'nonaktif']))->assertSessionHasErrors('status');
        $this->delete(route('kelompok_akun_barang.destroy', 'KAB002'))->assertSessionHas('error');

        $this->barang('B1', 'KAB001');
        $this->delete(route('kelompok_akun_barang.destroy', 'KAB001'))->assertSessionHas('error');
        $this->get(route('kelompok_akun_barang.index'))->assertOk()->assertSee('Barang Dagang')->assertSee('Persediaan ATK');
        $this->get(route('kelompok_akun_barang.edit', 'KAB001'))->assertOk()->assertSee('langsung berlaku untuk 1 barang');
        Inventory::whereKey('B1')->delete();
        $this->delete(route('kelompok_akun_barang.destroy', 'KAB001'))->assertSessionHas('status');
    }

    public function test_mengubah_kelompok_menular_ke_barang_kecuali_akun_persediaan_yang_bergerak(): void
    {
        $this->post(route('kelompok_akun_barang.store'), $this->isi());
        $this->barang('B1', 'KAB001');
        $this->barang('B2', null);
        $this->barang('TITIP', 'KAB001', ['konsinyasi' => true, 'kode_coa' => '2.ZZKA.HTG']);

        $this->put(route('kelompok_akun_barang.update', 'KAB001'), $this->isi(['bawaan' => 1, 'kode_coa' => '1.ZZKA.ATK', 'kode_coa_selisih' => '5.ZZKA.LAN']))->assertSessionHasNoErrors();
        $akun = fn ($k) => array_values(Inventory::find($k)->only('kode_coa', 'kode_coa_selisih'));
        $this->assertSame([['1.ZZKA.ATK', '5.ZZKA.LAN'], ['1.ZZKA.DAG', '5.ZZKA.SLS'], ['2.ZZKA.HTG', '5.ZZKA.LAN']], [$akun('B1'), $akun('B2'), $akun('TITIP')]);

        InventoryMovement::masuk(['kode_persediaan' => 'B1', 'kode_lokasi' => 'L001', 'kuantiti' => '1', 'nilai' => '1000', 'tanggal' => '2026-12-28', 'sumber_modul' => 'JurnalUmum', 'sumber_ref' => 'U1']);
        $this->put(route('kelompok_akun_barang.update', 'KAB001'), $this->isi(['bawaan' => 1]))->assertSessionHasErrors('kode_coa');
        $this->assertSame(['1.ZZKA.ATK', '5.ZZKA.LAN'], $akun('B1'));
        // Akun lain tetap boleh diganti walau stoknya sudah bergerak.
        $this->put(route('kelompok_akun_barang.update', 'KAB001'), $this->isi(['bawaan' => 1, 'kode_coa' => '1.ZZKA.ATK']))->assertSessionHasNoErrors();
        $this->assertSame(['1.ZZKA.ATK', '5.ZZKA.SLS'], $akun('B1'));
    }

    public function test_migrasi_mengelompokkan_barang_lama_tanpa_mengubah_akunnya(): void
    {
        $migrasi = require database_path('migrations/2025_01_10_000158_kelompok_akun_barang.php');
        $migrasi->down();
        $baris = fn ($kode, $coa, $titip = false) => ['kode_persediaan' => $kode, 'nama_persediaan' => $kode, 'satuan' => 'pcs', 'harga_perolehan' => 0,
            'kode_coa' => $coa, 'kode_coa_beban' => $coa ? '5.ZZKA.BBN' : null, 'kode_coa_selisih' => $coa ? '5.ZZKA.SLS' : null, 'status' => 'aktif', 'konsinyasi' => $titip];
        DB::table('inventory')->insert([$baris('A1', '1.ZZKA.DAG'), $baris('A2', '1.ZZKA.DAG'), $baris('A3', '1.ZZKA.ATK'), $baris('T1', '2.ZZKA.HTG', true)]);
        $migrasi->up();

        $this->assertSame([['KAB001', 'Barang Dagang', true], ['KAB002', 'ATK', false]],
            KelompokAkunBarang::orderBy('kode')->get()->map(fn ($k) => [$k->kode, $k->nama, $k->bawaan])->all());
        $this->assertSame(['A1' => 'KAB001', 'A2' => 'KAB001', 'A3' => 'KAB002', 'T1' => 'KAB001'], Inventory::orderBy('kode_persediaan')->pluck('kode_kelompok', 'kode_persediaan')->all());
        $this->assertSame('2.ZZKA.HTG', Inventory::find('T1')->kode_coa);
    }
}