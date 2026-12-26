<?php

namespace Tests\Feature\Hrd;

use App\Models\ActivityLog;
use App\Models\HakAksesModul;
use App\Models\Hrd\Biodata;
use App\Models\Hrd\Dokumen;
use App\Models\Hrd\Jabatan;
use App\Models\Hrd\JabatanKaryawan;
use App\Models\Hrd\Kontrak;
use App\Models\Hrd\Lowongan;
use App\Models\Hrd\Pelamar;
use App\Models\Hrd\PelamarNilai;
use App\Models\Hrd\Penawaran;
use App\Models\Hrd\Pendidikan;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\Rekrutmen;
use App\Support\Akses;
use App\Support\TugasSaya;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** HRD Lanjutan tahap F — lowongan, formulir publik, seleksi, penawaran, jadi karyawan, masa simpan. */
class RekrutmenTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private User $ketua;

    private User $penilai;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Storage::fake('local');
        $this->travelTo('2026-12-26 10:00:00');
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->hrd = $this->pengguna('hrd', ['hrd-rekrutmen', 'hrd-setuju-lowongan']);
        $this->ketua = $this->pengguna('ketua', ['hrd-setuju-lowongan']);
        $this->penilai = $this->pengguna('penilai', ['hrd-nilai-pelamar']);
    }

    /** @param list<string> $modul */
    private function pengguna(string $u, array $modul): User
    {
        $user = User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        foreach ($modul as $m) {
            HakAksesModul::create(['id_pengguna' => $user->id_pengguna, 'kode_modul' => $m, 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        }
        Akses::lupakan();

        return $user;
    }

    private function lowongan(array $d = []): Lowongan
    {
        $l = Lowongan::create($d + ['token' => Rekrutmen::tokenBaru(), 'posisi' => 'Guru Matematika', 'kebutuhan' => 2, 'batas_lamaran' => '2027-01-10',
            'status' => 'dibuka', 'simpan_bulan' => 12, 'formulir_publik' => true]);
        $l->penilai()->sync([$this->penilai->id_pengguna]);

        return $l->refresh();
    }

    private function pdf(string $nama = 'cv.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
    }

    private function lamaran(array $d = []): array
    {
        return $d + ['nama' => 'Zaid Harits', 'jenis_kelamin' => 'L', 'tempat_lahir' => 'Solo', 'tanggal_lahir' => '1998-05-01', 'alamat' => 'Jl. Uji 1',
            'no_hp' => '081200000001', 'email' => 'Zaid@Contoh.test', 'jenjang' => 's1', 'institusi' => 'Kampus Uji', 'jurusan' => 'Matematika', 'tahun_lulus' => 2020,
            'setuju' => '1', 'berkas' => ['cv' => $this->pdf(), 'ijazah' => $this->pdf('ijazah.pdf')]];
    }

    private function pelamar(Lowongan $l, array $d = []): Pelamar
    {
        $d += ['nama' => 'Zaid Harits', 'jenis_kelamin' => 'L', 'no_hp' => '081200000001'];

        return Rekrutmen::daftarkan($l, $d, ['cv' => $this->pdf()], $this->hrd);
    }

    /** @return list<string> */
    private function tugas(User $u, string $url): array
    {
        TugasSaya::lupakan();
        $this->actingAs($u);

        return array_column(TugasSaya::semua()[$url]['rincian'] ?? [], 'label');
    }

    // ── Lowongan ──────────────────────────────────────────────────────

    public function test_lowongan_diajukan_lalu_disetujui_orang_lain(): void
    {
        $this->actingAs($this->hrd)->get('/hrd/lowongan/create')->assertOk()->assertSee('Penilai')->assertDontSee('Ketua');
        $this->post('/hrd/lowongan', ['posisi' => 'Guru Tahfizh', 'kebutuhan' => 1, 'batas_lamaran' => '2027-01-31', 'simpan_bulan' => 6,
            'formulir_publik' => '1', 'penilai' => [$this->penilai->id_pengguna]])->assertSessionHasNoErrors();
        $l = Lowongan::sole();
        $this->assertSame(['draf', 1], [$l->status, $l->penilai()->count()]);
        // Penilai harus berhak menilai.
        $this->post('/hrd/lowongan', ['posisi' => 'X', 'kebutuhan' => 1, 'batas_lamaran' => '2027-01-31', 'simpan_bulan' => 6, 'penilai' => [$this->ketua->id_pengguna]])
            ->assertSessionHasErrors('penilai.0');

        // Draf tak tampak dari luar walau alamatnya diketahui.
        $this->get("/karir/{$l->token}")->assertNotFound();
        $this->post("/hrd/lowongan/{$l->id}/ajukan")->assertSessionHas('status');
        $this->get("/karir/{$l->token}")->assertNotFound();
        $this->post("/hrd/persetujuan-lowongan/{$l->id}", ['putusan' => 'setuju'])->assertSessionHas('error'); // pengaju sendiri
        $this->assertSame('diajukan', $l->refresh()->status);

        $this->actingAs($this->ketua)->get('/hrd/persetujuan-lowongan')->assertOk()->assertSee('Guru Tahfizh');
        $this->assertContains('lowongan kerja menunggu persetujuan', $this->tugas($this->ketua, '/hrd/persetujuan-lowongan'));
        $this->post("/hrd/persetujuan-lowongan/{$l->id}", ['putusan' => 'tolak'])->assertSessionHasErrors('catatan');
        $this->post("/hrd/persetujuan-lowongan/{$l->id}", ['putusan' => 'tolak', 'catatan' => 'Kuota dulu'])->assertSessionHas('status');
        $this->assertSame('draf', $l->refresh()->status);
        $this->actingAs($this->hrd)->get("/hrd/lowongan/{$l->id}")->assertOk()->assertSee('Kuota dulu');
        $this->post("/hrd/lowongan/{$l->id}/ajukan");
        $this->actingAs($this->ketua)->post("/hrd/persetujuan-lowongan/{$l->id}", ['putusan' => 'setuju']);
        $this->assertSame('dibuka', $l->refresh()->status);
        $this->post("/hrd/persetujuan-lowongan/{$l->id}", ['putusan' => 'setuju'])->assertSessionHas('error'); // sudah diputus

        // Yang sudah disetujui: posisi & jumlah terkunci, batas waktu masih boleh.
        $this->actingAs($this->hrd)->put("/hrd/lowongan/{$l->id}", ['posisi' => 'Diganti', 'kebutuhan' => 9, 'batas_lamaran' => '2027-02-15'])->assertSessionHasNoErrors();
        $l->refresh();
        $this->assertSame(['Guru Tahfizh', 1, '2027-02-15', false], [$l->posisi, $l->kebutuhan, $l->batas_lamaran->format('Y-m-d'), $l->formulir_publik]);
    }

    // ── Formulir publik ───────────────────────────────────────────────

    public function test_formulir_publik_menerima_lamaran_dan_berkas_privat(): void
    {
        $l = $this->lowongan(['syarat' => 'Hafal 5 juz']);
        $this->get('/karir')->assertOk()->assertSee('Guru Matematika');
        $this->get("/karir/{$l->token}")->assertOk()->assertSee('Hafal 5 juz')->assertSee('12 bulan');

        foreach ([['setuju' => null], ['berkas' => []], ['email' => 'bukan'], ['no_hp' => 'abc'], ['berkas' => ['cv' => UploadedFile::fake()->create('cv.pdf', 900, 'application/pdf')]],
            ['berkas' => ['cv' => UploadedFile::fake()->createWithContent('cv.php', '<?php echo 1;')]], ['berkas' => ['cv' => $this->pdf(), 'aneh' => $this->pdf()]]] as $salah) {
            $this->post("/karir/{$l->token}", $this->lamaran($salah))->assertSessionHasErrors();
        }
        $this->assertSame([0, []], [Pelamar::count(), Storage::disk('local')->allFiles()]);

        // Robot yang mengisi jebakan mendapat jawaban yang sama, tetapi tak tersimpan.
        $this->post("/karir/{$l->token}", $this->lamaran(['situs_web' => 'http://spam']))->assertSessionHas('nomor_lamaran');
        $this->assertSame(0, Pelamar::count());

        // Kolom di luar formulir (tahap, simpan_bulan) tak bisa diselipkan.
        $this->post("/karir/{$l->token}", $this->lamaran(['tahap' => 'diterima', 'simpan_bulan' => 99]))->assertRedirect("/karir/{$l->token}");
        $p = Pelamar::sole();
        $this->assertSame(['lamaran', 12, 'formulir', 'zaid@contoh.test'], [$p->tahap, $p->simpan_bulan, $p->sumber, $p->email]);
        $this->assertNotNull($p->setuju_data_pada);
        $this->assertSame(2, $p->berkas()->count());
        $this->followingRedirects()->withSession(['nomor_lamaran' => $p->nomor])->get("/karir/{$l->token}")->assertSee($p->nomor)->assertDontSee('Kirim lamaran');

        // Lamaran kedua diterima apa adanya (tak membocorkan siapa yang sudah melamar), HRD melihat tandanya.
        $this->post("/karir/{$l->token}", $this->lamaran(['nama' => 'Zaid H.']))->assertSessionHas('nomor_lamaran');
        $this->actingAs($this->hrd)->get("/hrd/lowongan/{$l->id}")->assertOk()->assertSee('HP/email sama dengan pelamar lain');
        $this->assertContains('lamaran kerja baru belum diseleksi', $this->tugas($this->hrd, '/hrd/lowongan'));

        $b = $p->berkas()->first();
        $this->get("/hrd/pelamar/{$p->id}/berkas/{$b->id}")->assertOk();
        $this->assertTrue(ActivityLog::where('aksi', 'buka_berkas_pelamar')->exists());
        $this->assertFalse(ActivityLog::where('detail', 'like', '%Zaid%')->exists()); // jejak tak bisa dihapus → tanpa nama
    }

    public function test_formulir_tertutup_saat_lewat_batas_ditutup_penuh_atau_hrd_mati(): void
    {
        $l = $this->lowongan();
        $this->travelTo('2027-01-10 23:30:00'); // hari terakhir masih boleh
        $this->post("/karir/{$l->token}", $this->lamaran())->assertSessionHas('nomor_lamaran');
        $this->travelTo('2027-01-11 00:30:00');
        $this->flushSession();
        $this->get('/karir')->assertDontSee('Guru Matematika');
        $this->get("/karir/{$l->token}")->assertOk()->assertSee('sudah tidak menerima lamaran');
        $this->post("/karir/{$l->token}", $this->lamaran())->assertSessionHas('error');
        $this->assertSame(1, Pelamar::count());
        $this->assertCount(2, Storage::disk('local')->allFiles()); // berkas lamaran yang ditolak tak tertinggal

        // HRD tetap bisa menambah sendiri selama lowongannya dibuka.
        $this->actingAs($this->hrd)->post("/hrd/lowongan/{$l->id}/pelamar", ['nama' => 'Umar', 'jenis_kelamin' => 'L', 'no_hp' => '08121111111'])->assertSessionHasNoErrors();
        $this->post("/hrd/lowongan/{$l->id}/tutup");
        $this->post("/hrd/lowongan/{$l->id}/pelamar", ['nama' => 'Ali', 'jenis_kelamin' => 'L', 'no_hp' => '08121111112'])->assertSessionHas('error');
        $this->assertSame(2, Pelamar::count());

        $l2 = $this->lowongan(['formulir_publik' => false, 'batas_lamaran' => '2027-05-01']);
        $this->get("/karir/{$l2->token}")->assertNotFound();
        config(['hrd.aktif' => false]);
        $this->get('/karir')->assertNotFound();
        $this->get("/karir/{$l->token}")->assertNotFound();
    }

    // ── Seleksi ───────────────────────────────────────────────────────

    public function test_penilai_hanya_melihat_pelamar_lowongannya_tanpa_kontak(): void
    {
        $l = $this->lowongan();
        $lain = $this->lowongan(['posisi' => 'Satpam']);
        $lain->penilai()->sync([]);
        $p = $this->pelamar($l, ['alamat' => 'Alamat Rahasia', 'email' => 'zaid@contoh.test', 'pengalaman' => 'Mengajar 3 tahun']);
        $q = $this->pelamar($lain, ['nama' => 'Orang Lain']);

        $this->actingAs($this->penilai)->get("/hrd/penilaian-pelamar/{$p->id}")->assertNotFound(); // masih Lamaran
        Rekrutmen::pindah($p, 'berkas', null, $this->hrd);
        Rekrutmen::pindah($q, 'berkas', null, $this->hrd);
        $this->get('/hrd/penilaian-pelamar')->assertOk()->assertSee('Zaid Harits')->assertDontSee('Orang Lain');
        $this->get("/hrd/penilaian-pelamar/{$p->id}")->assertOk()->assertSee('Mengajar 3 tahun')
            ->assertDontSee('Alamat Rahasia')->assertDontSee('081200000001')->assertDontSee('zaid@contoh.test');
        $this->get("/hrd/penilaian-pelamar/{$p->id}/berkas/{$p->berkas()->value('id')}")->assertOk();
        foreach (["/hrd/penilaian-pelamar/{$q->id}", "/hrd/penilaian-pelamar/{$q->id}/berkas/{$q->berkas()->value('id')}",
            "/hrd/penilaian-pelamar/{$p->id}/berkas/{$q->berkas()->value('id')}"] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post("/hrd/penilaian-pelamar/{$q->id}", ['tahap' => 'berkas', 'nilai' => 100, 'saran' => 'lanjut'])->assertNotFound();
        foreach (["/hrd/pelamar/{$p->id}", "/hrd/lowongan/{$l->id}", '/hrd/persetujuan-lowongan'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $label = 'pelamar kerja belum Anda nilai';
        $this->assertContains($label, $this->tugas($this->penilai, '/hrd/penilaian-pelamar'));
        $this->post("/hrd/penilaian-pelamar/{$p->id}", ['tahap' => 'berkas', 'nilai' => 101, 'saran' => 'lanjut'])->assertSessionHasErrors('nilai');
        $this->post("/hrd/penilaian-pelamar/{$p->id}", ['tahap' => 'berkas', 'nilai' => 80, 'saran' => 'lanjut'])->assertSessionHas('status');
        $this->post("/hrd/penilaian-pelamar/{$p->id}", ['tahap' => 'berkas', 'nilai' => 90, 'saran' => 'ragu'])->assertSessionHas('status');
        $this->assertSame(90, PelamarNilai::sole()->nilai);
        $this->assertNotContains($label, $this->tugas($this->penilai, '/hrd/penilaian-pelamar'));

        // Tahapnya berpindah selagi layar penilai terbuka: nilainya tak boleh masuk tahap yang salah.
        Rekrutmen::pindah($p, 'tes', null, $this->hrd);
        $this->post("/hrd/penilaian-pelamar/{$p->id}", ['tahap' => 'berkas', 'nilai' => 10, 'saran' => 'tidak'])->assertSessionHas('error');
        $this->assertSame(1, PelamarNilai::count());
        Rekrutmen::pindah($p, 'ditolak', null, $this->hrd);
        $this->get("/hrd/penilaian-pelamar/{$p->id}")->assertNotFound();
    }

    public function test_perbandingan_nilai_dan_pindah_massal(): void
    {
        $l = $this->lowongan();
        $a = $this->pelamar($l, ['nama' => 'Aaa Rendah']);
        $b = $this->pelamar($l, ['nama' => 'Bbb Tinggi', 'no_hp' => '0899999999']);
        $asing = $this->pelamar($this->lowongan(['posisi' => 'Lain']));
        foreach ([[$a, 'berkas', 60], [$b, 'berkas', 80], [$b, 'tes', 95]] as [$p, $t, $n]) {
            PelamarNilai::create(['id_pelamar' => $p->id, 'id_pengguna' => $this->penilai->id_pengguna, 'tahap' => $t, 'nilai' => $n, 'saran' => 'lanjut']);
        }
        PelamarNilai::create(['id_pelamar' => $b->id, 'id_pengguna' => $this->ketua->id_pengguna, 'tahap' => 'berkas', 'nilai' => 70, 'saran' => 'ragu']);
        $this->assertSame(['per' => ['berkas' => 75.0, 'tes' => 95.0], 'total' => 85.0], Rekrutmen::rerata($b->nilai()->orderBy('id')->get()));

        $this->actingAs($this->hrd)->get("/hrd/lowongan/{$l->id}")->assertOk()->assertSeeInOrder(['Bbb Tinggi', '85', 'Aaa Rendah', '60']);
        $this->post("/hrd/lowongan/{$l->id}/pindah", ['tahap' => 'wawancara'])->assertSessionHasErrors('pelamar');
        $this->post("/hrd/lowongan/{$l->id}/pindah", ['tahap' => 'wawancara', 'pelamar' => [$a->id, $b->id, $asing->id]])->assertSessionHas('status', '2 pelamar dipindahkan ke tahap Wawancara.');
        $this->assertSame(['wawancara', 'wawancara', 'lamaran'], [$a->refresh()->tahap, $b->refresh()->tahap, $asing->refresh()->tahap]);
        $this->get("/hrd/lowongan/{$l->id}?tahap=wawancara")->assertOk()->assertSee('Aaa Rendah');
        $this->get("/hrd/pelamar/{$b->id}")->assertOk()->assertSee('ragu-ragu');
    }

    // ── Penawaran & jadi karyawan ─────────────────────────────────────

    public function test_gaji_penawaran_hanya_lewat_brankas_dan_terenkripsi(): void
    {
        $l = $this->lowongan();
        $p = $this->pelamar($l);
        $this->actingAs($this->hrd)->post("/hrd/pelamar/{$p->id}/penawaran/gaji", ['gaji_pokok' => '4500000'])->assertRedirect('/hrd/brankas');
        $this->assertSame(0, Penawaran::count());

        HakAksesModul::create(['id_pengguna' => $this->hrd->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true, 'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $sandi = 'sandi-brankas-uji';
        $kue = $this->post('/hrd/brankas/siapkan', ['sandi' => $sandi, 'sandi_confirmation' => $sandi, 'paham' => '1'])->getCookie(BrankasHrd::COOKIE)->getValue();
        $this->withCookie(BrankasHrd::COOKIE, $kue)->post("/hrd/pelamar/{$p->id}/penawaran/gaji", ['gaji_pokok' => '4500000', 'catatan_gaji' => 'termasuk makan'])->assertSessionHas('status');
        $this->assertStringNotContainsString('4500000', (string) DB::table('hrd_penawaran')->value('gaji_pokok'));
        Rekrutmen::pindah($p, 'penawaran', null, $this->hrd);
        $this->withCookie(BrankasHrd::COOKIE, $kue)->get("/hrd/pelamar/{$p->id}")->assertOk()->assertSee('4.500.000');

        // Rekan HRD tanpa brankas: halamannya terbuka, angkanya tidak.
        $rekan = $this->pengguna('rekan', ['hrd-rekrutmen']);
        $this->actingAs($rekan)->get("/hrd/pelamar/{$p->id}")->assertOk()->assertDontSee('4.500.000')->assertSee('tersimpan di brankas gaji');
        $this->post("/hrd/pelamar/{$p->id}/penawaran", ['jawaban' => 'menunggu', 'mulai_kerja' => '2027-02-01'])->assertSessionHas('status'); // tanpa brankas tetap bisa
        $this->post("/hrd/pelamar/{$p->id}/tahap", ['tahap' => 'diterima'])->assertSessionHas('error'); // belum dijawab
        $this->post("/hrd/pelamar/{$p->id}/penawaran", ['jawaban' => 'ditolak']);
        $this->assertSame('ditolak', $p->refresh()->tahap);
        $this->post("/hrd/pelamar/{$p->id}/penawaran", ['jawaban' => 'diterima', 'mulai_kerja' => '2027-02-01']);
        $this->assertSame(['diterima', 'diterima'], [$p->refresh()->tahap, $p->penawaran->jawaban]);
    }

    public function test_pelamar_diterima_menjadi_karyawan_dengan_data_ikut_pindah(): void
    {
        $l = $this->lowongan();
        $jab = Jabatan::create(['nama' => 'Guru', 'jenis' => 'fungsional']);
        $this->post("/karir/{$l->token}", $this->lamaran());
        $p = Pelamar::sole();
        $isi = ['kode' => 'K900', 'tanggal_masuk' => '2027-02-01', 'status_kepegawaian' => 'percobaan', 'id_jabatan' => $jab->id,
            'kontrak_nomor' => 'PK/1', 'kontrak_jenis' => 'percobaan', 'kontrak_selesai' => '2027-04-30'];
        $url = "/hrd/pelamar/{$p->id}/karyawan";
        $this->actingAs($this->hrd)->post($url, $isi)->assertForbidden(); // tanpa hak menambah karyawan
        HakAksesModul::create(['id_pengguna' => $this->hrd->id_pengguna, 'kode_modul' => 'karyawan', 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        Akses::lupakan();
        $this->post($url, $isi)->assertSessionHas('error'); // belum diterima
        $this->assertSame(0, Karyawan::count());
        Rekrutmen::pindah($p, 'diterima', null, $this->hrd);
        $this->get("/hrd/pelamar/{$p->id}")->assertOk()->assertSee('Jadikan karyawan');
        $this->post($url, ['kontrak_selesai' => null] + $isi)->assertSessionHasErrors('kontrak_selesai');
        $this->post($url, $isi)->assertSessionHas('status');

        $k = Karyawan::sole();
        $this->assertSame(['K900', 'Zaid Harits', 'Guru Matematika', 'percobaan', 'L'], [$k->kode, $k->nama, $k->jabatan, $k->status_kepegawaian, $k->jenis_kelamin]);
        $bio = Biodata::find('K900');
        $this->assertSame(['1998-05-01', '081200000001'], [$bio->tanggal_lahir->format('Y-m-d'), $bio->no_hp]);
        $this->assertSame(['s1', null], [Pendidikan::sole()->jenjang, Pendidikan::sole()->diakui_mulai]); // diakui atau tidak = keputusan HRD
        $this->assertSame([$jab->id, 'PK/1'], [JabatanKaryawan::sole()->id_jabatan, Kontrak::sole()->nomor]);
        $this->assertSame(['ijazah', 'lainnya'], Dokumen::orderBy('jenis')->pluck('jenis')->all());
        $this->assertSame(0, $p->berkas()->count());
        foreach (Dokumen::pluck('path') as $path) {
            Storage::disk('local')->assertExists($path);
        }

        $this->post($url, ['kode' => 'K901'] + $isi)->assertSessionHas('error'); // tak bisa dua kali
        $this->delete("/hrd/pelamar/{$p->id}")->assertSessionHas('error');
        $this->assertSame([1, 1], [Karyawan::count(), Pelamar::count()]);
        $this->get("/hrd/pelamar/{$p->id}")->assertOk()->assertSee('Sudah menjadi karyawan');
        $this->travelTo('2029-01-01');
        $this->assertSame(0, Rekrutmen::hapusKedaluwarsa());
    }

    // ── Masa simpan ───────────────────────────────────────────────────

    public function test_data_pelamar_terhapus_setelah_masa_simpan(): void
    {
        $l = $this->lowongan(['simpan_bulan' => 6]);
        $lama = $this->pelamar($l);
        $l->update(['simpan_bulan' => 24]); // tak memperpanjang yang sudah melamar
        $this->travelTo('2027-03-01 09:00:00');
        $baru = $this->pelamar($l, ['nama' => 'Baru', 'no_hp' => '0811111111']);
        $this->travelTo('2027-06-26 09:59:00');
        $this->artisan('hrd:hapus-pelamar')->assertOk();
        $this->assertSame(2, Pelamar::count());
        $this->travelTo('2027-06-26 10:00:00');
        $this->artisan('hrd:hapus-pelamar')->assertOk();
        $this->assertSame([$baru->id], Pelamar::pluck('id')->all());
        $this->assertNull(Pelamar::find($lama->id));
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->actingAs($this->hrd)->delete("/hrd/pelamar/{$baru->id}")->assertRedirect("/hrd/lowongan/{$l->id}");
        $this->assertSame([0, []], [Pelamar::count(), Storage::disk('local')->allFiles()]);
        $this->delete("/hrd/lowongan/{$l->id}")->assertSessionHas('error'); // masih dibuka
        $this->post("/hrd/lowongan/{$l->id}/tutup");
        $this->delete("/hrd/lowongan/{$l->id}")->assertSessionHas('status');
        $this->assertSame(0, Lowongan::count());
    }
}
