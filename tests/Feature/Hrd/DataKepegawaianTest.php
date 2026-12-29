<?php

namespace Tests\Feature\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\Bagian;
use App\Models\BusinessUnit;
use App\Models\HakAksesModul;
use App\Models\Hrd\Brankas;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Support\Akses;
use App\Support\ModulRegistry;
use App\Support\Navigation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** HRD Fase 2 — data kepegawaian, rahasia NPWP/rekening, riwayat, impor, menu, ganti cadangan & rotasi. */
class DataKepegawaianTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI_A = 'sandi-brankas-ani';

    private const SANDI_B = 'sandi-brankas-budi';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        Bagian::create(['kode_bagian' => 'B1', 'nama_bagian' => 'Tata Usaha', 'level' => 3]);
        BusinessUnit::create(['kode_unit' => 'U1', 'nama_unit' => 'Pondok Putra']);
        Akses::lupakan();
        \Illuminate\Support\Facades\Storage::fake('local');
    }

    /** Admin (bebas modul ERP) + hak eksplisit hrd-gaji. */
    private function pengguna(string $u): User
    {
        $user = User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => true, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $user->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();

        return $user;
    }

    /** @return array{0:string,1:string} [kode cadangan, cookie kunci] */
    private function siapkan(User $user): array
    {
        $res = $this->actingAs($user)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI_A, 'sandi_confirmation' => self::SANDI_A, 'paham' => '1']);
        $res->assertOk();

        return [$this->kodeDari($res), $res->getCookie(BrankasHrd::COOKIE)->getValue()];
    }

    private function kodeDari(TestResponse $res): string
    {
        preg_match('/[A-Z2-7]{4}(?:-[A-Z2-7]{4}){7}/', $res->getContent(), $m);
        $this->assertNotEmpty($m, 'kode cadangan tampil');

        return $m[0];
    }

    private function karyawan(string $kode = 'K001'): Karyawan
    {
        return Karyawan::create(['kode' => $kode, 'nama' => 'Ahmad Fauzi', 'status' => 'aktif']);
    }

    private function isiDasar(array $tambah = []): array
    {
        return ['nama' => 'Ahmad Fauzi', 'status' => 'aktif'] + $tambah;
    }

    // ── Saklar & menu ──────────────────────────────────────────────────

    public function test_saklar_mati_form_dan_menu_seperti_semula(): void
    {
        config(['hrd.aktif' => false]);
        $admin = $this->pengguna('admin');

        $this->actingAs($admin)->get('/karyawan/create')->assertOk()->assertDontSee('Status PTKP');
        $this->actingAs($admin)->get('/karyawan/impor')->assertNotFound();
        $this->actingAs($admin)->post('/karyawan', ['kode' => 'K9', 'nama' => 'Lama', 'status' => 'aktif'])->assertSessionHasNoErrors();
        $this->assertSame('Lama', Karyawan::find('K9')->nama);

        $grup = collect(Navigation::items())->firstWhere('url', '/karyawan')['group'];
        $this->assertSame('SETTING AWAL', $grup);
        $this->assertSame('KEUANGAN', collect(ModulRegistry::aktif())->firstWhere('kode', 'pinjaman-karyawan')['grup']);
    }

    public function test_saklar_menyala_karyawan_dan_pinjaman_pindah_ke_grup_hrd(): void
    {
        foreach (['/karyawan', '/pinjaman-karyawan'] as $url) {
            $n = collect(Navigation::items())->firstWhere('url', $url);
            $this->assertSame('HRD', $n['group']);
            $this->assertSame('Karyawan', $n['sub']);
        }
        foreach (['karyawan', 'pinjaman-karyawan'] as $kode) {
            $this->assertSame('HRD', collect(ModulRegistry::aktif())->firstWhere('kode', $kode)['grup']);
        }
        // Kode hak tetap — hak yang sudah diberikan tak perlu diulang.
        $this->assertNotNull(ModulRegistry::byKode('karyawan'));
    }

    // ── Kolom terbuka & riwayat ───────────────────────────────────────

    public function test_simpan_data_kepegawaian_dan_riwayat_per_kolom(): void
    {
        $admin = $this->pengguna('admin');
        $this->actingAs($admin)->post('/karyawan', ['kode' => 'K001'] + $this->isiDasar([
            'tanggal_masuk' => '2020-07-01', 'status_kepegawaian' => 'tetap', 'kode_unit' => 'U1',
            'jenis_kelamin' => 'L', 'status_ptkp' => 'K/1', 'no_bpjs_kesehatan' => '0001234567890',
        ]))->assertSessionHasNoErrors();

        $k = Karyawan::find('K001');
        $this->assertSame(['2020-07-01', 'tetap', 'K/1', '0001234567890'],
            [$k->tanggal_masuk->format('Y-m-d'), $k->status_kepegawaian, $k->status_ptkp, $k->no_bpjs_kesehatan]);
        $this->assertSame(['*'], RiwayatKaryawan::pluck('kolom')->all());

        $this->actingAs($admin)->put('/karyawan/K001', $this->isiDasar([
            'tanggal_masuk' => '2020-07-01', 'status_kepegawaian' => 'kontrak', 'kode_unit' => 'U1',
            'jenis_kelamin' => 'L', 'status_ptkp' => 'K/2', 'no_bpjs_kesehatan' => '0001234567890', 'kode_bagian' => 'B1',
        ]))->assertSessionHasNoErrors();

        $ubah = RiwayatKaryawan::where('kolom', '!=', '*')->orderBy('kolom')->get(['kolom', 'nilai_lama', 'nilai_baru'])->toArray();
        $this->assertSame([
            ['kolom' => 'kode_bagian', 'nilai_lama' => null, 'nilai_baru' => 'B1'],
            ['kolom' => 'status_kepegawaian', 'nilai_lama' => 'tetap', 'nilai_baru' => 'kontrak'],
            ['kolom' => 'status_ptkp', 'nilai_lama' => 'K/1', 'nilai_baru' => 'K/2'],
        ], $ubah);

        // Riwayat menampilkan NAMA, bukan kode.
        $this->actingAs($admin)->get('/karyawan/K001/edit')->assertOk()
            ->assertSee('Riwayat perubahan')->assertSee('Tata Usaha')->assertSee('Kontrak (PKWT)');
    }

    public function test_pilihan_tak_dikenal_dan_tanggal_keluar_sebelum_masuk_ditolak(): void
    {
        $admin = $this->pengguna('admin');
        $this->actingAs($admin)->post('/karyawan', ['kode' => 'K001'] + $this->isiDasar([
            'status_ptkp' => 'K/9', 'status_kepegawaian' => 'abadi', 'tanggal_masuk' => '2024-01-01', 'tanggal_keluar' => '2023-01-01',
        ]))->assertSessionHasErrors(['status_ptkp', 'status_kepegawaian', 'tanggal_keluar']);
        $this->assertNull(Karyawan::find('K001'));
    }

    // ── Rahasia ───────────────────────────────────────────────────────

    public function test_npwp_dan_rekening_terenkripsi_dan_hanya_tampil_saat_brankas_terbuka(): void
    {
        $ani = $this->pengguna('ani');
        [, $c] = $this->siapkan($ani);
        $this->karyawan();

        $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($ani)->put('/karyawan/K001', $this->isiDasar([
            'rahasia' => ['npwp' => '01.234.567.8-901.000', 'nama_bank' => 'BSI', 'no_rekening' => '7123456789', 'atas_nama_rekening' => 'Ahmad Fauzi'],
        ]))->assertSessionHasNoErrors();

        $mentah = (array) DB::table('hrd_karyawan_rahasia')->where('kode_karyawan', 'K001')->first();
        foreach (['npwp', 'nama_bank', 'no_rekening', 'atas_nama_rekening'] as $kolom) {
            $this->assertStringStartsWith('hrd1:', $mentah[$kolom]);
        }
        $this->assertStringNotContainsString('7123456789', json_encode($mentah));

        // Riwayat: tercatat diubah, TANPA nilai.
        $r = RiwayatKaryawan::where('kolom', 'no_rekening')->firstOrFail();
        $this->assertTrue($r->rahasia);
        $this->assertNull($r->nilai_baru);

        // Brankas terbuka → nilai tampil di form.
        $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($ani)->get('/karyawan/K001/edit')->assertSee('7123456789');

        // Tanpa cookie kunci (peramban lain / terkunci) → tak tampil, ada ajakan membuka brankas.
        $this->flushSession();
        $this->actingAs($ani)->get('/karyawan/K001/edit')->assertOk()->assertDontSee('7123456789')
            ->assertSee('Tersimpan terenkripsi di brankas gaji')->assertSee('Buka brankas');
    }

    public function test_menyimpan_rahasia_saat_brankas_terkunci_ditolak_dan_tak_tersimpan(): void
    {
        $ani = $this->pengguna('ani');
        $this->siapkan($ani);
        $this->karyawan();
        $this->flushSession();

        $this->actingAs($ani)->put('/karyawan/K001', $this->isiDasar(['jabatan' => 'Guru', 'rahasia' => ['no_rekening' => '999']]))
            ->assertSessionHasErrors('rahasia');
        $this->assertNull(Karyawan::find('K001')->jabatan);
        $this->assertSame(0, KaryawanRahasia::count());
        // Isian rahasia tak ikut tersimpan sebagai "old input" di sesi.
        $this->assertNull(session('_old_input.rahasia'));
    }

    public function test_karyawan_tetap_terbaca_modul_lain_walau_brankas_terkunci(): void
    {
        $ani = $this->pengguna('ani');
        [, $c] = $this->siapkan($ani);
        $this->karyawan();
        $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($ani)->put('/karyawan/K001', $this->isiDasar(['rahasia' => ['npwp' => '123']]));
        $this->flushSession();

        $this->actingAs($ani)->get('/karyawan')->assertOk()->assertSee('Ahmad Fauzi');
        $this->assertSame('Ahmad Fauzi', Karyawan::find('K001')->toArray()['nama']);
    }

    // ── Impor ─────────────────────────────────────────────────────────

    private function csv(string $isi): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('pegawai.csv', $isi);
    }

    public function test_impor_pratinjau_dulu_lalu_menyimpan_dan_sel_kosong_tak_mengubah(): void
    {
        $admin = $this->pengguna('admin');
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad Fauzi', 'jabatan' => 'Guru', 'status' => 'aktif', 'status_ptkp' => 'TK/0']);

        $isi = "kode;nama;jabatan;bagian;unit;status_kepegawaian;status_ptkp;tanggal_masuk;jenis_kelamin\n"
            ."K001;;;Tata Usaha;;tetap;K/1;01/07/2020;\n"          // ubah: bagian (nama), status, ptkp, tanggal
            ."K002;Budi;Satpam;B1;Pondok Putra;Kontrak (PKWT);TK/0;2024-02-01;l\n" // baru
            ."K003;;;;;;;;\n"                                        // baru tanpa nama → masalah
            ."K002;Kembar;;;;;;;\n"                                  // kembar → masalah
            ."K004;Citra;;Bagian Hantu;;;;31/02/2024;\n";            // bagian & tanggal salah → masalah

        $this->actingAs($admin)->post('/karyawan/impor', ['berkas' => $this->csv($isi)])->assertRedirect(route('karyawan.impor'));
        $this->assertNull(Karyawan::find('K002'), 'pratinjau belum menyimpan');

        $this->actingAs($admin)->get('/karyawan/impor')->assertOk()
            ->assertSee('Baru: 1')->assertSee('Diperbarui: 1')->assertSee('Bermasalah: 3')
            ->assertSee('nama wajib untuk pegawai baru')->assertSee('kode kembar dengan baris 3')
            ->assertSee('bagian &quot;Bagian Hantu&quot; tidak dikenal', false);

        $this->actingAs($admin)->post('/karyawan/impor/jalankan')->assertRedirect(route('karyawan.index'));

        $k1 = Karyawan::find('K001');
        $this->assertSame(['Ahmad Fauzi', 'Guru', 'B1', 'tetap', 'K/1', '2020-07-01'],
            [$k1->nama, $k1->jabatan, $k1->kode_bagian, $k1->status_kepegawaian, $k1->status_ptkp, $k1->tanggal_masuk->format('Y-m-d')]);
        $k2 = Karyawan::find('K002');
        $this->assertSame(['Budi', 'U1', 'kontrak', 'L', 'aktif'], [$k2->nama, $k2->kode_unit, $k2->status_kepegawaian, $k2->jenis_kelamin, $k2->status]);
        $this->assertNull(Karyawan::find('K004'));
        $this->assertTrue(RiwayatKaryawan::where('sumber', 'impor')->where('kode_karyawan', 'K001')->where('kolom', 'status_ptkp')->exists());
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->files('hrd-impor'), 'berkas sementara dihapus');
    }

    public function test_impor_rekening_ditolak_saat_brankas_terkunci_dan_terenkripsi_saat_terbuka(): void
    {
        $ani = $this->pengguna('ani');
        [, $c] = $this->siapkan($ani);
        $isi = "kode,nama,no_rekening,nama_bank\nK010,Dewi,7000111222,BSI\n";

        $this->flushSession();
        $this->actingAs($ani)->post('/karyawan/impor', ['berkas' => $this->csv($isi)])->assertSessionHas('error');
        $this->assertNull(session(\App\Services\Hrd\ImporKaryawan::SESI));

        $this->withCookie(BrankasHrd::COOKIE, $c);
        $this->actingAs($ani)->post('/karyawan/impor/batal');
        // Buka ulang brankas di sesi ini, lalu impor.
        $res = $this->actingAs($ani)->post('/hrd/brankas/buka', ['sandi' => self::SANDI_A]);
        $c2 = $res->getCookie(BrankasHrd::COOKIE)->getValue();
        $this->withCookie(BrankasHrd::COOKIE, $c2)->actingAs($ani)->post('/karyawan/impor', ['berkas' => $this->csv($isi)])->assertSessionHasNoErrors();

        // Berkas sementara di disk terenkripsi kunci brankas.
        $berkas = \Illuminate\Support\Facades\Storage::disk('local')->files('hrd-impor');
        $this->assertCount(1, $berkas);
        $this->assertStringNotContainsString('7000111222', \Illuminate\Support\Facades\Storage::disk('local')->get($berkas[0]));

        $this->withCookie(BrankasHrd::COOKIE, $c2)->actingAs($ani)->post('/karyawan/impor/jalankan')->assertRedirect(route('karyawan.index'));
        $this->assertStringStartsWith('hrd1:', DB::table('hrd_karyawan_rahasia')->where('kode_karyawan', 'K010')->value('no_rekening'));
    }

    public function test_impor_kontrak_dan_alasan_keluar(): void
    {
        $admin = $this->pengguna('admin');
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad', 'status' => 'aktif', 'status_kepegawaian' => 'kontrak']);
        $lama = \App\Models\Hrd\Kontrak::create(['kode_karyawan' => 'K001', 'nomor' => 'SPK-1', 'jenis' => 'percobaan', 'mulai' => '2025-07-01', 'selesai' => '2025-12-31']);
        foreach (['K002', 'K003', 'K004'] as $kode) {
            Karyawan::create(['kode' => $kode, 'nama' => $kode, 'status' => $kode === 'K003' ? 'aktif' : 'nonaktif']);
        }
        $isi = "kode,nama,alasan_keluar,catatan_keluar,kontrak_nomor,kontrak_mulai,kontrak_selesai\n"
            ."K001,,,,,2025-07-01,30/06/2026\n"            // mulai sama: selesai berubah, nomor & jenis tetap
            ."K002,,Kontrak habis,Tidak diperpanjang,,,\n"
            ."K003,,pensiun,,,,\n"                         // masih aktif → masalah
            ."K004,,bosan,,,2026-01-01,2025-01-01\n"       // alasan asing & tanggal terbalik → masalah
            ."K005,Baru,,,,2026-07-01,2027-06-30\n"        // karyawan baru berikut kontraknya
            ."K006,Kosong,,,,2026-07-01,\n";               // tanpa tanggal selesai → masalah

        $impor = function () use ($admin, $isi) {
            $this->actingAs($admin)->post('/karyawan/impor', ['berkas' => $this->csv($isi)])->assertRedirect(route('karyawan.impor'));

            return $this->get('/karyawan/impor')->assertOk();
        };
        $impor()->assertSee('Baru: 1')->assertSee('Diperbarui: 2')->assertSee('Bermasalah: 3')->assertSee('Mengubah: Alasan keluar')
            ->assertSee('alasan_keluar hanya untuk yang nonaktif')->assertSee('kontrak_selesai sebelum kontrak_mulai; alasan_keluar tidak dikenal')->assertSee('kontrak_selesai kosong');
        $this->post('/karyawan/impor/jalankan')->assertRedirect(route('karyawan.index'));

        $lama->refresh();
        $this->assertSame(['SPK-1', 'percobaan', '2026-06-30'], [$lama->nomor, $lama->jenis, $lama->selesai->format('Y-m-d')]);
        $baru = \App\Models\Hrd\Kontrak::where('kode_karyawan', 'K005')->sole();
        $this->assertSame(['Belum dicatat', 'pkwt', '2027-06-30'], [$baru->nomor, $baru->jenis, $baru->selesai->format('Y-m-d')]);
        $keluar = \App\Models\Hrd\KaryawanKeluar::sole();
        $this->assertSame(['K002', 'kontrak_habis', 'Tidak diperpanjang'], [$keluar->kode_karyawan, $keluar->alasan, $keluar->catatan]);
        $this->get('/hrd/karyawan/K002/profil?tab=keluar')->assertOk()->assertSee('Tidak diperpanjang');
        $this->assertSame(2, RiwayatKaryawan::where('kolom', 'profil:kontrak')->where('sumber', 'impor')->count());

        // Berkas yang sama diulang: tak ada yang ganda.
        $impor()->assertSee('Tak berubah: 3')->assertSee('Diperbarui: 0');
        $this->post('/karyawan/impor/batal');

        // Hak Data Karyawan saja tak cukup untuk kolom profil.
        $petugas = User::create(['username' => 'petugas', 'nama' => 'Petugas', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $petugas->id_pengguna, 'kode_modul' => 'karyawan', 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $this->actingAs($petugas)->post('/karyawan/impor', ['berkas' => $this->csv($isi)])->assertSessionHas('error');
        $this->assertNull(session(\App\Services\Hrd\ImporKaryawan::SESI));
    }

    // ── Ganti kode cadangan & rotasi ──────────────────────────────────

    public function test_ganti_kode_cadangan_membatalkan_kode_lama(): void
    {
        $ani = $this->pengguna('ani');
        $citra = $this->pengguna('citra');
        [$lama, $c] = $this->siapkan($ani);

        $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($ani)->post('/hrd/brankas/ganti-kode-cadangan', ['sandi' => 'salah-sekali-ini'])
            ->assertSessionHasErrors();
        $res = $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($ani)->post('/hrd/brankas/ganti-kode-cadangan', ['sandi' => self::SANDI_A, 'paham' => '1']);
        $baru = $this->kodeDari($res->assertOk());
        $this->assertNotSame($lama, $baru);
        $this->assertTrue(LogAkses::where('kejadian', 'ganti_cadangan')->exists());

        $this->flushSession();
        $this->actingAs($citra)->post('/hrd/brankas/pulihkan', ['kode_cadangan' => $lama, 'sandi' => 'sandi-citra-baru', 'sandi_confirmation' => 'sandi-citra-baru'])
            ->assertSessionHasErrors('kode_cadangan');
        $this->actingAs($citra)->post('/hrd/brankas/pulihkan', ['kode_cadangan' => $baru, 'sandi' => 'sandi-citra-baru', 'sandi_confirmation' => 'sandi-citra-baru'])
            ->assertSessionHasNoErrors();
    }

    public function test_rotasi_mengenkripsi_ulang_dan_mengunci_sesi_lain(): void
    {
        $ani = $this->pengguna('ani');
        $budi = $this->pengguna('budi');
        $citra = $this->pengguna('citra');
        [$kodeLama, $cAni] = $this->siapkan($ani);
        $this->karyawan();
        $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)->put('/karyawan/K001', $this->isiDasar(['rahasia' => ['no_rekening' => '7123456789']]));
        $sandiLamaDb = DB::table('hrd_karyawan_rahasia')->value('no_rekening');

        // Budi jadi anggota & sedang membuka brankas di peramban lain.
        $this->flushSession();
        $this->actingAs($budi)->post('/hrd/brankas/daftar', ['sandi' => self::SANDI_B, 'sandi_confirmation' => self::SANDI_B]);
        $idBudi = \App\Models\Hrd\PemegangKunci::where('id_pengguna', $budi->id_pengguna)->value('id');
        $this->flushSession();
        $cAni = $this->actingAs($ani)->post('/hrd/brankas/buka', ['sandi' => self::SANDI_A])->getCookie(BrankasHrd::COOKIE)->getValue();
        $sesiAni = session()->all();
        $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)->post("/hrd/brankas/pemegang/{$idBudi}/setujui")->assertSessionHasNoErrors();
        $this->flushSession();
        $cBudi = $this->actingAs($budi)->post('/hrd/brankas/buka', ['sandi' => self::SANDI_B])->getCookie(BrankasHrd::COOKIE)->getValue();
        $sesiBudi = session()->all();

        // Ani merotasi.
        $this->flushSession();
        $this->session($sesiAni);
        $res = $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)->post('/hrd/brankas/rotasi', ['sandi' => self::SANDI_A, 'paham' => '1']);
        $kodeBaru = $this->kodeDari($res->assertOk()->assertSee('1 baris data dienkripsi ulang'));
        $this->assertSame(2, (int) Brankas::value('versi'));
        $this->assertNotSame($sandiLamaDb, DB::table('hrd_karyawan_rahasia')->value('no_rekening'));
        $cAniBaru = $res->getCookie(BrankasHrd::COOKIE)->getValue();
        $this->withCookie(BrankasHrd::COOKIE, $cAniBaru)->actingAs($ani)->get('/karyawan/K001/edit')->assertSee('7123456789');

        // Sesi Budi (kunci versi lama) otomatis terkunci; buka lagi dengan sandinya → data terbaca.
        $this->flushSession();
        $this->session($sesiBudi);
        $this->withCookie(BrankasHrd::COOKIE, $cBudi)->actingAs($budi)->get('/karyawan/K001/edit')->assertDontSee('7123456789');
        $this->flushSession();
        $cBudi2 = $this->actingAs($budi)->post('/hrd/brankas/buka', ['sandi' => self::SANDI_B])->getCookie(BrankasHrd::COOKIE)->getValue();
        $this->withCookie(BrankasHrd::COOKIE, $cBudi2)->actingAs($budi)->get('/karyawan/K001/edit')->assertSee('7123456789');

        // Kode cadangan lama tak berlaku; yang baru berlaku.
        $this->flushSession();
        $this->actingAs($citra)->post('/hrd/brankas/pulihkan', ['kode_cadangan' => $kodeLama, 'sandi' => 'sandi-citra-baru', 'sandi_confirmation' => 'sandi-citra-baru'])
            ->assertSessionHasErrors('kode_cadangan');
        $this->actingAs($citra)->post('/hrd/brankas/pulihkan', ['kode_cadangan' => $kodeBaru, 'sandi' => 'sandi-citra-baru', 'sandi_confirmation' => 'sandi-citra-baru'])
            ->assertSessionHasNoErrors();
    }

    /** Setiap kolom ber-cast RahasiaHrd wajib terdaftar di BrankasHrd::KOLOM_RAHASIA, kalau tidak rotasi merusaknya. */
    public function test_semua_kolom_rahasia_terdaftar_untuk_rotasi(): void
    {
        $ditemukan = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Models'))) as $f) {
            if ($f->getExtension() !== 'php') {
                continue;
            }
            $kelas = 'App\\Models\\'.str_replace(['/', '.php'], ['\\', ''], substr(str_replace('\\', '/', $f->getPathname()), strlen(str_replace('\\', '/', app_path('Models'))) + 1));
            if (! class_exists($kelas) || ! is_subclass_of($kelas, Model::class) || (new \ReflectionClass($kelas))->isAbstract()) {
                continue;
            }
            $m = new $kelas;
            foreach ($m->getCasts() as $kolom => $cast) {
                if ($cast === RahasiaHrd::class) {
                    $ditemukan++;
                    $this->assertContains($kolom, BrankasHrd::KOLOM_RAHASIA[$m->getTable()]['kolom'] ?? [], "{$kelas}::{$kolom} belum terdaftar di BrankasHrd::KOLOM_RAHASIA");
                }
            }
        }
        $this->assertGreaterThan(0, $ditemukan);
    }
}
