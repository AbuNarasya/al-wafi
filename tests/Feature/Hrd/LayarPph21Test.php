<?php

namespace Tests\Feature\Hrd;

use App\Models\HakAksesModul;
use App\Models\Hrd\AturanPph21;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** HRD Fase 4 — layar Aturan Pajak (terbuka, hak biasa) & Simulasi PPh 21 (balik brankas). */
class LayarPph21Test extends TestCase
{
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    private User $ani;

    private User $it;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->ani = User::create(['username' => 'ani', 'nama' => 'Ani', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => true, 'status' => 'aktif'])->fresh();
        $this->it = User::create(['username' => 'it', 'nama' => 'Staf IT', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->ani->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        HakAksesModul::create(['id_pengguna' => $this->it->id_pengguna, 'kode_modul' => 'hrd-aturan-pajak', 'lihat' => true,
            'buat' => true, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $res = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI, 'sandi_confirmation' => self::SANDI, 'paham' => '1']);
        $this->cookie = $res->getCookie(BrankasHrd::COOKIE)->getValue();
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad Fauzi', 'status' => 'aktif', 'status_ptkp' => 'TK/0']);
    }

    private function aturanTeks(): array
    {
        $a = AturanPph21::first();
        $teks = fn ($t) => \App\Http\Controllers\Hrd\AturanPajakController::teks($t);

        return [
            'berlaku_mulai' => '2027-01-01', 'ptkp_dasar' => '60000000', 'ptkp_kawin' => '4500000', 'ptkp_tanggungan' => '4500000',
            'maks_tanggungan' => 3, 'biaya_jabatan_persen' => '5', 'biaya_jabatan_maks_bulan' => '500000',
            'lapisan_pasal17' => $teks($a->lapisan_pasal17),
            'ter' => collect($a->ter)->map($teks)->all(),
        ];
    }

    public function test_aturan_pajak_terbuka_untuk_hak_biasa_tanpa_brankas(): void
    {
        $this->actingAs($this->it)->get('/hrd/aturan-pajak')->assertOk()
            ->assertSee('TER bulanan kategori A')->assertSee('Rp 1.400.000.000', false);
        $this->actingAs($this->it)->get('/hrd/aturan-pajak/create')->assertOk();

        $this->actingAs($this->it)->post('/hrd/aturan-pajak', $this->aturanTeks())->assertSessionHasNoErrors();
        $baru = AturanPph21::whereDate('berlaku_mulai', '2027-01-01')->first();
        $this->assertSame(60000000, $baru->ptkp_dasar);
        $this->assertSame(AturanPph21::whereDate('berlaku_mulai', '2024-01-01')->first()->ter, $baru->ter);
        $this->assertSame($this->it->id_pengguna, $baru->diubah_oleh);
    }

    public function test_tabel_bertingkat_yang_salah_ditolak(): void
    {
        $d = $this->aturanTeks();
        $d['ter']['A'] = "5400000 0\n5000000 0.25\n- 34";
        $this->actingAs($this->it)->post('/hrd/aturan-pajak', $d)->assertSessionHasErrors('ter.A');

        $d = $this->aturanTeks();
        $d['lapisan_pasal17'] = "60000000 5\n250000000 15";
        $this->actingAs($this->it)->post('/hrd/aturan-pajak', $d)->assertSessionHasErrors('lapisan_pasal17');

        $d = $this->aturanTeks();
        $d['ter']['B'] = "6200000 0,125\n- 34";
        $this->actingAs($this->it)->post('/hrd/aturan-pajak', $d)->assertSessionHasErrors('ter.B');
        $this->assertSame(1, AturanPph21::count());
    }

    public function test_simulasi_butuh_brankas_dan_tak_terbuka_untuk_it(): void
    {
        $this->actingAs($this->it)->get('/hrd/pph21')->assertRedirect();
        $this->actingAs($this->it)->post('/hrd/pph21', ['karyawan' => 'K001'])->assertRedirect();
        $this->flushSession();
        $this->actingAs($this->ani)->get('/hrd/pph21')->assertRedirect();
    }

    public function test_simulasi_memakai_gaji_tetap_dan_hasilnya_sama_dengan_contoh_pmk(): void
    {
        // Tuan B PMK 168/2023: mulai September, 15,5 jt/bulan, iuran pensiun 100 rb, TK/0.
        GajiService::tetapkan(Karyawan::find('K001'), '2024-09-01', ['GAPOK' => '15500000'], null, $this->ani);

        $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani)
            ->get('/hrd/pph21?karyawan=K001&tahun=2024')->assertOk()->assertSee('Rp&nbsp;15.500.000', false);

        $res = $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani)->post('/hrd/pph21', [
            'karyawan' => 'K001', 'tahun' => 2024, 'status_ptkp' => 'TK/0', 'bulan_mulai' => 9, 'bulan_akhir' => 12,
            'masa_terakhir' => '1', 'gaji' => ['iuran' => '100000'],
        ])->assertOk();
        $res->assertSee('Rp&nbsp;1.085.000', false)->assertSee('Rp&nbsp;5.600.000', false)->assertSee('Rp&nbsp;2.975.000', false)->assertSee('Lebih dipotong');
    }
}
