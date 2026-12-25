<?php

namespace Tests\Feature;

use App\Models\Jenjang;
use App\Models\Level;
use App\Models\Santri;
use App\Models\User;
use App\Models\VerifikasiWali;
use App\Models\Wali;
use App\Notifications\KodeMasukWali;
use App\Services\PortalWali\LinkVerifikasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Verifikasi data wali lewat link WhatsApp (keputusan user 14 Okt 2026): link
 * berlaku 30 hari sejak tanggal mulai pilihan staf, mode verifikasi menutup dompet
 * & pembayaran, email WAJIB terbukti, jalur cadangan NIS + tgl lahir + 4 angka HP.
 */
class VerifikasiWaliTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Wali $wali;

    private Santri $ahmad;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        RateLimiter::clear('verifikasi-cadangan:2425001');
        (new LinkVerifikasi)->aturAktif(true, null);

        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'zzvw_admin', 'nama' => 'Admin', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);

        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '081234567890',
            'email_ibu' => 'aminah@contoh.id', 'nama_ayah' => 'Bapak Hasan',
            'nama' => 'Ibu Aminah', 'telepon' => '081234567890', 'status' => 'aktif']);
        $this->ahmad = Santri::create(['no_pendaftaran' => 'ZZVW-1', 'nis' => '2425001', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L',
            'tanggal_lahir' => '2013-05-02', 'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id]);
    }

    private function link(?Carbon $mulai = null): VerifikasiWali
    {
        return (new LinkVerifikasi)->buat($this->wali->id, $mulai ?? now(), $this->admin->id_pengguna);
    }

    /** Buka link + pilih peran + NIS salah satu anak (verifikasi dua langkah) → sesi mode verifikasi. */
    private function masukLewatLink(VerifikasiWali $v, string $peran = 'ibu'): void
    {
        $kode = LinkVerifikasi::kode($v);
        $this->get(route('portal.verifikasi.buka', $kode))->assertOk()->assertSee('Ibu Aminah')->assertSee('NIS salah satu anak');
        $this->post(route('portal.verifikasi.buka', $kode), ['peran' => $peran, 'nis' => '2425001'])
            ->assertRedirect(route('portal.verifikasi.ringkasan'));
    }

    // ---- Staf ----

    public function test_buat_massal_hanya_keluarga_yang_perlu_dan_belum_punya_link(): void
    {
        $this->travelTo('2026-11-01 08:00:00'); // link 1 Nov–1 Des harus masih berlaku saat tombol ditekan lagi
        $alumni = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Alumni', 'telepon_ayah' => '0822', 'nama' => 'Alumni', 'telepon' => '0822', 'status' => 'aktif']);
        Santri::create(['no_pendaftaran' => 'ZZVW-2', 'nama' => 'Lulus', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'jalur' => 'reguler', 'status' => 'alumni', 'id_wali' => $alumni->id]);

        $this->actingAs($this->admin)->post(route('wali.verifikasi.massal'), ['mulai' => '2026-11-01'])->assertSessionHas('status');
        $v = VerifikasiWali::sole();
        $this->assertSame($this->wali->id, $v->id_wali);
        $this->assertSame('2026-11-01', $v->berlaku_mulai->format('Y-m-d'));
        $this->assertSame('2026-12-01', $v->berlaku_sampai->format('Y-m-d'), '30 hari sejak tanggal mulai pilihan staf');

        // Ditekan lagi: link yang sudah ada tak disentuh.
        $this->actingAs($this->admin)->post(route('wali.verifikasi.massal'), ['mulai' => '2026-11-05']);
        $this->assertSame(1, VerifikasiWali::count());

        $this->actingAs($this->admin)->get(route('wali.verifikasi'))->assertOk()->assertSee('Ibu Aminah')->assertDontSee('Lulus');
    }

    /** 4 Nov 2026: cari juga nama ayah, ibu, dan wali — bukan hanya nama kontak utama & santri. */
    public function test_cari_nama_santri_ayah_ibu_dan_wali(): void
    {
        $dua = Wali::create(['kontak_utama' => 'wali', 'nama_wali' => 'Paman Umar', 'telepon_wali' => '0833',
            'nama_ibu' => 'Ibu Zainab', 'nama_ayah' => 'Bapak Yusuf', 'nama' => 'Keluarga Dua', 'telepon' => '0833', 'status' => 'aktif']);
        Santri::create(['no_pendaftaran' => 'ZZVW-3', 'nama' => 'Bilal', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $dua->id]);

        $cari = fn (string $q) => $this->actingAs($this->admin)->get(route('wali.verifikasi', ['q' => $q]))->assertOk();
        $cari('hasan')->assertSee('Ibu Aminah')->assertDontSee('Keluarga Dua');      // ayah
        $cari('zainab')->assertSee('Keluarga Dua')->assertDontSee('Ibu Aminah');     // ibu
        $cari('umar')->assertSee('Keluarga Dua')->assertDontSee('Ibu Aminah');       // wali
        $cari('bilal')->assertSee('Keluarga Dua')->assertDontSee('Ibu Aminah');      // santri
        $cari('2425001')->assertSee('Ibu Aminah')->assertDontSee('Keluarga Dua');    // NIS
    }

    /** Saringan & rekap per kelas (8 Des 2026): keluarga beranak di dua kelas muncul di keduanya; rekap per santri. */
    public function test_saring_dan_rekap_per_kelas(): void
    {
        $k7 = \App\Models\Kelas::create(['kode_jenjang' => 'SMP', 'tingkat' => 1, 'nama' => '7 SEVILLA', 'peruntukan' => 'C']);
        $k8 = \App\Models\Kelas::create(['kode_jenjang' => 'SMP', 'tingkat' => 2, 'nama' => '8 BAGHDAD', 'peruntukan' => 'C']);
        $this->ahmad->update(['id_kelas' => $k7->id]);
        Santri::create(['no_pendaftaran' => 'ZZVW-4', 'nama' => 'Adik Ahmad', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id, 'id_kelas' => $k8->id]);
        $dua = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Umar', 'nama' => 'Keluarga Dua', 'telepon' => '0833', 'status' => 'aktif']);
        Santri::create(['no_pendaftaran' => 'ZZVW-5', 'nama' => 'Bilal', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $dua->id, 'id_kelas' => $k8->id]);
        $tiga = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Said', 'nama' => 'Keluarga Tiga', 'telepon' => '0844', 'status' => 'aktif']);
        Santri::create(['no_pendaftaran' => 'ZZVW-6', 'nama' => 'Calon Tanpa Kelas', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $tiga->id]);
        $this->link()->update(['selesai_pada' => now(), 'selesai_peran' => 'ibu', 'selesai_email' => 'aminah@contoh.id']);

        $lihat = fn (array $p = []) => $this->actingAs($this->admin)->get(route('wali.verifikasi', $p))->assertOk();

        // Rekap: 7 SEVILLA 1/1 selesai (100%), 8 BAGHDAD 1 dari 2 santri (50%), belum ada kelas 0/1 — terendah di atas.
        $semua = $lihat()->assertSee('Rekap per kelas')->assertSee('Belum ada kelas')
            ->assertSee('<option value="'.$k8->id.'" >8 BAGHDAD (1/2)</option>', false)
            ->assertSee('<option value="'.$k7->id.'" >7 SEVILLA (1/1)</option>', false)
            ->assertSeeInOrder(['Belum ada kelas', '8 BAGHDAD', '7 SEVILLA']);

        // Kelas 8: keluarga Ahmad (adiknya di 8) & Keluarga Dua; bukan Keluarga Tiga. Angka status ikut kelas.
        $lihat(['kelas' => $k8->id])->assertSee('Ibu Aminah')->assertSee('Keluarga Dua')->assertDontSee('Keluarga Tiga')
            ->assertSee('dari 2 keluarga (50%)');
        $lihat(['kelas' => $k7->id])->assertSee('Ibu Aminah')->assertDontSee('Keluarga Dua')->assertSee('dari 1 keluarga (100%)');
        $lihat(['kelas' => 'tanpa'])->assertSee('Keluarga Tiga')->assertDontSee('Keluarga Dua');
        // Gabung kelas + status; nilai kelas aneh diabaikan.
        $lihat(['kelas' => $k8->id, 'status' => 'selesai'])->assertSee('Ibu Aminah')->assertDontSee('Keluarga Dua');
        $lihat(['kelas' => 'x;drop'])->assertSee('Keluarga Tiga')->assertSee('Keluarga Dua');
    }

    public function test_saring_per_jenjang(): void
    {
        \App\Models\Jenjang::firstOrCreate(['kode' => 'SMA'], ['nama' => 'SMA', 'jumlah_tingkat' => 3]);
        $dua = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Umar', 'nama' => 'Keluarga SMA', 'telepon' => '0855', 'status' => 'aktif']);
        Santri::create(['no_pendaftaran' => 'ZZVW-7', 'nama' => 'Santri SMA', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMA',
            'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $dua->id]);
        $lihat = fn (array $p = []) => $this->actingAs($this->admin)->get(route('wali.verifikasi', $p))->assertOk();

        $lihat()->assertSee('<option value="SMA" >SMA</option>', false)->assertSee('Keluarga SMA')->assertSee('Ibu Aminah');
        $lihat(['jenjang' => 'SMA'])->assertSee('Keluarga SMA')->assertDontSee('Ibu Aminah');
        $lihat(['jenjang' => 'SMP'])->assertSee('Ibu Aminah')->assertDontSee('Keluarga SMA');
        // Jenjang tak dikenal diabaikan.
        $lihat(['jenjang' => 'ZZZ'])->assertSee('Keluarga SMA')->assertSee('Ibu Aminah');
    }

    public function test_saring_per_tanggal(): void
    {
        $dua = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Umar', 'telepon_ayah' => '0833', 'nama' => 'Bapak Umar', 'telepon' => '0833', 'status' => 'aktif']);
        Santri::create(['no_pendaftaran' => 'ZZVW-T', 'nama' => 'Bilal', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $dua->id]);

        $this->travelTo('2026-12-01 08:00:00');
        $a = $this->link();
        $b = (new LinkVerifikasi)->buat($dua->id, now(), $this->admin->id_pengguna);
        $a->update(['dikirim_pada' => '2026-12-02 09:00', 'dibuka_pertama' => '2026-12-03 09:00', 'dibuka_terakhir' => '2026-12-05 09:00',
            'selesai_pada' => '2026-12-05 23:30', 'selesai_peran' => 'ibu', 'selesai_email' => 'aminah@contoh.id']);
        $b->update(['dikirim_pada' => '2026-12-04 09:00', 'dibuka_pertama' => '2026-12-06 09:00', 'dibuka_terakhir' => '2026-12-08 09:00']);
        $this->travelTo('2026-12-10 08:00:00');

        $nama = fn (array $p) => $this->actingAs($this->admin)->get(route('wali.verifikasi', $p))->assertOk()
            ->viewData('rows')->map(fn ($r) => $r['wali']->nama)->all();

        // Ujung rentang ikut terhitung, termasuk jam malam di hari terakhir.
        $this->assertSame(['Ibu Aminah'], $nama(['tanggal' => 'selesai', 'dari' => '2026-12-05', 'sampai' => '2026-12-05']));
        $this->assertSame([], $nama(['tanggal' => 'selesai', 'dari' => '2026-12-06']), 'yang belum selesai tak ikut');
        $this->assertSame(['Bapak Umar'], $nama(['tanggal' => 'dikirim', 'dari' => '2026-12-03']));
        $this->assertSame(['Ibu Aminah'], $nama(['tanggal' => 'dibuka_pertama', 'sampai' => '2026-12-05']));
        $this->assertSame(['Bapak Umar'], $nama(['tanggal' => 'dibuka_terakhir', 'dari' => '2026-12-06', 'sampai' => '2026-12-08']));
        $this->assertCount(2, $nama(['tanggal' => 'dibuat', 'dari' => '2026-12-01', 'sampai' => '2026-12-01']));
        $this->assertCount(2, $nama(['tanggal' => 'mulai', 'dari' => '2026-12-01', 'sampai' => '2026-12-01']));
        $this->assertCount(2, $nama(['tanggal' => 'berakhir', 'dari' => '2026-12-30', 'sampai' => '2026-12-30']), 'hari terakhir link bisa dibuka');

        // Digabung dengan status; rentang terbalik ditukar; isian tak sah diabaikan.
        $this->assertSame([], $nama(['tanggal' => 'dikirim', 'dari' => '2026-12-03', 'status' => 'selesai']));
        $this->assertSame(['Bapak Umar'], $nama(['tanggal' => 'dikirim', 'dari' => '2026-12-04', 'sampai' => '2026-12-03']));
        $this->assertCount(2, $nama(['tanggal' => 'ngawur', 'dari' => '2026-13-45']));

        // Angka tombol status ikut tanggal, persen selesai tidak; tautan status membawa tanggalnya.
        $r = $this->get(route('wali.verifikasi', ['tanggal' => 'dikirim', 'dari' => '2026-12-03']))
            ->assertSee('Semua · 1')->assertSee('dari 2 keluarga (50%)')->assertSee('Tanggal dikirim: 4 Des 2026')
            ->assertSee(route('wali.verifikasi', ['status' => 'dibuka', 'tanggal' => 'dikirim', 'dari' => '2026-12-03']));
        $this->assertSame(1, $r->viewData('hitung')['selesai']);

        // Verifikasi ulang: tanggal selesai sebelumnya tetap ditemukan.
        $this->link();
        $this->assertSame(['Ibu Aminah'], $nama(['tanggal' => 'selesai', 'sampai' => '2026-12-05']));
    }

    public function test_daftar_wali_menampilkan_anak_bertaut_ke_detail_santri(): void
    {
        $this->actingAs($this->admin)->get(route('wali.index'))->assertOk()
            ->assertSee('AHMAD')->assertSee('NIS 2425001')
            ->assertSee('href="'.route('santri.show', $this->ahmad->id).'"', false);
    }

    public function test_kirim_wa_menandai_terkirim_dan_membuka_wa_me(): void
    {
        $v = $this->link();
        $res = $this->actingAs($this->admin)->get(route('wali.verifikasi.wa', $v->id));

        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $res->headers->get('Location'));
        $this->assertStringContainsString(rawurlencode(LinkVerifikasi::url($v)), $res->headers->get('Location'));
        $this->assertStringContainsString(rawurlencode('SANAD Wali, Portal Wali Al Wafi International Islamic Boarding School'), $res->headers->get('Location'));
        $this->assertNotNull($v->fresh()->dikirim_pada);
    }

    /** Kartu QR link verifikasi (21 Des 2026): per keluarga & massal per jenjang/kelas, tercatat di Log Aktivitas. */
    public function test_kartu_qr_per_keluarga_dan_massal(): void
    {
        \App\Models\Jenjang::firstOrCreate(['kode' => 'SMA'], ['nama' => 'SMA', 'jumlah_tingkat' => 3]);
        $dua = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Umar', 'nama' => 'Keluarga SMA', 'telepon' => '0855', 'status' => 'aktif']);
        Santri::create(['no_pendaftaran' => 'ZZVW-8', 'nama' => 'Santri SMA', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMA',
            'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $dua->id]);
        $v = $this->link();
        $v2 = (new LinkVerifikasi)->buat($dua->id, now(), $this->admin->id_pengguna);

        $this->actingAs($this->admin)->get(route('wali.verifikasi'))->assertOk()
            ->assertSee(route('wali.verifikasi.qr', $v->id))->assertSee('Cetak kartu QR');
        $this->actingAs($this->admin)->get(route('wali.verifikasi.qr', $v->id))->assertOk()
            ->assertSee('Keluarga Ibu Aminah')->assertSee('data:image/png;base64,', false)->assertSee(LinkVerifikasi::url($v))
            ->assertDontSee('Keluarga SMA')
            // 22 Des 2026: bawaannya QR besar di layar, kartu cetak lewat tombol Cetak (?cetak=1).
            ->assertSee(route('wali.verifikasi.qr', ['id' => $v->id, 'cetak' => 1]), false)->assertDontSee('potong di garis putus-putus');
        $this->actingAs($this->admin)->get(route('wali.verifikasi.qr', ['id' => $v->id, 'cetak' => 1]))->assertOk()
            ->assertSee('potong di garis putus-putus')->assertSee('Keluarga Ibu Aminah');
        $this->assertDatabaseHas('activity_log', ['aksi' => 'cetak_qr_verifikasi_wali']);

        $this->actingAs($this->admin)->get(route('wali.verifikasi.cetak_qr'))->assertOk()->assertSee('Keluarga Ibu Aminah')->assertSee('Keluarga SMA');
        $this->actingAs($this->admin)->get(route('wali.verifikasi.cetak_qr', ['jenjang' => 'SMA']))->assertOk()
            ->assertSee('Keluarga SMA')->assertDontSee('Keluarga Ibu Aminah');

        // Link selesai / dicabut tidak dicetak.
        (new LinkVerifikasi)->cabut($v2);
        $this->actingAs($this->admin)->get(route('wali.verifikasi.cetak_qr', ['jenjang' => 'SMA']))->assertSessionHas('error');
        // Saklar mati = tak ada QR.
        (new LinkVerifikasi)->aturAktif(false, null);
        $this->actingAs($this->admin)->get(route('wali.verifikasi.qr', $v->id))->assertSessionHas('error');
    }

    public function test_link_baru_mencabut_yang_lama(): void
    {
        $lama = $this->link();
        $baru = $this->link();

        $this->assertNotNull($lama->fresh()->dicabut_pada);
        $this->get(route('portal.verifikasi.buka', LinkVerifikasi::kode($lama)))->assertSee('sudah diganti');
        $this->get(route('portal.verifikasi.buka', LinkVerifikasi::kode($baru)))->assertSee('Anda membuka sebagai');
    }

    // ---- Wali ----

    public function test_link_belum_mulai_dan_kedaluwarsa_ditolak(): void
    {
        $v = $this->link(now()->addDays(3));
        $this->get(route('portal.verifikasi.buka', LinkVerifikasi::kode($v)))->assertSee('baru bisa dibuka mulai')->assertDontSee('Anda membuka sebagai');

        $v->update(['berlaku_mulai' => now()->subDays(40), 'berlaku_sampai' => now()->subDays(10)]);
        $this->get(route('portal.verifikasi.buka', LinkVerifikasi::kode($v)))->assertSee('Masa berlaku link ini sudah habis');
    }

    /** Isian langkah ① apa adanya + $ubah. */
    private function isianKeluarga(array $ubah = []): array
    {
        $isi = ['nik' => '', 'alamat' => (string) $this->wali->fresh()->alamat];
        foreach (['ayah', 'ibu', 'wali'] as $p) {
            $isi += ["nama_{$p}" => (string) $this->wali->{"nama_{$p}"}, "telepon_{$p}" => (string) $this->wali->{"telepon_{$p}"},
                "email_{$p}" => (string) $this->wali->{"email_{$p}"}, "pekerjaan_{$p}" => '', "pekerjaan_lain_{$p}" => '', "pendapatan_{$p}" => ''];
        }

        return $ubah + $isi;
    }

    public function test_mode_verifikasi_menutup_dompet_dan_pembayaran(): void
    {
        $this->masukLewatLink($this->link());

        $this->get(route('portal.verifikasi.ringkasan'))->assertRedirect(route('portal.verifikasi.wali'));
        $this->get(route('portal.verifikasi.wali'))->assertOk()->assertSee('Ibu Aminah')->assertSee('aminah@contoh.id')
            ->assertSee('Data Wali')->assertSee('Data Santri')->assertSee('Sedang diisi');
        $this->get(route('portal.data'))->assertOk();
        foreach (['portal.beranda', 'portal.dompet', 'portal.tagihan', 'portal.akun', 'portal.pin'] as $rute) {
            $this->get(route($rute))->assertRedirect(route('portal.verifikasi.ringkasan'));
        }
    }

    public function test_link_dicabut_di_tengah_jalan_menutup_sesi(): void
    {
        $v = $this->link();
        $this->masukLewatLink($v);
        (new LinkVerifikasi)->cabut($v);

        $this->get(route('portal.data'))->assertRedirect(route('portal.masuk'));
        $this->assertGuest('wali');
    }

    public function test_alur_bertahap_tanpa_kode_tanpa_password(): void
    {
        $v = $this->link();
        $this->masukLewatLink($v);

        // Langkah tak bisa dilompati.
        $this->get(route('portal.verifikasi.santri'))->assertRedirect(route('portal.verifikasi.wali'));
        $this->get(route('portal.verifikasi.konfirmasi'))->assertRedirect(route('portal.verifikasi.ringkasan'));
        $this->post(route('portal.verifikasi.selesai'), ['setuju' => '1'])->assertRedirect(route('portal.verifikasi.ringkasan'));

        // ① Email ayah & ibu diisi sekaligus, TANPA kode (keputusan user 2 Nov 2026).
        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga(['alamat' => 'Jl. Baru 9', 'email_ayah' => 'Hasan@Contoh.id']))
            ->assertRedirect(route('portal.verifikasi.santri'));
        $this->assertSame('hasan@contoh.id', $this->wali->fresh()->email_ayah);
        $this->assertSame('Jl. Baru 9', $this->wali->fresh()->alamat);
        Notification::assertSentOnDemandTimes(KodeMasukWali::class, 0);

        // ② Data santri.
        $this->get(route('portal.verifikasi.santri'))->assertOk()->assertSee('AHMAD')->assertSee('tidak wajib')->assertSee('wajib diisi');
        $this->put(route('portal.verifikasi.santri'), ['santri' => [$this->ahmad->id => ['jenis_kelamin' => 'L', 'tempat_lahir' => '', 'tanggal_lahir' => '']]])
            ->assertSessionHasErrors(["santri.{$this->ahmad->id}.tempat_lahir", "santri.{$this->ahmad->id}.tanggal_lahir"]);
        $this->put(route('portal.verifikasi.santri'), ['santri' => [$this->ahmad->id => ['jenis_kelamin' => 'L', 'tempat_lahir' => 'Bogor', 'tanggal_lahir' => '2013-05-02']]])
            ->assertRedirect(route('portal.verifikasi.konfirmasi'));
        $this->assertSame('Bogor', $this->ahmad->fresh()->tempat_lahir);

        // ③ Ringkasan + centang — tanpa isian password.
        $this->get(route('portal.verifikasi.konfirmasi'))->assertOk()->assertSee('hasan@contoh.id')->assertSee('Sudah diisi')
            ->assertDontSee('name="sandi"', false);
        $this->post(route('portal.verifikasi.selesai'), [])->assertSessionHasErrors('setuju');
        $this->post(route('portal.verifikasi.selesai'), ['setuju' => '1'])->assertRedirect(route('portal.verifikasi.terima_kasih'));
        $this->assertFalse(\App\Services\PortalWali\KataSandiWali::punya($this->wali, 'ibu'), 'password dibuat saat masuk pertama kali');
        $v->refresh();
        $this->assertNotNull($v->selesai_pada);
        $this->assertSame('ibu', $v->selesai_peran);
        $this->assertSame('aminah@contoh.id', $v->selesai_email);

        // Halaman penutup: ringkasan + petunjuk masuk pertama kali, sesinya berakhir.
        $this->get(route('portal.verifikasi.terima_kasih'))->assertOk()
            ->assertSee('Syukron, pembaharuan data telah selesai')->assertSee('AHMAD')
            ->assertSee('Ibu Aminah')->assertSee('aminah@contoh.id')->assertSee('081234567890')
            ->assertSee('Cara masuk Portal Wali pertama kali')->assertSee('Tutup');
        $this->assertGuest('wali');
        $this->get(route('portal.beranda'))->assertRedirect(route('portal.masuk'));
        $this->get(route('portal.verifikasi.buka', LinkVerifikasi::kode($v)))->assertSee('sudah selesai');
        Notification::assertSentOnDemandTimes(KodeMasukWali::class, 0);
    }

    /** Dua anak (11 Nov 2026): semua panel tertutup dulu + petunjuk jumlah anak; satu anak tetap langsung terbuka. */
    public function test_dua_santri_ditampilkan_sebagai_daftar_tertutup_dulu(): void
    {
        $v = $this->link();
        $this->masukLewatLink($v);
        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga(['alamat' => 'Jl. Baru 9']))->assertRedirect(route('portal.verifikasi.santri'));

        $satu = $this->get(route('portal.verifikasi.santri'))->assertOk()->assertDontSee('Ada 1 santri terdaftar')->getContent();
        $this->assertStringContainsString('{ buka: true }', $satu);

        Santri::create(['no_pendaftaran' => 'ZZVW-2', 'nis' => '2425002', 'nama' => 'Fatimah', 'jenis_kelamin' => 'P',
            'tanggal_lahir' => '2015-01-01', 'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id]);
        $dua = $this->get(route('portal.verifikasi.santri'))->assertOk()
            ->assertSee('Ada 2 santri terdaftar. Ketuk Periksa pada setiap nama untuk memeriksa datanya.')
            ->assertSee('AHMAD')->assertSee('FATIMAH')->getContent();
        $this->assertStringNotContainsString('{ buka: true }', $dua, 'tak ada panel anak yang terbuka lebih dulu');
    }

    public function test_email_sendiri_wajib_diisi(): void
    {
        $this->masukLewatLink($this->link(), 'ayah');
        $this->get(route('portal.verifikasi.wali'))->assertOk()->assertSee('name="email_ayah"', false);

        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga())->assertSessionHasErrors('email_ayah');
        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga(['email_ayah' => 'bukan-email']))->assertSessionHasErrors('email_ayah');
        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga(['email_ayah' => 'hasan@contoh.id']))
            ->assertRedirect(route('portal.verifikasi.santri'));
        $this->assertSame('hasan@contoh.id', $this->wali->fresh()->email_ayah);
    }

    public function test_email_yang_sudah_dipakai_masuk_tak_bisa_diganti_dari_verifikasi(): void
    {
        // Ibu sudah punya password → ayah (pemegang link) tak boleh mengganti emailnya.
        (new \App\Services\PortalWali\KataSandiWali)->simpan($this->wali, 'ibu', 'rahasia123', 'rahasia123');
        $this->masukLewatLink($this->link(), 'ayah');

        $this->get(route('portal.verifikasi.wali'))->assertOk()->assertDontSee('name="email_ibu"', false)->assertSee('Sudah dipakai masuk Portal Wali');
        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga(['email_ayah' => 'hasan@contoh.id', 'email_ibu' => 'penyusup@contoh.id']))
            ->assertRedirect(route('portal.verifikasi.santri'));
        $this->assertSame('aminah@contoh.id', $this->wali->fresh()->email_ibu, 'isian email ibu diabaikan');
    }

    public function test_satu_email_untuk_dua_orang_ditolak(): void
    {
        $this->masukLewatLink($this->link(), 'ayah');

        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga(['email_ayah' => 'aminah@contoh.id']))
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'lebih dari satu orang'));
        $this->assertNull($this->wali->fresh()->email_ayah);
    }

    // ---- Verifikasi dua langkah (NIS) ----

    public function test_nis_salah_ditolak_dan_dibatasi_per_link(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $v = $this->link();
        $kode = LinkVerifikasi::kode($v);
        RateLimiter::clear('verifikasi-nis:'.$v->id);

        $this->post(route('portal.verifikasi.buka', $kode), ['peran' => 'ibu'])->assertSessionHasErrors('nis');
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('portal.verifikasi.buka', $kode), ['peran' => 'ibu', 'nis' => '9999999'])
                ->assertSessionHas('error', fn ($e) => str_contains($e, 'NIS tidak cocok'));
        }
        // Ke-6: diblokir walau NIS-nya kini benar.
        $this->post(route('portal.verifikasi.buka', $kode), ['peran' => 'ibu', 'nis' => '2425001'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'Terlalu banyak percobaan'));
        $this->assertGuest('wali');
    }

    public function test_keluarga_tanpa_nis_atau_calon_melewati_langkah_nis(): void
    {
        $this->ahmad->update(['status' => 'calon']);
        $kode = LinkVerifikasi::kode($this->link());

        $this->get(route('portal.verifikasi.buka', $kode))->assertOk()->assertDontSee('NIS salah satu anak');
        $this->post(route('portal.verifikasi.buka', $kode), ['peran' => 'ibu'])->assertRedirect(route('portal.verifikasi.ringkasan'));
    }

    // ---- Nama santri dikunci ----

    public function test_nama_santri_hanya_bisa_diubah_admin(): void
    {
        $staf = User::create(['username' => 'zzvw_staf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => false, 'status' => 'aktif']);
        \App\Models\HakAksesModul::create(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => 'santri',
            'lihat' => true, 'buat' => false, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        $isian = ['id_wali' => $this->wali->id, 'nama' => 'Nama Diganti', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP', 'tingkat' => 1,
            'tanggal_lahir' => '2013-05-02'];

        $this->actingAs($staf)->get(route('santri.edit', $this->ahmad->id))->assertOk()->assertDontSee('name="nama"', false);
        $this->actingAs($staf)->put(route('santri.update', $this->ahmad->id), $isian)->assertRedirect(route('santri.show', $this->ahmad->id));
        $this->assertSame('AHMAD', $this->ahmad->fresh()->nama, 'staf non-admin: nama diabaikan');

        $this->actingAs($this->admin)->put(route('santri.update', $this->ahmad->id), $isian);
        $this->assertSame('NAMA DIGANTI', $this->ahmad->fresh()->nama);
    }

    public function test_salin_pesan_berisi_teks_wa_lengkap(): void
    {
        $this->link();
        // Frasa penutup pesan WA hanya muncul di halaman staf lewat tombol salin.
        $this->actingAs($this->admin)->get(route('wali.verifikasi'))->assertOk()
            ->assertSee('Salin pesan')->assertSee('Jazakumullah khairan')->assertSee('mohon tidak dibagikan');
    }

    public function test_email_keluarga_lain_ditolak(): void
    {
        Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Lain', 'telepon_ayah' => '0833', 'email_ayah' => 'lain@contoh.id',
            'nama' => 'Lain', 'telepon' => '0833', 'status' => 'aktif']);
        $this->masukLewatLink($this->link());

        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga(['email_ayah' => 'lain@contoh.id']))
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'keluarga santri lain'));
        $this->assertNull($this->wali->fresh()->email_ayah);
        Notification::assertNothingSent();
    }

    public function test_mode_verifikasi_tanpa_kabar_staf_tapi_jejak_tetap(): void
    {
        $this->masukLewatLink($this->link());
        $this->put(route('portal.verifikasi.wali'), $this->isianKeluarga(['alamat' => 'Jl. Baru 9']))->assertRedirect(route('portal.verifikasi.santri'));

        $this->assertSame('Jl. Baru 9', $this->wali->fresh()->alamat);
        $this->assertSame(0, \App\Models\Notification::where('jenis', \App\Services\PortalWali\UbahDataWali::JENIS_NOTIF)->count());
        $this->assertSame(1, \App\Models\ActivityLog::where('aksi', 'ubah_data_portal')->count());
    }

    // ---- Saklar & akhiri ----

    public function test_saklar_staf_menutup_dan_membuka_lagi_tanpa_mencabut_link(): void
    {
        $v = $this->link();
        $this->masukLewatLink($v);

        // Staf menonaktifkan lewat layar — tanpa SSH.
        $this->actingAs($this->admin)->post(route('wali.verifikasi.saklar'), ['aktif' => 0])->assertSessionHas('status');
        $this->assertFalse(LinkVerifikasi::aktif());
        $this->assertSame($this->admin->id_pengguna, LinkVerifikasi::pengaturan()->diubah_oleh);

        $this->get(route('portal.data'))->assertRedirect(route('portal.masuk'));
        $this->assertGuest('wali');
        $this->get(route('portal.verifikasi.buka', LinkVerifikasi::kode($v)))->assertSee('sedang tidak dibuka');
        $this->get(route('portal.verifikasi.cari'))->assertSee('sedang tidak dibuka');
        $this->actingAs($this->admin)->post(route('wali.verifikasi.massal'), ['mulai' => now()->format('Y-m-d')])->assertSessionHas('error');
        $this->actingAs($this->admin)->get(route('wali.verifikasi'))->assertOk()->assertSee('NONAKTIF')->assertSee('Aktifkan');
        $this->assertNull($v->fresh()->dicabut_pada, 'nonaktif ≠ dicabut');

        // Diaktifkan lagi: link yang sama hidup kembali.
        $this->actingAs($this->admin)->post(route('wali.verifikasi.saklar'), ['aktif' => 1]);
        $this->get(route('portal.verifikasi.buka', LinkVerifikasi::kode($v)))->assertSee('Anda membuka sebagai');
        // Dua tekanan staf tercatat (yang di setUp tanpa pelaku).
        $this->assertSame(2, \App\Models\ActivityLog::where('aksi', 'like', 'verifikasi_wali_%')
            ->where('id_pengguna', $this->admin->id_pengguna)->count());
    }

    public function test_keluarga_yang_selesai_bisa_diverifikasi_ulang(): void
    {
        $lama = $this->link();
        $lama->update(['selesai_pada' => now()->subDays(2), 'selesai_peran' => 'ibu', 'selesai_email' => 'aminah@contoh.id']);

        // Tombol massal biasa melewatinya; dengan "termasuk yang sudah selesai" ikut dibuatkan.
        $this->actingAs($this->admin)->post(route('wali.verifikasi.massal'), ['mulai' => now()->format('Y-m-d')]);
        $this->assertSame(1, VerifikasiWali::count());
        $this->actingAs($this->admin)->get(route('wali.verifikasi'))->assertSee('Verifikasi ulang');

        $this->actingAs($this->admin)->post(route('wali.verifikasi.massal'), ['mulai' => now()->format('Y-m-d'), 'ulang' => 1]);
        $baru = VerifikasiWali::whereNull('dicabut_pada')->sole();
        $this->assertNotSame($lama->id, $baru->id);
        $this->assertNotNull($lama->fresh()->selesai_pada, 'riwayat selesai tetap tersimpan');

        $this->actingAs($this->admin)->get(route('wali.verifikasi'))->assertSee('pernah selesai');
        $this->masukLewatLink($baru);
        $this->get(route('portal.verifikasi.wali'))->assertOk();
    }

    public function test_akhiri_mencabut_yang_belum_selesai_saja(): void
    {
        $belum = $this->link();
        $lain = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Selesai', 'telepon_ayah' => '0844', 'nama' => 'Selesai', 'telepon' => '0844', 'status' => 'aktif']);
        $selesai = (new LinkVerifikasi)->buat($lain->id, now(), null);
        $selesai->update(['selesai_pada' => now(), 'selesai_peran' => 'ayah', 'selesai_email' => 'x@contoh.id']);

        $this->actingAs($this->admin)->post(route('wali.verifikasi.akhiri'))->assertSessionHas('status');

        $this->assertNotNull($belum->fresh()->dicabut_pada);
        $this->assertNull($selesai->fresh()->dicabut_pada, 'riwayat selesai dibiarkan');
    }

    // ---- Jalur cadangan ----

    public function test_cadangan_membuka_link_yang_sedang_berlaku(): void
    {
        $v = $this->link();

        $this->post(route('portal.verifikasi.cari'), ['nis' => '2425001', 'tanggal_lahir' => '2013-05-02', 'hp' => '7890'])
            ->assertRedirect(route('portal.verifikasi.buka', LinkVerifikasi::kode($v)));
    }

    public function test_cadangan_salah_atau_tanpa_link_pesannya_seragam_dan_dibatasi(): void
    {
        // Batas per-IP rute (throttle:5,1) dimatikan: yang diuji di sini batas per-NIS,
        // yang tetap berlaku walau penebak berganti jaringan.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        // Benar semua, tapi keluarga belum dikirimi link → pesan yang SAMA dengan isian salah.
        $tanpaLink = $this->post(route('portal.verifikasi.cari'), ['nis' => '2425001', 'tanggal_lahir' => '2013-05-02', 'hp' => '7890']);
        $pesan = session('error');
        $this->assertNotNull($pesan);

        $this->link();
        $this->post(route('portal.verifikasi.cari'), ['nis' => '2425001', 'tanggal_lahir' => '2013-05-03', 'hp' => '7890'])
            ->assertSessionHas('error', $pesan);
        $this->post(route('portal.verifikasi.cari'), ['nis' => '2425001', 'tanggal_lahir' => '2013-05-02', 'hp' => '1111'])
            ->assertSessionHas('error', $pesan);

        for ($i = 0; $i < 3; $i++) {
            $this->post(route('portal.verifikasi.cari'), ['nis' => '2425001', 'tanggal_lahir' => '2013-05-02', 'hp' => '1111']);
        }
        // Percobaan ke-6: diblokir, walau kini isiannya benar.
        $this->post(route('portal.verifikasi.cari'), ['nis' => '2425001', 'tanggal_lahir' => '2013-05-02', 'hp' => '7890'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'Terlalu banyak percobaan'));
    }
}
