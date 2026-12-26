<?php

namespace Tests\Feature\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Hrd\AbsensiBulan;
use App\Models\Hrd\AturanAbsen;
use App\Models\Hrd\HariLibur;
use App\Models\Hrd\ImporAbsen;
use App\Models\Hrd\Izin;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\MesinAbsen;
use App\Models\Hrd\NomorAbsen;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\PolaKerja;
use App\Models\Hrd\SlipGaji;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\Absensi;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\ImporAbsensi;
use App\Services\Hrd\IzinKaryawan;
use App\Services\Hrd\JurnalGaji;
use App\Services\Hrd\Penggajian;
use App\Support\Akses;
use App\Support\TugasSaya;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** HRD Lanjutan tahap E — impor mesin absensi, rekap, izin, koreksi, penguncian, dan potongan di slip. */
class AbsensiTest extends TestCase
{
    use RefreshDatabase;

    private User $petugas;

    private User $atasan;

    private User $pegawai;

    private MesinAbsen $mesin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Storage::fake('local');
        $this->travelTo('2026-12-03 10:00:00');
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        Bagian::create(['kode_bagian' => 'IND', 'nama_bagian' => 'Bidang Uji', 'level' => 2]);
        Bagian::create(['kode_bagian' => 'ANK', 'nama_bagian' => 'Bagian Uji', 'level' => 3, 'kode_induk' => 'IND']);
        Bagian::create(['kode_bagian' => 'LAIN', 'nama_bagian' => 'Bagian Lain', 'level' => 3]);
        $this->petugas = $this->pengguna('petugas', ['hrd-absensi', 'hrd-izin', 'hrd-komponen-gaji']);
        $this->atasan = $this->pengguna('atasan', ['hrd-setuju-izin'], 'IND');
        $this->pegawai = $this->pengguna('pegawai', ['hrd-izin', 'hrd-setuju-izin'], 'ANK');
        PolaKerja::where('bawaan', true)->update(['jam' => json_encode(array_fill_keys([1, 2, 3, 4, 5], ['07:00', '15:00']))]);
        foreach (['K1' => ['Ahmad Fauzi', 'ANK', $this->pegawai->id_pengguna], 'K2' => ['Budi Santosa', 'LAIN', null]] as $kode => [$nama, $bagian, $akun]) {
            Karyawan::create(['kode' => $kode, 'nama' => $nama, 'jenis_kelamin' => 'L', 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => $bagian,
                'id_pengguna' => $akun, 'tanggal_masuk' => '2020-01-01']);
        }
        Karyawan::whereKey('K2')->update(['bebas_absen' => true]);
        $this->mesin = MesinAbsen::create(['nama' => 'Kantor']);
        NomorAbsen::create(['id_mesin' => $this->mesin->id, 'nomor' => '1', 'kode_karyawan' => 'K1']);
    }

    /** @param list<string> $modul */
    private function pengguna(string $u, array $modul, ?string $bagian = null, bool $admin = false): User
    {
        $user = User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1', 'kode_bagian' => $bagian, 'is_admin' => $admin, 'status' => 'aktif'])->fresh();
        foreach ($modul as $m) {
            HakAksesModul::create(['id_pengguna' => $user->id_pengguna, 'kode_modul' => $m, 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        }
        Akses::lupakan();

        return $user;
    }

    /** Tap K1 pada tiap hari kerja November; `$ubah` = tanggal => [masuk, pulang] atau [] untuk tak masuk. */
    private function tapNovember(array $ubah = []): void
    {
        $i = ImporAbsen::create(['id_mesin' => $this->mesin->id, 'nama_berkas' => 'uji.csv', 'dari' => '2026-11-01', 'sampai' => '2026-11-30', 'jumlah' => 1]);
        for ($t = Carbon::parse('2026-11-02'); $t->lte('2026-11-30'); $t->addDay()) {
            foreach ($t->isWeekend() ? [] : ($ubah[$t->toDateString()] ?? ['06:55', '15:05']) as $j) {
                DB::table('hrd_tap_absen')->insert(['id_impor' => $i->id, 'kode_karyawan' => 'K1', 'waktu' => $t->toDateString()." {$j}:00"]);
            }
        }
    }

    private function rekapK1(string $bulan = '2026-11-01'): array
    {
        return Absensi::hitung(Carbon::parse($bulan))['K1'];
    }

    private function izin(array $d, ?User $oleh = null): Izin
    {
        return IzinKaryawan::ajukan($d + ['kode_karyawan' => 'K1', 'jenis' => 'izin', 'selesai' => $d['mulai'], 'keterangan' => null], null, $oleh ?? $this->pegawai);
    }

    private function gagal(string $pesan, callable $f): void
    {
        try {
            $f();
        } catch (AppException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());

            return;
        }
        $this->fail("Seharusnya ditolak: {$pesan}");
    }

    // ── Berkas mesin ──────────────────────────────────────────────────

    public function test_berbagai_bentuk_berkas_mesin_terbaca(): void
    {
        $baca = function (string $isi) {
            $f = UploadedFile::fake()->createWithContent('x.csv', $isi);
            $b = ImporAbsensi::baca($f->getRealPath());

            return ImporAbsensi::urai($b, ImporAbsensi::tebak($b));
        };
        // attlog.dat: tanpa judul, tab, nomor berspasi di depan.
        $this->assertSame(['1' => ['2026-11-02 06:58:10', '2026-11-02 15:01:00']], $baca("     1\t2026-11-02 06:58:10\t1\t0\n     1\t2026-11-02 15:01:00\t1\t1\n")['tap']);
        // Rekap harian: jam jadwal tidak ikut, jam scan ikut; ada baris kop di atas judul.
        $this->assertSame(['7' => ['2026-11-02 07:15:00', '2026-11-02 15:00:00'], '8' => []],
            $baca("Laporan Harian;;;;;;\nPIN;Nama;Tanggal;Jam Masuk;Jam Pulang;Scan Masuk;Scan Pulang\n0007;Zaid;02/11/2026;07:00;15:00;07:15;15:00\n0008;Umar;02/11/2026;07:00;15:00;;\n")['tap']);
        // Urutan bulan/hari dikenali, begitu juga AM/PM.
        $u = $baca("No. ID,Nama,Tgl/Waktu\n3,Ali,11/25/2026 7:05:00 AM\n3,Ali,11/25/2026 3:10:00 PM\n3,Ali,rusak\n");
        $this->assertSame([['3' => ['2026-11-25 07:05:00', '2026-11-25 15:10:00']], 1, 'rusak'], [$u['tap'], $u['gagal'], $u['contoh_gagal']]);
        // Sif malam di rekap harian: jam pulang jatuh keesokan harinya.
        $this->assertSame(['4' => ['2026-11-02 22:00:00', '2026-11-03 06:00:00']], $baca("PIN,Tanggal,Masuk,Pulang\n4,2026-11-02,22:00,06:00\n")['tap']);
        // Angka seri Excel (46328 = 2 Nov 2026).
        $this->assertSame(['5' => ['2026-11-02 07:12:00']], ImporAbsensi::urai([['5', '46328.3']], ['judul' => 0, 'nomor' => 0, 'nama' => null, 'tanggal' => 1, 'jam' => [], 'urutan' => 'dmy'])['tap']);
        $this->gagal('Simpan Sebagai', fn () => $baca("\xD0\xCF\x11\xE0xxxx"));
    }

    public function test_impor_lewat_layar_sampai_rekap(): void
    {
        $csv = "PIN,Nama,Waktu\n1,A Fauzi,2026-11-02 07:20\n1,A Fauzi,2026-11-02 15:00\n2,budi santosa,2026-11-02 07:00\n99,Tamu,2026-11-02 09:00\n1,A Fauzi,2027-01-05 07:00\n";
        $kirim = fn () => $this->post('/hrd/absensi/impor', ['id_mesin' => $this->mesin->id, 'berkas' => UploadedFile::fake()->createWithContent('nov.csv', $csv)])->assertRedirect('/hrd/absensi/impor/periksa');
        $this->actingAs($this->petugas);
        Storage::disk('local')->put('hrd-impor/lama.bin', 'x');
        touch(Storage::disk('local')->path('hrd-impor/lama.bin'), time() - 90000);
        $kirim();
        Storage::disk('local')->assertMissing('hrd-impor/lama.bin');
        $this->get('/hrd/absensi/impor/periksa')->assertOk()->assertSee('2 nomor belum dikenal')->assertSee('tanggalnya belum tiba')->assertSee('value="K2" selected', false);
        $this->post('/hrd/absensi/impor/nomor', ['karyawan' => ['2' => 'K2', '99' => '-']])->assertSessionHasNoErrors();
        $this->get('/hrd/absensi/impor/periksa')->assertOk()->assertDontSee('belum dikenal; tap')->assertSee('nomor yang diabaikan');
        $this->post('/hrd/absensi/impor/jalankan')->assertRedirect('/hrd/absensi?bulan=2026-11');
        $this->assertSame([3, 20], [DB::table('hrd_tap_absen')->count(), $this->rekapK1()['hari']['2026-11-02']['telat']]);
        $this->assertSame([], Storage::disk('local')->allFiles('hrd-impor'));

        // Berkas yang sama diimpor lagi: rekap tak berubah, dan menghapus impor pertama tak menghilangkan datanya.
        $kirim();
        $this->post('/hrd/absensi/impor/jalankan')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->rekapK1()['jumlah']['hadir']);
        $this->delete('/hrd/absensi/impor/'.ImporAbsen::min('id'))->assertSessionHas('status');
        $this->assertSame(1, $this->rekapK1()['jumlah']['hadir']);

        foreach (['/hrd/absensi?bulan=2026-11', '/hrd/absensi/karyawan/K1?bulan=2026-11', '/hrd/absensi/nomor', '/hrd/absensi/impor', '/hrd/aturan-absensi', '/hrd/izin', '/hrd/pola-kerja'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->actingAs($this->pegawai)->get('/hrd/absensi')->assertForbidden();
    }

    public function test_nomor_mesin_dan_kewajiban_absen(): void
    {
        $this->actingAs($this->petugas)->post('/hrd/absensi/nomor', ['id_mesin' => $this->mesin->id, 'tampil' => ['K1', 'K2'], 'nomor' => ['K1' => '5, 006', 'K2' => ''], 'bebas' => ['K1']])->assertSessionHas('status');
        $this->assertEqualsCanonicalizing(['5', '6'], NomorAbsen::where('kode_karyawan', 'K1')->pluck('nomor')->all());
        $this->assertSame([true, false], [Karyawan::find('K1')->bebas_absen, Karyawan::find('K2')->bebas_absen]);
        $this->post('/hrd/absensi/nomor', ['id_mesin' => $this->mesin->id, 'tampil' => ['K1', 'K2'], 'nomor' => ['K1' => '5', 'K2' => '05']])->assertSessionHas('error');
        // Petugas tak bisa membebaskan dirinya sendiri dari absen.
        Karyawan::whereKey('K2')->update(['id_pengguna' => $this->petugas->id_pengguna]);
        $this->post('/hrd/absensi/nomor', ['tampil' => ['K1', 'K2'], 'bebas' => ['K1', 'K2']])->assertSessionHas('error');
        $this->assertFalse(Karyawan::find('K2')->bebas_absen);
    }

    // ── Rekap ─────────────────────────────────────────────────────────

    public function test_rekap_menilai_tiap_hari(): void
    {
        HariLibur::create(['nama' => 'Libur Uji', 'mulai' => '2026-11-10', 'selesai' => '2026-11-10']);
        foreach ([[10, 'nominal', 10000], [30, 'persen', 50]] as [$m, $c, $n]) {
            AturanAbsen::create(['jenis' => 'telat', 'lebih_dari' => $m, 'cara' => $c, 'nilai' => $n]);
        }
        $this->tapNovember(['2026-11-02' => ['07:10', '15:00'], '2026-11-03' => ['07:11', '15:00'], '2026-11-04' => ['07:45', '14:30'], '2026-11-05' => [],
            '2026-11-06' => ['14:58'], '2026-11-09' => ['06:50', '06:52'], '2026-11-10' => [], '2026-11-11' => [], '2026-11-12' => ['08:00', '15:00']]);
        foreach ([['mulai' => '2026-11-11', 'jenis' => 'sakit'], ['mulai' => '2026-11-12', 'jenis' => 'datang_telat']] as $d) {
            IzinKaryawan::putuskan($this->izin($d), true, null, $this->atasan);
        }
        $r = $this->rekapK1();
        $j = $r['jumlah'];
        $this->assertSame(['hari_kerja' => 20, 'hadir' => 18, 'dinas' => 0, 'sakit' => 1, 'izin' => 0, 'cuti' => 0, 'alpa' => 1, 'telat_kali' => 3, 'telat_menit' => 66, 'pulang_cepat_kali' => 2, 'tap_kurang' => 2], $j);
        $this->assertSame([null, '14:58', '06:50', null], [$r['hari']['2026-11-06']['masuk'], $r['hari']['2026-11-06']['pulang'], $r['hari']['2026-11-09']['masuk'], $r['hari']['2026-11-09']['pulang']]);
        // 07:10 masih toleransi; 07:11 tingkat 1; 07:45 hanya tingkat 2.
        $this->assertEqualsCanonicalizing([['Terlambat lebih dari 10 menit', 1], ['Terlambat lebih dari 30 menit', 1]], array_map(fn ($x) => [$x['label'], $x['kali']], $r['pelanggaran']));
        $this->assertSame([20, 0], [Absensi::hitung(Carbon::parse('2026-11-01'))['K2']['jumlah']['hadir'], Absensi::hitung(Carbon::parse('2026-11-01'))['K2']['jumlah']['alpa']]);
    }

    public function test_sif_malam_dan_periode_mulai_tanggal_21(): void
    {
        $malam = PolaKerja::create(['nama' => 'Malam', 'hari' => [1, 2, 3, 4, 5, 6, 7], 'jam' => array_fill_keys(range(1, 7), ['22:00', '06:00'])]);
        Karyawan::whereKey('K1')->update(['id_pola_kerja' => $malam->id]);
        PengaturanHrd::create(['kunci' => Absensi::KUNCI_AWAL, 'nilai' => '21']);
        $i = ImporAbsen::create(['id_mesin' => $this->mesin->id, 'nama_berkas' => 'x', 'dari' => '2026-10-21', 'sampai' => '2026-11-21', 'jumlah' => 1]);
        foreach (['2026-10-21 06:03', '2026-10-21 22:15', '2026-10-22 06:00', '2026-11-20 21:50', '2026-11-21 05:40'] as $w) {
            DB::table('hrd_tap_absen')->insert(['id_impor' => $i->id, 'kode_karyawan' => 'K1', 'waktu' => $w]);
        }
        $h = $this->rekapK1()['hari'];
        $this->assertSame(['2026-10-21', '2026-11-20', 31], [array_key_first($h), array_key_last($h), count($h)]);
        $this->assertSame(['22:15', '06:00', 15, 0], [$h['2026-10-21']['masuk'], $h['2026-10-21']['pulang'], $h['2026-10-21']['telat'], $h['2026-10-21']['pulang_cepat']]);
        $this->assertSame(['21:50', '05:40', 0, 20], [$h['2026-11-20']['masuk'], $h['2026-11-20']['pulang'], $h['2026-11-20']['telat'], $h['2026-11-20']['pulang_cepat']]);
        // Setelan diganti sesudah bulan dikunci: bulan berikutnya menyambung, tak ada hari terlewat atau dobel.
        AbsensiBulan::create(['periode' => '2026-11-01', 'mulai' => '2026-10-21', 'selesai' => '2026-11-20', 'batasi' => true, 'dikunci_pada' => now()]);
        PengaturanHrd::where('kunci', Absensi::KUNCI_AWAL)->update(['nilai' => '1']);
        $this->assertSame(['2026-11-21', '2026-12-31'], array_map(fn ($t) => $t->toDateString(), Absensi::rentang(Carbon::parse('2026-12-01'))));
    }

    public function test_koreksi_kunci_dan_buka(): void
    {
        $nov = Carbon::parse('2026-11-01');
        $this->gagal('Belum ada data', fn () => Absensi::kunci($nov, $this->petugas));
        $this->tapNovember(['2026-11-05' => []]);
        $this->gagal('baru selesai', fn () => Absensi::kunci(Carbon::parse('2026-12-01'), $this->petugas));
        Karyawan::create(['kode' => 'K3', 'nama' => 'Tanpa Nomor', 'status' => 'aktif', 'tanggal_masuk' => '2026-01-01']);
        $this->gagal('Tanpa Nomor', fn () => Absensi::kunci($nov, $this->petugas));
        Karyawan::whereKey('K3')->delete();

        $this->actingAs($this->petugas);
        $this->post('/hrd/absensi/karyawan/K1/koreksi', ['tanggal' => '2026-11-05', 'status' => 'hadir', 'masuk' => '07:30'])->assertSessionHasErrors('alasan');
        $this->post('/hrd/absensi/karyawan/K1/koreksi', ['tanggal' => '2026-11-05', 'status' => 'hadir', 'masuk' => '07:30', 'alasan' => 'Mesin mati'])->assertSessionHas('status');
        $h = $this->rekapK1()['hari']['2026-11-05'];
        $this->assertSame(['hadir', 30, false, 'Mesin mati'], [$h['status'], $h['telat'], $h['kurang'], $h['ket']]);
        $this->gagal('petugas lain', fn () => Absensi::koreksi(Karyawan::find('K1'), '2026-11-06', ['status' => 'hadir', 'alasan' => 'x'], $this->pegawai));

        TugasSaya::lupakan();
        $this->assertNotEmpty(TugasSaya::semua()['/hrd/absensi'] ?? []);
        $this->post('/hrd/absensi/kunci', ['bulan' => '2026-11'])->assertSessionHas('status');
        $this->assertSame(21, Absensi::untukSlip('K1', $nov)->jumlah['hadir']);
        $this->gagal('sudah dikunci', fn () => Absensi::koreksi(Karyawan::find('K1'), '2026-11-05', ['status' => 'alpa', 'alasan' => 'x'], $this->petugas));
        $this->gagal('sudah dikunci', fn () => ImporAbsensi::hapus(ImporAbsen::sole()));
        $this->gagal('sudah dikunci', fn () => $this->izin(['mulai' => '2026-11-20']));
        $this->get('/hrd/absensi?bulan=2026-11')->assertOk()->assertSee('Dikunci oleh Petugas');
        $this->post('/hrd/absensi/buka', ['bulan' => '2026-11'])->assertSessionHas('status');
        $this->assertSame([false, 0], [Absensi::terkunci($nov), DB::table('hrd_rekap_absensi')->count()]);
    }

    // ── Izin ──────────────────────────────────────────────────────────

    public function test_izin_diputus_atasan_bagiannya(): void
    {
        $this->actingAs($this->pegawai)->post('/hrd/izin', ['kode_karyawan' => 'K2', 'jenis' => 'cuti', 'mulai' => '2026-12-07', 'selesai' => '2026-12-14',
            'berkas' => UploadedFile::fake()->createWithContent('surat.pdf', "%PDF-1.4\n%%EOF")])->assertSessionHas('status');
        $i = Izin::sole();
        $this->assertSame('K1', $i->kode_karyawan); // kode orang lain diabaikan: selalu dirinya sendiri
        $this->gagal('sudah punya', fn () => $this->izin(['mulai' => '2026-12-10', 'jenis' => 'sakit']));
        $this->gagal('bukan hari kerja', fn () => $this->izin(['mulai' => '2026-12-05']));

        $lain = $this->pengguna('lain', ['hrd-setuju-izin'], 'LAIN');
        $tanpa = $this->pengguna('tanpa', ['hrd-setuju-izin']);
        foreach ([$this->pegawai, $lain, $tanpa] as $u) {
            $this->assertFalse(IzinKaryawan::bolehMemutus($i, $u), $u->username);
            $this->actingAs($u)->get('/hrd/persetujuan-izin')->assertOk()->assertDontSee('Ahmad Fauzi');
        }
        $this->actingAs($lain)->get("/hrd/izin/{$i->id}/berkas")->assertNotFound();
        $this->assertSame([$this->atasan->id_pengguna], DB::table('notifications')->where('jenis', 'izin_karyawan')->pluck('id_pengguna')->all());

        $this->actingAs($this->atasan)->get('/hrd/persetujuan-izin')->assertOk()->assertSee('Ahmad Fauzi')->assertSee('0 dari 12 hari');
        $this->get("/hrd/izin/{$i->id}/berkas")->assertOk();
        TugasSaya::lupakan();
        $this->assertNotEmpty(TugasSaya::semua()['/hrd/persetujuan-izin'] ?? []);
        $this->post("/hrd/persetujuan-izin/{$i->id}", ['putusan' => 'tolak'])->assertSessionHas('error');
        $this->post("/hrd/persetujuan-izin/{$i->id}", ['putusan' => 'setuju'])->assertSessionHas('status');
        $this->assertSame(6, IzinKaryawan::cutiTerpakai(Karyawan::find('K1'), 2026));

        // Sesudah disetujui hanya petugas absensi yang bisa membatalkan, dengan alasan.
        $this->actingAs($this->pegawai)->post("/hrd/izin/{$i->id}/batal")->assertSessionHas('error');
        $this->actingAs($this->petugas)->post("/hrd/izin/{$i->id}/batal")->assertSessionHas('error');
        $this->post("/hrd/izin/{$i->id}/batal", ['alasan' => 'Tetap masuk'])->assertSessionHas('status');
        $this->assertSame('batal', $i->refresh()->status);
    }

    // ── Slip gaji & jurnal ────────────────────────────────────────────

    public function test_absensi_terkunci_masuk_slip_dan_jurnal(): void
    {
        $ani = $this->pengguna('ani', ['hrd-gaji'], null, true);
        $budi = $this->pengguna('budi', ['hrd-persetujuan-gaji']);
        $cookie = $this->actingAs($ani)->post('/hrd/brankas/siapkan', ['sandi' => 'sandi-brankas-ani', 'sandi_confirmation' => 'sandi-brankas-ani', 'paham' => '1'])->getCookie(BrankasHrd::COOKIE)->getValue();
        $brankas = fn () => $this->actingAs($ani)->withCookie(BrankasHrd::COOKIE, $cookie)->get('/hrd/penggajian')->assertOk();
        CoaGroup::create(['kode_grup' => 'ZZ', 'nama_grup' => 'Uji Gaji']);
        foreach (['5.ZZ.1' => 'Beban Gaji', '5.ZZ.9' => 'Beban BPJS', '2.ZZ.1' => 'Utang Gaji', '2.ZZ.2' => 'Utang PPh 21', '2.ZZ.3' => 'Utang BPJS', '2.ZZ.4' => 'Utang Lain', '4.ZZ.2' => 'Pendapatan'] as $kode => $nama) {
            CoaDetail::create(['kode_coa' => $kode, 'nama_coa' => $nama, 'kode_grup' => 'ZZ', 'jenis_saldo' => $kode[0] === '5' ? 'debet' : 'kredit']);
        }
        // Tunjangan kehadiran 20.000 per hari hadir + potongan absensi, dibuat lewat layar Komponen Gaji.
        $this->actingAs($this->petugas);
        $dasar = ['objek_pph' => 'teratur', 'urutan' => 50, 'kena_pph' => '1', 'aktif' => '1'];
        $this->post('/hrd/komponen-gaji', $dasar + ['kode' => 'THDR', 'nama' => 'Tunjangan Kehadiran', 'jenis' => 'pendapatan', 'cara_hitung' => 'satuan', 'satuan' => 'hari', 'dari_absensi' => '1'])->assertSessionHasNoErrors();
        $this->post('/hrd/komponen-gaji', $dasar + ['kode' => 'PABS', 'nama' => 'Potongan Absensi', 'jenis' => 'pendapatan', 'cara_hitung' => 'absensi'])->assertSessionHasErrors('jenis');
        $this->post('/hrd/komponen-gaji', $dasar + ['kode' => 'PABS', 'nama' => 'Potongan Absensi', 'jenis' => 'potongan', 'cara_hitung' => 'absensi', 'kode_dasar_hadir' => 'THDR'])->assertSessionHasNoErrors();
        $this->post('/hrd/komponen-gaji', $dasar + ['kode' => 'PAB2', 'nama' => 'Kembar', 'jenis' => 'potongan', 'cara_hitung' => 'absensi'])->assertSessionHasErrors('cara_hitung');
        KomponenGaji::query()->update(['kode_coa' => '5.ZZ.1']);
        KomponenGaji::where('jenis', 'potongan')->where('cara_hitung', '!=', 'absensi')->update(['kode_coa' => '2.ZZ.4']);
        $this->post('/hrd/aturan-absensi', ['jenis' => 'telat', 'lebih_dari' => 10, 'cara' => 'nominal', 'nilai' => '15000'])->assertSessionHas('status');
        $this->post('/hrd/aturan-absensi', ['jenis' => 'telat', 'lebih_dari' => 30, 'cara' => 'persen', 'nilai' => '50'])->assertSessionHas('status');
        $this->post('/hrd/aturan-absensi', ['jenis' => 'alpa', 'cara' => 'persen', 'nilai' => '150'])->assertSessionHas('error');

        $brankas();
        foreach (['utang_gaji' => '2.ZZ.1', 'utang_pph21' => '2.ZZ.2', 'utang_bpjs' => '2.ZZ.3', 'beban_bpjs' => '5.ZZ.9'] as $kunci => $kode) {
            \App\Models\Hrd\AkunPenggajian::updateOrCreate(['kunci' => $kunci], ['kode_coa' => $kode]);
        }
        foreach (['K1', 'K2'] as $kode) {
            GajiService::tetapkan(Karyawan::find($kode), '2026-01-01', ['GAPOK' => '4000000'], null, $ani);
        }
        \App\Models\Hrd\TarifKomponen::create(['kode_komponen' => 'THDR', 'kunci' => 'umum', 'berlaku_mulai' => '2026-01-01', 'nominal' => '20000']);

        $paket = Penggajian::buatPaket('2026-11', $ani);
        $slip = fn (string $k) => SlipGaji::where('id_paket', $paket->id)->where('kode_karyawan', $k)->first()->dataRincian();
        $baris = fn (string $k, string $kode) => collect($slip($k)['komponen'])->firstWhere('kode', $kode);
        $this->assertStringContainsString('belum dikunci', implode(' ', $slip('K1')['peringatan']));
        $this->gagal('peringatan', fn () => JurnalGaji::ajukan($paket, $ani));

        // 21 hari kerja: 1 alpa, telat 11 menit (15.000) dan 45 menit (50% × 20.000).
        $this->tapNovember(['2026-11-03' => ['07:11', '15:00'], '2026-11-04' => ['07:45', '15:00'], '2026-11-05' => []]);
        Absensi::kunci(Carbon::parse('2026-11-01'), $this->petugas);
        Penggajian::hitungUlang($paket);
        $this->assertSame([[], 400000, 25000, 420000, null], [$slip('K1')['peringatan'], $baris('K1', 'THDR')['nominal'], $baris('K1', 'PABS')['nominal'], $baris('K2', 'THDR')['nominal'], $baris('K2', 'PABS')]);
        // 4.400.000 − 25.000 potongan + 181.600 iuran BPJS pemberi kerja: potongan absensi mengurangi penghasilan kena pajak.
        $this->assertSame(4556600, $slip('K1')['pph']['bruto']);

        // Jumlah yang diketik HRD menang atas rekap, dan tunjangan yang kecil membatasi potongannya.
        $s = SlipGaji::where('id_paket', $paket->id)->where('kode_karyawan', 'K1')->first();
        Penggajian::simpanIsian($s->load(['paket', 'karyawan']), [], [], ['THDR' => '1']);
        $this->assertSame([20000, 20000], [$baris('K1', 'THDR')['nominal'], $baris('K1', 'PABS')['nominal']]);
        $this->assertStringContainsString('rekap absensi mencatat 20 hari', implode(' ', $slip('K1')['catatan']));
        Penggajian::simpanIsian($s->fresh(['paket', 'karyawan']), [], []);

        $brankas();
        $this->get("/hrd/penggajian/{$paket->id}/slip/{$s->id}")->assertOk()->assertSee('otomatis 20')->assertSee('Potongan Absensi');
        JurnalGaji::ajukan($paket->refresh(), $ani);
        // 8.820.000 beban − 25.000 potongan; potongannya ikut bagian karyawan, bukan pos tanpa bagian.
        $potong = collect($paket->refresh()->ringkasan_jurnal['baris'])->first(fn ($b) => str_contains($b['keterangan'], 'Potongan Absensi'));
        $this->assertSame(['5.ZZ.1', 25000, 'ANK'], [$potong['kode_coa'], $potong['kredit'], $potong['kode_bagian']]);
        $this->gagal('tidak bisa dibuka lagi', fn () => Absensi::buka(Carbon::parse('2026-11-01')));
        JurnalGaji::setujui($paket, $budi);
        $this->assertSame('disetujui', $paket->refresh()->status);

        // Bulan berikutnya: tarif lama tak berubah → tak ada usulan rapel palsu dari hari hadir otomatis.
        $des = Penggajian::buatPaket('2026-12', $ani);
        $this->assertSame(0, \App\Models\Hrd\Rapel::where('id_paket', $des->id)->count());
        $this->assertNotNull(AbsensiBulan::find('2026-11-01'));
    }
}
