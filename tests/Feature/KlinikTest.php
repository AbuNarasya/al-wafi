<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\JalurPendaftaran;
use App\Models\Jenjang;
use App\Models\KartuSantri;
use App\Models\KunjunganKlinik;
use App\Models\Level;
use App\Models\NotifikasiWali;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\TipeBiaya;
use App\Models\User;
use App\Models\Wali;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatTarif;
use Tests\TestCase;

/** Klinik (21 Okt 2026): catat kunjungan lengkap, wali dikabari, rawat → selesai, tagihan lain-lain dari kunjungan. */
class KlinikTest extends TestCase
{
    use MembuatTarif;
    use RefreshDatabase;

    private User $perawat;

    private User $admin;

    private Santri $ahmad;

    private Wali $wali;

    protected function setUp(): void
    {
        parent::setUp();
        TipeBiaya::lupakan();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);
        $this->perawat = User::create(['username' => 'perawat', 'nama' => 'Perawat', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        foreach (['klinik-ikhwan', 'klinik-akhwat'] as $modul) {
            HakAksesModul::create(['id_pengguna' => $this->perawat->id_pengguna, 'kode_modul' => $modul, 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        }
        Akses::lupakan();

        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3]);
        TahunAjaran::create(['kode' => '2026/2027', 'status' => 'aktif']);
        JalurPendaftaran::create(['kode' => '001', 'nama' => 'Reguler']);
        BusinessUnit::create(['kode_unit' => 'ZZKL', 'nama_unit' => 'Klinik']);
        CoaGroup::create(['kode_grup' => 'ZZKL', 'nama_grup' => 'Klinik']);
        CoaDetail::create(['kode_coa' => '4.ZZKL.1', 'nama_coa' => 'Pendapatan Klinik', 'kode_grup' => 'ZZKL', 'jenis_saldo' => 'kredit']);
        CoaDetail::create(['kode_coa' => '1.ZZKL.1', 'nama_coa' => 'Piutang Klinik', 'kode_grup' => 'ZZKL', 'jenis_saldo' => 'debet']);
        TipeBiaya::firstOrCreate(['kode' => 'lain'], ['nama' => 'Lain-lain', 'perilaku' => 'lain', 'urutan' => 4, 'bawaan' => true, 'status' => 'aktif']);
        $this->buatBiaya(['kode' => 'KLN', 'nama' => 'Biaya Klinik', 'tipe' => 'lain', 'kode_coa_pendapatan' => '4.ZZKL.1',
            'kode_coa_piutang' => '1.ZZKL.1', 'kode_unit' => 'ZZKL']);

        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '0811', 'email_ibu' => 'aminah@contoh.id',
            'nama' => 'Ibu Aminah', 'telepon' => '0811', 'status' => 'aktif']);
        $this->ahmad = Santri::create(['no_pendaftaran' => 'L-1', 'nis' => '242507001', 'id_wali' => $this->wali->id, 'nama' => 'Ahmad', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'tahun_ajaran' => '2026/2027', 'tahun_ajaran_berjalan' => '2026/2027', 'jalur' => '001', 'status' => 'aktif']);
    }

    public function test_catat_kunjungan_dirawat_lalu_selesai_dan_wali_dikabari(): void
    {
        KartuSantri::create(['uid' => 'ABCD1234', 'id_santri' => $this->ahmad->id, 'status' => 'aktif']);
        $this->actingAs($this->perawat)->get(route('klinik.create'))->assertSee('Tap kartu santri');
        $this->actingAs($this->perawat)->get(route('klinik.create', ['kartu' => 'AHMAD']))->assertSee('Kartu tidak dikenal'); // nama bukan kartu
        $this->actingAs($this->perawat)->get(route('klinik.create', ['kartu' => 'ABCD1234']))->assertOk()->assertSee('AHMAD')->assertSee('Simpan kunjungan');

        $this->actingAs($this->perawat)->post(route('klinik.store'), ['kartu' => 'ABCD1234', 'keluhan' => 'Demam dan pusing',
            'suhu' => 38.4, 'tensi' => '110/70', 'pemeriksaan' => 'Febris', 'tindakan' => 'Kompres', 'tindak_lanjut' => 'dirujuk'])
            ->assertSessionHas('error'); // rujukan wajib menyebut tujuan
        $this->actingAs($this->perawat)->post(route('klinik.store'), ['kartu' => 'ABCD1234', 'keluhan' => 'Demam dan pusing',
            'suhu' => 38.4, 'tensi' => '110/70', 'pemeriksaan' => 'Febris', 'tindakan' => 'Kompres', 'tindak_lanjut' => 'dirawat',
            'obat' => [['nama' => 'Paracetamol', 'dosis' => '3x1', 'jumlah' => '6'], ['nama' => '', 'dosis' => '', 'jumlah' => '']]])->assertRedirect();

        $k = KunjunganKlinik::sole();
        $this->assertSame(['dirawat', 1, '38.4'], [$k->status, $k->obat()->count(), (string) $k->suhu]);
        $kabar = NotifikasiWali::where('jenis', 'klinik')->sole();
        $this->assertSame('kesehatan', $kabar->kategori);
        $this->assertStringContainsString('Demam dan pusing', $kabar->pesan);

        $this->actingAs($this->perawat)->get(route('klinik.index'))->assertSee('Sedang observasi di UKS (1)');
        $this->actingAs($this->perawat)->post(route('klinik.selesai', $k->id), ['catatan' => 'Sudah tidak demam'])->assertSessionHas('status');
        $this->assertSame('selesai', $k->refresh()->status);
        $this->assertSame(2, NotifikasiWali::where('jenis', 'klinik')->count());

        // Wali melihat riwayatnya di portal.
        $this->actingAs($this->wali, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true])
            ->get(route('portal.klinik'))->assertOk()->assertSee('Riwayat klinik')->assertSee('Demam dan pusing')->assertSee('Paracetamol');
        $this->actingAs($this->wali, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true])
            ->get(route('portal.anak', $this->ahmad->id))->assertDontSee('Demam dan pusing'); // tak lagi di detail anak
        $this->actingAs($this->perawat)->get(route('klinik.rekap'))->assertOk()->assertSee('demam');
    }

    public function test_portal_menampilkan_keterangan_lengkap_dan_lama_istirahat_di_klinik(): void
    {
        KartuSantri::create(['uid' => 'ABCD1234', 'id_santri' => $this->ahmad->id, 'status' => 'aktif']);
        $this->travelTo(now()->setTime(8, 0));
        $this->actingAs($this->perawat)->post(route('klinik.store'), ['kartu' => 'ABCD1234', 'keluhan' => 'Pusing',
            'suhu' => 37.5, 'tensi' => '110/70', 'nadi' => 80, 'berat' => 40, 'pemeriksaan' => 'Kelelahan', 'tindakan' => 'Istirahat',
            'tindak_lanjut' => 'dirawat', 'obat' => [['nama' => 'Paracetamol', 'dosis' => '3x1', 'jumlah' => '6']]])->assertRedirect();
        $k = KunjunganKlinik::sole();
        $portal = fn () => $this->actingAs($this->wali, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true])->get(route('portal.klinik'));

        $this->travel(2)->hours();
        $portal()->assertOk()->assertSee('Masih observasi di UKS — sudah 2 jam')
            ->assertSee('Datang')->assertSee('Nadi 80/mnt')->assertSee('Berat 40.0 kg')->assertSee('Therapi')
            ->assertSee('Paracetamol (3x1) × 6')->assertSee('Dicatat oleh')->assertSee($this->perawat->nama);

        $this->travel(75)->minutes();
        $this->actingAs($this->perawat)->post(route('klinik.selesai', $k->id), ['catatan' => 'Sudah membaik']);
        $portal()->assertSee('Lama observasi di UKS')->assertSee('3 jam 15 menit')->assertSee('Sudah membaik')
            ->assertDontSee('Masih observasi di UKS');

        $this->assertSame('45 menit', KunjunganKlinik::teksDurasi(45));
        $this->assertSame('1 hari 2 jam', KunjunganKlinik::teksDurasi(1440 + 125));
    }

    public function test_tagihan_klinik_terbit_sekali_dan_butuh_hak_tagihan_lain(): void
    {
        KartuSantri::create(['uid' => 'ABCD1234', 'id_santri' => $this->ahmad->id, 'status' => 'aktif']);
        $this->actingAs($this->perawat)->post(route('klinik.store'), ['kartu' => 'ABCD1234', 'keluhan' => 'Luka', 'tindak_lanjut' => 'dirujuk', 'rujukan_ke' => 'RS Umum']);
        $k = KunjunganKlinik::sole();

        $this->actingAs($this->perawat)->post(route('klinik.tagihan', $k->id), ['kode_jenis' => 'KLN', 'nominal' => 150000])->assertForbidden();

        $this->actingAs($this->admin)->get(route('klinik.show', $k->id))->assertSee('Biaya Klinik');
        $this->actingAs($this->admin)->post(route('klinik.tagihan', $k->id), ['kode_jenis' => 'KLN', 'nominal' => 150000, 'keterangan' => 'Jahit luka RS'])
            ->assertSessionHas('status');
        $t = $k->refresh()->tagihan;
        $this->assertSame(['150000.00', $k->nomor, 'lain'], [(string) $t->nominal, $t->periode, $t->perilaku]);
        $this->actingAs($this->admin)->post(route('klinik.tagihan', $k->id), ['kode_jenis' => 'KLN', 'nominal' => 150000])->assertSessionHas('error');
    }

    /** Cara B (15 Des 2026): tidak bawa kartu → cari nama/NIS, alasan wajib, kunjungan ditandai "tanpa kartu". */
    public function test_tanpa_kartu_cari_nama_alasan_wajib_dan_ditandai(): void
    {
        Santri::create(['no_pendaftaran' => 'L-2', 'nis' => '242507002', 'id_wali' => $this->wali->id, 'nama' => 'Ahmad Keluar', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'tahun_ajaran' => '2026/2027', 'tahun_ajaran_berjalan' => '2026/2027', 'jalur' => '001', 'status' => 'keluar']);

        $this->actingAs($this->perawat)->get(route('klinik.create', ['cari' => 'ah']))->assertSee('minimal 3 huruf');
        $this->actingAs($this->perawat)->get(route('klinik.create', ['cari' => 'ahm']))->assertOk()
            ->assertSee('data-hasil-santri="'.$this->ahmad->id.'"', false)->assertDontSee('242507002'); // hanya santri aktif
        $this->actingAs($this->perawat)->get(route('klinik.create', ['cari' => '2425070']))->assertSee('data-hasil-santri="'.$this->ahmad->id.'"', false);
        $this->actingAs($this->perawat)->get(route('klinik.create', ['santri' => $this->ahmad->id]))->assertOk()
            ->assertSee('Simpan kunjungan')->assertSee('name="alasan_tanpa_kartu"', false)->assertDontSee('name="kartu" value', false);

        $isian = ['id_santri' => $this->ahmad->id, 'keluhan' => 'Batuk', 'tindak_lanjut' => 'kembali_kelas'];
        $this->actingAs($this->perawat)->post(route('klinik.store'), $isian)->assertSessionHasErrors('alasan_tanpa_kartu');
        $this->assertSame(0, KunjunganKlinik::count());

        $this->actingAs($this->perawat)->post(route('klinik.store'), $isian + ['alasan_tanpa_kartu' => 'Kartu tertinggal di asrama'])->assertRedirect();
        $k = KunjunganKlinik::sole();
        $this->assertSame(['manual', 'Kartu tertinggal di asrama', $this->ahmad->id], [$k->cara_identifikasi, $k->alasan_tanpa_kartu, $k->id_santri]);
        $this->actingAs($this->perawat)->get(route('klinik.show', $k->id))->assertSee('Kartu tertinggal di asrama');
        $this->actingAs($this->perawat)->get(route('klinik.index'))->assertSee('tanpa kartu');

        // Lewat kartu tetap 'kartu' tanpa alasan, walau formulir ikut mengirim id santri lain.
        KartuSantri::create(['uid' => 'ABCD1234', 'id_santri' => $this->ahmad->id, 'status' => 'aktif']);
        $this->actingAs($this->perawat)->post(route('klinik.store'), ['kartu' => 'ABCD1234', 'id_santri' => 999999, 'alasan_tanpa_kartu' => 'x',
            'keluhan' => 'Pusing', 'tindak_lanjut' => 'kembali_kelas'])->assertRedirect();
        $k2 = KunjunganKlinik::latest('id')->first();
        $this->assertSame(['kartu', null, $this->ahmad->id], [$k2->cara_identifikasi, $k2->alasan_tanpa_kartu, $k2->id_santri]);
    }

    // ---- Klinik ikhwan/akhwat & persediaan obat (17 Des 2026) ----

    private function santriPutri(): Santri
    {
        return Santri::create(['no_pendaftaran' => 'P-1', 'nis' => '242507002', 'id_wali' => $this->wali->id, 'nama' => 'Fatimah', 'jenis_kelamin' => 'P',
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'tahun_ajaran' => '2026/2027', 'tahun_ajaran_berjalan' => '2026/2027', 'jalur' => '001', 'status' => 'aktif']);
    }

    /** Petugas satu klinik saja. */
    private function petugas(string $bagian): User
    {
        $u = User::create(['username' => "ptg_{$bagian}", 'nama' => "Petugas {$bagian}", 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $u->id_pengguna, 'kode_modul' => "klinik-{$bagian}", 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();

        return $u;
    }

    private function obatBaru(string $nama = 'Paracetamol 500 mg', int $stokMasuk = 20, string $klinik = 'ikhwan'): \App\Models\ObatKlinik
    {
        $this->actingAs($this->perawat)->post(route('klinik.obat.simpan'), ['nama' => $nama, 'satuan' => 'tablet'])->assertSessionHas('status');
        $o = \App\Models\ObatKlinik::where('nama', $nama)->sole();
        if ($stokMasuk > 0) {
            $this->masuk($o, $stokMasuk, $klinik);
        }

        return $o;
    }

    private function masuk(\App\Models\ObatKlinik $o, int $jumlah, string $klinik, ?User $u = null)
    {
        return $this->actingAs($u ?? $this->perawat)->post(route('klinik.obat.mutasi'), ['klinik' => $klinik, 'jenis' => 'masuk', 'id_obat' => $o->id, 'jumlah' => $jumlah,
            'tanggal' => today()->toDateString(), 'kedaluwarsa' => today()->addDays(10)->toDateString(), 'keterangan' => 'beli apotek']);
    }

    private function stok(\App\Models\ObatKlinik $o, string $klinik): int
    {
        return (int) \App\Models\StokObatKlinik::where('id_obat', $o->id)->where('klinik', $klinik)->value('stok');
    }

    private function kunjunganDenganObat(array $obat, ?Santri $s = null, ?User $u = null)
    {
        $s ??= $this->ahmad;

        return $this->actingAs($u ?? $this->perawat)->post(route('klinik.store'), ['id_santri' => $s->id, 'alasan_tanpa_kartu' => 'lupa',
            'keluhan' => 'Demam', 'tindak_lanjut' => 'kembali_kelas', 'obat' => $obat]);
    }

    /** Rekap Klinik (22 Des 2026): daftar kunjungan + petugas, saringan petugas/santri/tindak lanjut, kartu per petugas. */
    public function test_rekap_daftar_petugas_dan_saringan(): void
    {
        $kedua = $this->petugas('ikhwan');
        $catat = fn (User $u, string $keluhan, string $tl) => $this->actingAs($u)->post(route('klinik.store'), ['id_santri' => $this->ahmad->id,
            'alasan_tanpa_kartu' => 'lupa', 'keluhan' => $keluhan, 'tindak_lanjut' => $tl])->assertRedirect();
        $catat($this->perawat, 'Batuk kering', 'kembali_kelas');
        $catat($this->perawat, 'Pusing berat', 'istirahat_asrama');
        $catat($kedua, 'Luka lutut', 'kembali_kelas');

        $semua = $this->actingAs($this->perawat)->get(route('klinik.rekap'))->assertOk()
            ->assertSee('Penanganan per petugas')->assertSee('Daftar kunjungan')
            ->assertSee('Batuk kering')->assertSee('Luka lutut')->assertSee('Petugas ikhwan')
            ->assertSee('<option value="'.$kedua->id_pengguna.'"', false);
        $this->assertMatchesRegularExpression('/Perawat<\/span><b class="tabular-nums">2</', $semua->getContent());

        $this->actingAs($this->perawat)->get(route('klinik.rekap', ['petugas' => $kedua->id_pengguna]))->assertOk()
            ->assertSee('Luka lutut')->assertDontSee('Batuk kering');
        $this->actingAs($this->perawat)->get(route('klinik.rekap', ['tindak_lanjut' => 'istirahat_asrama']))->assertOk()
            ->assertSee('Pusing berat')->assertDontSee('Luka lutut');
        $this->actingAs($this->perawat)->get(route('klinik.rekap', ['santri' => $this->ahmad->id]))->assertOk()->assertSee('Luka lutut');
    }

    public function test_obat_mengurangi_stok_klinik_sesuai_jenis_kelamin_santri(): void
    {
        $o = $this->obatBaru();
        $this->masuk($o, 5, 'akhwat')->assertSessionHas('status');
        $putri = $this->santriPutri();

        $this->actingAs($this->perawat)->get(route('klinik.create', ['santri' => $this->ahmad->id]))
            ->assertSee('stok Klinik Ikhwan')->assertSee('Paracetamol 500 mg (stok 20 tablet)');
        $this->kunjunganDenganObat([['id_obat' => $o->id, 'dosis' => '3x1', 'jumlah' => '6'], ['id_obat' => '', 'nama' => 'Minyak kayu putih (bawaan)', 'jumlah' => '1 botol']])
            ->assertRedirect();
        $k = KunjunganKlinik::sole();
        $this->assertSame([14, 5], [$this->stok($o, 'ikhwan'), $this->stok($o, 'akhwat')]);
        $obatK = $k->obat()->get();
        $this->assertSame(['Paracetamol 500 mg', '6 tablet', $o->id], [$obatK[0]->nama, $obatK[0]->jumlah, $obatK[0]->id_obat]);
        $this->assertSame([null, '1 botol'], [$obatK[1]->id_obat, $obatK[1]->jumlah]);

        $this->kunjunganDenganObat([['id_obat' => $o->id, 'jumlah' => '2']], $putri)->assertRedirect();
        $this->assertSame([14, 3], [$this->stok($o, 'ikhwan'), $this->stok($o, 'akhwat')], 'santri putri memakai stok akhwat');
        $m = \App\Models\MutasiObatKlinik::where('jenis', 'keluar_santri')->where('klinik', 'akhwat')->sole();
        $this->assertSame([-2, 3], [$m->jumlah, $m->saldo_sesudah]);

        $this->actingAs($this->perawat)->get(route('klinik.obat.kartu', ['obat' => $o->id, 'klinik' => 'ikhwan']))->assertOk()
            ->assertSee($k->nomor)->assertViewHas('mutasi', fn ($m) => collect($m->items())->pluck('klinik')->unique()->all() === ['ikhwan']);
    }

    public function test_stok_tidak_cukup_menolak_seluruh_kunjungan(): void
    {
        $o = $this->obatBaru(stokMasuk: 3);
        $this->kunjunganDenganObat([['id_obat' => $o->id, 'jumlah' => '5']])
            ->assertSessionHas('error', 'Stok Paracetamol 500 mg di Klinik Ikhwan tidak cukup: tersisa 3 tablet, diminta 5.');
        $this->assertSame(0, KunjunganKlinik::count(), 'kunjungan ikut batal');
        $this->assertSame(3, $this->stok($o, 'ikhwan'));
        $this->kunjunganDenganObat([['id_obat' => $o->id, 'jumlah' => 'dua']])->assertSessionHas('error');
        $this->assertSame(0, NotifikasiWali::count(), 'wali tak dikabari kunjungan yang gagal');
    }

    public function test_keluar_karyawan_penyesuaian_pindah_dan_peringatan(): void
    {
        $o = $this->obatBaru();
        $this->actingAs($this->perawat)->post(route('klinik.obat.minimal'), ['id_obat' => $o->id, 'klinik' => 'ikhwan', 'stok_minimal' => 12])->assertSessionHas('status');
        $kirim = fn (array $d) => $this->actingAs($this->perawat)->post(route('klinik.obat.mutasi'), $d + ['klinik' => 'ikhwan', 'id_obat' => $o->id, 'tanggal' => today()->toDateString()]);

        $kirim(['jenis' => 'keluar_karyawan', 'jumlah' => 2])->assertSessionHasErrors('nama_karyawan');
        $kirim(['jenis' => 'keluar_karyawan', 'jumlah' => 2, 'nama_karyawan' => 'Ust. Hasan', 'keluhan' => 'Sakit kepala'])->assertSessionHas('status');
        $kirim(['jenis' => 'keluar_karyawan', 'jumlah' => 50, 'nama_karyawan' => 'Ust. Hasan'])->assertSessionHas('error');
        $kirim(['jenis' => 'penyesuaian', 'jumlah' => 4, 'arah' => 'kurang'])->assertSessionHasErrors('keterangan');
        $kirim(['jenis' => 'penyesuaian', 'jumlah' => 4, 'arah' => 'kurang', 'keterangan' => 'Rusak kena air'])->assertSessionHas('status');
        $kirim(['jenis' => 'penyesuaian', 'jumlah' => 1, 'arah' => 'tambah', 'keterangan' => 'Hitung fisik'])->assertSessionHas('status');
        $kirim(['jenis' => 'pindah', 'jumlah' => 3, 'klinik_tujuan' => 'akhwat', 'keterangan' => 'akhwat habis'])->assertSessionHas('status');
        $this->assertSame([12, 3], [$this->stok($o, 'ikhwan'), $this->stok($o, 'akhwat')]);
        $this->assertSame(['Ke Klinik Akhwat — akhwat habis', 'Dari Klinik Ikhwan — akhwat habis'],
            \App\Models\MutasiObatKlinik::where('jenis', 'pindah')->orderBy('id')->pluck('keterangan')->all());
        $this->assertTrue(\App\Models\ActivityLog::where('aksi', 'penyesuaian_obat_klinik')->exists());

        // Stok ≤ minimal & kedaluwarsa ≤ 30 hari → peringatan di Klinik Hari Ini, Persediaan Obat, dan Dashboard.
        $this->actingAs($this->perawat)->get(route('klinik.index'))->assertSee('stok menipis')->assertSee('kedaluwarsa ≤ 30 hari');
        $this->actingAs($this->perawat)->get(route('klinik.obat.index', ['klinik' => 'ikhwan']))->assertOk()->assertSee('Stok menipis (1)')
            ->assertSee('Ust. Hasan — Sakit kepala')->assertSee('<option value="Ust. Hasan">', false);
        $this->actingAs($this->perawat)->get(route('klinik.dashboard', ['klinik' => 'ikhwan']))->assertOk()
            ->assertSee('Menipis: Paracetamol 500 mg')->assertSee('Ust. Hasan');
    }

    public function test_petugas_satu_klinik_hanya_melihat_dan_menyentuh_kliniknya(): void
    {
        $putri = $this->santriPutri();
        $o = $this->obatBaru(stokMasuk: 10);
        $this->masuk($o, 10, 'akhwat');
        $this->kunjunganDenganObat([['id_obat' => $o->id, 'jumlah' => '1']])->assertRedirect();
        $this->kunjunganDenganObat([['id_obat' => $o->id, 'jumlah' => '1']], $putri)->assertRedirect();
        $kIkhwan = KunjunganKlinik::where('id_santri', $this->ahmad->id)->sole();
        $kAkhwat = KunjunganKlinik::where('id_santri', $putri->id)->sole();
        $akhwat = $this->petugas('akhwat');

        $this->actingAs($akhwat)->get(route('klinik.index'))->assertOk()->assertSee('242507002')->assertDontSee('242507001');
        $this->actingAs($akhwat)->get(route('klinik.show', $kAkhwat->id))->assertOk();
        $this->actingAs($akhwat)->get(route('klinik.show', $kIkhwan->id))->assertForbidden();
        $this->actingAs($akhwat)->get(route('klinik.riwayat', $this->ahmad->id))->assertForbidden();
        $this->actingAs($akhwat)->get(route('klinik.create', ['santri' => $this->ahmad->id]))->assertSee('dilayani klinik ikhwan');
        $this->kunjunganDenganObat([], $this->ahmad, $akhwat)->assertSessionHas('error');
        $this->assertSame(2, KunjunganKlinik::count());
        $this->actingAs($akhwat)->get(route('klinik.create', ['cari' => 'Ahm']))->assertDontSee('242507001');

        // Stok: tab ikhwan tak bisa dibuka, mutasi ikhwan & pindah ke ikhwan ditolak.
        $this->actingAs($akhwat)->get(route('klinik.obat.index', ['klinik' => 'ikhwan']))->assertOk()->assertSee('Klinik Akhwat')->assertDontSee('Pindah ke klinik lain');
        $this->masuk($o, 5, 'ikhwan', $akhwat)->assertSessionHas('error');
        $this->actingAs($akhwat)->post(route('klinik.obat.mutasi'), ['klinik' => 'akhwat', 'jenis' => 'pindah', 'klinik_tujuan' => 'ikhwan', 'id_obat' => $o->id,
            'jumlah' => 1, 'tanggal' => today()->toDateString()])->assertSessionHas('error');
        $this->assertSame([9, 9], [$this->stok($o, 'ikhwan'), $this->stok($o, 'akhwat')]);
        $this->actingAs($akhwat)->get(route('klinik.dashboard', ['klinik' => 'ikhwan']))->assertOk()->assertViewHas('bagian', 'akhwat');
    }

    public function test_hak_lama_klinik_dipecah_ke_dua_klinik_oleh_migrasi(): void
    {
        $migrasi = require base_path('database/migrations/2025_01_10_000143_persediaan_obat_klinik.php');
        HakAksesModul::where('id_pengguna', $this->perawat->id_pengguna)->delete();
        HakAksesModul::create(['id_pengguna' => $this->perawat->id_pengguna, 'kode_modul' => 'klinik', 'lihat' => true, 'buat' => true, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        $migrasi->down();
        $migrasi->up();
        $hak = HakAksesModul::where('id_pengguna', $this->perawat->id_pengguna)->orderBy('kode_modul')->get();
        $this->assertSame(['klinik-akhwat', 'klinik-ikhwan'], $hak->pluck('kode_modul')->all());
        $this->assertSame([true, false], [(bool) $hak[0]->buat, (bool) $hak[0]->ubah]);
    }

    public function test_nama_obat_kembar_ditolak(): void
    {
        $this->obatBaru();
        $this->actingAs($this->perawat)->post(route('klinik.obat.simpan'), ['nama' => ' paracetamol 500 MG ', 'satuan' => 'tablet'])->assertSessionHas('error');
        $this->assertSame(1, \App\Models\ObatKlinik::count());
    }
}
