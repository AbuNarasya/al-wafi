<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\JadwalPerubahanSantri;
use App\Models\JalurPendaftaran;
use App\Models\Jenjang;
use App\Models\JournalEntry;
use App\Models\Level;
use App\Models\RiwayatTingkat;
use App\Models\Santri;
use App\Models\TagihanSantri;
use App\Models\TahunAjaran;
use App\Models\TipeBiaya;
use App\Models\User;
use App\Services\Modules\JadwalPerubahanService;
use App\Services\Modules\SantriService;
use App\Services\Modules\WaliService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MembuatTarif;
use Tests\TestCase;

/**
 * CALON SIAP AKTIVASI — ditandai sekarang, aktif saat tahun ajarannya dimulai.
 *
 * Dulu tombol "Mutasi → Santri Aktif" mengerjakan enam hal dalam satu tekan,
 * termasuk MEMPOSTING JURNAL akrual. Akibatnya calon yang berkasnya tuntas bulan
 * Mei sudah menjadi santri aktif — ikut terhitung penagihan SPP dan kenaikan
 * tingkat — padahal tahun ajarannya baru mulai 1 Juli, dan pendapatan tahun itu
 * sudah diakui di tahun sebelumnya.
 *
 * Yang dijaga di sini:
 *  • menandai siap TIDAK memposting jurnal apa pun & tidak mengaktifkan;
 *  • jurnalnya terbit tepat saat aktivasinya menyala;
 *  • calon yang MUNDUR pada masa itu tak meninggalkan jurnal yang perlu dibalik
 *    — inilah yang membuat `mengundurkanDiri` tetap boleh bercabang sederhana;
 *  • tombol manual & aktivasi massal untuk yang masuk di tengah tahun ajaran.
 */
class SiapAktivasiTest extends TestCase
{
    use MembuatTarif;
    use \Tests\Concerns\MengaktifkanSantri;
    use RefreshDatabase;

    private const GRP = 'ZZSA';

    private const PEND = '4.ZZSA.PEND';

    private const PIUT = '1.ZZSA.PIUT';

    private const KAS = '1.ZZSA.KAS';

    private const UNIT = 'ZZSAU';

    /** T.A yang sedang BERJALAN pada tanggal uji. */
    private const TA_KINI = '2026/2027';

    /** T.A yang akan datang — calon didaftarkan ke sini. */
    private const TA_DEPAN = '2027/2028';

