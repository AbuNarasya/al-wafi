<?php

namespace Tests\Feature\Hrd;

use App\Models\Bagian;
use App\Models\HakAksesModul;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\SlipGaji;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\LaporanGaji;
use App\Services\Hrd\Penggajian;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** HRD Fase 8 — slip cetak/PDF & laporan rekap gaji / PPh 21 / BPJS, di balik brankas, setiap unduhan tercatat. */
class LaporanGajiTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    protected User $ani;

    private User $budi;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->ani = User::create(['username' => 'ani', 'nama' => 'Ani HRD', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => true, 'status' => 'aktif'])->fresh();
        $this->budi = User::create(['username' => 'budi', 'nama' => 'Budi Keuangan', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->ani->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        HakAksesModul::create(['id_pengguna' => $this->budi->id_pengguna, 'kode_modul' => 'hrd-persetujuan-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $res = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI, 'sandi_confirmation' => self::SANDI, 'paham' => '1']);
        $this->cookie = $res->getCookie(BrankasHrd::COOKIE)->getValue();

        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        foreach (['K001' => ['Ahmad Fauzi', '10000000'], 'K002' => ['Siti Aminah', '6000000']] as $kode => [$nama, $gapok]) {
            Karyawan::create(['kode' => $kode, 'nama' => $nama, 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01']);
            GajiService::tetapkan(Karyawan::find($kode), '2026-01-01', ['GAPOK' => $gapok, 'POTKOP' => '100000'], null, $this->ani);
        }
        KaryawanRahasia::create(['kode_karyawan' => 'K001', 'npwp' => '01.234.567.8-901.000', 'nama_bank' => 'BSI', 'no_rekening' => '7123456789']);
    }

    protected function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    public function test_slip_cetak_satu_dan_semua_serta_pdf_tercatat(): void
    {
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $s = SlipGaji::where('kode_karyawan', 'K001')->firstOrFail();
        $bersih = $s->dataRincian()['bersih'];

        $html = $this->terbuka()->get("/hrd/penggajian/{$paket->id}/cetak?slip={$s->id}")->assertOk()->getContent();
        $this->assertStringContainsString('Ahmad Fauzi', $html);
        $this->assertStringNotContainsString('Siti Aminah', $html);
        $this->assertStringContainsString('Rp '.number_format($bersih, 0, ',', '.'), $html);
        $this->assertStringContainsString('DRAF', $html);                // paket belum disetujui
        $this->assertStringContainsString('••••6789', $html);            // nomor rekening disamarkan
        $this->assertStringNotContainsString('7123456789', $html);

        $semua = $this->terbuka()->get("/hrd/penggajian/{$paket->id}/cetak")->assertOk()->getContent();
        $this->assertStringContainsString('Siti Aminah', $semua);
        $this->assertSame(2, substr_count($semua, 'class="slip"'));

        $pdf = $this->terbuka()->get("/hrd/penggajian/{$paket->id}/cetak?slip={$s->id}&pdf=1")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $log = LogAkses::where('kejadian', 'unduh')->orderBy('id')->pluck('keterangan')->all();
        $this->assertCount(3, $log);
        $this->assertStringContainsString('Ahmad Fauzi', $log[0]);
        $this->assertStringContainsString('2 karyawan', $log[1]);
        $this->assertStringStartsWith('PDF', $log[2]);
    }

    public function test_laporan_rekap_pph21_bpjs_konsisten_dengan_slip(): void
    {
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $paket->update(['status' => 'disetujui']);
        $slip = SlipGaji::all()->keyBy('kode_karyawan');

        $rekap = LaporanGaji::rekapGaji($paket);
        $this->assertCount(2, $rekap['baris']);
        $this->assertCount(1, $rekap['ringkas']);
        $this->assertSame(2, $rekap['ringkas'][0]['Karyawan']);
        $this->assertSame($slip->sum(fn ($s) => $s->dataRincian()['bersih']), $rekap['ringkas'][0]['Gaji Bersih']);

        $pph = LaporanGaji::rekapPph21(2026);
        $this->assertCount(2, $pph['baris']);
        $ahmad = collect($pph['ringkas'])->firstWhere('Kode', 'K001');
        $this->assertSame('01.234.567.8-901.000', $ahmad['NPWP']);
        $this->assertSame($slip['K001']->dataRincian()['pph']['pph'], $ahmad['PPh 21']);
        $paket->update(['status' => 'draf']);
        $this->assertCount(0, LaporanGaji::rekapPph21(2026)['baris']);          // draf tak ikut, kecuali diminta
        $this->assertCount(2, LaporanGaji::rekapPph21(2026, true)['baris']);

        $bpjs = LaporanGaji::rekapBpjs($paket);
        $this->assertSame($slip->sum(fn ($s) => $s->dataRincian()['bpjs']['potongan_gaji']), array_sum(array_column($bpjs['baris'], 'Total pegawai')));
        $this->assertSame(array_sum(array_column($bpjs['ringkas'], 'Pegawai')), array_sum(array_column($bpjs['baris'], 'Total pegawai')));
    }

    public function test_layar_dan_unduhan_laporan_tercatat(): void
    {
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $this->terbuka()->get('/hrd/laporan-gaji?paket='.$paket->id)->assertOk()->assertSee('Ahmad Fauzi')->assertSee('belum disetujui');
        $this->terbuka()->get('/hrd/laporan-gaji/pph21?tahun=2026&semua=1')->assertOk()->assertSee('01.234.567.8-901.000');
        $this->terbuka()->get('/hrd/laporan-gaji/bpjs?paket='.$paket->id)->assertOk()->assertSee('Per program');

        $this->terbuka()->get('/hrd/laporan-gaji?paket='.$paket->id.'&format=csv')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->terbuka()->get('/hrd/laporan-gaji?paket='.$paket->id.'&format=xlsx&bagian=ringkas')->assertOk();
        $this->terbuka()->get('/hrd/laporan-gaji?paket='.$paket->id.'&format=csv&kolom=daftar')->assertOk();   // pemilih kolom: tak dicatat
        $log = LogAkses::where('kejadian', 'unduh')->pluck('keterangan')->all();
        $this->assertCount(2, $log);
        $this->assertStringContainsString('(ringkasan)', $log[1]);
    }

    public function test_tanpa_brankas_atau_hak_ditolak(): void
    {
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        // Keuangan (hak persetujuan saja) tak bisa membuka slip maupun laporan per orang.
        $this->actingAs($this->budi)->get('/hrd/laporan-gaji')->assertRedirect()->assertDontSee('Ahmad');
        $this->actingAs($this->budi)->get("/hrd/penggajian/{$paket->id}/cetak")->assertRedirect()->assertDontSee('Ahmad');
        // HRD tanpa brankas terbuka → diarahkan membuka brankas.
        $this->actingAs($this->ani)->get('/hrd/laporan-gaji')->assertRedirect();
        $this->assertSame(0, LogAkses::where('kejadian', 'unduh')->count());
    }
}
