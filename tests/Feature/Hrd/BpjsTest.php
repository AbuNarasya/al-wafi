<?php

namespace Tests\Feature\Hrd;

use App\Models\HakAksesModul;
use App\Models\Hrd\AturanBpjs;
use App\Models\Hrd\KepesertaanBpjs;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\Bpjs;
use App\Services\Hrd\GajiService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** HRD Fase 5 — aturan BPJS berlaku-mulai, kepesertaan, hitung iuran, sambungan ke simulasi PPh 21. */
class BpjsTest extends TestCase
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
        // GAPOK & TJAB bertanda Dasar BPJS (contoh awal); TTRANS tidak.
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '10000000', 'TJAB' => '20000000', 'TTRANS' => '1000000'], null, $this->ani);
    }

    private function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    public function test_hitung_iuran_dengan_batas_atas_upah_per_program(): void
    {
        $h = Bpjs::untuk('K001', Carbon::parse('2026-12-31'));

        $this->assertSame(30000000, $h['dasar_upah']);                 // TTRANS bukan dasar BPJS
        $this->assertSame([12000000, 480000, 120000], [$h['program']['kesehatan']['dasar'], $h['program']['kesehatan']['yayasan'], $h['program']['kesehatan']['pegawai']]);
        $this->assertSame([1110000, 600000], [$h['program']['jht']['yayasan'], $h['program']['jht']['pegawai']]);
        $this->assertSame([11086300, 221726, 110863], [$h['program']['jp']['dasar'], $h['program']['jp']['yayasan'], $h['program']['jp']['pegawai']]);
        $this->assertSame(72000, $h['program']['jkk']['yayasan']);
        $this->assertSame(90000, $h['program']['jkm']['yayasan']);
        $this->assertSame(480000 + 72000 + 90000, $h['premi_bruto']);
        $this->assertSame(600000 + 110863, $h['pengurang_neto']);
        $this->assertSame(120000 + 600000 + 110863, $h['potongan_gaji']);
        $this->assertSame(480000 + 1110000 + 221726 + 72000 + 90000, $h['beban_yayasan']);

        // Sebelum Maret 2026 batas upah JP masih yang lama.
        $this->assertSame(10547400, Bpjs::untuk('K001', Carbon::parse('2026-02-28'))['program']['jp']['dasar']);
    }

    public function test_kepesertaan_dan_dasar_upah_pengganti_terenkripsi(): void
    {
        $this->terbuka()->put('/hrd/bpjs/K001', ['ikut' => ['kesehatan', 'jkk', 'jkm'], 'gaji' => ['dasar_upah' => '5000000']])
            ->assertSessionHasNoErrors();

        $mentah = DB::table('hrd_kepesertaan_bpjs')->where('kode_karyawan', 'K001')->value('dasar_upah');
        $this->assertStringStartsWith('hrd1:', $mentah);
        $h = Bpjs::untuk('K001', Carbon::parse('2026-12-31'));
        $this->assertSame(5000000, $h['dasar_upah']);
        $this->assertSame(['kesehatan', 'jkk', 'jkm'], array_keys($h['program']));
        $this->assertSame(50000, $h['potongan_gaji']);
        $this->assertSame(['bpjs_program', 'bpjs_dasar_upah'], RiwayatKaryawan::where('kode_karyawan', 'K001')->where('sumber', 'bpjs')->orderBy('id')->pluck('kolom')->all());

        $this->terbuka()->get('/hrd/bpjs')->assertOk()->assertSee('Ahmad Fauzi');
        $this->terbuka()->get('/hrd/bpjs/K001')->assertOk()->assertSee('dasar upah pengganti');
    }

    public function test_layar_iuran_butuh_brankas_aturan_terbuka_hak_biasa(): void
    {
        $this->actingAs($this->it)->get('/hrd/bpjs')->assertRedirect();
        $this->actingAs($this->it)->get('/hrd/aturan-bpjs')->assertOk()->assertSee('JP (Jaminan Pensiun)')->assertSee('Rp&nbsp;11.086.300', false);

        $this->actingAs($this->it)->post('/hrd/aturan-bpjs', ['program' => 'jkk', 'berlaku_mulai' => '2027-01-01',
            'tarif_yayasan' => '0,54', 'tarif_pegawai' => '0'])->assertSessionHasNoErrors();
        $this->assertSame('0.54', AturanBpjs::where('program', 'jkk')->whereDate('berlaku_mulai', '2027-01-01')->value('tarif_yayasan'));
        $this->assertSame(162000, Bpjs::hitung(30000000, Bpjs::ikut(null), Bpjs::aturan(Carbon::parse('2027-01-31')))['program']['jkk']['yayasan']);
        $this->assertSame(72000, Bpjs::hitung(30000000, Bpjs::ikut(null), Bpjs::aturan(Carbon::parse('2026-12-31')))['program']['jkk']['yayasan']);

        $this->actingAs($this->it)->post('/hrd/aturan-bpjs', ['program' => 'jkk', 'berlaku_mulai' => '2027-01-01',
            'tarif_yayasan' => '0.125', 'tarif_pegawai' => '0'])->assertSessionHasErrors('tarif_yayasan');
    }

    public function test_simulasi_pph21_memakai_bpjs_otomatis(): void
    {
        $res = $this->terbuka()->post('/hrd/pph21', [
            'karyawan' => 'K001', 'tahun' => 2026, 'status_ptkp' => 'TK/0', 'bulan_mulai' => 1, 'bulan_akhir' => 12,
            'masa_terakhir' => '1', 'bpjs' => '1',
        ])->assertOk();
        // Januari: tetap 31 jt + premi Kesehatan/JKK/JKM 642 rb.
        $res->assertSee('Rp&nbsp;31.642.000', false);
        // Iuran JHT+JP pegawai setahun: 12 × 600 rb + 2 × 105.474 (Jan–Feb) + 10 × 110.863.
        $res->assertSee('Rp&nbsp;'.number_format(12 * 600000 + 2 * 105474 + 10 * 110863, 0, ',', '.'), false);
    }

    public function test_tanpa_kepesertaan_tersimpan_dianggap_ikut_semua(): void
    {
        $this->assertNull(KepesertaanBpjs::find('K001'));
        $this->assertCount(5, Bpjs::untuk('K001', Carbon::parse('2026-12-31'))['program']);
    }
}