    /** Tanggal uji: masih di dalam T.A kini, jadi T.A depan belum mulai. */
    private const HARI_UJI = '2027-05-10';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::HARI_UJI);
        TipeBiaya::lupakan();

        CoaGroup::create(['kode_grup' => self::GRP, 'nama_grup' => 'Siap Aktivasi Uji']);
        foreach ([[self::PEND, 'Pendapatan', 'kredit'], [self::PIUT, 'Piutang', 'debet'], [self::KAS, 'Kas', 'debet']] as [$k, $n, $s]) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => self::GRP, 'jenis_saldo' => $s]);
        }
        BankAccount::create(['kode_coa' => self::KAS, 'nama_rekening' => 'Kas Uji', 'jenis_rekening' => 'tunai', 'status' => 'aktif']);
        BusinessUnit::create(['kode_unit' => self::UNIT, 'nama_unit' => 'Unit']);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Admin', 'max_transaksi' => null]);

        // Tanggalnya diisi sendiri oleh model dari kodenya (1 Juli – 30 Juni).
        foreach ([self::TA_KINI, self::TA_DEPAN] as $kode) {
            TahunAjaran::create(['kode' => $kode, 'status' => 'aktif',
                'default_pendaftaran' => $kode === self::TA_DEPAN]);
        }
        Jenjang::create(['kode' => 'SD', 'nama' => 'Sekolah Dasar', 'urutan' => 1, 'jumlah_tingkat' => 6]);
        JalurPendaftaran::create(['kode' => 'reguler', 'nama' => 'Reguler']);

        $this->admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true, 'status' => 'aktif']);

        $this->buatBiaya(['kode' => 'REG', 'nama' => 'Registrasi', 'tipe' => 'registrasi', 'nominal' => '500000',
            'kode_coa_pendapatan' => self::PEND, 'kode_unit' => self::UNIT, 'tahun_ajaran' => self::TA_DEPAN]);
        $this->buatBiaya(['kode' => 'UP', 'nama' => 'Uang Pangkal', 'tipe' => 'uang_pangkal', 'nominal' => '5000000',
            'kode_coa_pendapatan' => self::PEND, 'kode_coa_piutang' => self::PIUT, 'kode_unit' => self::UNIT,
            'tahun_ajaran' => self::TA_DEPAN]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Calon yang sudah lolos med check & uang pangkalnya sudah ditagihkan. */
    private function calonSiap(string $ta = self::TA_DEPAN, bool $berkasLengkap = true): Santri
    {
        $wali = (new WaliService)->create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Budi', 'telepon_ayah' => '08'.random_int(100000, 999999)]);
        $santri = (new SantriService)->create([
            'id_wali' => $wali->id, 'nama' => 'Ahmad', 'jenis_kelamin' => 'L',
            'tahun_ajaran' => $ta, 'jalur' => 'reguler', 'kode_jenjang' => 'SD', 'tingkat' => 1, 'gelombang' => 1,
        ]);
        $santri->update(['status' => 'lolos_kesehatan']);
        (new SantriService)->tagihkanUangPangkal($santri->id, [
            'komponen' => ['uang_pangkal'], 'nominal' => '5000000', 'tahun_ajaran' => $ta,
        ]);
        if ($berkasLengkap) {
            $this->terimaSemuaBerkas($santri->id);
        }

        return $santri->refresh();
    }

    private function jurnalAkrual(): int
    {
        return JournalEntry::where('sumber_modul', 'PembayaranSantri')->count();
    }

    // ---- Menandai siap: belum ada akibat apa pun ----

    public function test_menandai_siap_tidak_mengaktifkan_dan_tidak_menjurnal(): void
    {
        $santri = $this->calonSiap();

        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);

        $santri->refresh();
        $this->assertSame('siap_aktivasi', $santri->status);
        $this->assertNull($santri->tahun_ajaran_berjalan, 'tahun berjalan belum boleh terisi');
        $this->assertSame(0, $this->jurnalAkrual(), 'belum boleh ada jurnal akrual');
        $this->assertFalse((bool) TagihanSantri::where('id_santri', $santri->id)
            ->where('perilaku', 'uang_pangkal')->sole()->sudah_akrual);
        // Riwayat tingkatnya lahir bersama aktivasinya, bukan sebelum itu.
        $this->assertSame(0, RiwayatTingkat::where('id_santri', $santri->id)->count());

        $this->assertDatabaseHas('jadwal_perubahan_santri', [
            'id_santri' => $santri->id, 'tahun_ajaran' => self::TA_DEPAN,
            'keputusan' => 'aktivasi', 'status' => 'siap', 'tingkat_tujuan' => 1,
        ]);
    }

    public function test_uang_pangkal_belum_ditagihkan_ditolak(): void
    {
        $wali = (new WaliService)->create(['kontak_utama' => 'ayah', 'nama_ayah' => 'B', 'telepon_ayah' => '0812345']);
        $santri = (new SantriService)->create([
            'id_wali' => $wali->id, 'nama' => 'Belum Ditagih', 'jenis_kelamin' => 'L',
            'tahun_ajaran' => self::TA_DEPAN, 'jalur' => 'reguler', 'kode_jenjang' => 'SD', 'tingkat' => 1, 'gelombang' => 1,
        ]);
        $santri->update(['status' => 'lolos_kesehatan']);
        $this->terimaSemuaBerkas($santri->id);

        $this->expectException(AppException::class);
        $this->expectExceptionMessage('Uang pangkal belum ditagihkan');
        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);
    }

    // ---- Jadwalnya menyala saat tahun ajarannya dimulai ----

    public function test_aktivasi_menyala_saat_tahun_ajarannya_dimulai(): void
    {
        $santri = $this->calonSiap();
        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);

        // Sehari sebelum tahun barunya: masih belum menyala.
        Carbon::setTestNow('2027-06-30');
        $this->assertSame(0, (new JadwalPerubahanService)->terapkanYangJatuhTempo()['diterapkan']);
        $this->assertSame('siap_aktivasi', $santri->refresh()->status);
        $this->assertSame(0, $this->jurnalAkrual());

        // Hari pertama T.A tujuan: menyala, berikut jurnalnya.
        Carbon::setTestNow('2027-07-01');
        $this->assertSame(1, (new JadwalPerubahanService)->terapkanYangJatuhTempo()['diterapkan']);

        $santri->refresh();
        $this->assertSame('aktif', $santri->status);
        $this->assertSame(self::TA_DEPAN, $santri->tahun_ajaran_berjalan);
        $this->assertSame(1, $this->jurnalAkrual(), 'jurnal akrual terbit SEKARANG, bukan saat ditandai');
        $this->assertTrue((bool) TagihanSantri::where('id_santri', $santri->id)
            ->where('perilaku', 'uang_pangkal')->sole()->sudah_akrual);
        // Baris pertama riwayat tingkatnya ikut lahir.
        $this->assertSame(1, RiwayatTingkat::where('id_santri', $santri->id)
            ->where('tahun_ajaran', self::TA_DEPAN)->count());
        $this->assertDatabaseHas('jadwal_perubahan_santri', [
            'id_santri' => $santri->id, 'status' => 'diterapkan',
        ]);
    }

    /** Idempoten — penerapnya dipanggil dari cron DAN tiap halaman dibuka. */
    public function test_penerap_tidak_menjurnal_dua_kali(): void
    {
        $santri = $this->calonSiap();
        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);

        Carbon::setTestNow('2027-07-01');
        $svc = new JadwalPerubahanService;
        $this->assertSame(1, $svc->terapkanYangJatuhTempo()['diterapkan']);
        $this->assertSame(0, $svc->terapkanYangJatuhTempo()['diterapkan']);
        $this->assertSame(0, $svc->terapkanYangJatuhTempo()['diterapkan']);

        $this->assertSame(1, $this->jurnalAkrual());
    }

    /**
     * Calon yang mendaftar di TENGAH tahun ajaran berjalan langsung aktif —
     * tahun masuknya sudah dimulai, jadi tak ada gunanya menunggu.
     */
    public function test_calon_tahun_berjalan_langsung_aktif(): void
    {
        $this->pasangTarif(self::TA_KINI, 'SD', null, 'registrasi', '500000');
        $this->pasangTarif(self::TA_KINI, 'SD', null, 'uang_pangkal', '5000000');
        $santri = $this->calonSiap(self::TA_KINI);

        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);

        $this->assertSame('aktif', $santri->refresh()->status);
        $this->assertSame(self::TA_KINI, $santri->tahun_ajaran_berjalan);
        $this->assertSame(1, $this->jurnalAkrual());
    }

    // ---- Pengunduran diri sebelum aktivasi ----

    /**
     * INI ALASAN akrualnya ditunda. `mengundurkanDiri` membalik jurnal HANYA
     * untuk status `aktif`; kalau jurnalnya terbit sejak ditandai siap, calon
     * yang mundur akan masuk cabang yang salah — tagihannya ditutup, tetapi
     * pendapatan & piutangnya tetap tercatat untuk orang yang tak pernah masuk.
     */
    public function test_mundur_sebelum_aktivasi_tak_meninggalkan_jurnal(): void
    {
        $santri = $this->calonSiap();
        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);

        (new SantriService)->mengundurkanDiri($santri->id, 'Pindah kota', $this->admin->id_pengguna);

        $santri->refresh();
        $this->assertSame('mengundurkan_diri', $santri->status);
        $this->assertSame(0, $this->jurnalAkrual(), 'tak ada jurnal, jadi tak ada yang perlu dibalik');
        $this->assertSame(0, JournalEntry::count(), 'tak ada jurnal pembalik pula');

        // Dan jadwalnya tak boleh menyala belakangan.
        Carbon::setTestNow('2027-07-01');
        $hasil = (new JadwalPerubahanService)->terapkanYangJatuhTempo();
        $this->assertSame(0, $hasil['diterapkan']);
        // Sejak 22 Des 2026 jadwal aktivasinya DITARIK saat calon mundur — tak lagi gagal berulang tiap jadwal dijalankan.
        $this->assertSame([], $hasil['gagal']);
        $this->assertSame('dibatalkan', \App\Models\JadwalPerubahanSantri::where('id_santri', $santri->id)->value('status'));
        $this->assertSame('mengundurkan_diri', $santri->refresh()->status);
    }

    // ---- Layar & tombol ----

    public function test_daftar_terpisah_dari_calon_santri(): void
    {
        $santri = $this->calonSiap();
        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);

        // Sudah selesai diurus → tak lagi menaikkan angka "calon yang diproses".
        $this->actingAs($this->admin)->get(route('santri.calon'))->assertOk()
            ->assertDontSee($santri->no_pendaftaran);

        $this->actingAs($this->admin)->get(route('santri.siap_aktivasi'))->assertOk()
            ->assertSee('Calon Santri Siap Aktivasi')
            ->assertSee($santri->no_pendaftaran)
            ->assertSee('Menunggu tahun ajarannya');
    }

    public function test_tombol_siap_lalu_aktifkan_sekarang_lewat_http(): void
    {
        $santri = $this->calonSiap();

        $this->actingAs($this->admin)->get(route('santri.show', $santri->id))->assertOk()
            ->assertSee('Siap di Aktifkan', false);

        $this->actingAs($this->admin)->post(
            route('santri.aksi', ['id' => $santri->id, 'aksi' => 'siap-aktivasi']),
        )->assertRedirect();
        $this->assertSame('siap_aktivasi', $santri->refresh()->status);
        $this->assertSame(0, $this->jurnalAkrual());

        // Tombol manual: aktif hari itu juga, tanpa menunggu 1 Juli.
        $this->actingAs($this->admin)->get(route('santri.show', $santri->id))->assertOk()
            ->assertSee('Aktifkan Sekarang', false);

        $this->actingAs($this->admin)->post(
            route('santri.aksi', ['id' => $santri->id, 'aksi' => 'aktifkan-sekarang']),
        )->assertRedirect();

        $this->assertSame('aktif', $santri->refresh()->status);
        $this->assertSame(1, $this->jurnalAkrual());
    }

    public function test_aktivasi_massal(): void
    {
        $a = $this->calonSiap();
        $b = $this->calonSiap();
        $c = $this->calonSiap(); // ini TIDAK dicentang
        foreach ([$a, $b, $c] as $s) {
            (new SantriService)->siapkanAktivasi($s->id, $this->admin->id_pengguna);
        }

        $this->actingAs($this->admin)->post(route('santri.aktivasi_massal'), [
            'id_santri' => [$a->id, $b->id],
        ])->assertRedirect();

        $this->assertSame('aktif', $a->refresh()->status);
        $this->assertSame('aktif', $b->refresh()->status);
        $this->assertSame('siap_aktivasi', $c->refresh()->status, 'yang tak dicentang tak ikut');
        $this->assertSame(2, $this->jurnalAkrual());

        // Jadwal keduanya ditandai diterapkan, jadi 1 Juli nanti tak menyala lagi.
        $this->assertSame(2, JadwalPerubahanSantri::whereIn('id_santri', [$a->id, $b->id])
            ->where('status', 'diterapkan')->count());
    }

    // ---- Berkas wajib harus DITERIMA staf (7 Des 2026) ----

    private function tolakan(callable $f): string
    {
        try {
            $f();
        } catch (AppException $e) {
            return $e->getMessage();
        }
        $this->fail('seharusnya ditolak');
    }

    public function test_berkas_belum_diterima_menahan_siap_aktivasi(): void
    {
        $santri = $this->calonSiap(berkasLengkap: false);
        \App\Models\DokumenSantri::create(['id_santri' => $santri->id, 'jenis' => 'foto', 'tahap' => 'registrasi', 'nama_asli' => 'f.jpg',
            'path' => 'x/f.jpg', 'mime' => 'image/jpeg', 'ukuran' => 10]);
        \App\Models\StatusBerkasSantri::create(['id_santri' => $santri->id, 'jenis' => 'akta_kelahiran', 'status' => 'perlu_diganti', 'catatan' => 'buram']);
        \App\Models\StatusBerkasSantri::create(['id_santri' => $santri->id, 'jenis' => 'kartu_keluarga', 'status' => 'diterima']);

        $pesan = $this->tolakan(fn () => (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna));
        $this->assertStringContainsString('Foto (belum diperiksa)', $pesan);
        $this->assertStringContainsString('Akta Kelahiran (perlu diganti)', $pesan);
        $this->assertStringContainsString('Hasil Med Check (belum diunggah)', $pesan);
        $this->assertStringNotContainsString('Kartu Keluarga', $pesan);
        $this->assertStringNotContainsString('KTP Wali', $pesan, 'wali = ayah sendiri → KTP Wali tak diminta');
        $this->assertSame('lolos_kesehatan', $santri->refresh()->status);

        // Lewat tombol di layar: ditolak dengan pesan, status tak berubah.
        $this->actingAs($this->admin)->post(route('santri.aksi', ['id' => $santri->id, 'aksi' => 'siap-aktivasi']))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'belum lengkap'));
        $this->assertSame('lolos_kesehatan', $santri->refresh()->status);

        $this->terimaSemuaBerkas($santri->id);
        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);
        $this->assertSame('siap_aktivasi', $santri->refresh()->status);
    }

    /** PPSB › Setting Awal › Berkas Pendaftaran (21 Des 2026): wajib/opsional/tidak, beda santri baru & pindahan. */
    public function test_aturan_berkas_diatur_petugas_dan_beda_untuk_pindahan(): void
    {
        $santri = $this->calonSiap(berkasLengkap: false);
        $this->actingAs($this->admin)->get(route('berkas_pendaftaran.index'))->assertOk()
            ->assertSee('Santri pindahan')->assertSee('name="aturan[baru][foto]"', false);

        // Semua berkas registrasi santri baru dijadikan opsional kecuali Akta; Med Check & Surat Ket. Sekolah tak diminta.
        $isian = \App\Services\Ppsb\DokumenPolicy::aturan();
        foreach (['ktp_ayah', 'ktp_ibu', 'ktp_wali', 'kartu_keluarga', 'foto'] as $j) {
            $isian['baru'][$j] = 'opsional';
        }
        $isian['baru']['hasil_medcheck'] = 'tidak';
        $isian['baru']['surat_keterangan_sekolah'] = 'tidak';
        $isian['pindahan']['rapot_terakhir'] = 'wajib';
        $this->actingAs($this->admin)->put(route('berkas_pendaftaran.update'), ['aturan' => $isian])->assertSessionHas('status');
        $this->assertDatabaseHas('activity_log', ['aksi' => 'ubah_aturan_berkas_pendaftaran']);

        $pesan = $this->tolakan(fn () => (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna));
        $this->assertStringContainsString('Akta Kelahiran', $pesan);
        $this->assertStringNotContainsString('Foto', $pesan);
        $this->assertStringNotContainsString('Med Check', $pesan);
        $this->assertStringNotContainsString('Rapot', $pesan, 'santri baru tak dituntut berkas pindahan');

        // Jalur bertanda pindahan → kolom Santri pindahan (masih bawaan: registrasi wajib) + rapot wajib.
        JalurPendaftaran::create(['kode' => 'pindah', 'nama' => 'Pindahan', 'pindahan' => true]);
        $santri->update(['jalur' => 'pindah']);
        $pesan = $this->tolakan(fn () => (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna));
        $this->assertStringContainsString('Rapot Terakhir', $pesan);
        $this->assertStringContainsString('Foto', $pesan);

        $santri->update(['jalur' => 'reguler']);
        \App\Models\StatusBerkasSantri::create(['id_santri' => $santri->id, 'jenis' => 'akta_kelahiran', 'status' => 'diterima']);
        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);
        $this->assertSame('siap_aktivasi', $santri->refresh()->status);
    }

    public function test_hard_copy_surat_pernyataan_bisa_dijadikan_syarat(): void
    {
        $santri = $this->calonSiap();
        \App\Services\PortalWali\SaklarPendaftaran::aturPernyataanCetak(true, $this->admin->id_pengguna);
        $this->assertStringContainsString('Hard copy surat pernyataan', $this->tolakan(fn () => (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna)));

        $this->actingAs($this->admin)->get(route('dokumen_santri.index', $santri->id))->assertOk()->assertSee('Hard copy diterima');
        $this->actingAs($this->admin)->put(route('dokumen_santri.pernyataan_cetak', $santri->id), ['diterima' => 1])->assertSessionHas('status');
        $this->assertNotNull($santri->refresh()->pernyataan_cetak_diterima_pada);
        (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna);
        $this->assertSame('siap_aktivasi', $santri->refresh()->status);

        // Saklar mati (bawaan) = tidak menghalangi.
        $this->actingAs($this->admin)->put(route('surat_pernyataan.saklar_cetak'), ['wajib' => 0])->assertRedirect(route('surat_pernyataan.index'));
        $this->assertFalse(\App\Services\PortalWali\SaklarPendaftaran::pernyataanCetakWajib());
    }

    /** Indent (21 Des 2026): calon T.A depan memakai tarif T.A kini, dipilih per jenis biaya oleh petugas. */
    public function test_tarif_indent_per_jenis_biaya(): void
    {
        $this->pasangTarif(self::TA_KINI, 'SD', null, 'registrasi', 400000);
        $this->pasangTarif(self::TA_KINI, 'SD', null, 'uang_pangkal', 4000000);
        $wali = (new WaliService)->create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Budi', 'telepon_ayah' => '0812345678']);
        $santri = (new SantriService)->create(['id_wali' => $wali->id, 'nama' => 'Indent', 'jenis_kelamin' => 'L',
            'tahun_ajaran' => self::TA_DEPAN, 'jalur' => 'reguler', 'kode_jenjang' => 'SD', 'tingkat' => 1, 'gelombang' => 1]);
        $reg = TagihanSantri::where('id_santri', $santri->id)->where('perilaku', 'registrasi')->sole();
        $this->assertEqualsWithDelta(500000, (float) $reg->nominal, 0.01, 'terbit dengan tarif T.A masuk');

        // Petugas memilih tarif T.A kini untuk registrasi & uang pangkal: registrasi yang belum dibayar ikut dihitung ulang.
        $this->actingAs($this->admin)->put(route('santri.tarif_indent', $santri->id), ['tarif' => [
            'registrasi' => self::TA_KINI, 'uang_pangkal' => self::TA_KINI, 'perlengkapan' => '', 'spp' => '',
        ]])->assertSessionHas('status', fn ($m) => str_contains($m, 'registrasi disesuaikan'));
        $this->assertEqualsWithDelta(400000, (float) $reg->refresh()->nominal, 0.01);
        $this->assertSame(['registrasi' => self::TA_KINI, 'uang_pangkal' => self::TA_KINI], \App\Services\Ppsb\TarifIndent::untuk($santri->id));
        $this->assertDatabaseHas('activity_log', ['aksi' => 'ubah_tarif_indent']);

        // Usulan nominal uang pangkal di layar mengikuti T.A kini; T.A tagihannya tetap T.A masuk.
        $santri->update(['status' => 'lolos_kesehatan']);
        $this->actingAs($this->admin)->get(route('santri.show', $santri->id))->assertOk()->assertSee('Tarif Indent')
            ->assertSee('value="4.000.000"', false);
        $this->assertSame(self::TA_KINI, \App\Services\Ppsb\TarifIndent::ta($santri, 'uang_pangkal', self::TA_DEPAN));
        $this->assertSame('2028/2029', \App\Services\Ppsb\TarifIndent::ta($santri, 'uang_pangkal', '2028/2029'), 'kenaikan/tahun lain = tarif berlaku');
        $this->assertSame(self::TA_DEPAN, \App\Services\Ppsb\TarifIndent::ta($santri, 'perlengkapan', self::TA_DEPAN), 'tarif normal');

        // T.A sama dengan/ sesudah T.A masuk = tarif normal (dihapus).
        \App\Services\Ppsb\TarifIndent::simpan($santri, ['uang_pangkal' => self::TA_DEPAN], $this->admin->id_pengguna);
        $this->assertArrayNotHasKey('uang_pangkal', \App\Services\Ppsb\TarifIndent::untuk($santri->id));
    }

    /** Audit PPSB 22 Des 2026: tarif indent registrasi Bebas tak lagi berlalu diam-diam. */
    public function test_tarif_indent_registrasi_bebas_disebut(): void
    {
        $this->pasangTarif(self::TA_KINI, 'SD', null, 'registrasi', null, bebas: true);
        $wali = (new WaliService)->create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Budi', 'telepon_ayah' => '0812345679']);
        $santri = (new SantriService)->create(['id_wali' => $wali->id, 'nama' => 'Indent Bebas', 'jenis_kelamin' => 'L',
            'tahun_ajaran' => self::TA_DEPAN, 'jalur' => 'reguler', 'kode_jenjang' => 'SD', 'tingkat' => 1, 'gelombang' => 1]);
        $reg = TagihanSantri::where('id_santri', $santri->id)->where('perilaku', 'registrasi')->sole();

        $catatan = \App\Services\Ppsb\TarifIndent::simpan($santri, ['registrasi' => self::TA_KINI], $this->admin->id_pengguna);

        $this->assertStringContainsString('Bebas', implode(' ', $catatan));
        $this->assertEqualsWithDelta(500000, (float) $reg->refresh()->nominal, 0.01, 'tidak dikoreksi otomatis');
    }

    public function test_ktp_wali_wajib_bila_keluarga_punya_wali_tersendiri(): void
    {
        $santri = $this->calonSiap(berkasLengkap: false);
        $santri->wali->update(['nama_wali' => 'Paman Hasan']);
        $this->assertStringContainsString('KTP Wali', $this->tolakan(fn () => (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna)));

        $santri->wali->update(['nama_wali' => null, 'kontak_utama' => 'wali']);
        $this->assertStringContainsString('KTP Wali', $this->tolakan(fn () => (new SantriService)->siapkanAktivasi($santri->id, $this->admin->id_pengguna)));
    }

    public function test_berkas_diminta_ganti_sesudah_siap_menahan_aktivasi(): void
    {
        $a = $this->calonSiap();
        $b = $this->calonSiap();
        foreach ([$a, $b] as $s) {
            (new SantriService)->siapkanAktivasi($s->id, $this->admin->id_pengguna);
        }
        \App\Models\StatusBerkasSantri::where('id_santri', $b->id)->where('jenis', 'foto')->update(['status' => 'perlu_diganti']);

        $this->actingAs($this->admin)->post(route('santri.aktivasi_massal'), ['id_santri' => [$a->id, $b->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'GAGAL') && str_contains($m, 'Foto (perlu diganti)'));
        $this->assertSame('aktif', $a->refresh()->status, 'yang lengkap tetap diaktifkan');
        $this->assertSame('siap_aktivasi', $b->refresh()->status);
        $this->assertSame(1, $this->jurnalAkrual());
    }
}
