<?php

namespace Tests\Feature;

use App\Models\HakAksesModul;
use App\Models\JenisPakaianLaundry;
use App\Models\Jenjang;
use App\Models\Laundry;
use App\Models\Level;
use App\Models\Santri;
use App\Models\SerahTerimaLaundry;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\LaundryService;
use App\Support\Akses;
use App\Support\TugasPersetujuan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Serah terima laundry antar-tim (koreksi user 30 Nov 2026): dua langkah, dua orang.
 *   Diterima → tim pemeriksaan, dan Selesai → tim penyerahan ke santri.
 * Ke pemeriksaan hanya MENCATAT perpindahan tangan (status tak berubah, Periksa tidak dikunci — keputusan user B).
 * Ke penyerahan (9 Des 2026): kantong yang dicentang penerima menjadi Siap Diambil — hanya itu yang bisa diserahkan ke santri.
 * Kantong tak dicentang tetap di penyerah.
 */
class SerahTerimaLaundryTest extends TestCase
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

    private function serahkan(User $u, string $arah, array $ids)
    {
        return $this->actingAs($u)->post(route('laundry.serah_terima.store'), ['arah' => $arah, 'id' => $ids]);
    }

    public function test_penerimaan_ke_pemeriksaan_dan_selesai_ke_penyerahan_tanpa_mengunci(): void
    {
        $a = $this->kantong($this->ahmad);
        $b = $this->kantong($this->ahmad);

        // Papan: kolom Diterima menyerahkan ke tim pemeriksaan.
        $this->actingAs($this->penerimaan)->get(route('laundry.papan', 'ikhwan'))->assertOk()
            ->assertSee('serahkan ke tim pemeriksaan')->assertSee('masih di tim penerima');

        $this->serahkan($this->penerimaan, 'ke_pemeriksaan', [$a->id, $b->id])->assertSessionHas('status');
        $st = SerahTerimaLaundry::sole();
        $this->assertSame(['menunggu', 'ikhwan', 'ke_pemeriksaan'], [$st->status, $st->bagian, $st->arah]);
        $this->assertMatchesRegularExpression('/^STL-\d{4}-0001$/', $st->nomor);

        // Kantong yang menunggu tak bisa diserahkan lagi; papan menandainya. Arah lama tak dikenal lagi.
        $this->serahkan($this->penerimaan, 'ke_pemeriksaan', [$a->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'masih menunggu'));
        $this->serahkan($this->penerimaan, 'ke_proses', [$a->id])->assertSessionHasErrors('arah');
        $this->actingAs($this->penerimaan)->get(route('laundry.papan', 'ikhwan'))->assertSee('menunggu diterima · '.$st->nomor);

        // Persetujuan Saya: hanya untuk orang lain dari penyerah.
        $hitung = fn (User $u) => collect(TugasPersetujuan::sumber($u))->firstWhere(2, 'serah terima laundry menunggu diterima')[1] ?? 0;
        $this->assertSame([0, 1], [$hitung($this->penerimaan), $hitung($this->pemeriksa)]);

        // TIDAK mengunci: B sudah bisa diperiksa sebelum serah terimanya dikonfirmasi.
        $this->periksa($this->pemeriksa, $b)->assertRedirect(route('laundry.pemeriksaan'));
        $this->assertSame('diperiksa', $b->fresh()->status);

        // Penerimaan tak bisa mengonfirmasi: bukan tahapnya (dan ia penyerahnya sendiri).
        $this->actingAs($this->penerimaan)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$a->id, $b->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Tahap Pemeriksaan bukan tugas Anda'));

        // Tim pemeriksaan hanya mencentang A: tanpa catatan ditolak, dengan catatan diterima sebagian. Status tak berubah.
        $this->actingAs($this->pemeriksa)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$a->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tulis catatan'));
        $this->actingAs($this->pemeriksa)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$a->id], 'catatan_terima' => 'B sudah langsung diperiksa'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '1 kantong') && str_contains($m, '1 tidak diterima'));
        $this->assertSame(['diterima', 'diperiksa'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertSame([true, false], SerahTerimaLaundry::sole()->detail->pluck('diterima')->all());
        $this->actingAs($this->penerimaan)->get(route('laundry.papan', 'ikhwan'))->assertSee('sudah di tim pemeriksaan');
        $this->serahkan($this->penerimaan, 'ke_pemeriksaan', [$a->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah diterima tim pemeriksaan'));
        // Detail kantong mencatat siapa menyerahkan & menerima (1 Des 2026); B tercatat "Tidak diterima".
        $this->actingAs($this->pemeriksa)->get(route('laundry.show', $a->id))->assertOk()
            ->assertSeeInOrder(['Serah terima antar-tim', $st->nomor, 'Diserahkan Terima', 'Diterima Periksa']);
        $this->actingAs($this->pemeriksa)->get(route('laundry.show', $b->id))->assertOk()->assertSee('Tidak diterima Periksa');

        // Diperiksa → Diproses → Selesai tetap lewat papan.
        $this->periksa($this->pemeriksa, $a);
        $this->actingAs($this->pemeriksa)->post(route('laundry.majukan'), ['dari' => 'diperiksa', 'id' => [$a->id]])->assertSessionHas('status');
        $this->actingAs($this->pemeriksa)->post(route('laundry.majukan'), ['dari' => 'diproses', 'id' => [$a->id]])->assertSessionHas('status');
        $this->assertSame('selesai', $a->fresh()->status);

        // Selesai → tim penyerahan ke santri: dikonfirmasi = Siap Diambil (9 Des 2026).
        $this->actingAs($this->pemeriksa)->get(route('laundry.papan', 'ikhwan'))->assertSee('masih di tim proses')->assertSee('serahkan ke tim penyerahan');
        $this->serahkan($this->pemeriksa, 'ke_penyerahan', [$a->id])->assertSessionHas('status');
        $balik = SerahTerimaLaundry::where('arah', 'ke_penyerahan')->sole();
        $this->actingAs($this->penerimaan)->post(route('laundry.serah_terima.terima', $balik->id), ['id' => [$a->id]])->assertSessionHas('status');
        $a->refresh();
        $this->assertSame('siap', $a->status);
        $this->assertSame($this->penerimaan->id_pengguna, (int) $a->siap_oleh);
        $this->serahkan($this->pemeriksa, 'ke_penyerahan', [$a->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'statusnya sudah berubah'));

        // Lembar cetak 72 mm & daftar.
        $this->actingAs($this->penerimaan)->get(route('laundry.serah_terima.cetak', $balik->id))->assertOk()
            ->assertSee('SERAH TERIMA LAUNDRY')->assertSee($a->nomor)->assertSee('size: 72mm auto', false);
        $this->actingAs($this->pemeriksa)->get(route('laundry.serah_terima.index'))->assertOk()->assertSee($balik->nomor)->assertSee('Tim Pemeriksaan');
    }

    public function test_aturan_status_bagian_dan_pembatalan(): void
    {
        $a = $this->kantong($this->ahmad);
        $p = $this->kantong($this->aisyah);

        // Status harus cocok dengan arah; ikhwan & akhwat tak dicampur; bagian di luar hak ditolak.
        $this->serahkan($this->pemeriksa, 'ke_penyerahan', [$a->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'Selesai'));
        $this->serahkan($this->penerimaan, 'ke_pemeriksaan', [$a->id, $p->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'satu bagian'));
        $this->serahkan($this->pemeriksa, 'ke_pemeriksaan', [$p->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'Tahap Penerimaan bukan tugas Anda'));

        // Akhwat: petugas ikhwan tak boleh membuka dokumennya.
        $this->serahkan($this->penerimaan, 'ke_pemeriksaan', [$p->id])->assertSessionHas('status');
        $stP = SerahTerimaLaundry::sole();
        $this->actingAs($this->pemeriksa)->get(route('laundry.serah_terima.show', $stP->id))->assertForbidden();

        // Batal: hanya penyerah, selama menunggu; kantongnya bebas lagi.
        $this->serahkan($this->penerimaan, 'ke_pemeriksaan', [$a->id]);
        $st = SerahTerimaLaundry::where('bagian', 'ikhwan')->sole();
        $this->actingAs($this->pemeriksa)->post(route('laundry.serah_terima.batal', $st->id))->assertSessionHas('error', fn ($m) => str_contains($m, 'penyerahnya'));
        $this->actingAs($this->penerimaan)->post(route('laundry.serah_terima.batal', $st->id))->assertSessionHas('status');
        $this->assertSame('dibatalkan', $st->fresh()->status);
        $this->actingAs($this->pemeriksa)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$a->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'dibatalkan'));
        $this->serahkan($this->penerimaan, 'ke_pemeriksaan', [$a->id])->assertSessionHas('status');

        // Kantong dibatalkan selagi menunggu → tak bisa diterima (catatan wajib).
        $st2 = SerahTerimaLaundry::where('status', 'menunggu')->where('bagian', 'ikhwan')->sole();
        (new LaundryService)->batalkan($a->fresh(), 'Salah santri', $this->penerimaan->id_pengguna);
        $this->actingAs($this->pemeriksa)->post(route('laundry.serah_terima.terima', $st2->id), ['id' => [$a->id], 'catatan_terima' => 'Sudah dibatalkan'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '0 kantong'));
        $this->assertSame('dibatalkan', $a->fresh()->status);
    }

    /** Siap Diambil (9 Des 2026): tim penyerahan memajukan Selesai → Siap Diambil; tim proses tidak; yang masih menunggu dikonfirmasi. */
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

        // Kantong yang masih menunggu di serah terima tak bisa dimajukan langsung.
        $this->serahkan($this->pemeriksa, "ke_penyerahan", [$b->id])->assertSessionHas("status");
        $this->actingAs($this->penerimaan)->post(route("laundry.siapkan"), ["dari" => "selesai", "id" => [$b->id]])
            ->assertSessionHas("error", fn ($m) => str_contains($m, "masih menunggu di serah terima"));
        $this->assertSame("selesai", $b->fresh()->status);

        $this->actingAs($this->penerimaan)->post(route("laundry.siapkan"), ["dari" => "selesai", "id" => [$a->id]])->assertSessionHas("status", fn ($m) => str_contains($m, "Siap Diambil"));
        $this->assertSame("siap", $a->fresh()->status);
        $this->actingAs($this->penerimaan)->get(route("laundry.serahkan", ["santri" => $this->ahmad->id]))->assertOk()
            ->assertSee($a->nomor)->assertSee("Selesai — belum sampai di bagian penyerahan");
    }
}
