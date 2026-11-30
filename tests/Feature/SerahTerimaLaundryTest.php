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
 * Serah terima laundry antar-tim (30 Nov 2026): dua langkah, dua orang. Diperiksa → tim proses (jadi Diproses),
 * Selesai → tim penyerahan (status tetap, tercatat kembali). Kantong tak dicentang tetap di penyerah.
 */
class SerahTerimaLaundryTest extends TestCase
{
    use RefreshDatabase;

    private User $penerimaan;

    private User $proses;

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
        $this->penerimaan = $petugas('terima', ['laundry-ikhwan', 'laundry-akhwat']);
        $this->proses = $petugas('proses', ['laundry-ikhwan']);
        Akses::lupakan();
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3]);
        $w = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu', 'telepon_ibu' => '0811', 'nama' => 'Ibu', 'telepon' => '0811', 'status' => 'aktif']);
        $buat = fn ($nis, $nama, $jk) => Santri::create(['no_pendaftaran' => "L-{$nis}", 'nis' => $nis, 'id_wali' => $w->id, 'nama' => $nama, 'jenis_kelamin' => $jk,
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);
        $this->ahmad = $buat('3001', 'Ahmad', 'L');
        $this->aisyah = $buat('3002', 'Aisyah', 'P');
    }

    /** Kantong yang sudah diperiksa (siap diserahkan ke tim proses). */
    private function kantong(Santri $s): Laundry
    {
        $svc = new LaundryService;
        $l = $svc->terima($s, '3', [], null, 'manual', $this->penerimaan->id_pengguna);
        $svc->periksa($l, '3', [['id_jenis_pakaian' => JenisPakaianLaundry::value('id'), 'jumlah' => 4]], null, $this->penerimaan->id_pengguna);

        return $l->fresh();
    }

    private function serahkan(User $u, string $arah, array $ids)
    {
        return $this->actingAs($u)->post(route('laundry.serah_terima.store'), ['arah' => $arah, 'id' => $ids]);
    }

    public function test_dua_langkah_ke_proses_sebagian_diterima_dan_kembali_ke_penyerahan(): void
    {
        $a = $this->kantong($this->ahmad);
        $b = $this->kantong($this->ahmad);

        // Papan: kolom Diperiksa menyerahkan ke tim proses (bukan memajukan langsung).
        $this->actingAs($this->penerimaan)->get(route('laundry.papan', 'ikhwan'))->assertOk()->assertSee('serahkan ke tim proses');

        $this->serahkan($this->penerimaan, 'ke_proses', [$a->id, $b->id])->assertSessionHas('status');
        $st = SerahTerimaLaundry::sole();
        $this->assertSame(['menunggu', 'ikhwan', 'ke_proses'], [$st->status, $st->bagian, $st->arah]);
        $this->assertMatchesRegularExpression('/^STL-\d{4}-0001$/', $st->nomor);

        // Kantong yang menunggu tak bisa diserahkan lagi; papan menandainya.
        $this->serahkan($this->penerimaan, 'ke_proses', [$a->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'masih menunggu'));
        $this->actingAs($this->penerimaan)->get(route('laundry.papan', 'ikhwan'))->assertSee('menunggu diterima · '.$st->nomor);

        // Persetujuan Saya: hanya untuk orang lain dari penyerah.
        $hitung = fn (User $u) => collect(TugasPersetujuan::sumber($u))->firstWhere(2, 'serah terima laundry menunggu diterima')[1];
        $this->assertSame([0, 1], [$hitung($this->penerimaan), $hitung($this->proses)]);

        // Penyerah tak bisa menerima sendiri; tombolnya pun tak tampil.
        $this->actingAs($this->penerimaan)->get(route('laundry.serah_terima.show', $st->id))->assertOk()->assertDontSee('Terima <span', false);
        $this->actingAs($this->penerimaan)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$a->id, $b->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'orang lain'));

        // Tim proses hanya mencentang A: tanpa catatan ditolak, dengan catatan diterima sebagian.
        $this->actingAs($this->proses)->get(route('laundry.serah_terima.show', $st->id))->assertOk()->assertSee('Terima <span', false);
        $this->actingAs($this->proses)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$a->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tulis catatan'));
        $this->actingAs($this->proses)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$a->id], 'catatan_terima' => 'Kantong B tidak ada di troli'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '1 kantong') && str_contains($m, '1 tidak diterima'));
        $this->assertSame(['diproses', 'diperiksa'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertSame($this->proses->id_pengguna, (int) $a->fresh()->diproses_oleh);
        $this->assertSame([true, false], SerahTerimaLaundry::sole()->detail->pluck('diterima')->all());

        // B tetap di penyerah dan boleh diserahkan ulang.
        $this->serahkan($this->penerimaan, 'ke_proses', [$b->id])->assertSessionHas('status');

        // Selesai → tim penyerahan: status tetap selesai, tercatat sudah kembali.
        $this->actingAs($this->proses)->post(route('laundry.majukan'), ['dari' => 'diproses', 'id' => [$a->id]]);
        $this->actingAs($this->proses)->get(route('laundry.papan', 'ikhwan'))->assertSee('masih di tim proses');
        $this->serahkan($this->proses, 'ke_penyerahan', [$a->id])->assertSessionHas('status');
        $balik = SerahTerimaLaundry::where('arah', 'ke_penyerahan')->sole();
        $this->actingAs($this->penerimaan)->post(route('laundry.serah_terima.terima', $balik->id), ['id' => [$a->id]])->assertSessionHas('status');
        $this->assertSame('selesai', $a->fresh()->status);
        $this->actingAs($this->proses)->get(route('laundry.papan', 'ikhwan'))->assertSee('sudah di tim penyerahan');
        $this->serahkan($this->proses, 'ke_penyerahan', [$a->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah diterima tim penyerahan'));

        // Lembar cetak 72 mm.
        $this->actingAs($this->penerimaan)->get(route('laundry.serah_terima.cetak', $balik->id))->assertOk()
            ->assertSee('SERAH TERIMA LAUNDRY')->assertSee($a->nomor)->assertSee('size: 72mm auto', false);
        $this->actingAs($this->proses)->get(route('laundry.serah_terima.index'))->assertOk()->assertSee($balik->nomor);
    }

    public function test_aturan_status_bagian_dan_pembatalan(): void
    {
        $a = $this->kantong($this->ahmad);
        $p = $this->kantong($this->aisyah);

        // Status harus cocok dengan arah; ikhwan & akhwat tak dicampur; bagian di luar hak ditolak.
        $this->serahkan($this->penerimaan, 'ke_penyerahan', [$a->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'Selesai'));
        $this->serahkan($this->penerimaan, 'ke_proses', [$a->id, $p->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'satu bagian'));
        $this->serahkan($this->proses, 'ke_proses', [$p->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'di luar hak'));

        // Akhwat: tim proses ikhwan tak boleh membuka dokumennya.
        $this->serahkan($this->penerimaan, 'ke_proses', [$p->id])->assertSessionHas('status');
        $stP = SerahTerimaLaundry::sole();
        $this->actingAs($this->proses)->get(route('laundry.serah_terima.show', $stP->id))->assertForbidden();

        // Batal: hanya penyerah, selama menunggu; kantongnya bebas lagi.
        $this->serahkan($this->penerimaan, 'ke_proses', [$a->id]);
        $st = SerahTerimaLaundry::where('bagian', 'ikhwan')->sole();
        $this->actingAs($this->proses)->post(route('laundry.serah_terima.batal', $st->id))->assertSessionHas('error', fn ($m) => str_contains($m, 'penyerahnya'));
        $this->actingAs($this->penerimaan)->post(route('laundry.serah_terima.batal', $st->id))->assertSessionHas('status');
        $this->assertSame('dibatalkan', $st->fresh()->status);
        $this->actingAs($this->proses)->post(route('laundry.serah_terima.terima', $st->id), ['id' => [$a->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'dibatalkan'));
        $this->serahkan($this->penerimaan, 'ke_proses', [$a->id])->assertSessionHas('status');

        // Kantong dibatalkan selagi menunggu → tak bisa diterima (dianggap tidak diterima, catatan wajib).
        $st2 = SerahTerimaLaundry::where('status', 'menunggu')->where('bagian', 'ikhwan')->sole();
        (new LaundryService)->batalkan($a->fresh(), 'Salah santri', $this->penerimaan->id_pengguna);
        $this->actingAs($this->proses)->post(route('laundry.serah_terima.terima', $st2->id), ['id' => [$a->id], 'catatan_terima' => 'Sudah dibatalkan'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '0 kantong'));
        $this->assertSame('dibatalkan', $a->fresh()->status);
    }
}
