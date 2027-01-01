<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Level;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Layar Dompet & Tabungan Santri.
 *
 * Sebelumnya TAK ADA satu test pun yang membukanya, jadi galat render di sana
 * lolos begitu saja — `view:cache` hanya membuktikan berkasnya terkompilasi,
 * bukan bahwa ia bisa dirender dengan variabel yang sebenarnya.
 *
 * Yang dijaga: halamannya terbuka, dan pemilih walinya BISA DICARI. Daftar wali
 * di pesantren ini ratusan nama; `<select>` bawaan peramban memaksa petugas
 * menggulung mencari satu orang, dan itu tepat jenis gesekan yang membuat
 * petugas memilih nama yang salah.
 */
class LayarDompetTest extends TestCase
{
    use RefreshDatabase;

    private const GRP = 'ZZDP';

    private const KAS = '1.ZZDP.1';

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->petugas = User::create([
            'username' => 'zzdp_ptg', 'nama' => 'Petugas Dompet', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => false, 'tim_keuangan' => true, 'status' => 'aktif',
        ]);
        HakAksesModul::create([
            'id_pengguna' => $this->petugas->id_pengguna, 'kode_modul' => 'dompet',
            'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true,
        ]);

        CoaGroup::create(['kode_grup' => self::GRP, 'nama_grup' => 'Kas Dompet']);
        CoaDetail::create(['kode_coa' => self::KAS, 'nama_coa' => 'Bank Uji', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        BankAccount::create(['kode_coa' => self::KAS, 'nama_rekening' => 'Bank Uji', 'jenis_rekening' => 'bank', 'status' => 'aktif']);

        Wali::create(['nama' => 'ABDUL AZIS', 'telepon' => '87781861381', 'status' => 'aktif']);
        Wali::create(['nama' => 'ZULKIFLI AKBAR', 'telepon' => '81234567890', 'status' => 'aktif']);
    }

    public function test_halaman_terbuka_dan_memuat_daftar_wali(): void
    {
        $this->actingAs($this->petugas)->get(route('dompet.index'))
            ->assertOk()
            ->assertSee('Dompet &amp; Tabungan Santri', false)
            ->assertSee('ABDUL AZIS (87781861381)')
            ->assertSee('ZULKIFLI AKBAR (81234567890)');
    }

    /**
     * Pemilih wali WAJIB komponen yang bisa dicari, bukan <select> biasa.
     *
     * Diperiksa dari markupnya: `searchSelect(` hanya muncul bila komponennya
     * dipakai, dan `name="id_wali"` pada <select> hanya muncul bila ia kembali
     * jadi dropdown bawaan.
     */
    public function test_pemilih_wali_bisa_dicari(): void
    {
        $html = $this->actingAs($this->petugas)->get(route('dompet.index'))->assertOk()->getContent();

        $this->assertStringContainsString('searchSelect(', $html, 'pemilih wali harus memakai komponen yang bisa dicari');
        $this->assertStringNotContainsString('<select name="id_wali"', $html, 'pemilih wali tak boleh kembali jadi <select> biasa');
        $this->assertStringContainsString('name="id_wali"', $html, 'nilainya tetap dikirim dengan nama yang sama');
    }

    /** Wali yang sedang dipilih tetap terpilih sesudah halaman dimuat ulang. */
    public function test_wali_terpilih_tetap_terpilih(): void
    {
        $wali = Wali::where('nama', 'ABDUL AZIS')->sole();

        $this->actingAs($this->petugas)->get(route('dompet.index', ['id_wali' => $wali->id]))
            ->assertOk()
            ->assertSee('Dompet Wali');
    }

    /** Buku mutasi mengikuti keluarga yang dipilih & menyebut pemiliknya (30 Des 2026). */
    public function test_buku_mutasi_hanya_milik_keluarga_yang_dipilih(): void
    {
        \App\Models\Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        \App\Models\TahunAjaran::create(['kode' => '2026/2027', 'nama' => 'TA Uji']);
        [$a, $z] = [Wali::where('nama', 'ABDUL AZIS')->sole(), Wali::where('nama', 'ZULKIFLI AKBAR')->sole()];
        $anak = \App\Models\Santri::create(['no_pendaftaran' => 'ZZDP-1', 'nama' => 'ANAK AZIS', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'tingkat' => 1, 'tahun_ajaran' => '2026/2027', 'jalur' => 'reguler', 'status' => 'keluar', 'id_wali' => $a->id]);
        $dompet = ['wali-a' => \App\Models\DompetWali::create(['id_wali' => $a->id, 'saldo' => 0]), 'wali-z' => \App\Models\DompetWali::create(['id_wali' => $z->id, 'saldo' => 0]),
            'santri' => \App\Models\DompetSantri::create(['id_santri' => $anak->id, 'saldo' => 0]), 'tabungan' => \App\Models\TabunganSantri::create(['id_santri' => $anak->id, 'saldo' => 0])];
        $buat = fn (string $nomor, string $pemilik, int $id, string $status = 'terverifikasi') => \App\Models\MutasiDompet::create([
            'nomor' => $nomor, 'pemilik' => $pemilik, 'id_dompet' => $id, 'jenis' => 'topup', 'nominal' => 1000,
            'saldo_setelah' => 1000, 'tanggal' => '2026-12-31', 'status' => $status, 'dicatat_oleh' => $this->petugas->id_pengguna]);
        $buat('UJI-TUNGGU', 'wali', $dompet['wali-z']->id, 'menunggu_verifikasi');
        $buat('UJI-WALI-A', 'wali', $dompet['wali-a']->id);
        $buat('UJI-SANTRI', 'santri', $dompet['santri']->id);
        $buat('UJI-TABUNG', 'tabungan', $dompet['tabungan']->id);
        foreach (range(1, 100) as $i) {
            $buat(sprintf('UJI-LAIN-%03d', $i), 'wali', $dompet['wali-z']->id);
        }

        $this->actingAs($this->petugas)->get(route('dompet.index', ['id_wali' => $a->id]))->assertOk()
            ->assertSee('keluarga ABDUL AZIS')->assertSee('UJI-WALI-A')->assertSee('UJI-SANTRI')->assertSee('UJI-TABUNG')->assertSee('ANAK AZIS')
            ->assertDontSee('UJI-LAIN')->assertDontSee('UJI-TUNGGU')->assertSee('(1 menunggu verifikasi)');

        // Semua keluarga: yang menunggu tetap terlihat walau sudah tertimbun 100 mutasi baru.
        $this->actingAs($this->petugas)->get(route('dompet.index'))->assertOk()
            ->assertSee('semua keluarga')->assertSeeInOrder(['UJI-TUNGGU', 'UJI-LAIN-100'])->assertDontSee('UJI-LAIN-001')
            ->assertSee('<span class="font-medium text-gray-900">ZULKIFLI AKBAR</span>', false);
    }

    /** Saringan status & alasan penolakan di Buku Mutasi (2 Jan 2027). */
    public function test_buku_mutasi_disaring_status_dan_menampilkan_alasan_tolak(): void
    {
        [$a, $z] = [Wali::where('nama', 'ABDUL AZIS')->sole(), Wali::where('nama', 'ZULKIFLI AKBAR')->sole()];
        $dompet = fn (Wali $w) => \App\Models\DompetWali::create(['id_wali' => $w->id, 'saldo' => 0])->id;
        $buat = fn (string $nomor, int $id, array $lain) => \App\Models\MutasiDompet::create($lain + [
            'nomor' => $nomor, 'pemilik' => 'wali', 'id_dompet' => $id, 'jenis' => 'topup', 'nominal' => 1000,
            'saldo_setelah' => 0, 'tanggal' => '2027-01-02', 'dicatat_oleh' => $this->petugas->id_pengguna]);
        $ditolak = ['status' => 'ditolak', 'alasan_tolak' => 'Dana belum masuk', 'diverifikasi_oleh' => $this->petugas->id_pengguna, 'diverifikasi_pada' => '2027-01-02 05:57:00'];
        [$da, $dz] = [$dompet($a), $dompet($z)];
        $buat('UJI-SAH', $da, ['status' => 'terverifikasi']);
        $buat('UJI-TOLAK-A', $da, $ditolak);
        $buat('UJI-TOLAK-Z', $dz, $ditolak);

        $this->actingAs($this->petugas)->get(route('dompet.index', ['status' => 'ditolak']))->assertOk()
            ->assertSee('<option value="ditolak" selected>Ditolak</option>', false)
            ->assertSee('UJI-TOLAK-A')->assertSee('UJI-TOLAK-Z')->assertDontSee('UJI-SAH')
            ->assertSee('Dana belum masuk')->assertSee('Petugas Dompet, 02/01/2027 05:57');
        // Saringan tetap di dalam keluarga yang dipilih; status yang tak dikenal diabaikan.
        $this->get(route('dompet.index', ['id_wali' => $a->id, 'status' => 'ditolak']))->assertOk()
            ->assertSee('UJI-TOLAK-A')->assertDontSee('UJI-TOLAK-Z')->assertSee('<input type="hidden" name="id_wali" value="'.$a->id.'">', false);
        $this->get(route('dompet.index', ['status' => 'ngawur']))->assertOk()->assertSee('UJI-SAH')->assertSee('UJI-TOLAK-Z');
        $this->get(route('dompet.index', ['status' => 'menunggu_verifikasi']))->assertOk()->assertSee('Tidak ada mutasi berstatus menunggu verifikasi.');
    }

    /** Pengaturan dompet (18 Des 2026): pindah dari Pengaturan Perusahaan; petugas dompet melihat, hak terpisah mengubah. */
    public function test_pengaturan_dompet_dilihat_petugas_diubah_hak_terpisah(): void
    {
        \App\Models\CompanySettings::create(['id' => 1, 'nama_perusahaan' => 'Uji', 'periode_awal_pembukuan' => '2026-01-01',
            'topup_tunai_dompet_santri' => true, 'batas_jajan_harian' => 50000]);

        $this->actingAs($this->petugas)->get(route('dompet.index'))->assertOk()->assertSee(route('dompet.pengaturan'), false);
        $this->actingAs($this->petugas)->get(route('dompet.pengaturan'))->assertOk()
            ->assertSee('Izinkan setor tunai langsung ke Dompet Santri')->assertSee('50.000')->assertSee('Aktifkan auto-debet')
            ->assertSee('butuh hak Pengaturan Dompet Santri')->assertDontSee('pengaturan/simpan');
        $this->actingAs($this->petugas)->put(route('dompet.pengaturan.simpan'), ['topup_tunai_dompet_santri' => 0, 'batas_jajan_harian' => 1])
            ->assertForbidden();

        HakAksesModul::create(['id_pengguna' => $this->petugas->id_pengguna, 'kode_modul' => 'pengaturan-dompet',
            'lihat' => true, 'buat' => false, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        \App\Support\Akses::lupakan();
        $this->actingAs($this->petugas)->put(route('dompet.pengaturan.simpan'), ['topup_tunai_dompet_santri' => 0, 'batas_jajan_harian' => 35000])
            ->assertSessionHas('status');
        $s = \App\Models\CompanySettings::find(1);
        $this->assertSame([false, '35000.00'], [$s->topup_tunai_dompet_santri, (string) $s->batas_jajan_harian]);
        $this->assertTrue(\App\Models\ActivityLog::where('ref_jenis', 'CompanySettings')->exists());

        // Saklar umum auto-debet (31 Des 2026): bawaan mati — tombolnya hilang & permintaan langsung ditolak.
        $this->assertFalse($s->auto_debet_aktif);
        HakAksesModul::where(['id_pengguna' => $this->petugas->id_pengguna, 'kode_modul' => 'dompet'])->update(['ubah' => true]);
        \App\Support\Akses::lupakan();
        $this->actingAs($this->petugas)->get(route('dompet.index'))->assertOk()->assertDontSee('Jalankan Auto-Debet');
        $this->actingAs($this->petugas)->post(route('dompet.auto_debet'))->assertSessionHas('error');
        $this->actingAs($this->petugas)->put(route('dompet.pengaturan.simpan'), ['topup_tunai_dompet_santri' => 0, 'batas_jajan_harian' => 35000, 'auto_debet_aktif' => 1])
            ->assertSessionHas('status');
        $this->assertTrue($s->refresh()->auto_debet_aktif);
        $this->actingAs($this->petugas)->get(route('dompet.index'))->assertOk()->assertSee('Jalankan Auto-Debet');

        // Pengaturan Perusahaan tak lagi memuat (atau mengubah) keduanya.
        $admin = User::create(['username' => 'zzdp_adm', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);
        $this->actingAs($admin)->get(route('company_settings.edit'))->assertOk()
            ->assertDontSee('name="topup_tunai_dompet_santri"', false)->assertDontSee('name="batas_jajan_harian"', false)
            ->assertDontSee('pindah ke');
        $this->actingAs($admin)->put(route('company_settings.update'), ['nama_perusahaan' => 'Uji', 'jenis_perusahaan' => 'Yayasan', 'mata_uang' => 'IDR',
            'periode_awal_pembukuan' => '2026-01-01', 'bulan_awal_anggaran' => 1, 'topup_tunai_dompet_santri' => 1, 'batas_jajan_harian' => 1])
            ->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame([false, '35000.00'], [$s->topup_tunai_dompet_santri, (string) $s->batas_jajan_harian]);
    }

    public function test_migrasi_memberi_hak_pengaturan_dompet_kepada_pemegang_pengaturan_perusahaan(): void
    {
        HakAksesModul::create(['id_pengguna' => $this->petugas->id_pengguna, 'kode_modul' => 'company-settings',
            'lihat' => true, 'buat' => false, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        $m = require base_path('database/migrations/2025_01_10_000145_hak_pengaturan_dompet.php');
        $m->up();
        $this->assertTrue((bool) HakAksesModul::where('id_pengguna', $this->petugas->id_pengguna)->where('kode_modul', 'pengaturan-dompet')->value('ubah'));
    }
}
