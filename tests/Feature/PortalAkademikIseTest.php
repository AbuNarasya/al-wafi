<?php

namespace Tests\Feature;

use App\Models\Jenjang;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\Wali;
use App\Services\PortalWali\MenuPortal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Menu akademik portal wali dari API Histori ISE (keputusan user 14 Nov 2026): dibaca langsung, tidak disimpan;
 * hanya anak aktif milik keluarga; saklar ISE_HISTORI mati/uji/semua; draf disembunyikan; ISE mati → pesan ramah.
 */
class PortalAkademikIseTest extends TestCase
{
    use RefreshDatabase;

    private const KUNCI = 'rd_kunci_uji_rahasia_0123456789';

    private Wali $wali;

    private Santri $ahmad;

    private Santri $lain;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.ise.kunci_baca' => self::KUNCI, 'services.ise.histori' => 'semua', 'services.ise.url' => 'https://ise.contoh/api/all']);
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3]);
        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '0811', 'email_ibu' => 'aminah@contoh.id',
            'nama' => 'Ibu Aminah', 'telepon' => '0811', 'status' => 'aktif']);
        $this->ahmad = Santri::create(['no_pendaftaran' => 'A-1', 'nis' => '2425010541', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'J002',
            'tingkat' => 1, 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id]);
        $waliLain = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Pak Budi', 'telepon_ayah' => '0822', 'email_ayah' => 'budi@contoh.id',
            'nama' => 'Pak Budi', 'telepon' => '0822', 'status' => 'aktif']);
        $this->lain = Santri::create(['no_pendaftaran' => 'B-1', 'nis' => '9999999999', 'nama' => 'Budi', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'J002',
            'tingkat' => 1, 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $waliLain->id]);
    }

    private function sebagaiIbu(): static
    {
        return $this->actingAs($this->wali, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true]);
    }

    private static function halaman(array $baris, int $akhir = 1): array
    {
        return ['success' => true, 'data' => ['current_page' => 1, 'last_page' => $akhir, 'total' => count($baris), 'data' => $baris]];
    }

    public function test_saklar_mati_atau_tanpa_kunci_menu_tak_ada(): void
    {
        config(['services.ise.histori' => 'mati']);
        $this->sebagaiIbu()->get(route('portal.absensi'))->assertNotFound();
        $menu = MenuPortal::tersedia($this->wali->refresh());
        $this->assertArrayNotHasKey('absensi', $menu);
        $this->assertArrayHasKey('kehadiran', $menu);

        config(['services.ise.histori' => 'semua', 'services.ise.kunci_baca' => null]);
        $this->sebagaiIbu()->get(route('portal.akademik'))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_mode_uji_hanya_untuk_akun_uji(): void
    {
        Http::fake(['*' => Http::response(self::halaman([]))]);
        config(['services.ise.histori' => 'uji']);
        $this->sebagaiIbu()->get(route('portal.kegiatan'))->assertNotFound();

        $this->wali->forceFill(['akun_uji' => true])->save();
        $this->sebagaiIbu()->get(route('portal.kegiatan'))->assertOk()->assertSee('Belum ada data.');
        $menu = MenuPortal::tersedia($this->wali->refresh());
        $this->assertArrayHasKey('kegiatan', $menu);
        $this->assertArrayNotHasKey('kehadiran', $menu);
    }

    public function test_hanya_anak_sendiri_dan_kunci_tak_bocor(): void
    {
        $this->travelTo('2026-11-14 10:00:00'); // portal menampilkan bulan berjalan; data uji November
        Http::fake(['*' => Http::response(self::halaman([
            ['id' => 1, 'date' => '2026-11-13', 'morning_status' => 'present', 'morning_scanned_at' => '2026-11-13 06:58:51',
                'evening_status' => 'absent', 'evening_scanned_at' => null, 'notes' => 'Terminal: Gedung Rahasia'],
        ]))]);

        // ?anak= milik keluarga lain diabaikan: yang dibaca tetap anak sendiri.
        $this->sebagaiIbu()->get(route('portal.absensi', ['anak' => $this->lain->id]))->assertOk()
            ->assertSee('Pagi: Hadir 06:58')->assertSee('Sore: Tidak hadir')
            ->assertDontSee('Gedung Rahasia')->assertDontSee(self::KUNCI)->assertDontSee('Budi');

        Http::assertSent(fn (PermintaanHttp $r) => $r->hasHeader('X-Api-Key', self::KUNCI)
            && str_starts_with($r->url(), 'https://ise.contoh/api/all/histori/harian?')
            && $r['nis'] === '2425010541' && (int) $r['id_erp'] === $this->ahmad->id);
        Http::assertNotSent(fn (PermintaanHttp $r) => ($r['nis'] ?? null) === '9999999999');
    }

    public function test_ise_mati_dan_santri_belum_dikenal(): void
    {
        Http::fake(['*/histori/harian*' => Http::response(['message' => 'galat'], 500), '*/histori/event*' => Http::response(['success' => false], 404)]);
        $this->sebagaiIbu()->get(route('portal.absensi'))->assertOk()->assertSee('data-ise-gagal', false)
            ->assertSee('Data dari sistem sekolah sedang tidak bisa dimuat.');
        $this->sebagaiIbu()->get(route('portal.kegiatan'))->assertOk()->assertSee('Data santri ini belum tersedia di sistem sekolah.');
    }

    public function test_draf_disembunyikan_dan_rapor_terpisah_dari_prestasi(): void
    {
        Http::fake([
            '*/histori/feedback*' => Http::response(self::halaman([
                ['id' => 1, 'title' => 'Rajin murajaah', 'content' => 'Alhamdulillah konsisten.', 'type' => 'positive', 'category' => 'behavior', 'status' => 'sent', 'created_at' => '2026-11-10 08:00:00'],
                ['id' => 2, 'title' => 'Catatan masih draf', 'content' => 'Belum boleh dibaca wali.', 'type' => 'negative', 'status' => 'draft', 'created_at' => '2026-11-11 08:00:00'],
            ])),
            '*/histori/sertifikat*' => Http::response(self::halaman([
                ['id' => 10, 'type_name' => 'Rapor PTS Semester Gasal TP 2026/2027', 'issued_at' => '2026-10-26 00:00:00', 'file_path' => 'certificate-files/x.pdf'],
                ['id' => 11, 'type_name' => 'Student Of The Month', 'issued_at' => '2026-09-14 13:44:39', 'file_path' => 'certificate-files/y.pdf'],
            ])),
        ]);

        $this->sebagaiIbu()->get(route('portal.umpan_balik'))->assertOk()
            ->assertSee('Rajin murajaah')->assertSee('Apresiasi')->assertSee('Perilaku')->assertDontSee('Catatan masih draf');

        $this->sebagaiIbu()->get(route('portal.akademik', ['tab' => 'rapor']))->assertOk()
            ->assertSee('Rapor PTS Semester Gasal')->assertDontSee('Student Of The Month')->assertDontSee('certificate-files');
        $this->sebagaiIbu()->get(route('portal.prestasi'))->assertOk()
            ->assertSee('Student Of The Month')->assertDontSee('Rapor PTS Semester Gasal');
    }

    /** Izin yang mulai sore hari itu juga tetap terbaca untuk absen malamnya (rentang izin memakai WIB, bukan UTC). */
    public function test_absen_malam_dalam_izin_yang_baru_mulai_tampil_izin(): void
    {
        $this->travelTo('2026-11-14 10:00:00');
        Http::fake(['*/histori/asrama*' => Http::response(self::halaman([
            ['id' => 1, 'dormitory_id' => 15, 'attendance_type_id' => 23, 'attendance_type_name' => 'Shalat Maghrib',
                'attendance_date' => '2026-11-05 00:00:00', 'attendance_time' => '17:49:43', 'status' => 'absent'],
        ])), '*' => Http::response(self::halaman([]))]);
        Perizinan::create(['nomor' => 'IZN-2611-0010', 'id_santri' => $this->ahmad->id, 'kode_tipe' => 'sakit', 'status' => 'keluar',
            'rencana_keluar' => '2026-11-05 16:00:00', 'rencana_kembali' => '2026-11-06 08:00:00', 'keluar_pada' => '2026-11-05 16:00:00', 'id_wali' => $this->wali->id]);

        $html = $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama']))->assertOk()->getContent();
        $this->assertStringContainsString('bg-sky-100 text-sky-800">'.__('Izin'), $html);
        $this->assertStringNotContainsString('bg-red-100 text-red-700">Tidak hadir', $html);
    }

    public function test_asrama_menghormati_izin_erp_dan_menampilkan_kamar(): void
    {
        $this->travelTo('2026-11-14 10:00:00'); // portal menampilkan bulan berjalan; data uji November
        Http::fake([
            '*/histori/asrama*' => Http::response(self::halaman([
                ['id' => 1, 'dormitory_id' => 15, 'attendance_type_id' => 23, 'attendance_type_name' => 'Shalat Maghrib',
                    'attendance_date' => '2026-11-05 00:00:00', 'attendance_time' => '17:49:43', 'status' => 'absent'],
                ['id' => 2, 'dormitory_id' => 15, 'attendance_type_id' => 5, 'attendance_date' => '2026-11-01 00:00:00', 'attendance_time' => '20:16', 'status' => 'absent',
                    'notes' => 'Terminal: Masjid Kuwait (masjid_kuwait)'],
            ])),
            '*/histori/mutasi-asrama*' => Http::response(self::halaman([
                ['id' => 538, 'dormitory_id' => 15, 'dormitory_name' => 'DAMASCUS 1C', 'start_date' => '2026-07-11 11:53:42', 'end_date' => null],
                ['id' => 215, 'dormitory_id' => 9, 'start_date' => '2025-08-19 10:42:02', 'end_date' => '2026-07-10 20:22:00'],
            ])),
        ]);
        Perizinan::create(['nomor' => 'IZN-2611-0009', 'id_santri' => $this->ahmad->id, 'kode_tipe' => 'sakit', 'status' => 'keluar',
            'rencana_keluar' => '2026-11-04 08:00:00', 'rencana_kembali' => '2026-11-06 08:00:00', 'keluar_pada' => '2026-11-04 07:00:00', 'id_wali' => $this->wali->id]);

        $html = $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama']))->assertOk()
            ->assertSee('DAMASCUS 1C')->assertSee('Asrama #9')->assertSee('Shalat Maghrib Berjamaah')->assertSee('Puasa Sunnah')->getContent();
        // 5 Nov (dalam izin) → Izin; 1 Nov (di luar izin) → Tidak hadir.
        $this->assertStringContainsString('bg-sky-100 text-sky-800">'.__('Izin'), $html);
        $this->assertStringContainsString('bg-red-100 text-red-700">Tidak hadir', $html);
        // Jam hanya untuk absen kartu RFID (Terminal); jam input musyrif disembunyikan (user 15 Nov 2026).
        // Sumber catatan ditampilkan, jam tap kartu tidak (jam ISE ikut berubah saat disunting) — user 15 Nov 2026.
        $this->assertStringContainsString('Kartu RFID', $html);
        $this->assertStringContainsString('Dicatat musyrif', $html);
        $this->assertStringNotContainsString('20:16', $html);
        $this->assertStringNotContainsString('17:49', $html);
        $this->assertStringNotContainsString('Masjid Kuwait', $html);
    }

    /** Permintaan user 14 Nov 2026: absensi per BULAN pilihan wali (seluruh catatan, semua halaman ISE), dikelompokkan per hari. */
    public function test_absensi_sebulan_penuh_dikelompokkan_per_hari(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-11-14 10:00:00');
        $a = fn ($id, $sesi, $tgl, $jam, $st = 'present') => ['id' => $id, 'attendance_type_name' => $sesi, 'attendance_date' => "$tgl 00:00:00", 'attendance_time' => $jam, 'status' => $st];
        Http::fake([
            // Dua halaman ISE — keduanya harus diambil.
            '*/histori/asrama*' => fn (PermintaanHttp $r) => (int) $r['page'] === 2
                ? Http::response(['success' => true, 'data' => ['current_page' => 2, 'last_page' => 2, 'total' => 4,
                    'data' => [$a(4, 'Shalat Dzuhur', '2026-11-02', '12:10')]]])
                : Http::response(['success' => true, 'data' => ['current_page' => 1, 'last_page' => 2, 'total' => 4, 'data' => [
                    $a(1, 'Shalat Isya', '2026-11-12', '20:16'), $a(2, 'Shalat Subuh', '2026-11-12', '04:07', 'late'), $a(3, 'Shalat Maghrib', '2026-11-13', '17:49')]]]),
            '*/histori/mutasi-asrama*' => Http::response(self::halaman([])),
            '*' => Http::response(self::halaman([])),
        ]);

        $html = $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama']))->assertOk()
            ->assertSee('data-pilih-bulan', false)->assertSee('<option value="11" selected', false)->assertSee('<option value="2026" selected', false)
            ->assertSeeInOrder(['Jumat, 13 Nov 2026', 'Shalat Maghrib', 'Kamis, 12 Nov 2026', 'Shalat Subuh', 'Shalat Isya', 'Senin, 2 Nov 2026', 'Shalat Dzuhur'])
            ->getContent();
        // Setiap tanggal 1–13 Nov tampil (14 Nov = hari ini tanpa catatan, belum); 3 hari bercatatan, 10 diberi keterangan.
        $this->assertSame(13, substr_count($html, 'data-pita-hari>'), 'satu kartu per tanggal');
        $this->assertSame(10, substr_count($html, 'data-keterangan-hari='));
        Http::assertSent(fn (PermintaanHttp $r) => str_contains($r->url(), '/histori/asrama?') && $r['date_from'] === '2026-11-01' && $r['date_to'] === '2026-12-01' && (int) $r['page'] === 2);

        // Pilih Agustus 2026 lewat formulir; bulan depan (Desember) ditolak → kembali ke bulan berjalan.
        $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'harian', 'bln' => 8, 'thn' => 2026]))->assertOk()->assertSee('<option value="8" selected', false);
        Http::assertSent(fn (PermintaanHttp $r) => str_contains($r->url(), '/histori/harian?') && $r['date_from'] === '2026-08-01' && $r['date_to'] === '2026-09-01');
        $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'harian', 'bulan' => '2026-12']))->assertOk()->assertSee('<option value="11" selected', false);
        \Illuminate\Support\Carbon::setTestNow();
    }

    /** Data ISE v2 (15 Nov 2026): jam JADWAL kegiatan, status rinci, metode; Haid tetap "Uzur". */
    public function test_absen_asrama_memakai_jam_jadwal_dan_status_rinci(): void
    {
        $a = fn ($sesi, $jadwal, $catat, $st, $rinci, $metode) => ['attendance_type_name' => $sesi, 'attendance_type_time' => $jadwal,
            'attendance_date' => now('Asia/Jakarta')->format('Y-m-d').' 00:00:00', 'attendance_time' => $catat, 'status' => $st, 'status_raw' => $rinci, 'method' => $metode];
        Http::fake(['*/histori/asrama*' => Http::response(self::halaman([
            $a('Fajr Congregational Prayer', '04:30:00', '21:39', 'late', 'Masbuq', 'manual'),
            // Disunting belakangan: attendance_time berubah (17:48), created_at = jam tap asli (17:46).
            $a('Maghrib Congregational Prayer', '17:45:00', '17:48:52', 'present', 'Sebelum Adzan', 'rfid') + ['created_at' => now('Asia/Jakarta')->format('Y-m-d').' 17:46:13'],
            $a('Morning Dzikir', '05:15:00', '21:41', 'excused', 'Haid', 'manual'),
        ])), '*' => Http::response(self::halaman([]))]);

        $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama']))->assertOk()
            // Di bawah nama: Jadwal + sumber (Kartu RFID / Dicatat musyrif); jam tap kartu tak ditampilkan (user 15 Nov 2026).
            // Urut menurut jadwal (04:30, 05:15, 17:45) tapi jam jadwal tak ditampilkan (user 15 Nov 2026).
            ->assertSeeInOrder(['Fajr Congregational Prayer', 'Dicatat musyrif', 'Terlambat · Masbuq', 'Morning Dzikir', 'Uzur',
                'Maghrib Congregational Prayer', 'Kartu RFID', 'Waktu Kehadiran', '17:46', 'Hadir · Sebelum Adzan'])
            ->assertDontSee('data-jadwal', false)->assertDontSee('04:30')
            ->assertDontSee('17:48')
            ->assertDontSee('21:39')->assertDontSee('Haid');
    }

    /**
     * Penilaian Asrama (user 15 Nov 2026): jenis berkelompok penilaian (config ise_asrama) keluar dari Absensi →
     * menu sendiri; nilai B TIDAK tampil "Izin" (enum ISE keliru); nama diterjemahkan; ringkasan sebulan.
     */
    public function test_penilaian_asrama_terpisah_dari_absensi(): void
    {
        $tgl = now('Asia/Jakarta')->format('Y-m-d').' 00:00:00';
        Http::fake(['*/histori/asrama*' => Http::response(self::halaman([
            ['attendance_type_id' => 13, 'attendance_type_name' => 'Bed Cleanliness', 'attendance_date' => $tgl, 'attendance_time' => '07:10', 'status' => 'excused', 'status_raw' => 'B'],
            ['attendance_type_id' => 16, 'attendance_type_name' => 'Dressing Manners', 'attendance_date' => $tgl, 'attendance_time' => '07:11', 'status' => 'present', 'status_raw' => 'A - Sangat Rapi'],
            ['attendance_type_id' => 25, 'attendance_type_name' => 'International Language Oral Examination', 'attendance_date' => $tgl, 'attendance_time' => '08:00', 'status' => 'late', 'status_raw' => 'جيد /Good (76-85)'],
            ['attendance_type_id' => 20, 'attendance_type_name' => 'Fajr Congregational Prayer', 'attendance_type_time' => '03:30', 'attendance_date' => $tgl, 'attendance_time' => '21:39', 'status' => 'present', 'status_raw' => 'Sebelum Adzan'],
            ['attendance_type_id' => 2, 'attendance_type_name' => 'Absen Pagi', 'attendance_date' => $tgl, 'attendance_time' => '07:00', 'status' => 'excused', 'status_raw' => 'Tidak Hadir'],
            ['attendance_type_id' => 28, 'attendance_type_name' => 'Monthly Home Leave', 'attendance_date' => $tgl, 'attendance_time' => '10:00', 'status' => 'excused', 'status_raw' => 'Check In Tepat Waktu'],
        ])), '*' => Http::response(self::halaman([]))]);

        // Absensi → Asrama: tanpa penilaian; "Tidak Hadir" bukan Izin; kepulangan berwarna netral.
        $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama']))->assertOk()
            ->assertSee('Shalat Subuh Berjamaah')->assertSee('Hadir · Sebelum Adzan')
            ->assertSee('bg-red-100 text-red-700">Tidak hadir', false)
            ->assertSee('bg-slate-100 text-slate-600">Kembali tepat waktu', false)
            ->assertDontSee('Kebersihan Ranjang')->assertDontSee('Adab Berpakaian')->assertDontSee('Fajr Congregational Prayer');

        // Penilaian Asrama: nilai dengan warna tingkatnya, B tak pernah "Izin".
        $html = $this->sebagaiIbu()->get(route('portal.penilaian_asrama'))->assertOk()
            ->assertSee('data-ringkasan-penilaian', false)
            ->assertSee('Kebersihan Ranjang')->assertSee('Adab Berpakaian')->assertSee('Ujian Lisan Bahasa Asing')
            ->assertSee('bg-sky-100 text-sky-800">B<', false)->assertSee('bg-emerald-100 text-emerald-800">A - Sangat Rapi', false)
            ->assertSee('Jayyid (76–85)')->assertDontSee('Shalat Subuh Berjamaah')->getContent();
        $this->assertStringNotContainsString('>Izin<', $html);
        $this->assertArrayHasKey('penilaian_asrama', MenuPortal::tersedia($this->wali->refresh()));
    }

    /** Saringan jenis kehadiran (user 15 Nov 2026): kegiatan & status; hari kosong/libur tak ditampilkan saat menyaring. */
    public function test_saringan_kegiatan_dan_status(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-11-14 03:00:00');
        $a = fn ($id, $tgl, $st, $rinci) => ['attendance_type_id' => $id, 'attendance_date' => "$tgl 00:00:00", 'attendance_time' => '05:00', 'status' => $st, 'status_raw' => $rinci];
        Http::fake(['*/histori/asrama*' => Http::response(self::halaman([
            $a(20, '2026-11-12', 'absent', "Tidak Jama'ah"), $a(20, '2026-11-11', 'present', 'Sebelum Adzan'),
            $a(8, '2026-11-12', 'present', 'Dzikir'), $a(8, '2026-11-10', 'absent', 'Tidak Dzikir'),
        ])), '*' => Http::response(self::halaman([]))]);

        $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama']))->assertOk()
            ->assertSee('data-saring-kehadiran', false)->assertSee('<option value="Shalat Subuh Berjamaah"', false)
            ->assertSee('<option value="tidak_hadir"', false);

        // Kegiatan: hanya Subuh; hari tanpa Subuh & hari kosong tak tampil.
        $html = $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama', 'keg' => 'Shalat Subuh Berjamaah']))->assertOk()
            ->assertSee('Rabu, 11 Nov 2026')->assertDontSee('Selasa, 10 Nov 2026')->assertDontSee('Dzikir Pagi</p>', false)
            ->assertDontSee('data-keterangan-hari', false)->assertSee('Hapus saringan')->getContent();
        $this->assertSame(2, substr_count($html, 'data-pita-hari>'));

        // Status: hanya Tidak hadir (Subuh 12 Nov & Dzikir 10 Nov).
        $html = $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama', 'st' => 'tidak_hadir']))->assertOk()
            ->assertSee('Kamis, 12 Nov 2026')->assertSee('Selasa, 10 Nov 2026')->assertDontSee('Rabu, 11 Nov 2026')->getContent();
        $this->assertSame(2, substr_count($html, 'data-pita-hari>'));

        // Gabungan & nilai tak dikenal diabaikan.
        $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama', 'keg' => 'Dzikir Pagi', 'st' => 'hadir']))->assertOk()
            ->assertSee('Kamis, 12 Nov 2026')->assertDontSee('Selasa, 10 Nov 2026');
        $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'asrama', 'keg' => 'Ngawur']))->assertOk()->assertDontSee('Hapus saringan');
        \Illuminate\Support\Carbon::setTestNow();
    }

    /**
     * Absensi per mapel (ISE 15 Nov 2026): group_by=date + include_empty; unmarked = "Belum ada absen mapel" (bukan alpa);
     * tanggal sesudah hari ini dibuang; hari libur kalender tanpa isian = Hari Libur; saringan mapel & status.
     */
    public function test_absensi_mapel_per_hari(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-11-14 03:00:00');
        \App\Models\KalenderLibur::create(['nama' => 'Libur Uji', 'mulai' => '2026-11-11', 'selesai' => '2026-11-11', 'kode_jenjang' => null, 'cakupan' => 'sekolah']);
        $m = fn ($mapel, $mulai, $selesai, $st, $tiba = null, $catatan = null) => ['subject_name' => $mapel, 'schedule_start_time' => $mulai,
            'schedule_end_time' => $selesai, 'teacher_name' => 'USTADZ FULAN', 'status' => $st, 'check_in_time' => $tiba, 'notes' => $catatan];
        Http::fake(['*/histori/absensi-mapel*' => Http::response(['success' => true, 'grouped' => true, 'data' => ['current_page' => 1, 'last_page' => 1, 'total' => 4, 'data' => [
            ['tanggal' => '2026-11-20', 'mapel' => [$m('Fisika', '07:31', '08:50', 'unmarked')]],
            ['tanggal' => '2026-11-13', 'mapel' => [$m('Matematika', '10:20', '11:40', 'unmarked'), $m('Nahwu', '08:51', '10:10', 'late', '09:05', 'Terlambat dari asrama')]],
            ['tanggal' => '2026-11-12', 'mapel' => [$m('Fisika', '07:31', '08:50', 'absent')]],
            ['tanggal' => '2026-11-11', 'mapel' => [$m('Fisika', '07:31', '08:50', 'unmarked')]],
        ]]])]);

        $html = $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'mapel']))->assertOk()
            ->assertSeeInOrder(['Jumat, 13 Nov 2026', 'Nahwu', '08:51–10:10 · USTADZ FULAN', 'Terlambat dari asrama', 'Terlambat · tiba 09:05',
                'Matematika', 'Belum ada absen mapel', 'Kamis, 12 Nov 2026', 'Fisika', 'Alpa', 'Rabu, 11 Nov 2026', 'Hari Libur — Libur Uji'])
            ->assertDontSee('20 Nov 2026')->getContent();
        Http::assertSent(fn (PermintaanHttp $r) => str_contains($r->url(), '/histori/absensi-mapel?') && $r['group_by'] === 'date'
            && $r['include_empty'] === 'true' && $r['date_from'] === '2026-11-01' && $r['date_to'] === '2026-11-30');
        $this->assertStringContainsString('<option value="Nahwu"', $html);

        $this->sebagaiIbu()->get(route('portal.absensi', ['tab' => 'mapel', 'st' => 'tidak_hadir']))->assertOk()
            ->assertSee('Kamis, 12 Nov 2026')->assertDontSee('Jumat, 13 Nov 2026');
        \Illuminate\Support\Carbon::setTestNow();
    }

    /** PDF rapor/sertifikat (ISE 15 Nov 2026): diteruskan ERP, hanya anak aktif sendiri, kunci tak bocor. */
    public function test_pdf_rapor_diteruskan_hanya_untuk_anak_sendiri(): void
    {
        Http::fake([
            '*/histori/sertifikat/1479/file*' => Http::response('%PDF-1.4 isi-rapor', 200, ['Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="RAPOR AHMAD.pdf"']),
            '*/histori/sertifikat/999/file*' => Http::response(['success' => false], 404),
            '*/histori/sertifikat*' => Http::response(self::halaman([
                ['id' => 1479, 'type_name' => 'Rapor PTS Semester Gasal TP 2026/2027', 'issued_at' => '2026-10-26 00:00:00', 'file_url' => 'https://ise.contoh/x.pdf'],
            ])),
        ]);

        $this->sebagaiIbu()->get(route('portal.akademik', ['tab' => 'rapor']))->assertOk()
            ->assertSee(route('portal.berkas_sekolah', ['id' => 1479, 'anak' => $this->ahmad->id]), false)->assertDontSee('https://ise.contoh/x.pdf');

        $r = $this->sebagaiIbu()->get(route('portal.berkas_sekolah', ['id' => 1479, 'anak' => $this->ahmad->id]))->assertOk();
        $this->assertSame('%PDF-1.4 isi-rapor', $r->getContent());
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('inline; filename="RAPOR AHMAD.pdf"', $r->headers->get('Content-Disposition'));
        Http::assertSent(fn (PermintaanHttp $q) => str_contains($q->url(), '/histori/sertifikat/1479/file') && $q['nis'] === '2425010541' && $q->hasHeader('X-Api-Key', self::KUNCI));

        // Anak keluarga lain → 404 tanpa memanggil ISE; berkas yang ditolak ISE → 404.
        $this->sebagaiIbu()->get(route('portal.berkas_sekolah', ['id' => 1479, 'anak' => $this->lain->id]))->assertNotFound();
        Http::assertNotSent(fn (PermintaanHttp $q) => ($q['nis'] ?? null) === '9999999999');
        $this->sebagaiIbu()->get(route('portal.berkas_sekolah', ['id' => 999, 'anak' => $this->ahmad->id]))->assertNotFound();
    }

    public function test_halaman_kehadiran_lama_dialihkan_saat_menu_ise_menyala(): void
    {
        $this->sebagaiIbu()->get(route('portal.kehadiran', ['anak' => $this->ahmad->id]))
            ->assertRedirect(route('portal.absensi', ['tab' => 'asrama', 'anak' => $this->ahmad->id]));

        config(['services.ise.histori' => 'mati']);
        $this->sebagaiIbu()->get(route('portal.kehadiran'))->assertOk();
    }

    public function test_tanpa_anak_aktif(): void
    {
        $this->ahmad->forceFill(['status' => 'calon'])->save();
        Http::fake();
        $this->sebagaiIbu()->get(route('portal.absensi'))->assertOk()->assertSee('Menu ini hanya untuk santri aktif.');
        Http::assertNothingSent();
    }
}
