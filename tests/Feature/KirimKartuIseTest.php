<?php

namespace Tests\Feature;

use App\Models\HakAksesModul;
use App\Models\Jenjang;
use App\Models\KartuSantri;
use App\Models\KirimanKartuIse;
use App\Models\Level;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Services\Ise\KirimKartuIse;
use App\Services\Modules\KartuSantriService;
use App\Services\Modules\PenangguhanKartuService;
use App\Support\Akses;
use Illuminate\Http\Client\Request as Permintaan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Kiriman nomor kartu ERP → ISE (10 Des 2026): POST /santri/wallet-number, diantrekan saat kartu berubah,
 * saklar ISE_SINKRON (mati/uji/semua) + ISE_SINKRON_COBA (dry_run).
 */
class KirimKartuIseTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://ise.contoh/api/all/santri/wallet-number';

    private Santri $uji;

    private Santri $biasa;

    private User $staf;

    private KartuSantriService $k;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        $wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu A', 'telepon_ibu' => '0811', 'nama' => 'Ibu A', 'telepon' => '0811', 'status' => 'aktif']);
        $this->uji = Santri::create(['no_pendaftaran' => 'ZZI-1', 'nis' => '242501001', 'nama' => 'Uji Ahmad', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $wali->id]);
        $this->biasa = Santri::create(['no_pendaftaran' => 'ZZI-2', 'nis' => '242501002', 'nama' => 'Budi', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $wali->id]);
        $this->staf = User::create(['username' => 'stafise', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->staf->id_pengguna, 'kode_modul' => 'kartu-santri', 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        config(['services.ise.url' => 'https://ise.contoh/api/all', 'services.ise.kunci_ubah' => 'kunci-tulis-uji',
            'services.ise.sinkron' => 'uji', 'services.ise.sinkron_coba' => false]);
        $this->k = new KartuSantriService;
    }

    /** Jawaban ISE tiruan yang bisa diganti di tengah test (Http::fake kedua tak menimpa yang pertama). */
    private array $jawaban = [200, []];

    private function iseMenjawab(int $kode, array $isi): void
    {
        static $terpasang = null;
        $this->jawaban = [$kode, $isi];
        if ($terpasang !== $this) {
            $terpasang = $this;
            Http::fake([self::URL => fn () => Http::response($this->jawaban[1], $this->jawaban[0])]);
        }
    }

    public function test_mati_tak_mengantre_dan_tak_mengirim(): void
    {
        config(['services.ise.sinkron' => 'mati']);
        Http::fake();
        $this->k->pasang($this->uji->id, '0012345678', $this->staf->id_pengguna);
        $this->assertSame(0, KirimanKartuIse::count());
        $this->assertSame('ISE_SINKRON mati', (new KirimKartuIse)->jalankan()['alasan']);
        Http::assertNothingSent();
    }

    public function test_mode_uji_hanya_santri_uji_dan_terkirim(): void
    {
        $this->iseMenjawab(200, ['success' => true, 'message' => 'Nomor wallet ESI dan legacy berhasil diubah']);
        $this->k->pasang($this->uji->id, '0012345678', $this->staf->id_pengguna);
        $this->k->pasang($this->biasa->id, '0087654321', $this->staf->id_pengguna);
        $this->assertSame([$this->uji->id], KirimanKartuIse::pluck('id_santri')->all());

        $h = (new KirimKartuIse)->jalankan();
        $this->assertSame(1, $h['terkirim']);
        Http::assertSent(fn (Permintaan $r) => $r->url() === self::URL && $r->hasHeader('X-Api-Key', 'kunci-tulis-uji')
            && $r['id_erp'] === $this->uji->id && $r['nis'] === '242501001' && $r['new_wallet_number'] === '0012345678' && $r['dry_run'] === false);
        $ki = KirimanKartuIse::sole();
        $this->assertSame(['terkirim', '0012345678'], [$ki->status, $ki->uid]);
        $this->assertNotNull($ki->dikirim_pada);

        // Antrean kosong → putaran berikutnya tak mengirim apa pun.
        $this->assertSame(0, (new KirimKartuIse)->jalankan()['diproses']);
    }

    public function test_mode_coba_mengirim_dry_run_dan_mencatat_pratinjau(): void
    {
        config(['services.ise.sinkron_coba' => true]);
        $this->iseMenjawab(200, ['success' => true, 'dry_run' => true, 'data' => ['esi' => ['old' => '5803883', 'new' => '12345678', 'will_change' => true]]]);
        $this->k->pasang($this->uji->id, '0012345678', $this->staf->id_pengguna);
        (new KirimKartuIse)->jalankan();
        Http::assertSent(fn (Permintaan $r) => $r['dry_run'] === true);
        $ki = KirimanKartuIse::sole();
        $this->assertSame('pratinjau', $ki->status);
        $this->assertStringContainsString('5803883', $ki->pesan);
    }

    public function test_ditolak_409_gagal_dengan_penjelasan_dan_kirim_ulang(): void
    {
        $this->iseMenjawab(409, ['success' => false, 'message' => 'Nomor sudah dipakai akun lain']);
        $this->k->pasang($this->uji->id, '0012345678', $this->staf->id_pengguna);
        (new KirimKartuIse)->jalankan();
        $ki = KirimanKartuIse::sole();
        $this->assertSame(['gagal', 409], [$ki->status, $ki->kode_http]);
        $this->assertStringContainsString('sudah dipakai', $ki->pesan);
        // Gagal = tak dicoba otomatis lagi.
        $this->assertSame(0, (new KirimKartuIse)->jalankan()['diproses']);

        // Tampil di Kartu Santri + saringan "ISE: gagal".
        $this->actingAs($this->staf)->get(route('kartu_santri.index', ['ise' => 'gagal']))->assertOk()
            ->assertSee('Gagal dikirim ke ISE')->assertSee('Kirim ulang ke ISE')->assertSee('UJI AHMAD')->assertDontSee('BUDI');

        // Staf membereskan di ISE, lalu Kirim ulang.
        $this->iseMenjawab(200, ['success' => true, 'message' => 'Nomor wallet sudah sama; tidak ada perubahan']);
        $this->actingAs($this->staf)->post(route('kartu_santri.kirim_ise', $this->uji->id))->assertSessionHas('status', fn ($m) => str_contains($m, 'Terkirim ke ISE'));
        $this->assertSame('terkirim', $ki->fresh()->status);
    }

    public function test_gangguan_jaringan_dicoba_ulang_nanti(): void
    {
        $this->iseMenjawab(503, ['success' => false, 'message' => 'Key belum dikonfigurasi']);
        $this->k->pasang($this->uji->id, '0012345678', $this->staf->id_pengguna);
        (new KirimKartuIse)->jalankan();
        $ki = KirimanKartuIse::sole();
        $this->assertSame(['menunggu', 1], [$ki->status, $ki->percobaan]);
        $this->assertTrue($ki->coba_lagi_pada->isFuture());
        $this->assertSame(0, (new KirimKartuIse)->jalankan()['diproses']);   // belum waktunya

        $this->travel(6)->minutes();
        $this->iseMenjawab(200, ['success' => true, 'message' => 'ok']);
        (new KirimKartuIse)->jalankan();
        $this->assertSame('terkirim', $ki->fresh()->status);
    }

    public function test_penangguhan_menunda_dan_cabut_melepas(): void
    {
        $this->iseMenjawab(200, ['success' => true, 'message' => 'ok']);
        $this->k->pasang($this->uji->id, '0012345678', $this->staf->id_pengguna);
        $p = (new PenangguhanKartuService)->tangguhkan($this->uji, 'Spam tap', 'staf', $this->staf->id_pengguna, 24);
        (new KirimKartuIse)->jalankan();
        Http::assertNothingSent();
        $ki = KirimanKartuIse::sole();
        $this->assertSame('menunggu', $ki->status);
        $this->assertStringContainsString('ditangguhkan', $ki->pesan);

        $penangguhan = \App\Models\PenangguhanKartu::sole();
        (new PenangguhanKartuService)->cabut($penangguhan, 'Salah tangkap', $this->staf->id_pengguna);
        (new KirimKartuIse)->jalankan();
        $this->assertSame('terkirim', $ki->fresh()->status);
    }

    public function test_kartu_dicabut_dilewati_dan_buka_blokir_mengantre_lagi(): void
    {
        $this->iseMenjawab(200, ['success' => true, 'message' => 'ok']);
        $kartu = $this->k->pasang($this->uji->id, '0012345678', $this->staf->id_pengguna);
        $this->k->blokir($kartu, 'Hilang', $this->staf->id_pengguna);
        (new KirimKartuIse)->jalankan();
        Http::assertNothingSent();
        $this->assertSame('dilewati', KirimanKartuIse::sole()->status);

        $this->k->bukaBlokir($kartu->fresh());
        $this->assertSame('menunggu', KirimanKartuIse::sole()->status);
        (new KirimKartuIse)->jalankan();
        $this->assertSame('terkirim', KirimanKartuIse::sole()->status);
    }

    public function test_tanpa_kunci_tulis_antrean_tetap_menunggu(): void
    {
        config(['services.ise.kunci_ubah' => null]);
        Http::fake();
        $this->k->pasang($this->uji->id, '0012345678', $this->staf->id_pengguna);
        $this->assertSame('ISE_KUNCI_UBAH belum dipasang', (new KirimKartuIse)->jalankan()['alasan']);
        $this->assertSame('menunggu', KirimanKartuIse::sole()->status);
        Http::assertNothingSent();
        $this->assertSame(1, KartuSantri::count());
    }
}
