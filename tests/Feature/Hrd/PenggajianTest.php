<?php

namespace Tests\Feature\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Hrd\KepesertaanBpjs;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\SlipGaji;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\Penggajian;
use App\Services\Hrd\Pph21;
use App\Services\Modules\PinjamanKaryawanService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** HRD Fase 6a — paket gaji bulanan: karyawan layak, slip (komponen, BPJS, PPh 21, cicilan), isian, masa terakhir. */
class PenggajianTest extends TestCase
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

        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad Fauzi', 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01']);
        Karyawan::create(['kode' => 'K002', 'nama' => 'Nonaktif Lama', 'status' => 'nonaktif', 'tanggal_keluar' => '2025-06-30']);
        Karyawan::create(['kode' => 'K003', 'nama' => 'Baru Februari', 'status' => 'aktif', 'status_ptkp' => 'K/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2026-02-10']);
        Karyawan::create(['kode' => 'K004', 'nama' => 'Keluar Januari', 'status' => 'nonaktif', 'status_ptkp' => 'TK/0', 'tanggal_keluar' => '2026-01-20']);
        // Tanpa BPJS supaya angka PPh mudah diperiksa (BPJS sudah diuji di BpjsTest).
        foreach (['K001', 'K003', 'K004'] as $k) {
            KepesertaanBpjs::create(['kode_karyawan' => $k, 'kesehatan' => false, 'jht' => false, 'jp' => false, 'jkk' => false, 'jkm' => false]);
        }
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '10000000', 'TJAB' => '20000000', 'TTRANS' => '1000000', 'POTKOP' => '100000'], null, $this->ani);
    }

    private function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    private function slip(PaketGaji $p, string $kode): SlipGaji
    {
        return SlipGaji::where('id_paket', $p->id)->where('kode_karyawan', $kode)->firstOrFail();
    }

    public function test_paket_memuat_karyawan_layak_dan_menghitung_slip(): void
    {
        $this->terbuka()->post('/hrd/penggajian', ['periode' => '2026-01'])->assertRedirect();
        $jan = PaketGaji::firstOrFail();

        $this->assertEqualsCanonicalizing(['K001', 'K004'], $jan->slip()->pluck('kode_karyawan')->all());
        $r = $this->slip($jan, 'K001')->dataRincian();
        $pph = Pph21::bulanan(31000000, 'TK/0', Pph21::aturan(Carbon::parse('2026-01-31')))['pph'];
        $this->assertSame([31000000, 100000, $pph], [$r['pendapatan'], $r['potongan'], $r['pph']['pph']]);
        $this->assertSame(31000000 - 100000 - $pph, $r['bersih']);
        $this->assertSame([], $r['peringatan']);
        $this->assertStringStartsWith('hrd1:', DB::table('hrd_slip_gaji')->where('kode_karyawan', 'K001')->value('rincian'));

        // Keluar di bulan itu → masa pajak terakhir; tanpa gaji & bagian → peringatan.
        $k4 = $this->slip($jan, 'K004');
        $this->assertTrue($k4->masa_terakhir);
        $this->assertGreaterThanOrEqual(2, $k4->jumlah_peringatan);

        $feb = Penggajian::buatPaket('2026-02', $this->ani);
        $this->assertEqualsCanonicalizing(['K001', 'K003'], $feb->slip()->pluck('kode_karyawan')->all());

        $this->terbuka()->get('/hrd/penggajian/'.$jan->id)->assertOk()->assertSee('Ahmad Fauzi')->assertSee('Rp&nbsp;31.000.000', false);
        $this->terbuka()->post('/hrd/penggajian', ['periode' => '2026-01'])->assertSessionHas('error');
    }

    public function test_isian_tidak_tetap_dan_cicilan_pinjaman(): void
    {
        CoaGroup::create(['kode_grup' => 'ZZPK', 'nama_grup' => 'PK Uji']);
        CoaDetail::create(['kode_coa' => '1.ZZPK.1', 'nama_coa' => 'Piutang Karyawan', 'kode_grup' => 'ZZPK', 'jenis_saldo' => 'debet']);
        $p = app(PinjamanKaryawanService::class)->create(['kode_karyawan' => 'K001', 'tanggal' => '2025-12-15', 'pokok' => '3000000',
            'kode_coa_piutang' => '1.ZZPK.1', 'termin' => [
                ['nominal' => '1000000', 'jatuh_tempo' => '2026-01-25'], ['nominal' => '1000000', 'jatuh_tempo' => '2026-02-25'],
                ['nominal' => '1000000', 'jatuh_tempo' => '2026-03-25']]], $this->ani->id_pengguna);

        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $feb = Penggajian::buatPaket('2026-02', $this->ani);
        $this->assertSame(1000000, $this->slip($jan, 'K001')->dataRincian()['cicilan'][0]['nominal']);
        // Jan belum disetujui → cicilannya tertahan, Feb hanya menagih termin Feb.
        $this->assertSame(1000000, $this->slip($feb, 'K001')->dataRincian()['cicilan'][0]['nominal']);

        $s = $this->slip($jan, 'K001');
        $this->terbuka()->put("/hrd/penggajian/{$jan->id}/slip/{$s->id}", ['gaji' => [
            'tambahan' => ['LEMBUR' => '500000', 'GAPOK' => '999'], 'cicilan' => [$p->id => '0'],
        ]])->assertSessionHasNoErrors();
        $r = $s->fresh()->dataRincian();
        $pph = Pph21::bulanan(31500000, 'TK/0', Pph21::aturan(Carbon::parse('2026-01-31')))['pph'];
        $this->assertSame([31500000, $pph, 0], [$r['pendapatan'], $r['pph']['pph'], $r['cicilan'][0]['nominal']]);
        $this->assertSame(31500000 - 100000 - $pph, $r['bersih']);
        $this->assertSame(['LEMBUR' => 500000], $s->fresh()->dataIsian()['tambahan']);   // komponen tetap tak bisa diisi di slip

        // Jan ditunda → Feb (dihitung ulang) menagih termin Jan + Feb.
        Penggajian::hitungUlang($feb);
        $this->assertSame(2000000, $this->slip($feb, 'K001')->dataRincian()['cicilan'][0]['nominal']);
    }

    public function test_masa_terakhir_desember_memakai_saldo_awal(): void
    {
        $des = Penggajian::buatPaket('2026-12', $this->ani);
        $s = $this->slip($des, 'K001');
        $this->assertTrue($s->masa_terakhir);
        $this->assertStringContainsString('baru 0 dari 11 bulan', implode(' ', $s->dataRincian()['peringatan']));

        $this->terbuka()->post('/hrd/penggajian/saldo-awal', ['tahun' => 2026, 'bulan' => ['K001' => 11],
            'gaji' => ['K001' => ['bruto' => '341000000', 'pph' => '40000000', 'iuran' => '']]])->assertSessionHasNoErrors();
        Penggajian::hitungUlang($des);

        $r = $this->slip($des, 'K001')->dataRincian();
        $harap = Pph21::masaTerakhir(372000000, 12, 'TK/0', Pph21::aturan(Carbon::parse('2026-12-31')), 0, 0, 40000000);
        $this->assertSame($harap['pph_akhir'], $r['pph']['pph']);
        $this->assertSame([], $r['peringatan']);
        $this->terbuka()->get("/hrd/penggajian/{$des->id}/slip/{$s->id}")->assertOk()->assertSee('Hitungan masa pajak terakhir');
    }

    public function test_paket_bukan_draf_terkunci_dan_layar_butuh_brankas(): void
    {
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $this->actingAs($this->ani)->get('/hrd/penggajian')->assertRedirect();   // tanpa brankas terbuka

        $jan->update(['status' => 'diajukan']);
        $this->terbuka()->post("/hrd/penggajian/{$jan->id}/hitung")->assertSessionHas('error');
        $this->terbuka()->delete("/hrd/penggajian/{$jan->id}")->assertSessionHas('error');
        $this->expectException(AppException::class);
        Penggajian::simpanIsian($this->slip($jan, 'K001'), ['LEMBUR' => '1'], []);
    }

    public function test_hapus_paket_draf_beserta_slip(): void
    {
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $this->terbuka()->delete("/hrd/penggajian/{$jan->id}")->assertRedirect('/hrd/penggajian');
        $this->assertSame(0, SlipGaji::count());
    }
}
