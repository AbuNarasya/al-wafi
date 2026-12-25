<?php

namespace Tests\Feature\Hrd;

use App\Models\HakAksesModul;
use App\Models\Hrd\GajiKaryawan;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Hrd\TemplatGaji;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** HRD Fase 3 — komponen gaji, templat, gaji karyawan berlaku-mulai (terenkripsi). */
class StrukturGajiTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    private User $ani;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->ani = User::create(['username' => 'ani', 'nama' => 'Ani', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => true, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->ani->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $res = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI, 'sandi_confirmation' => self::SANDI, 'paham' => '1']);
        $this->cookie = $res->getCookie(BrankasHrd::COOKIE)->getValue();
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad Fauzi', 'status' => 'aktif', 'golongan' => 'III/a']);
    }

    private function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    public function test_komponen_contoh_tersedia_dan_bisa_dikelola_dengan_hak_biasa(): void
    {
        $this->assertSame('pendapatan', KomponenGaji::find('GAPOK')->jenis);

        $this->actingAs($this->ani)->get('/hrd/komponen-gaji')->assertOk()->assertSee('Gaji Pokok');
        $this->actingAs($this->ani)->post('/hrd/komponen-gaji', ['kode' => 'TMAKAN', 'nama' => 'Tunjangan Makan', 'jenis' => 'pendapatan',
            'cara_hitung' => 'tetap', 'objek_pph' => 'teratur', 'urutan' => 45, 'kena_pph' => '1', 'aktif' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(KomponenGaji::find('TMAKAN')->kena_pph);
        $this->assertFalse(KomponenGaji::find('TMAKAN')->dasar_bpjs);

        $this->actingAs($this->ani)->post('/hrd/komponen-gaji', ['kode' => 'kecil', 'nama' => 'x', 'jenis' => 'pendapatan',
            'cara_hitung' => 'tetap', 'objek_pph' => 'teratur', 'urutan' => 1])->assertSessionHasErrors('kode');
    }

    public function test_komponen_terpakai_tak_bisa_dihapus_atau_diubah_jenisnya(): void
    {
        GajiService::tetapkan(Karyawan::find('K001'), '2027-01-01', ['POTKOP' => '50000'], null, $this->ani);

        $this->actingAs($this->ani)->delete('/hrd/komponen-gaji/POTKOP')->assertSessionHas('error');
        $this->assertNotNull(KomponenGaji::find('POTKOP'));
        $this->actingAs($this->ani)->put('/hrd/komponen-gaji/POTKOP', ['nama' => 'Koperasi', 'jenis' => 'pendapatan', 'cara_hitung' => 'tetap',
            'objek_pph' => 'teratur', 'urutan' => 1])->assertSessionHasErrors('jenis');
        $this->actingAs($this->ani)->delete('/hrd/komponen-gaji/TKEL')->assertSessionHasNoErrors();
        $this->assertNull(KomponenGaji::find('TKEL'));
    }

    public function test_layar_nominal_gaji_butuh_brankas_terbuka(): void
    {
        $this->flushSession();
        foreach (['/hrd/gaji', '/hrd/gaji/K001', '/hrd/templat-gaji'] as $url) {
            $this->actingAs($this->ani)->get($url)->assertRedirect(route('hrd.brankas.index'));
        }
        $this->actingAs($this->ani)->post('/hrd/gaji/K001', ['berlaku_mulai' => '2027-01-01', 'gaji' => ['GAPOK' => '1']])
            ->assertRedirect(route('hrd.brankas.index'));
        $this->assertSame(0, GajiKaryawan::count());
    }

    public function test_tetapkan_gaji_terenkripsi_berlaku_mulai_dan_riwayat_tak_ditimpa(): void
    {
        $this->terbuka()->post('/hrd/gaji/K001', ['berlaku_mulai' => '2027-01-01', 'keterangan' => 'Awal',
            'gaji' => ['GAPOK' => '3000000', 'TJAB' => '500000', 'POTKOP' => '50000', 'TTRANS' => '']])->assertSessionHasNoErrors();

        $this->assertSame(3, GajiKaryawan::count(), 'komponen kosong yang belum pernah ada tak dicatat');
        $mentah = DB::table('hrd_gaji_karyawan')->pluck('nominal')->implode(' ');
        $this->assertStringNotContainsString('3000000', $mentah);
        $this->assertStringStartsWith('hrd1:', DB::table('hrd_gaji_karyawan')->value('nominal'));

        // Kenaikan per 1 Juli: hanya GAPOK berubah, TJAB dihentikan.
        $this->terbuka()->post('/hrd/gaji/K001', ['berlaku_mulai' => '2027-07-01',
            'gaji' => ['GAPOK' => '3250000', 'TJAB' => '', 'POTKOP' => '50000']])->assertSessionHasNoErrors();
        $this->assertSame(5, GajiKaryawan::count());

        $this->terbuka()->get('/hrd/gaji/K001')->assertOk(); // buka sesi supaya kunci tersedia di service
        $this->app['request']->cookies->set(BrankasHrd::COOKIE, $this->cookie);
        $juni = GajiService::berlaku('K001', \Illuminate\Support\Carbon::parse('2027-06-30'));
        $juli = GajiService::berlaku('K001', \Illuminate\Support\Carbon::parse('2027-07-01'));
        $this->assertSame(['GAPOK' => '3000000', 'POTKOP' => '50000', 'TJAB' => '500000'], array_map(fn ($v) => $v['nominal'], $juni));
        $this->assertSame(['GAPOK' => '3250000', 'POTKOP' => '50000'], array_map(fn ($v) => $v['nominal'], $juli));

        $rekap = GajiService::rekap($juli, KomponenGaji::all()->keyBy('kode'));
        $this->assertSame(['pendapatan' => 3250000, 'potongan' => 50000, 'bersih' => 3200000], $rekap);

        // Riwayat karyawan mencatat perubahan gaji TANPA nominal.
        $r = RiwayatKaryawan::where('kolom', 'gaji:GAPOK')->latest('id')->first();
        $this->assertTrue($r->rahasia);
        $this->assertStringNotContainsString('3250000', (string) $r->nilai_baru);

        $this->terbuka()->get('/hrd/gaji')->assertOk()->assertSee('Ahmad Fauzi');
    }

    public function test_tanggal_sama_menimpa_dan_tanpa_perubahan_tak_mencatat(): void
    {
        $k = Karyawan::find('K001');
        $this->actingAs($this->ani)->withCookie(BrankasHrd::COOKIE, $this->cookie)->get('/hrd/gaji');
        $this->app['request']->cookies->set(BrankasHrd::COOKIE, $this->cookie);

        $this->assertSame(1, GajiService::tetapkan($k, '2027-01-01', ['GAPOK' => '3000000'], null, $this->ani));
        $this->assertSame(0, GajiService::tetapkan($k, '2027-03-01', ['GAPOK' => '3000000'], null, $this->ani));
        $this->assertSame(1, GajiService::tetapkan($k, '2027-01-01', ['GAPOK' => '3100000'], 'salah ketik', $this->ani));
        $this->assertSame(1, GajiKaryawan::count());
        // Komponen tidak tetap tak bisa diatur per karyawan.
        $this->assertSame(0, GajiService::tetapkan($k, '2027-01-01', ['LEMBUR' => '100000'], null, $this->ani));
    }

    public function test_templat_terenkripsi_dan_mengisi_form_tanpa_menghentikan_komponen_lain(): void
    {
        $this->terbuka()->post('/hrd/templat-gaji', ['nama' => 'Guru III/a', 'golongan' => 'III/a', 'aktif' => '1',
            'gaji' => ['GAPOK' => '3500000', 'TJAB' => '']])->assertSessionHasNoErrors();
        $t = TemplatGaji::firstOrFail();
        $this->assertStringStartsWith('hrd1:', DB::table('hrd_templat_gaji_rinci')->value('nominal'));
        $this->assertSame(1, DB::table('hrd_templat_gaji_rinci')->count());

        $this->terbuka()->post('/hrd/gaji/K001', ['berlaku_mulai' => '2020-01-01', 'gaji' => ['POTKOP' => '50000']]);

        // Saran templat golongan sama; memilihnya mengisi GAPOK, POTKOP tetap.
        $this->terbuka()->get('/hrd/gaji/K001')->assertSee('Saran:')->assertSee('Guru III/a');
        $html = $this->terbuka()->get('/hrd/gaji/K001?templat='.$t->id)->assertOk()->getContent();
        $this->assertStringContainsString('name="gaji[GAPOK]" value="3500000"', $html);
        $this->assertStringContainsString('name="gaji[POTKOP]" value="50000"', $html);

        $this->terbuka()->get('/hrd/templat-gaji')->assertOk()->assertSee('3.500.000');
    }

    public function test_rotasi_ikut_mengenkripsi_ulang_gaji_dan_templat(): void
    {
        $this->terbuka()->post('/hrd/gaji/K001', ['berlaku_mulai' => '2027-01-01', 'gaji' => ['GAPOK' => '3000000']]);
        $this->terbuka()->post('/hrd/templat-gaji', ['nama' => 'T', 'aktif' => '1', 'gaji' => ['GAPOK' => '2000000']]);
        $lama = [DB::table('hrd_gaji_karyawan')->value('nominal'), DB::table('hrd_templat_gaji_rinci')->value('nominal')];

        $res = $this->terbuka()->post('/hrd/brankas/rotasi', ['sandi' => self::SANDI, 'paham' => '1'])->assertOk();
        $c = $res->getCookie(BrankasHrd::COOKIE)->getValue();
        $this->assertNotSame($lama, [DB::table('hrd_gaji_karyawan')->value('nominal'), DB::table('hrd_templat_gaji_rinci')->value('nominal')]);
        $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($this->ani)->get('/hrd/gaji/K001')->assertOk()->assertSee('3.000.000');
    }

    public function test_menu_hrd_berisi_layar_gaji(): void
    {
        $urls = collect(\App\Support\Navigation::items())->where('group', 'HRD')->pluck('url')->all();
        foreach (['/hrd/gaji', '/hrd/templat-gaji', '/hrd/komponen-gaji'] as $u) {
            $this->assertContains($u, $urls);
        }
        config(['hrd.aktif' => false]);
        $this->actingAs($this->ani)->get('/hrd/komponen-gaji')->assertNotFound();
    }
}
