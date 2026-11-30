<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 30 Nov 2026: isian Termin (hari) mengikuti Metode Pembayaran — tunai membuang sisa angka termin. */
class VendorTerminTest extends TestCase
{
    use RefreshDatabase;

    public function test_termin_hari_dikosongkan_saat_metode_tunai(): void
    {
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif'])->fresh();
        VendorType::create(['kode_jenis_vendor' => 'JV1', 'nama' => 'Umum']);
        $isi = ['kode_vendor' => 'V001', 'nama_vendor' => 'Toko A', 'kode_jenis_vendor' => 'JV1', 'status' => 'aktif'];

        // Formulir: dropdown memberi kabar `pilih` ke induknya, isian hari muncul tanpa muat ulang.
        $this->actingAs($admin)->get(route('vendors.create'))->assertOk()->assertSee('@pilih="metode = $event.detail"', false);

        $this->actingAs($admin)->post(route('vendors.store'), $isi + ['metode_pembayaran' => 'termin'])->assertSessionHasErrors('termin_hari');
        $this->actingAs($admin)->post(route('vendors.store'), $isi + ['metode_pembayaran' => 'termin', 'termin_hari' => 30])->assertSessionHasNoErrors();
        $this->assertSame(30, Vendor::find('V001')->termin_hari);

        unset($isi['kode_vendor']);
        $this->actingAs($admin)->put(route('vendors.update', 'V001'), $isi +['metode_pembayaran' => 'tunai', 'termin_hari' => 30])->assertSessionHasNoErrors();
        $this->assertNull(Vendor::find('V001')->termin_hari);
    }
}
