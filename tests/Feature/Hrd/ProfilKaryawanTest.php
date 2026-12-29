<?php

namespace Tests\Feature\Hrd;

use App\Models\ActivityLog;
use App\Models\HakAksesModul;
use App\Models\Hrd\Biodata;
use App\Models\Hrd\Dokumen;
use App\Models\Hrd\Jabatan;
use App\Models\Hrd\JabatanKaryawan;
use App\Models\Hrd\Keluarga;
use App\Models\Hrd\Kontrak;
use App\Models\Hrd\Pendidikan;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\Santri;
use App\Models\User;
use App\Services\Hrd\ProfilKaryawan;
use App\Support\Akses;
use App\Support\TugasSaya;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** HRD Lanjutan tahap A — profil karyawan, jabatan, kontrak, dokumen, karyawan keluar. */
class ProfilKaryawanTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Storage::fake('local');
        $this->travelTo('2026-12-25 10:00:00');
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad Fauzi', 'status' => 'aktif', 'status_kepegawaian' => 'kontrak', 'tanggal_masuk' => '2024-01-01']);
        Karyawan::create(['kode' => 'K002', 'nama' => 'Budi Santoso', 'status' => 'aktif']);
        $this->hrd = $this->pengguna('hrd', 'hrd-kepegawaian');
    }

    private function pengguna(string $u, string $modul, bool $penuh = true): User
    {
        $user = User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $user->id_pengguna, 'kode_modul' => $modul, 'lihat' => true,
            'buat' => $penuh, 'ubah' => $penuh, 'hapus' => $penuh, 'menu' => true]);
        Akses::lupakan();

        return $user;
    }

    private function url(string $ekor = '', string $kode = 'K001'): string
    {
        return "/hrd/karyawan/{$kode}/profil{$ekor}";
    }

    private function pdf(string $nama = 'berkas.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nama, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
    }

    // ── Hak ───────────────────────────────────────────────────────────

    public function test_profil_butuh_hak_sendiri_dan_ikut_saklar(): void
    {
        // Hak `karyawan` saja (mis. petugas pinjaman) tak membuka data pribadi.
        $pinjaman = $this->pengguna('pinjam', 'karyawan');
        $this->actingAs($pinjaman)->get('/karyawan')->assertOk()->assertDontSee('>Profil<', false);
        $this->actingAs($pinjaman)->get($this->url())->assertForbidden();

        $lihat = $this->pengguna('lihat', 'hrd-kepegawaian', false);
        foreach (['biodata', 'keluarga', 'pendidikan', 'jabatan', 'kontrak', 'dokumen', 'keluar'] as $tab) {
            $this->actingAs($lihat)->get($this->url("?tab={$tab}"))->assertOk()->assertSee('Ahmad Fauzi');
        }
        $this->actingAs($lihat)->post($this->url('/keluarga'), ['hubungan' => 'anak', 'nama' => 'X'])->assertForbidden();
        $this->actingAs($lihat)->put($this->url('/biodata'), ['alamat' => 'X'])->assertForbidden();
        $this->actingAs($lihat)->post($this->url('/keluar'), ['tanggal_keluar' => '2026-12-31', 'alasan' => 'pensiun'])->assertForbidden();

        config(['hrd.aktif' => false]);
        Akses::lupakan();
        $kode = $this->actingAs($this->hrd)->get($this->url())->getStatusCode();
        $this->assertContains($kode, [403, 404]);
    }

    public function test_karyawan_aktif_dan_nonaktif_berdaftar_terpisah(): void
    {
        $k = Karyawan::find('K002');
        ProfilKaryawan::keluar($k, ['tanggal_keluar' => '2026-12-20', 'alasan' => 'pensiun', 'catatan' => null, 'periksa' => []], $this->hrd);
        $petugas = $this->pengguna('petugas', 'karyawan');

        $this->actingAs($petugas)->get('/karyawan')->assertOk()->assertSee('Ahmad Fauzi')->assertDontSee('Budi Santoso');
        // Tanpa hak profil, alasan berhenti tak tampil.
        $this->get('/karyawan/nonaktif')->assertOk()->assertSee('Budi Santoso')->assertSee('20/12/2026')
            ->assertDontSee('Ahmad Fauzi')->assertDontSee('Pensiun');
        $this->assertSame('/karyawan/nonaktif', \App\Support\Navigation::activeUrl());

        // Mengaktifkan kembali memindahkannya ke daftar aktif.
        $this->put('/karyawan/K002', ['nama' => 'Budi Santoso', 'status' => 'nonaktif'])->assertRedirect(route('karyawan.nonaktif'));
        $this->put('/karyawan/K002', ['nama' => 'Budi Santoso', 'status' => 'aktif'])->assertRedirect(route('karyawan.index'));
        $this->get('/karyawan')->assertSee('Budi Santoso');

        ProfilKaryawan::keluar($k->fresh(), ['tanggal_keluar' => '2026-12-20', 'alasan' => 'pensiun', 'catatan' => null, 'periksa' => []], $this->hrd);
        HakAksesModul::create(['id_pengguna' => $petugas->id_pengguna, 'kode_modul' => 'hrd-kepegawaian', 'lihat' => true, 'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $this->get('/karyawan/nonaktif')->assertOk()->assertSee('Pensiun')->assertSee('>Profil<', false);
        $this->actingAs($this->pengguna('asing', 'hrd-absensi'))->get('/karyawan/nonaktif')->assertForbidden();

        // Saklar HRD mati: satu daftar seperti semula.
        config(['hrd.aktif' => false]);
        Akses::lupakan();
        $this->actingAs($petugas)->get('/karyawan')->assertOk()->assertSee('Budi Santoso')->assertSee('Ahmad Fauzi');
        $this->get('/karyawan/nonaktif')->assertNotFound();
    }

    // ── Biodata & daftar ──────────────────────────────────────────────

    public function test_biodata_tersimpan_dan_riwayat_tanpa_isinya(): void
    {
        $this->actingAs($this->hrd)->put($this->url('/biodata'), ['tempat_lahir' => 'Bogor', 'tanggal_lahir' => '1990-05-01',
            'alamat' => 'Jalan Mawar 5', 'no_hp' => '0812-3456'])->assertSessionHasNoErrors();
        $this->assertSame(['Bogor', '1990-05-01'], [Biodata::find('K001')->tempat_lahir, Biodata::find('K001')->tanggal_lahir->format('Y-m-d')]);

        $r = RiwayatKaryawan::where('kolom', 'profil:biodata')->sole();
        $this->assertStringContainsString('Alamat', $r->nilai_baru);
        $this->assertStringNotContainsString('Mawar', $r->nilai_baru);

        // Simpan ulang tanpa perubahan → tak ada riwayat baru; HP berhuruf ditolak.
        $this->actingAs($this->hrd)->put($this->url('/biodata'), ['tempat_lahir' => 'Bogor', 'tanggal_lahir' => '1990-05-01', 'alamat' => 'Jalan Mawar 5', 'no_hp' => '0812-3456']);
        $this->assertSame(1, RiwayatKaryawan::where('kolom', 'profil:biodata')->count());
        $this->actingAs($this->hrd)->put($this->url('/biodata'), ['no_hp' => 'abc'])->assertSessionHasErrors('no_hp');
    }

    public function test_anak_ditautkan_ke_santri_sekali_per_karyawan(): void
    {
        \App\Models\Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3]);
        $w = \App\Models\Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Hasan', 'telepon_ibu' => '081234567891', 'nama' => 'Ibu Hasan', 'telepon' => '081234567891', 'status' => 'aktif']);
        $s = Santri::create(['id_wali' => $w->id, 'no_pendaftaran' => 'PD-1', 'nama' => 'Hasan', 'nis' => '2601', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);
        $anak = ['hubungan' => 'anak', 'nama' => 'Hasan', 'id_santri' => $s->id];

        $this->actingAs($this->hrd)->post($this->url('/keluarga'), ['hubungan' => 'pasangan'] + $anak)->assertSessionHasErrors('id_santri');
        $this->actingAs($this->hrd)->post($this->url('/keluarga'), $anak)->assertSessionHasNoErrors();
        $this->actingAs($this->hrd)->post($this->url('/keluarga'), $anak)->assertSessionHasErrors('id_santri');
        // Pasangan yang juga karyawan boleh menautkan anak yang sama.
        $this->actingAs($this->hrd)->post($this->url('/keluarga', 'K002'), $anak)->assertSessionHasNoErrors();
        $this->assertSame(2, Keluarga::where('id_santri', $s->id)->count());

        // Santri yang mundur tetap ada di pilihan layar ubah, jadi simpan ulang tak melepas tautannya.
        $s->update(['status' => 'mengundurkan_diri']);
        $id = Keluarga::where('kode_karyawan', 'K001')->value('id');
        $this->actingAs($this->hrd)->get($this->url("?tab=keluarga&ubah={$id}"))->assertOk()->assertSee('HASAN (2601)')
            ->assertViewHas('santriNama', [$s->id => $s->nama]);   // pengisi otomatis isian Nama: tanpa NIS
        $this->actingAs($this->hrd)->put($this->url("/keluarga/{$id}"), ['keterangan' => 'sulung'] + $anak)->assertSessionHasNoErrors();
        $this->assertSame($s->id, Keluarga::find($id)->id_santri);
    }

    public function test_baris_milik_karyawan_lain_tak_bisa_disentuh(): void
    {
        $p = Pendidikan::create(['kode_karyawan' => 'K002', 'jenjang' => 's1', 'institusi' => 'UI']);
        $this->actingAs($this->hrd)->put($this->url("/pendidikan/{$p->id}"), ['jenjang' => 's2', 'institusi' => 'UI'])->assertNotFound();
        $this->actingAs($this->hrd)->delete($this->url("/pendidikan/{$p->id}"))->assertNotFound();
        $this->assertSame('s1', $p->fresh()->jenjang);
    }

    public function test_pendidikan_diakui_tertinggi_menurut_tanggal(): void
    {
        foreach ([['s1', '2024-01-01'], ['s2', '2026-07-01'], ['s3', null]] as [$j, $mulai]) {
            $this->actingAs($this->hrd)->post($this->url('/pendidikan'), ['jenjang' => $j, 'institusi' => 'UI', 'diakui_mulai' => $mulai])->assertSessionHasNoErrors();
        }
        $this->assertNull(ProfilKaryawan::pendidikanDiakui('K001', '2023-12-31'));
        $this->assertSame('s1', ProfilKaryawan::pendidikanDiakui('K001', '2026-06-30'));
        $this->assertSame('s2', ProfilKaryawan::pendidikanDiakui('K001', '2026-12-31'));
    }

    // ── Jabatan ───────────────────────────────────────────────────────

    public function test_rangkap_jabatan_boleh_tapi_jabatan_sama_tak_boleh_tumpang_tindih(): void
    {
        $this->actingAs($this->hrd)->post('/hrd/jabatan', ['nama' => 'Kepala Sekolah', 'jenis' => 'struktural', 'urutan' => 10, 'aktif' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($this->hrd)->post('/hrd/jabatan', ['nama' => 'Kepala Sekolah', 'jenis' => 'struktural', 'urutan' => 10])->assertSessionHasErrors('nama');
        $kepsek = Jabatan::sole();
        $guru = Jabatan::create(['nama' => 'Guru', 'jenis' => 'fungsional', 'urutan' => 20, 'aktif' => true]);

        $isi = fn (Jabatan $j, string $mulai, ?string $selesai = null) => ['id_jabatan' => $j->id, 'mulai' => $mulai, 'selesai' => $selesai];
        $this->actingAs($this->hrd)->post($this->url('/jabatan'), $isi($kepsek, '2025-01-01', '2025-12-31'))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->actingAs($this->hrd)->post($this->url('/jabatan'), $isi($guru, '2025-01-01'))->assertSessionMissing('error');
        $this->actingAs($this->hrd)->post($this->url('/jabatan'), $isi($kepsek, '2025-12-31'))->assertSessionHas('error');
        $this->actingAs($this->hrd)->post($this->url('/jabatan'), $isi($kepsek, '2024-01-01'))->assertSessionHas('error'); // tanpa akhir menelan yang lama
        $this->actingAs($this->hrd)->post($this->url('/jabatan'), $isi($kepsek, '2026-01-01'))->assertSessionMissing('error');
        $this->actingAs($this->hrd)->post($this->url('/jabatan'), $isi($guru, '2026-01-02', '2026-01-01'))->assertSessionHasErrors('selesai');
        $this->assertSame(3, JabatanKaryawan::count());
        $this->assertSame(['Guru', 'Kepala Sekolah'], JabatanKaryawan::berlaku('2026-12-25')->get()->pluck('jabatan.nama')->sort()->values()->all());

        // Yang sudah dipangku tak bisa dihapus.
        $this->actingAs($this->hrd)->delete("/hrd/jabatan/{$kepsek->id}")->assertSessionHas('error');
        $this->actingAs($this->hrd)->get('/hrd/jabatan')->assertOk()->assertSee('Struktural')->assertSee('1 orang');
    }

    // ── Kontrak ───────────────────────────────────────────────────────

    public function test_pengingat_kontrak_60_dan_30_hari_sampai_disambung(): void
    {
        $tugas = function () {
            TugasSaya::lupakan();

            $this->actingAs($this->hrd);

            return TugasSaya::semua()['/hrd/kontrak']['rincian'] ?? [];
        };
        $k1 = Kontrak::create(['kode_karyawan' => 'K001', 'nomor' => 'PKWT-1', 'jenis' => 'pkwt', 'mulai' => '2026-01-01', 'selesai' => '2027-02-23']); // tepat 60 hari
        $k2 = Kontrak::create(['kode_karyawan' => 'K002', 'nomor' => 'PKWT-2', 'jenis' => 'pkwt', 'mulai' => '2026-01-01', 'selesai' => '2027-02-24']); // 61 hari
        $this->assertSame([60, 61], [$k1->fresh()->sisaHari(), $k2->fresh()->sisaHari()]);
        $this->assertSame([[1, 'kontrak karyawan habis dalam 60 hari']], array_map('array_values', $tugas()));

        $k1->update(['selesai' => '2027-01-24']); // tepat 30 hari
        $k2->update(['selesai' => '2026-12-20']); // sudah lewat
        $this->assertSame([[2, 'kontrak karyawan habis dalam 30 hari atau sudah lewat']], array_map('array_values', $tugas()));
        $this->actingAs($this->hrd)->get('/hrd/kontrak')->assertOk()->assertSee('Lewat 5 hari')->assertSee('30 hari');

        // Disambung kontrak baru / dicatat keluar / diangkat tetap → pengingat hilang.
        $this->actingAs($this->hrd)->post($this->url('/kontrak'), ['nomor' => 'PKWT-3', 'jenis' => 'pkwt', 'mulai' => '2027-01-25', 'selesai' => '2028-01-24'])->assertSessionHasNoErrors();
        $this->assertSame(1, $tugas()[0]['jumlah']);
        Karyawan::find('K002')->update(['status_kepegawaian' => 'tetap']);
        $this->assertSame([], $tugas());
    }

    public function test_kontrak_wajib_selesai_kecuali_tetap_dan_berkas_lama_diganti(): void
    {
        $isi = ['nomor' => 'PKWT-1', 'jenis' => 'pkwt', 'mulai' => '2026-01-01'];
        $this->actingAs($this->hrd)->post($this->url('/kontrak'), $isi)->assertSessionHasErrors('selesai');
        $this->actingAs($this->hrd)->post($this->url('/kontrak'), ['jenis' => 'tetap'] + $isi)->assertSessionHasNoErrors();
        $this->actingAs($this->hrd)->post($this->url('/kontrak'), $isi + ['selesai' => '2026-12-31', 'berkas' => $this->pdf()])->assertSessionHasNoErrors();

        $kontrak = Kontrak::whereNotNull('id_dokumen')->sole();
        $lama = $kontrak->dokumen->path;
        $this->actingAs($this->hrd)->put($this->url("/kontrak/{$kontrak->id}"), $isi + ['selesai' => '2026-12-31', 'berkas' => $this->pdf('baru.pdf')])->assertSessionHasNoErrors();
        $baru = $kontrak->fresh()->dokumen;
        $this->assertSame('baru.pdf', $baru->nama_asli);
        $this->assertSame(1, Dokumen::count());
        Storage::disk('local')->assertMissing($lama)->assertExists($baru->path);

        // Tanpa unggahan baru, berkas lama tetap. Menghapus kontrak membuang berkasnya.
        $this->actingAs($this->hrd)->put($this->url("/kontrak/{$kontrak->id}"), $isi + ['selesai' => '2027-01-31']);
        $this->assertSame($baru->id, $kontrak->fresh()->id_dokumen);
        $this->actingAs($this->hrd)->delete($this->url("/kontrak/{$kontrak->id}"));
        $this->assertSame(0, Dokumen::count());
        Storage::disk('local')->assertMissing($baru->path);
    }

    // ── Dokumen ───────────────────────────────────────────────────────

    public function test_dokumen_privat_tercatat_saat_dibuka_dan_ikut_terhapus_bersama_karyawan(): void
    {
        $this->actingAs($this->hrd)->post($this->url('/dokumen'), ['jenis' => 'ktp'])->assertSessionHasErrors('berkas');
        $this->actingAs($this->hrd)->post($this->url('/dokumen'), ['jenis' => 'ktp', 'berkas' => UploadedFile::fake()->create('a.html', 5, 'text/html')])->assertSessionHasErrors('berkas');
        $this->actingAs($this->hrd)->post($this->url('/dokumen'), ['jenis' => 'ktp', 'berkas' => $this->pdf('ktp.pdf')])->assertSessionHasNoErrors();

        $d = Dokumen::sole();
        $this->actingAs($this->hrd)->get("/hrd/dokumen-karyawan/{$d->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($this->hrd->id_pengguna, ActivityLog::where('aksi', 'buka_dokumen_karyawan')->sole()->id_pengguna);
        $this->actingAs($this->pengguna('lain', 'karyawan'))->get("/hrd/dokumen-karyawan/{$d->id}")->assertForbidden();
        $this->assertSame(1, ActivityLog::where('aksi', 'buka_dokumen_karyawan')->count());

        $hapus = $this->pengguna('hapus', 'karyawan');
        $this->actingAs($hapus)->delete('/karyawan/K001')->assertRedirect(route('karyawan.index'));
        $this->assertSame(0, Dokumen::count());
        Storage::disk('local')->assertMissing($d->path);
    }

    // ── Karyawan keluar ───────────────────────────────────────────────

    public function test_karyawan_keluar_hari_ini_nanti_dan_dibatalkan(): void
    {
        $isi = ['tanggal_keluar' => '2026-12-25', 'alasan' => 'pensiun', 'periksa' => ['barang' => '1', 'palsu' => '1']];
        $this->actingAs($this->hrd)->post($this->url('/keluar'), ['tanggal_keluar' => '2023-01-01'] + $isi)->assertSessionHasErrors('tanggal_keluar');
        $this->actingAs($this->hrd)->post($this->url('/keluar'), $isi)->assertSessionHasNoErrors();
        $k = Karyawan::find('K001');
        $this->assertSame(['nonaktif', '2026-12-25'], [$k->status, $k->tanggal_keluar->format('Y-m-d')]);
        $this->assertSame(['barang' => true], \App\Models\Hrd\KaryawanKeluar::find('K001')->periksa);
        $this->actingAs($this->hrd)->get($this->url('?tab=keluar'))->assertOk()->assertSee('Batalkan, aktifkan kembali');

        $this->actingAs($this->hrd)->delete($this->url('/keluar'));
        $this->assertSame(['aktif', null], [$k->fresh()->status, $k->fresh()->tanggal_keluar]);

        // Tanggal di depan: tetap aktif, dinonaktifkan jadwal harian saat harinya tiba.
        $this->actingAs($this->hrd)->post($this->url('/keluar'), ['tanggal_keluar' => '2026-12-31'] + $isi);
        $this->assertSame('aktif', $k->fresh()->status);
        $this->artisan('hrd:karyawan-keluar');
        $this->assertSame('aktif', $k->fresh()->status);
        $this->travelTo('2026-12-31 00:15:00');
        $this->artisan('hrd:karyawan-keluar');
        $this->assertSame('nonaktif', $k->fresh()->status);
        $this->assertSame('aktif', Karyawan::find('K002')->status);
    }

    // ── NIK KTP ───────────────────────────────────────────────────────

    public function test_nik_ktp_impor_wajib_16_angka(): void
    {
        $baris = fn (string $nik) => \App\Services\Hrd\ImporKaryawan::periksa([['kode' => 'K001', 'nik_ktp' => $nik]])['baris'][0];
        $this->assertSame('masalah', $baris('3,20101E+15')['status']);
        $this->assertSame('ubah', $baris('3201010101900001')['status']);
        $this->assertStringNotContainsString('3201010101900001', json_encode($baris('3201010101900001')['data']));
    }
}
