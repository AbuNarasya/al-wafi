<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Halaman uji cetak WebUSB (2 Des 2026): khusus admin, tak menyentuh data. */
class UjiCetakUsbTest extends TestCase
{
    use RefreshDatabase;

    public function test_hanya_admin_yang_bisa_membuka(): void
    {
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $buat = fn (string $u, bool $admin) => User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => $admin, 'status' => 'aktif'])->fresh();

        $this->actingAs($buat('admin', true))->get(route('uji_cetak_usb'))->assertOk()
            ->assertSee('Sambungkan printer USB')->assertSee('navigator.usb.requestDevice', false)->assertSee('Cetak contoh gambar');
        $this->actingAs($buat('staf', false))->get(route('uji_cetak_usb'))->assertForbidden();
    }
}
