<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\Gelombang;
use App\Models\JalurPendaftaran;
use App\Models\Jenjang;
use App\Models\Level;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\TarifBiaya;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\JalurPendaftaranService;
use App\Services\Modules\JenisBiayaService;
use App\Services\Modules\SantriService;
use App\Services\Modules\SuratPernyataanService;
use App\Services\Modules\TarifService;
use App\Services\PortalWali\PendaftaranPortal;
use App\Services\PortalWali\SaklarPendaftaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** 30 Des 2026: tarif pindahan per kelas, dan pendaftaran pindahan tanpa gelombang di SANAD Wali. */
class PindahanPerKelasTest extends TestCase
{
    use RefreshDatabase;

    private const TA = '2026/2027';      // berjalan

    private const TA_DEPAN = '2027/2028'; // yang sedang direkrut

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-30 10:00:00');
        Notification::fake();
        SaklarPendaftaran::atur(true, null);

        CoaGroup::create(['kode_grup' => 'ZZPK', 'nama_grup' => 'Pindahan']);
        CoaDetail::create(['kode_coa' => '4.ZZPK.1', 'nama_coa' => 'Pendapatan', 'kode_grup' => 'ZZPK', 'jenis_saldo' => 'kredit']);
        BusinessUnit::create(['kode_unit' => 'ZZPKU', 'nama_unit' => 'Unit']);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'zzpk_adm', 'nama' => 'Admin', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);
        TahunAjaran::create(['kode' => self::TA, 'status' => 'aktif']);
        TahunAjaran::create(['kode' => self::TA_DEPAN, 'status' => 'aktif', 'default_pendaftaran' => true]);
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3, 'tingkat_mulai' => 7]);
        JalurPendaftaran::create(['kode' => '001', 'nama' => 'Reguler', 'tampil_di_portal' => true]);
        JalurPendaftaran::create(['kode' => '002', 'nama' => 'Pindahan', 'tampil_di_portal' => true, 'pindahan' => true]);
        foreach (['registrasi', 'uang_pangkal', 'perlengkapan'] as $p) {
            (new JenisBiayaService)->create(['kode' => 'B-'.$p, 'nama' => $p, 'tipe' => $p, 'kode_jenjang' => 'J002',
                'kode_coa_pendapatan' => '4.ZZPK.1', 'kode_unit' => 'ZZPKU',
                'kode_coa_piutang' => $p === 'registrasi' ? null : '4.ZZPK.1']);
        }
    }

    private function isiTarif(): void
    {
        $this->actingAs($this->admin)->put(route('tarif.simpan'), ['tahun_ajaran' => self::TA, 'kode_jenjang' => 'J002', 'sel' => [
            '001' => ['registrasi' => ['nominal' => '1000000'], 'uang_pangkal' => ['nominal' => '50000000'], 'perlengkapan' => ['nominal' => '13000000']],
            '002' => ['registrasi' => ['nominal' => '1000000'],
                'uang_pangkal' => ['kelas' => [7 => ['nominal' => '50000000'], 8 => ['nominal' => '35000000'], 9 => ['nominal' => '']]],
                'perlengkapan' => ['kelas' => [7 => ['nominal' => '13000000'], 8 => ['nominal' => '10000000'], 9 => ['bebas' => '1']]]],
        ]])->assertSessionHas('status');
    }

    private function cari(string $perilaku, string $jalur, ?int $kelas): array
    {
        return (new TarifService)->cari($perilaku, self::TA, 'J002', $jalur, $kelas);
    }

    public function test_tarif_pindahan_diisi_dan_dicari_per_kelas(): void
    {
        $this->isiTarif();

        $this->assertEquals(50000000, $this->cari('uang_pangkal', '002', 7)['nominal']);
        $this->assertEquals(35000000, $this->cari('uang_pangkal', '002', 8)['nominal']);
        $this->assertSame('kosong', $this->cari('uang_pangkal', '002', 9)['status'], 'kelas kosong tak meminjam kelas lain');
        $this->assertStringContainsString('tingkat 9', $this->cari('uang_pangkal', '002', 9)['label']);
        $this->assertSame('bebas', $this->cari('perlengkapan', '002', 9)['status']);
        $this->assertSame('kosong', $this->cari('uang_pangkal', '002', null)['status']);
        // Jalur lain & registrasi tetap satu angka.
        $this->assertEquals(50000000, $this->cari('uang_pangkal', '001', 9)['nominal']);
        $this->assertEquals(1000000, $this->cari('registrasi', '002', 8)['nominal']);

        $this->get(route('tarif.index', ['ta' => self::TA, 'jenjang' => 'J002']))->assertOk()
            ->assertSee('per kelas yang dimasuki')->assertSee('sel[002][uang_pangkal][kelas][8][nominal]', false)
            ->assertDontSee('sel[001][uang_pangkal][kelas]', false)->assertDontSee('sel[002][registrasi][kelas]', false);
    }

    public function test_kelas_di_luar_jenjang_ditolak(): void
    {
        $this->expectException(AppException::class);
        (new TarifService)->simpan(self::TA, 'J002', ['002' => ['uang_pangkal' => ['kelas' => [10 => ['nominal' => '1']]]]]);
    }

    public function test_layar_calon_dan_penagihan_memakai_tarif_kelasnya(): void
    {
        $this->isiTarif();
        $calon = function (int $kelas, string $nama) {
            $wali = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => "Bapak {$nama}", 'nama' => "Bapak {$nama}", 'telepon' => '0812'.$kelas, 'status' => 'aktif']);
            $s = (new SantriService)->create(['id_wali' => $wali->id, 'nama' => $nama, 'jenis_kelamin' => 'L', 'kode_jenjang' => 'J002',
                'tingkat' => $kelas, 'tahun_ajaran' => self::TA, 'jalur' => '002', 'gelombang' => null]);
            $s->update(['status' => 'diterima']);

            return $s;
        };
        $delapan = $calon(8, 'Umar');
        $this->actingAs($this->admin)->get(route('santri.show', $delapan->id))->assertOk()->assertSee('35000000');
        $hasil = (new SantriService)->tagihkanUangPangkal($delapan->id, ['nominal' => '35000000', 'nominal_perlengkapan' => '10000000']);
        $this->assertEquals(35000000, $hasil['uang_pangkal']->nominal);

        // Kelas 9 belum bertarif uang pangkal → berhenti dengan pesan, bukan memakai angka kelas 8.
        $this->expectExceptionMessage('tingkat 9');
        (new SantriService)->tagihkanUangPangkal($calon(9, 'Ali')->id, ['nominal' => '35000000']);
    }

    public function test_tanda_pindahan_berubah_tarif_ikut_menyesuaikan(): void
    {
        $this->isiTarif();
        $svc = new JalurPendaftaranService;

        $svc->update('001', ['pindahan' => true]);
        $this->assertEquals([7, 8, 9], TarifBiaya::where('kode_jalur', '001')->where('perilaku', 'uang_pangkal')->orderBy('tingkat')->pluck('tingkat')->all());
        $this->assertEquals(50000000, $this->cari('uang_pangkal', '001', 9)['nominal']);

        $svc->update('001', ['pindahan' => false]);
        $this->assertEquals(50000000, $this->cari('uang_pangkal', '001', 9)['nominal'], 'semua kelas sama → disatukan lagi');
        $this->assertSame(1, TarifBiaya::where('kode_jalur', '001')->where('perilaku', 'uang_pangkal')->count());

        $svc->update('002', ['pindahan' => false]);
        $this->assertSame('kosong', $this->cari('uang_pangkal', '002', 8)['status'], 'angka berbeda tak ditebak');
        $svc->update('002', ['pindahan' => true]);
        $this->assertEquals(35000000, $this->cari('uang_pangkal', '002', 8)['nominal'], 'angka lama tidak hilang');
    }

    public function test_migrasi_menyebar_satu_angka_ke_semua_kelas(): void
    {
        foreach ([['002', 'uang_pangkal'], ['002', 'perlengkapan'], ['002', 'registrasi'], ['001', 'uang_pangkal']] as [$jalur, $p]) {
            DB::table('tarif_biaya')->insert(['tahun_ajaran' => self::TA, 'kode_jenjang' => 'J002', 'kode_jalur' => $jalur, 'perilaku' => $p, 'nominal' => 5000000, 'bebas' => false]);
        }
        $migrasi = require database_path('migrations/2025_01_10_000160_tarif_pindahan_per_kelas.php');
        $migrasi->up();

        foreach ([7, 8, 9] as $k) {
            $this->assertEquals(5000000, $this->cari('uang_pangkal', '002', $k)['nominal']);
            $this->assertEquals(5000000, $this->cari('perlengkapan', '002', $k)['nominal']);
        }
        $this->assertSame(8, TarifBiaya::count(), '3 kelas × 2 + registrasi + reguler');
        $migrasi->down();
        $this->assertSame(4, TarifBiaya::whereNull('tingkat')->count());
        $this->assertSame(4, TarifBiaya::count());
    }

    private function daftarPortal(array $ubah = [])
    {
        $wali = Wali::firstOrCreate(['email_ayah' => 'hasan@contoh.id'], ['kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Hasan',
            'telepon_ayah' => '081211110000', 'nama_ibu' => 'Ibu Hasanah', 'nama' => 'Bapak Hasan', 'telepon' => '081211110000', 'status' => 'aktif']);
        $surat = SuratPernyataanService::aktif('smp_sma') ?? (new SuratPernyataanService)->create(['jenis' => 'smp_sma', 'judul' => 'Surat',
            'isi' => 'Ketentuan.', 'berlaku_mulai' => '2026-12-01'], $this->admin->id_pengguna);
        $this->actingAs($wali, 'wali')->withSession(['portal.peran' => 'ayah', 'portal.punya_sandi' => true]);

        return $this->post(route('portal.daftar'), $ubah + ['tahun_ajaran' => self::TA, 'gelombang' => '-', 'setuju' => '1',
            'versi_surat' => $surat->versi, 'sidik_surat' => PendaftaranPortal::sidikSurat($surat),
            'nama' => 'Zaid', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'J002', 'tingkat' => 8, 'jalur' => '002']);
    }

    public function test_pindahan_mendaftar_di_portal_tanpa_gelombang(): void
    {
        $this->isiTarif();
        $this->daftarPortal()->assertSessionMissing('error');

        $santri = Santri::firstOrFail();
        $this->assertSame([null, '002', self::TA, 8], [$santri->gelombang, $santri->jalur, $santri->tahun_ajaran, (int) $santri->tingkat]);
        $this->get(route('portal.daftar'))->assertOk()->assertSee('Tanpa gelombang (pindahan)');
    }

    public function test_tanpa_gelombang_ditolak_untuk_jalur_lain_dan_tahun_depan(): void
    {
        $this->isiTarif();
        $this->daftarPortal(['jalur' => '001'])->assertSessionHas('error');
        $this->daftarPortal(['tahun_ajaran' => self::TA_DEPAN])->assertSessionHas('error');
        $this->assertSame(0, Santri::count());
    }

    public function test_tanpa_jalur_pindahan_di_portal_pilihannya_tidak_ada(): void
    {
        $this->assertCount(1, (new PendaftaranPortal)->pilihan()['gelombang']);
        JalurPendaftaran::find('002')->update(['tampil_di_portal' => false]);
        $this->assertSame([], (new PendaftaranPortal)->pilihan()['gelombang']);
        $this->assertSame(0, Gelombang::count());
    }
}
