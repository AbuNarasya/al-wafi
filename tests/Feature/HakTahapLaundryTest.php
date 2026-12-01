<?php

namespace Tests\Feature;

use App\Models\HakAksesModul;
use App\Models\Jenjang;
use App\Models\Laundry;
use App\Models\Level;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\LaundryService;
use App\Support\Akses;
use App\Support\TahapLaundry;
use App\Support\TugasPersetujuan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Hak per TAHAP laundry (keputusan user 1 Des 2026): penerimaan · pemeriksaan · proses · penyerahan dikerjakan tim
 * berbeda. Hak tahap menyertai hak bagian (ikhwan/akhwat); tanpa hak tahapnya, tombol & menu tersembunyi dan rutenya 403.
 */
class HakTahapLaundryTest extends TestCase
{
    use RefreshDatabase;

    private Santri $ahmad;

    protected function setUp(): void
    {
        parent::setUp();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3]);
        $w = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu', 'telepon_ibu' => '0811', 'nama' => 'Ibu', 'telepon' => '0811', 'status' => 'aktif']);
        $this->ahmad = Santri::create(['no_pendaftaran' => 'L-4001', 'nis' => '4001', 'id_wali' => $w->id, 'nama' => 'Ahmad', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);
    }

    /** Petugas bagian ikhwan (semua centang) dengan tahap tertentu saja. */
    private function petugas(string $u, array $tahap): User
    {
        $p = User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $p->id_pengguna, 'kode_modul' => 'laundry-ikhwan', 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        foreach ($tahap as $t) {
            HakAksesModul::create(['id_pengguna' => $p->id_pengguna, 'kode_modul' => TahapLaundry::modul($t), 'lihat' => true, 'menu' => true]);
        }
        Akses::lupakan();

        return $p;
    }

    public function test_petugas_hanya_membuka_tahapnya_sendiri(): void
    {
        $terima = $this->petugas('terima', ['penerimaan']);
        $periksa = $this->petugas('periksa', ['pemeriksaan']);
        $l = (new LaundryService)->terima($this->ahmad, '3', [], null, 'manual', $terima->id_pengguna);

        // Penerimaan: terima boleh; pemeriksaan, proses, penyerahan ditolak.
        $this->actingAs($terima)->get(route('laundry.terima'))->assertOk();
        $this->actingAs($terima)->get(route('laundry.pemeriksaan'))->assertForbidden();
        $this->actingAs($terima)->get(route('laundry.periksa', $l->id))->assertForbidden();
        $this->actingAs($terima)->post(route('laundry.majukan'), ['dari' => 'diperiksa', 'id' => [$l->id]])->assertForbidden();
        $this->actingAs($terima)->get(route('laundry.serahkan'))->assertForbidden();
        // Papan: tombol Terima & tombol serahkan ke tim pemeriksaan ada, tombol tahap lain tidak (termasuk menu samping).
        $this->actingAs($terima)->get(route('laundry.papan', 'ikhwan'))->assertOk()
            ->assertSee(route('laundry.terima'))->assertSee('serahkan ke tim pemeriksaan')
            ->assertDontSee(route('laundry.pemeriksaan'))->assertDontSee(route('laundry.serahkan'))->assertDontSee('Periksa &rarr;', false);

        // Menu samping: SATU "Papan Laundry" (1 Des 2026) → papan bagian yang berhak.
        $this->actingAs($terima)->get('/laundry')->assertRedirect(route('laundry.papan', 'ikhwan'));
        $this->actingAs($terima)->get(route('laundry.papan', 'ikhwan'))->assertSee('Papan Laundry')
            ->assertDontSee('Papan Laundry Akhwat')->assertDontSee(route('laundry.papan', 'akhwat'));

        // Pemeriksaan: tak bisa menerima cucian, bisa memeriksa; tak bisa menyerahkan ke tim pemeriksaan.
        $this->actingAs($periksa)->get(route('laundry.terima'))->assertForbidden();
        $this->actingAs($periksa)->get(route('laundry.pemeriksaan'))->assertOk();
        $this->actingAs($periksa)->get(route('laundry.periksa', $l->id))->assertOk();
        $this->actingAs($periksa)->post(route('laundry.serah_terima.store'), ['arah' => 'ke_pemeriksaan', 'id' => [$l->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Tahap Penerimaan bukan tugas Anda'));

        // Serah terima ke tim pemeriksaan: hanya pemegang tahap Pemeriksaan yang melihatnya di Persetujuan Saya & bisa mengonfirmasi.
        $this->actingAs($terima)->post(route('laundry.serah_terima.store'), ['arah' => 'ke_pemeriksaan', 'id' => [$l->id]])->assertSessionHas('status');
        $st = \App\Models\SerahTerimaLaundry::sole();
        $hitung = fn (User $u) => collect(TugasPersetujuan::sumber($u))->firstWhere(2, 'serah terima laundry menunggu diterima')[1] ?? 0;
        $proses = $this->petugas('proses', ['proses']);
        $this->assertSame([0, 1, 0], [$hitung($terima), $hitung($periksa), $hitung($proses)]);
        $this->actingAs($proses)->get(route('laundry.serah_terima.show', $st->id))->assertOk()->assertDontSee('Terima <span', false);
        $this->actingAs($proses)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$l->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Tahap Pemeriksaan bukan tugas Anda'));
        $this->actingAs($periksa)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$l->id]])->assertSessionHas('status');
    }

    public function test_migrasi_memberi_tahap_setara_hak_lama(): void
    {
        $buatSaja = User::create(['username' => 'a', 'nama' => 'A', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        $ubah = User::create(['username' => 'b', 'nama' => 'B', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        $lihat = User::create(['username' => 'c', 'nama' => 'C', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $buatSaja->id_pengguna, 'kode_modul' => 'laundry-akhwat', 'lihat' => true, 'buat' => true]);
        HakAksesModul::create(['id_pengguna' => $ubah->id_pengguna, 'kode_modul' => 'laundry-ikhwan', 'lihat' => true, 'buat' => true, 'ubah' => true]);
        HakAksesModul::create(['id_pengguna' => $lihat->id_pengguna, 'kode_modul' => 'laundry-ikhwan', 'lihat' => true]);

        (require database_path('migrations/2025_01_10_000127_hak_tahap_laundry.php'))->up();

        $tahap = fn (User $u) => DB::table('hak_akses_modul')->where('id_pengguna', $u->id_pengguna)->where('kode_modul', 'like', 'laundry-tahap-%')
            ->where('lihat', true)->orderBy('kode_modul')->pluck('kode_modul')->all();
        $this->assertSame(['laundry-tahap-penerimaan'], $tahap($buatSaja));
        $this->assertSame(['laundry-tahap-pemeriksaan', 'laundry-tahap-penerimaan', 'laundry-tahap-penyerahan', 'laundry-tahap-proses'], $tahap($ubah));
        $this->assertSame([], $tahap($lihat));
    }
}
