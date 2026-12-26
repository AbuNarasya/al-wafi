<?php

namespace Tests\Feature\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\PesertaLaundry;
use App\Models\HakAksesModul;
use App\Models\JenisPakaianLaundry;
use App\Models\Karyawan;
use App\Models\Laundry;
use App\Models\Level;
use App\Models\Santri;
use App\Models\TagihanLaundry;
use App\Models\TagihanSantri;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\LaundryService;
use App\Services\Modules\TagihanLaundryService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** HRD Lanjutan tahap C — karyawan yang tinggal di asrama memakai alur laundry yang sama; kelebihannya ke potongan gaji. */
class LaundryKaryawanTest extends TestCase
{
    use RefreshDatabase;

    private User $petugas;

    private Karyawan $k;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Carbon::setTestNow('2026-10-10 09:00:00');
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->petugas = User::create(['username' => 'ldr', 'nama' => 'Petugas', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        foreach (['laundry-ikhwan', 'laundry-tagihan', 'laundry-master', 'laundry-tahap-penerimaan', 'laundry-tahap-pemeriksaan', 'laundry-tahap-proses', 'laundry-tahap-penyerahan'] as $m) {
            HakAksesModul::create(['id_pengguna' => $this->petugas->id_pengguna, 'kode_modul' => $m, 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        }
        Akses::lupakan();
        DB::table('pengaturan_laundry')->where('id', 1)->update(['tarif_per_kg' => 7000]);
        $this->k = Karyawan::create(['kode' => 'K001', 'nama' => 'Ustadz Umar', 'jenis_kelamin' => 'L', 'status' => 'aktif', 'tanggal_masuk' => '2020-01-01']);
        $this->actingAs($this->petugas);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(): array
    {
        return [['id_jenis_pakaian' => JenisPakaianLaundry::value('id'), 'jumlah' => 3]];
    }

    private function setor(string $kg, bool $periksa = true): Laundry
    {
        $svc = new LaundryService;
        $l = $svc->terima($this->k, $kg, $this->item(), null, 'manual', $this->petugas->id_pengguna);

        return $periksa ? $svc->periksa($l, $kg, $this->item(), null, $this->petugas->id_pengguna) : $l;
    }

    private function peserta(array $isi = []): void
    {
        PesertaLaundry::updateOrCreate(['kode_karyawan' => 'K001'], $isi + ['aktif' => true]);
    }

    public function test_peserta_didaftarkan_dicari_lalu_melewati_alur_sampai_diserahkan(): void
    {
        $this->get(route('laundry.terima', ['cari' => 'umar']))->assertOk()->assertDontSee('Ustadz Umar');   // belum terdaftar
        try {
            $this->setor('5');
            $this->fail('Bukan peserta tak boleh menyetor.');
        } catch (AppException $e) {
            $this->assertSame(422, $e->status);
        }
        $this->post(route('laundry.pengaturan.karyawan'), ['kode_karyawan' => 'K001', 'kuota' => 'bawaan'])->assertSessionHas('status');
        $this->get(route('laundry.pengaturan'))->assertOk()->assertSee('Ustadz Umar');
        $this->get(route('laundry.terima', ['cari' => 'umar']))->assertOk()->assertSee('karyawan=K001', false);
        $this->get(route('laundry.terima', ['karyawan' => 'K001']))->assertOk()->assertSee('name="karyawan" value="K001"', false);
        $this->post(route('laundry.simpan_terima'), ['karyawan' => 'K001', 'berat' => '5', 'item' => $this->item()])->assertSessionHasNoErrors();

        $l = Laundry::sole();
        $this->assertSame(['K001', null], [$l->kode_karyawan, $l->id_santri]);
        foreach ([route('laundry.show', $l->id), route('laundry.pemeriksaan'), route('laundry.periksa', $l->id), route('laundry.papan', 'ikhwan'), route('laundry.riwayat')] as $url) {
            $this->get($url)->assertOk()->assertSee('Ustadz Umar');
        }
        $svc = new LaundryService;
        $svc->periksa($l, '5', $this->item(), null, $this->petugas->id_pengguna);
        while (isset(Laundry::MAJU[$l->fresh()->status])) {
            $this->assertNotEmpty($svc->majukan([$l->id], $l->fresh()->status, $this->petugas->id_pengguna));
        }
        $this->get(route('laundry.serahkan', ['karyawan' => 'K001']))->assertOk()->assertSee($l->nomor);
        $it = $l->item()->first();
        $svc->serahkan($this->k, [$l->id], [$it->id => 3], null, 'manual', $this->petugas->id_pengguna);
        $this->assertSame('diserahkan', $l->fresh()->status);
    }

    public function test_kelebihan_karyawan_ke_potongan_gaji_bukan_tagihan_santri(): void
    {
        $this->peserta();
        DB::table('pengaturan_laundry')->where('id', 1)->update(['kuota_karyawan_kg' => 10, 'tarif_karyawan_per_kg' => 5000]);
        $this->setor('14');
        $belum = $this->setor('2', periksa: false);
        $svc = new TagihanLaundryService;
        $this->assertSame(['10.00', '16.00', '6.00', '30000.00'], array_values(array_intersect_key($svc->ringkas($this->k), array_flip(['kuota', 'terpakai', 'lebih', 'perkiraan']))));
        $this->get(route('laundry.tagihan', ['periode' => '2026-10']))->assertOk()->assertSee('Ustadz Umar');

        Carbon::setTestNow('2026-11-02 08:00:00');
        $this->assertSame(1, $svc->susunDraf('2026-10')['draf']);
        $h = $svc->terbitkan('2026-10', $this->petugas->id_pengguna);
        $this->assertSame([0, 1], [$h['karyawan'], $h['ditunda']]);   // satu kantong belum diperiksa
        (new LaundryService)->periksa($belum, '2', $this->item(), null, $this->petugas->id_pengguna);
        $svc->susunDraf('2026-10');
        $this->assertSame(1, $svc->terbitkan('2026-10', $this->petugas->id_pengguna)['karyawan']);
        $t = TagihanLaundry::sole();
        $this->assertSame(['terbit', '30000.00', null, 'K001'], [$t->status, (string) $t->nominal, $t->id_tagihan, $t->kode_karyawan]);
        $this->assertSame(0, TagihanSantri::count());
        $this->assertTrue($svc->terkunci($this->k, '2026-10'));
        $this->get(route('laundry.show', $belum->id))->assertOk()->assertSee('diteruskan ke potongan gaji');
        $this->get(route('laundry.tagihan', ['periode' => '2026-10']))->assertOk()->assertSee('Ke potongan gaji');

        // Masih bisa ditarik selama belum ikut paket gaji.
        $svc->kecualikan($t, 'Cucian asrama', $this->petugas->id_pengguna);
        $this->assertSame('dikecualikan', $t->fresh()->status);
    }

    public function test_kuota_pribadi_dan_tanpa_batas(): void
    {
        $svc = new TagihanLaundryService;
        $this->peserta(['kuota_kg' => 4]);
        $this->setor('5');
        $r = $svc->ringkas($this->k);
        $this->assertSame(['4.00', '1.00', '7000.00'], [$r['kuota'], $r['lebih'], $r['perkiraan']]);   // tarif kosong = tarif santri
        $this->peserta(['tanpa_batas' => true, 'kuota_kg' => null]);
        $this->assertNull($svc->ringkas($this->k)['kuota']);
        Carbon::setTestNow('2026-11-02 08:00:00');
        $this->assertSame(0, $svc->susunDraf('2026-10')['draf']);
    }

    public function test_saklar_mati_menyembunyikan_dan_kantong_tak_bisa_pindah_ke_santri(): void
    {
        $this->peserta();
        $l = $this->setor('3', periksa: false);
        $w = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu', 'telepon_ibu' => '0811', 'nama' => 'Ibu', 'telepon' => '0811', 'status' => 'aktif']);
        \App\Models\TahunAjaran::create(['kode' => '2026/2027', 'status' => 'aktif']);
        \App\Models\Jenjang::create(['kode' => 'J1', 'nama' => 'SMP', 'urutan' => 1, 'jumlah_tingkat' => 3]);
        $s = Santri::create(['kode_jenjang' => 'J1', 'tingkat' => 1, 'no_pendaftaran' => 'L-1', 'nis' => '1001', 'id_wali' => $w->id, 'nama' => 'Ahmad', 'jenis_kelamin' => 'L', 'status' => 'aktif', 'tahun_ajaran' => '2026/2027']);
        try {
            (new LaundryService)->pindahSantri($l, $s->id, 'x', $this->petugas->id_pengguna);
            $this->fail('Kantong karyawan tak boleh pindah ke santri.');
        } catch (AppException $e) {
            $this->assertSame(422, $e->status);
        }
        config(['hrd.aktif' => false]);
        $this->get(route('laundry.terima', ['cari' => 'umar']))->assertOk()->assertDontSee('karyawan=K001', false);
        $this->get(route('laundry.pengaturan'))->assertOk()->assertDontSee('Karyawan peserta laundry');
        $this->post(route('laundry.pengaturan.karyawan'), ['kode_karyawan' => 'K001', 'kuota' => 'bawaan'])->assertNotFound();
    }
}
