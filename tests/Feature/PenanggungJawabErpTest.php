<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Formulir staf ERP mengikuti aturan penanggung jawab yang sama dengan portal (23 Des 2026):
 * nama ayah & ibu selalu wajib, kontak utama (penanggung jawab) lengkap — nama, telepon, email.
 */
class PenanggungJawabErpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'zzpj_adm', 'nama' => 'Admin', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);
    }

    private function isian(array $timpa = []): array
    {
        return $timpa + ['kontak_utama' => 'ibu', 'status' => 'aktif', 'nama_ayah' => 'Alm. Bapak Hasan',
            'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '081233330001', 'email_ibu' => 'aminah@contoh.id'];
    }

    public function test_master_wali_kontak_utama_lengkap_ayah_cukup_nama(): void
    {
        $this->actingAs($this->admin)->post(route('wali.store'), $this->isian())->assertRedirect(route('wali.index'));
        $w = Wali::sole();
        $this->assertSame(['ibu', 'Ibu Aminah', null, null], [$w->kontak_utama, $w->nama, $w->telepon_ayah, $w->email_ayah]);
    }

    public function test_master_wali_menolak_kontak_utama_tak_lengkap_dan_nama_orang_tua_kosong(): void
    {
        $this->actingAs($this->admin)->post(route('wali.store'), $this->isian(['email_ibu' => '', 'nama_ayah' => '']))
            ->assertSessionHasErrors(['email_ibu', 'nama_ayah']);
        $this->actingAs($this->admin)->post(route('wali.store'), $this->isian(['kontak_utama' => 'wali']))
            ->assertSessionHasErrors(['nama_wali', 'telepon_wali', 'email_wali']);
        $this->assertSame(0, Wali::count());
    }

    public function test_form_calon_santri_wali_baru_ikut_aturan_yang_sama(): void
    {
        $this->actingAs($this->admin)->post(route('santri.store'), [
            'mode_wali' => 'baru', 'wali_kontak_utama' => 'ayah', 'wali_nama_ayah' => 'Bapak Hasan',
        ])->assertSessionHasErrors(['wali_nama_ibu', 'wali_telepon_ayah', 'wali_email_ayah'])
            ->assertSessionDoesntHaveErrors(['wali_telepon_ibu', 'wali_email_ibu', 'wali_nama_wali']);

        // Memilih wali yang sudah ada: isian wali baru tak diperiksa.
        $this->actingAs($this->admin)->post(route('santri.store'), ['mode_wali' => 'pilih'])
            ->assertSessionDoesntHaveErrors(['wali_nama_ibu', 'wali_nama_ayah']);
    }
}
