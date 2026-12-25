<?php

namespace Tests\Feature;

use App\Models\Jenjang;
use App\Models\Level;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Services\PortalWali\MenuPortal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Menu asrama hanya untuk anak di jenjang BERASRAMA (keputusan user 17 Des 2026): wali yang anaknya hanya SDTQ tidak
 * melihat Kehadiran/Penilaian Asrama, Perizinan, Kegiatan, Laundry; wali dengan kakak/adik SMP–SMA tetap melihatnya,
 * tetapi pilihan anak di halamannya hanya anak berasrama. Absensi tetap ada, tab Asrama hanya untuk anak berasrama.
 */
class AnakBerasramaPortalTest extends TestCase
{
    use RefreshDatabase;

    private Wali $wali;

    private Santri $sd;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Jenjang::create(['kode' => 'J001', 'nama' => 'SDTQ', 'urutan' => 1, 'jumlah_tingkat' => 6, 'berasrama' => false]);
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3, 'tingkat_mulai' => 7]);
        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '0811', 'email_ibu' => 'aminah@contoh.id',
            'nama' => 'Ibu Aminah', 'telepon' => '0811', 'status' => 'aktif']);
        $this->sd = $this->anak('Zaid Kecil', 'J001', 1);
    }

    private function anak(string $nama, string $jenjang, int $tingkat): Santri
    {
        return Santri::create(['no_pendaftaran' => 'A-'.$nama, 'nama' => $nama, 'jenis_kelamin' => 'L', 'kode_jenjang' => $jenjang,
            'tingkat' => $tingkat, 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id]);
    }

    private function sebagaiIbu(): static
    {
        return $this->actingAs($this->wali, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true]);
    }

    private function iseNyala(): void
    {
        config(['services.ise.kunci_baca' => 'rd_uji', 'services.ise.histori' => 'semua', 'services.ise.url' => 'https://ise.contoh/api/all']);
        Http::fake(['*' => Http::response(['success' => true, 'data' => ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'data' => []]])]);
    }

    public function test_keluarga_hanya_sdtq_tidak_melihat_menu_asrama(): void
    {
        $menu = array_keys(MenuPortal::tersedia($this->wali));
        foreach (['kehadiran', 'perizinan', 'perizinan_rutin', 'laundry'] as $k) {
            $this->assertNotContains($k, $menu, "menu {$k} harus tersembunyi untuk SDTQ");
        }
        $this->assertContains('klinik', $menu);
        $this->assertContains('dompet', $menu);

        $this->iseNyala();
        $menu = array_keys(MenuPortal::tersedia($this->wali));
        $this->assertNotContains('penilaian_asrama', $menu);
        $this->assertNotContains('kegiatan', $menu);
        $this->assertContains('absensi', $menu);
        $this->assertContains('akademik', $menu);

        $this->sebagaiIbu()->get(route('portal.menu'))->assertOk()
            ->assertDontSee('Perizinan Insidental')->assertDontSee('Penilaian Asrama')->assertDontSee('>Laundry<', false);
    }

    public function test_kakak_smp_memunculkan_menu_tapi_pilihan_anak_hanya_yang_berasrama(): void
    {
        $smp = $this->anak('Umar Besar', 'J002', 7);

        $menu = array_keys(MenuPortal::tersedia($this->wali));
        foreach (['kehadiran', 'perizinan', 'perizinan_rutin', 'laundry'] as $k) {
            $this->assertContains($k, $menu);
        }

        // Perizinan: anak SDTQ tak bisa dipilih, juga lewat alamat.
        $hanyaSmp = fn ($anak) => collect($anak)->pluck('id')->values()->all() === [$smp->id];
        $this->sebagaiIbu()->get(route('portal.perizinan', ['anak' => $this->sd->id]))->assertOk()
            ->assertViewHas('anak', $hanyaSmp)->assertViewHas('pilih', fn ($p) => $p->id === $smp->id);
        $this->sebagaiIbu()->get(route('portal.perizinan.ajukan'))->assertOk()
            ->assertSee('value="'.$smp->id.'"', false)->assertDontSee('value="'.$this->sd->id.'"', false);

        $this->sebagaiIbu()->get(route('portal.laundry', ['anak' => $this->sd->id]))->assertOk()->assertViewHas('anak', $hanyaSmp);
        $this->sebagaiIbu()->get(route('portal.kehadiran', ['anak' => $this->sd->id]))->assertOk()->assertViewHas('anak', $hanyaSmp);
        $this->sebagaiIbu()->get(route('portal.perizinan_rutin'))->assertOk()->assertViewHas('anak', $hanyaSmp);
    }

    public function test_absensi_tab_asrama_hanya_untuk_anak_berasrama(): void
    {
        $smp = $this->anak('Umar Besar', 'J002', 7);
        $this->iseNyala();

        $this->sebagaiIbu()->get(route('portal.absensi', ['anak' => $this->sd->id, 'tab' => 'asrama']))->assertOk()
            ->assertDontSee('tab=asrama', false);
        $this->sebagaiIbu()->get(route('portal.absensi', ['anak' => $smp->id]))->assertOk()
            ->assertSee('tab=asrama', false);

        // Kegiatan & Penilaian Asrama: anak SDTQ tidak ada di pilihan.
        $this->sebagaiIbu()->get(route('portal.penilaian_asrama', ['anak' => $this->sd->id]))->assertOk()
            ->assertViewHas('anak', fn ($a) => $a->pluck('id')->all() === [$smp->id])->assertViewHas('pilih', fn ($p) => $p->id === $smp->id);
        $this->sebagaiIbu()->get(route('portal.kegiatan'))->assertOk()
            ->assertViewHas('anak', fn ($a) => $a->pluck('id')->all() === [$smp->id]);
    }

    public function test_staf_mengatur_jenjang_berasrama(): void
    {
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Admin', 'max_transaksi' => null]);
        $admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);

        $this->actingAs($admin)->get(route('jenjang.index'))->assertOk()->assertSee('tanpa asrama');
        $this->actingAs($admin)->put(route('jenjang.update', 'J002'), ['nama' => 'SMP', 'jumlah_tingkat' => 3, 'tingkat_mulai' => 7, 'status' => 'aktif'])
            ->assertRedirect(route('jenjang.index'));
        $this->assertFalse(Jenjang::find('J002')->berasrama, 'kotak tak tercentang = tidak berasrama');
        $this->actingAs($admin)->put(route('jenjang.update', 'J001'), ['nama' => 'SDTQ', 'jumlah_tingkat' => 6, 'status' => 'aktif', 'berasrama' => '1']);
        $this->assertTrue(Jenjang::find('J001')->berasrama);
    }
}
