<?php

namespace Tests\Feature;

use App\Models\HakAksesModul;
use App\Models\JenisPakaianLaundry;
use App\Models\Jenjang;
use App\Models\Laundry;
use App\Models\Level;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\LaundryService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Siap Diambil (9 Des 2026): hanya tim PENYERAHAN yang memajukan Selesai → Siap Diambil, dan hanya kantong Siap Diambil
 * yang bisa diserahkan ke santri. Serah terima antar-tim (dokumen STL) dihapus 10 Des 2026 — dilakukan manual.
 */
class SiapDiambilLaundryTest extends TestCase
{
    use RefreshDatabase;

    private User $penerimaan;

    private User $pemeriksa;

    private Santri $ahmad;

    private Santri $aisyah;

    protected function setUp(): void
    {
        parent::setUp();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $petugas = function (string $u, array $modul) {
            $p = User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
            foreach ($modul as $m) {
                HakAksesModul::create(['id_pengguna' => $p->id_pengguna, 'kode_modul' => $m, 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => false, 'menu' => true]);
            }

            return $p;
        };
        // Hak per tahap (1 Des 2026): "terima" = penerimaan + penyerahan ke santri; "periksa" = pemeriksaan + proses.
        $this->penerimaan = $petugas('terima', ['laundry-ikhwan', 'laundry-akhwat', 'laundry-tahap-penerimaan', 'laundry-tahap-penyerahan']);
        $this->pemeriksa = $petugas('periksa', ['laundry-ikhwan', 'laundry-tahap-pemeriksaan', 'laundry-tahap-proses']);
        Akses::lupakan();
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3]);
        $w = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu', 'telepon_ibu' => '0811', 'nama' => 'Ibu', 'telepon' => '0811', 'status' => 'aktif']);
        $buat = fn ($nis, $nama, $jk) => Santri::create(['no_pendaftaran' => "L-{$nis}", 'nis' => $nis, 'id_wali' => $w->id, 'nama' => $nama, 'jenis_kelamin' => $jk,
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);
        $this->ahmad = $buat('3001', 'Ahmad', 'L');
        $this->aisyah = $buat('3002', 'Aisyah', 'P');
    }

    /** Kantong baru diterima (siap diserahkan ke tim pemeriksaan). */
    private function kantong(Santri $s): Laundry
    {
        return (new LaundryService)->terima($s, '3', [], null, 'manual', $this->penerimaan->id_pengguna)->fresh();
    }

    private function periksa(User $u, Laundry $l)
    {
        return $this->actingAs($u)->post(route('laundry.simpan_periksa', $l->id), ['timbangan_sesuai' => 1,
            'item' => [['id_jenis_pakaian' => JenisPakaianLaundry::value('id'), 'jumlah' => 4]]]);
    }

    public function test_siap_diambil_dimajukan_tim_penyerahan(): void
    {
        $a = $this->kantong($this->ahmad);
        $b = $this->kantong($this->ahmad);
        foreach ([$a, $b] as $l) {
            $this->periksa($this->pemeriksa, $l)->assertSessionHasNoErrors();
            $this->actingAs($this->pemeriksa)->post(route("laundry.majukan"), ["dari" => "diperiksa", "id" => [$l->id]]);
            $this->actingAs($this->pemeriksa)->post(route("laundry.majukan"), ["dari" => "diproses", "id" => [$l->id]]);
        }
        $this->assertSame(["selesai", "selesai"], [$a->fresh()->status, $b->fresh()->status]);

        // Tim proses tak bisa memajukan ke Siap Diambil; papannya tanpa tombol itu.
        $this->actingAs($this->pemeriksa)->post(route("laundry.siapkan"), ["dari" => "selesai", "id" => [$a->id]])->assertForbidden();
        $this->actingAs($this->pemeriksa)->get(route("laundry.papan", "ikhwan"))->assertOk()->assertSee("Siap Diambil")->assertDontSee("kantong &rarr; Siap Diambil", false);
        // Tim penyerahan: tombolnya ada.
        $this->actingAs($this->penerimaan)->get(route("laundry.papan", "ikhwan"))->assertSee("kantong &rarr; Siap Diambil", false);

        // Serah terima antar-tim sudah tidak ada (10 Des 2026): tanpa tombol, menu & rute.
        $this->actingAs($this->penerimaan)->get(route("laundry.papan", "ikhwan"))->assertDontSee("serahkan ke tim")->assertDontSee("/laundry/serah-terima");
        $this->actingAs($this->penerimaan)->get("/laundry/serah-terima")->assertNotFound();

        $this->actingAs($this->penerimaan)->post(route("laundry.siapkan"), ["dari" => "selesai", "id" => [$a->id]])->assertSessionHas("status", fn ($m) => str_contains($m, "Siap Diambil"));
        $this->assertSame("siap", $a->fresh()->status);
        $this->actingAs($this->penerimaan)->get(route("laundry.serahkan", ["santri" => $this->ahmad->id]))->assertOk()
            ->assertSee($a->nomor)->assertSee("$b->nomor (Selesai — belum sampai di bagian penyerahan)", false);
    }
}
