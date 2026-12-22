<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Jenjang;
use App\Models\Level;
use App\Models\Santri;
use App\Models\SesiWawancara;
use App\Models\TemplateWawancara;
use App\Models\User;
use App\Models\Wali;
use App\Services\Ppsb\Wawancara;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * Wawancara & observasi PPSB (keputusan user 21 Des 2026): template disalin dari sistem lama, pewawancara tanpa akun
 * ERP lewat QR di layar staf, link terikat ke HP pertama, terkunci setelah Selesai, hasil rahasia.
 */
class WawancaraPpsbTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Santri $calon;

    protected function setUp(): void
    {
        parent::setUp();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'zzww_admin', 'nama' => 'Admin', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        Jenjang::create(['kode' => 'J001', 'nama' => 'SDTQ', 'jumlah_tingkat' => 6]);
        $wali = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Pak Umar', 'nama' => 'Pak Umar', 'telepon' => '0811', 'status' => 'aktif']);
        $this->calon = Santri::create(['no_pendaftaran' => 'ZZWW-1', 'nama' => 'Zaid', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'J002', 'jalur' => 'reguler', 'status' => 'terverifikasi', 'id_wali' => $wali->id]);
    }

    private function template(string $nama = 'Form Interview Calon Siswa SMP/SMA'): TemplateWawancara
    {
        return TemplateWawancara::where('nama', $nama)->sole();
    }

    private function sesi(): SesiWawancara
    {
        return (new Wawancara)->buatSesi(['id_santri' => $this->calon->id, 'id_template' => $this->template()->id,
            'pewawancara_nama' => 'Ustadz Hamid', 'kode_karyawan' => null, 'jadwal' => now()->addDay()->format('Y-m-d H:i'), 'tempat' => 'Ruang PPSB'],
            $this->admin->id_pengguna);
    }

    /** Kode link dari QR (staf menampilkan QR → kode tersimpan terenkripsi). */
    private function kodeQr(SesiWawancara $sesi): string
    {
        $this->actingAs($this->admin)->get(route('wawancara.qr', $sesi))->assertOk()->assertSee('Ustadz Hamid')->assertSee('data:image/png;base64', false);

        return Crypt::decryptString($sesi->refresh()->token_enkripsi);
    }

    public function test_empat_template_lama_tersalin_lengkap(): void
    {
        $this->assertSame(4, TemplateWawancara::count());
        $jumlah = TemplateWawancara::all()->mapWithKeys(fn ($t) => [$t->nama => $t->jumlahPertanyaan()])->all();
        $this->assertSame([
            'Form Interview Calon Orang Tua Siswa SDTQ' => 21, 'Form Interview Calon Orang Tua Siswa SMP/SMA' => 19,
            'Form Interview Calon Siswa SMP/SMA' => 16, 'Form Observasi Calon Siswa SDTQ' => 13,
        ], collect($jumlah)->sortKeys()->all());
        $obs = $this->template('Form Observasi Calon Siswa SDTQ');
        $this->assertSame(['Kesiapan Akademik Dasar (Usia Dini)', 'Keislaman & Pembiasaan Adab'], $obs->bagian->pluck('nama')->all());
        $p = $obs->bagian->first()->pertanyaan->first();
        $this->assertSame('Literasi Awal', $p->sub_aspek);
        $this->assertCount(4, $p->pilihan());
        // kolom kosong di formulir kertas tak ikut jadi pilihan
        $ya = $this->template('Form Interview Calon Siswa SMP/SMA')->bagian->first()->pertanyaan->last();
        $this->assertSame(['Ya', 'Tidak'], $ya->pilihan());
        $this->assertSame('Jika ya, sebutkan jenis kegiatannya.', $ya->tindak_lanjut);
    }

    public function test_template_dipakai_terkunci_dan_bisa_diduplikat(): void
    {
        $tpl = $this->template();
        $this->actingAs($this->admin)->get(route('template_wawancara.index'))->assertOk()->assertSee($tpl->nama);
        $this->get(route('template_wawancara.edit', $tpl))->assertOk();

        $this->sesi();
        $this->put(route('template_wawancara.update', $tpl), ['nama' => 'Ganti', 'jenis' => 'calon',
            'struktur' => json_encode([['nama' => 'A', 'pertanyaan' => [['teks' => 'X?', 'tipe' => 'teks']]]])])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Duplikat'));
        $this->assertSame('Form Interview Calon Siswa SMP/SMA', $tpl->refresh()->nama);
        $this->delete(route('template_wawancara.destroy', $tpl))->assertSessionHas('error');
        // Isi terkunci, tetapi aktif/nonaktif tetap bisa (audit 22 Des 2026).
        $this->get(route('template_wawancara.show', $tpl))->assertSee('Nonaktifkan');
        $this->post(route('template_wawancara.aktif', $tpl))->assertSessionHas('status');
        $this->assertFalse($tpl->refresh()->aktif);
        $this->post(route('template_wawancara.aktif', $tpl));
        $this->assertTrue($tpl->refresh()->aktif);

        $this->post(route('template_wawancara.duplikat', $tpl))->assertRedirect();
        $salinan = TemplateWawancara::where('nama', $tpl->nama.' (salinan)')->sole();
        $this->assertFalse($salinan->aktif);
        $this->assertSame(16, $salinan->jumlahPertanyaan());

        // template baru dari builder; pilihan kurang dari dua ditolak
        $this->post(route('template_wawancara.store'), ['nama' => 'Baru', 'jenis' => 'observasi', 'aktif' => 1, 'jenjang' => ['J001'],
            'struktur' => json_encode([['nama' => 'Adab', 'pertanyaan' => [['teks' => 'Salam?', 'tipe' => 'pilihan', 'opsi' => ['Ya'], 'wajib' => true]]]])])
            ->assertSessionHas('error');
        $this->post(route('template_wawancara.store'), ['nama' => 'Baru', 'jenis' => 'observasi', 'aktif' => 1, 'jenjang' => ['J001'],
            'struktur' => json_encode([['nama' => 'Adab', 'pertanyaan' => [['teks' => 'Salam?', 'tipe' => 'pilihan', 'opsi' => ['Ya', '', 'Tidak'], 'wajib' => true], ['teks' => '']]]])])
            ->assertRedirect();
        $baru = TemplateWawancara::where('nama', 'Baru')->sole();
        $this->assertSame(1, $baru->jumlahPertanyaan());
        $this->assertSame(['J001'], $baru->jenjang->pluck('kode')->all());

        // template khusus SDTQ tak bisa dipakai untuk calon SMP
        $this->post(route('wawancara.store'), ['id_santri' => $this->calon->id, 'id_template' => $baru->id, 'pewawancara_nama' => 'X'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak berlaku untuk jenjang SMP'));
    }

    public function test_link_terikat_hp_pertama_draf_selesai_lalu_terkunci(): void
    {
        $this->actingAs($this->admin)->post(route('wawancara.store'), ['id_santri' => $this->calon->id, 'id_template' => $this->template()->id,
            'pewawancara_nama' => 'Ustadz Hamid', 'jadwal' => now()->addDay()->format('Y-m-d\TH:i'), 'tempat' => 'Ruang PPSB'])->assertRedirect();
        $sesi = SesiWawancara::sole();
        $kode = $this->kodeQr($sesi);
        $this->assertSame($kode, $this->kodeQr($sesi), 'QR ditampilkan ulang = kode yang sama');
        auth()->logout();

        // HP pertama memindai → terikat (cookie)
        $buka = $this->get(route('wawancara_link.form', $kode))->assertOk()->assertSee('ZAID')->assertSee('Ustadz Hamid')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $cookie = collect($buka->headers->getCookies())->first(fn ($c) => $c->getName() === 'wawancara_hp_'.$sesi->id);
        $this->assertNotNull($cookie);
        $this->assertNotNull($sesi->refresh()->perangkat_hash);

        // HP lain (tanpa cookie) ditolak
        $this->get(route('wawancara_link.form', $kode))->assertStatus(403)->assertSee('terikat ke perangkat lain');

        $hp = fn () => $this->withCookie('wawancara_hp_'.$sesi->id, $this->nilaiCookie($cookie));
        $hp()->get(route('wawancara_link.form', $kode))->assertOk();

        $soal = (new Wawancara)->pertanyaanSesi($sesi);
        $durasi = $soal->firstWhere('teks', 'Berapa durasi menggunakan HP dalam sehari?');
        $hp()->post(route('wawancara_link.simpan', $kode), ['aksi' => 'draf', 'j' => [$durasi->id => ['jawaban' => '2 Jam', 'keterangan' => 'malam saja']]])
            ->assertRedirect(route('wawancara_link.form', $kode));
        $this->assertSame('2 Jam', $sesi->jawaban()->where('id_pertanyaan', $durasi->id)->value('jawaban'));

        // jawaban di luar pilihan ditolak
        $hp()->post(route('wawancara_link.simpan', $kode), ['aksi' => 'draf', 'j' => [$durasi->id => ['jawaban' => '9 Jam']]])->assertSessionHas('error');

        // selesai dengan soal wajib kosong → ditolak, draf tetap
        $hp()->post(route('wawancara_link.simpan', $kode), ['aksi' => 'selesai', 'rekomendasi' => 'direkomendasikan'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'wajib belum dijawab'));
        $this->assertSame('belum', $sesi->refresh()->status);

        $isian = [];
        foreach ($soal as $p) {
            $isian[$p->id] = ['jawaban' => $p->tipe === 'teks' ? 'Membaca buku' : $p->pilihan()[0]];
        }
        $hp()->post(route('wawancara_link.simpan', $kode), ['aksi' => 'selesai', 'j' => $isian, 'rekomendasi' => 'direkomendasikan', 'catatan_hasil' => 'Siap'])
            ->assertOk()->assertSee('terkunci');
        $sesi->refresh();
        $this->assertSame('selesai', $sesi->status);
        $this->assertSame('direkomendasikan', $sesi->rekomendasi);
        $this->assertNull($sesi->token_hash);

        // link mati sesudah selesai
        $hp()->get(route('wawancara_link.form', $kode))->assertStatus(410);

        // staf: hasil, cetak, kotak di detail calon; semua tercatat di log
        $this->actingAs($this->admin)->get(route('wawancara.show', $sesi))->assertOk()->assertSee('Direkomendasikan')->assertSee('malam saja');
        $this->get(route('wawancara.cetak', $sesi))->assertOk()->assertSee('RAHASIA')->assertSee('Format Interview Calon Siswa SMP');
        $this->get(route('santri.show', $this->calon->id))->assertOk()->assertSee('Wawancara &amp; Observasi', false);
        foreach (['tampilkan_qr_wawancara', 'ikat_hp_wawancara', 'tolak_hp_wawancara', 'selesai_wawancara', 'lihat_hasil_wawancara', 'cetak_hasil_wawancara'] as $aksi) {
            $this->assertTrue(ActivityLog::where('aksi', $aksi)->where('ref_id', (string) $sesi->id)->exists(), $aksi);
        }
    }

    public function test_ikat_ulang_mematikan_link_lama_dan_kedaluwarsa(): void
    {
        $sesi = $this->sesi();
        $kodeLama = $this->kodeQr($sesi);
        auth()->logout();
        $this->get(route('wawancara_link.form', $kodeLama))->assertOk();

        $this->actingAs($this->admin)->post(route('wawancara.ikat_ulang', $sesi))->assertRedirect(route('wawancara.qr', $sesi));
        $sesi->refresh();
        $this->assertNull($sesi->perangkat_hash);
        $kodeBaru = Crypt::decryptString($sesi->token_enkripsi);
        $this->assertNotSame($kodeLama, $kodeBaru);
        auth()->logout();
        $this->get(route('wawancara_link.form', $kodeLama))->assertStatus(410)->assertSee('tidak dikenal');
        $this->get(route('wawancara_link.form', $kodeBaru))->assertOk();

        // berlaku sampai jadwal + 14 hari
        $this->travelTo(now()->addDays(16));
        $this->get(route('wawancara_link.form', $kodeBaru))->assertStatus(410)->assertSee('kedaluwarsa');
        // Menampilkan QR lagi tak lagi memperpanjang batas tanpa akhir (audit 22 Des 2026).
        $this->actingAs($this->admin)->get(route('wawancara.qr', $sesi))->assertSessionHas('error', fn ($m) => str_contains($m, 'lewat 14 hari'));
        $this->assertSame($kodeBaru, Crypt::decryptString($sesi->refresh()->token_enkripsi));

        // Calon yang sudah mundur: link ikut tertutup.
        $this->travelBack();
        $this->calon->update(['status' => 'mengundurkan_diri']);
        auth()->logout();
        $this->get(route('wawancara_link.form', $kodeBaru))->assertStatus(410)->assertSee('tidak dalam proses penerimaan');
        $this->calon->update(['status' => 'terverifikasi']);

        // batal → mati
        $this->actingAs($this->admin)->post(route('wawancara.batalkan', $sesi))->assertRedirect();
        $this->assertSame('dibatalkan', $sesi->refresh()->status);
    }

    /** Kode masuk 6 digit di layar QR staf, dari layar itu sendiri (laptop tanpa kamera) — 22 Des 2026. */
    private function kodeMasuk(SesiWawancara $sesi): ?string
    {
        $html = $this->actingAs($this->admin)->get(route('wawancara.qr', $sesi))->assertOk()->getContent();
        auth()->logout();

        return preg_match('/tracking-\[0\.3em\] text-gray-900">(\d{3}) (\d{3})</', $html, $m) ? $m[1].$m[2] : null;
    }

    public function test_kode_masuk_laptop_sekali_pakai_dan_kedaluwarsa(): void
    {
        $sesi = $this->sesi();
        $kode = $this->kodeMasuk($sesi);
        $this->assertNotNull($kode, 'kode 6 digit tampil di layar QR');
        $this->assertNotSame($kode, $sesi->refresh()->kode_masuk_hash, 'tak disimpan polos');

        $this->get(route('wawancara_link.masuk'))->assertOk()->assertSee('Ketik kode 6 digit')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $salah = $kode === '000000' ? '000001' : '000000';
        $this->post(route('wawancara_link.tukar'), ['kode' => $salah])->assertRedirect(route('wawancara_link.masuk'))->assertSessionHas('error');

        // Kode benar (boleh berspasi) → link sesi; membukanya mengikat laptop ini.
        $link = Crypt::decryptString($sesi->token_enkripsi);
        $this->post(route('wawancara_link.tukar'), ['kode' => substr($kode, 0, 3).' '.substr($kode, 3)])->assertRedirect(route('wawancara_link.form', $link));
        $this->assertNull($sesi->refresh()->kode_masuk_hash, 'sekali pakai');
        $this->get(route('wawancara_link.form', $link))->assertOk()->assertSee('ZAID');
        $this->assertNotNull($sesi->refresh()->perangkat_hash);
        $this->post(route('wawancara_link.tukar'), ['kode' => $kode])->assertSessionHas('error');
        $this->assertDatabaseHas('activity_log', ['aksi' => 'kode_masuk_wawancara']);

        // Sudah terikat → layar QR tak lagi menampilkan kode.
        $this->assertNull($this->kodeMasuk($sesi));

        // Kedaluwarsa 10 menit.
        $this->actingAs($this->admin)->post(route('wawancara.ikat_ulang', $sesi));
        $kode2 = $this->kodeMasuk($sesi);
        $this->assertNotNull($kode2);
        $this->travel(11)->minutes();
        $this->post(route('wawancara_link.tukar'), ['kode' => $kode2])->assertSessionHas('error');
        $this->travelBack();

        // Menebak dibatasi 10 kali per menit per IP (dilonggarkan 22 Des 2026 untuk laptop se-jaringan).
        $status = collect(range(1, 11))->map(fn ($i) => $this->post(route('wawancara_link.tukar'), ['kode' => '12345'.$i])->getStatusCode());
        $this->assertContains(429, $status->all());
    }

    /** Saklar wawancara wajib (22 Des 2026): Selesai Seleksi menunggu minimal satu sesi selesai; bawaan mati. */
    public function test_saklar_wawancara_wajib_menahan_selesai_seleksi(): void
    {
        $this->assertFalse(\App\Services\PortalWali\SaklarPendaftaran::wawancaraWajib(), 'bawaan mati');
        $this->actingAs($this->admin)->get(route('template_wawancara.index'))->assertSee('tidak menghalangi seleksi');
        $this->put(route('template_wawancara.saklar_wajib'), ['wajib' => 1])->assertRedirect(route('template_wawancara.index'));
        $this->assertTrue(\App\Services\PortalWali\SaklarPendaftaran::wawancaraWajib());
        $this->assertDatabaseHas('activity_log', ['aksi' => 'wawancara_diwajibkan']);

        $sesi = $this->sesi(); // belum selesai → tetap ditahan
        $this->post(route('santri.aksi', [$this->calon->id, 'seleksi']))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Wawancara wajib'));
        $this->assertSame('terverifikasi', $this->calon->refresh()->status);

        $sesi->update(['status' => 'selesai', 'rekomendasi' => 'direkomendasikan', 'selesai_pada' => now()]);
        $this->post(route('santri.aksi', [$this->calon->id, 'seleksi']))->assertSessionMissing('error');
        $this->assertNotSame('terverifikasi', $this->calon->refresh()->status);
    }

    /** Rekap hasil (22 Des 2026): status & rekomendasi per jenis, saringan, tanpa jawaban, pembukaan tercatat. */
    public function test_rekap_hasil_wawancara(): void
    {
        \App\Models\TahunAjaran::create(['kode' => '2027/2028', 'status' => 'aktif']);
        $this->calon->update(['tahun_ajaran' => '2027/2028']);
        $wali = $this->calon->wali;
        $belum = Santri::create(['no_pendaftaran' => 'ZZWW-2', 'nama' => 'Bakar', 'jenis_kelamin' => 'L', 'tahun_ajaran' => '2027/2028',
            'kode_jenjang' => 'J002', 'jalur' => 'reguler', 'status' => 'terverifikasi', 'id_wali' => $wali->id]);
        $sesi = $this->sesi();
        $sesi->update(['status' => 'selesai', 'rekomendasi' => 'tidak_direkomendasikan', 'selesai_pada' => now()]);

        $r = $this->actingAs($this->admin)->get(route('wawancara.rekap', ['ta' => '2027/2028']))->assertOk()
            ->assertSee('ZAID')->assertSee('BAKAR')->assertSee('Ustadz Hamid')->assertSee('Ada yang tidak direkomendasikan');
        $this->assertDatabaseHas('activity_log', ['aksi' => 'lihat_rekap_wawancara']);

        $zaid = 'href="'.route('santri.show', $this->calon->id).'"';
        $bakar = 'href="'.route('santri.show', $belum->id).'"';
        $this->get(route('wawancara.rekap', ['ta' => '2027/2028', 'rekomendasi' => 'belum']))->assertSee($bakar, false)->assertDontSee($zaid, false);
        $this->get(route('wawancara.rekap', ['ta' => '2027/2028', 'rekomendasi' => 'tidak']))->assertSee($zaid, false)->assertDontSee($bakar, false);
        $this->get(route('wawancara.rekap', ['ta' => '2027/2028', 'rekomendasi' => 'ya']))->assertDontSee($zaid, false)->assertDontSee($bakar, false);
        $this->get(route('wawancara.index'))->assertSee(route('wawancara.rekap'), false);
    }

    public function test_tanpa_hak_tak_bisa_melihat_hasil(): void
    {
        $sesi = $this->sesi();
        $staf = User::create(['username' => 'zzww_staf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif']);
        $this->actingAs($staf)->get(route('wawancara.show', $sesi))->assertForbidden();
        $this->get(route('wawancara.qr', $sesi))->assertForbidden();
        $this->get(route('template_wawancara.index'))->assertForbidden();
    }

    private function nilaiCookie(\Symfony\Component\HttpFoundation\Cookie $c): string
    {
        // Cookie respons terenkripsi oleh EncryptCookies; urai kembali ke nilai polos.
        $polos = Crypt::decryptString($c->getValue());

        return str_contains($polos, '|') ? substr($polos, strpos($polos, '|') + 1) : $polos;
    }
}
