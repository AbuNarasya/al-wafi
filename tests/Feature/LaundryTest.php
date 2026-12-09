<?php

namespace Tests\Feature;

use App\Models\HakAksesModul;
use App\Models\JenisPakaianLaundry;
use App\Models\Jenjang;
use App\Models\KartuSantri;
use App\Models\Laundry;
use App\Models\Level;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laundry tahap 1 (26 Okt 2026) + paket 1 (3 Nov 2026): terima (tap kartu / cari manual, TIMBANG SAJA) → pemeriksaan
 * (timbang ulang + daftar pakaian wajib) → proses → selesai → serahkan (tap kartu + cocokkan pakaian). Kurang saat
 * diserahkan wajib bercatatan.
 */
class LaundryTest extends TestCase
{
    use RefreshDatabase;

    private User $petugas;

    private Santri $ahmad;

    private Santri $budi;

    private int $gamis;

    private int $handuk;

    protected function setUp(): void
    {
        parent::setUp();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->petugas = User::create(['username' => 'lnd', 'nama' => 'Petugas Laundry', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        // Petugas laundry IKHWAN (santri uji di sini berjenis kelamin L) — 3 Nov 2026.
        HakAksesModul::create(['id_pengguna' => $this->petugas->id_pengguna, 'kode_modul' => 'laundry-ikhwan', 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        $this->beriSemuaTahap($this->petugas);
        Akses::lupakan();
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3]);
        $w = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu', 'telepon_ibu' => '0811', 'nama' => 'Ibu', 'telepon' => '0811', 'status' => 'aktif']);
        $buat = fn ($nis, $nama) => Santri::create(['no_pendaftaran' => "L-{$nis}", 'nis' => $nis, 'id_wali' => $w->id, 'nama' => $nama, 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);
        $this->ahmad = $buat('242507001', 'Ahmad Fauzi');
        $this->budi = $buat('242507002', 'Budi Santoso');
        KartuSantri::create(['uid' => 'KARTU001', 'id_santri' => $this->ahmad->id, 'status' => 'aktif']);
        $this->gamis = JenisPakaianLaundry::where('nama', 'Gamis')->value('id');
        $this->handuk = JenisPakaianLaundry::where('nama', 'Handuk')->value('id');
    }

    /** Hak per tahap (1 Des 2026): petugas uji di sini mengerjakan semua tahap. */
    private function beriSemuaTahap(User $u, array $tahap = ['penerimaan', 'pemeriksaan', 'proses', 'penyerahan']): void
    {
        foreach ($tahap as $t) {
            HakAksesModul::create(['id_pengguna' => $u->id_pengguna, 'kode_modul' => \App\Support\TahapLaundry::modul($t), 'lihat' => true, 'menu' => true]);
        }
        Akses::lupakan();
    }

    private function terima(array $isi): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->petugas)->post(route('laundry.simpan_terima'), $isi + ['berat' => '3.4',
            'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 3], ['id_jenis_pakaian' => $this->handuk, 'jumlah' => 1]]]);
    }

    /** 30 Nov 2026: penimbangan di meja penerimaan — "Timbangan sesuai" memakai berat terima; label punya Kode & Catatan khusus. */
    public function test_timbangan_sesuai_tanpa_timbang_ulang_dan_isian_tangan_di_label(): void
    {
        $this->actingAs($this->petugas)->post(route('laundry.simpan_terima'), ['kartu' => 'KARTU001', 'berat' => '3.4']);
        $l = Laundry::sole();
        $item = [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 2]];
        $this->actingAs($this->petugas)->get(route('laundry.periksa', $l->id))->assertOk()->assertSee('Timbangan sesuai');

        // Tanpa centang dan tanpa berat → ditolak dengan petunjuk.
        $this->actingAs($this->petugas)->post(route('laundry.simpan_periksa', $l->id), ['item' => $item])
            ->assertSessionHasErrors(['berat' => 'Isi berat timbang ulang, atau centang "Timbangan sesuai".']);
        // Dicentang: berat isian (mis. sisa ketikan) diabaikan, berat penerimaan dipakai.
        $this->actingAs($this->petugas)->post(route('laundry.simpan_periksa', $l->id), ['timbangan_sesuai' => '1', 'berat' => '9', 'item' => $item, 'catatan' => 'Gamis robek di saku'])
            ->assertRedirect(route('laundry.pemeriksaan'));
        $this->assertSame(['diperiksa', '3.40'], [$l->fresh()->status, (string) $l->fresh()->berat]);

        $this->actingAs($this->petugas)->get(route('laundry.label', $l->id))->assertOk()
            ->assertSee('Kode :')->assertSee('Catatan khusus')->assertSeeInOrder(['Diterima', 'Kode :', 'DAFTAR CUCIAN', 'Terima: Petugas Laundry · Periksa: Petugas Laundry', 'CATATAN', '[Pemeriksaan · Petugas Laundry] Gamis robek di saku']);
        $this->assertSame('[Pemeriksaan · Petugas Laundry] Gamis robek di saku', $l->fresh()->catatan);
    }

    public function test_alur_lengkap_terima_proses_selesai_serahkan(): void
    {
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['kartu' => 'SALAH']))->assertSee('Kartu tidak dikenal');
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['kartu' => 'KARTU001']))->assertOk()->assertSee('AHMAD FAUZI');

        // Layar awal Terima (10 Nov 2026): kotak cari nama/NIS di ATAS dan langsung terbuka; tap kartu tetap fokus.
        $awal = $this->actingAs($this->petugas)->get(route('laundry.terima'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<details\s+open#', $awal);
        $this->assertStringContainsString('order-1 rounded-xl', $awal);
        $this->assertMatchesRegularExpression('#name="kartu" autofocus#', $awal);

        // Penerimaan cukup ditimbang (paket 1). Label kantong TIDAK lagi dicetak otomatis — tombol Cetak label (10 Nov 2026).
        // Isian pakaian hanya ada di dalam pilihan "Sekalian periksa" (1 Des 2026) — tak terkirim selama tak dicentang.
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['kartu' => 'KARTU001']))
            ->assertSeeInOrder(['<template x-if="langsung">', '+ pakaian', '</template>'], false);
        $this->actingAs($this->petugas)->post(route('laundry.simpan_terima'), ['kartu' => 'KARTU001', 'berat' => '3.4'])
            ->assertSessionHas('status')->assertSessionHas('cetak_label');
        $this->actingAs($this->petugas)->withSession(['cetak_label' => Laundry::sole()->id])->get(route('laundry.terima'))
            ->assertSee('Cetak label')->assertDontSee('<iframe', false);
        $l = Laundry::sole();
        $this->assertSame(['diterima', 'kartu', 0, '3.40'], [$l->status, $l->cara_terima, $l->jumlahPotong(), (string) $l->berat_terima]);
        // Label tanpa QR (10 Nov 2026): nomor kantong, data santri, rincian cucian.
        $this->actingAs($this->petugas)->get(route('laundry.label', $l->id))->assertOk()->assertSee($l->nomor)->assertDontSee('data-qr', false)
            ->assertSee('Daftar cucian diisi di meja Pemeriksaan');   // sebelum diperiksa: belum ada daftar

        // Tak bisa dimajukan dari papan sebelum diperiksa.
        $this->actingAs($this->petugas)->post(route('laundry.majukan'), ['dari' => 'diterima', 'id' => [$l->id]])->assertSessionHasErrors('dari');

        // Meja pemeriksaan: pindai label → formulir; daftar pakaian wajib; berat ulang yang dihitung.
        $this->actingAs($this->petugas)->get(route('laundry.pemeriksaan', ['nomor' => strtolower($l->nomor)]))->assertRedirect(route('laundry.periksa', $l->id));
        $this->actingAs($this->petugas)->get(route('laundry.pemeriksaan', ['nomor' => 'LDI-0000-9999']))->assertSessionHas('error');
        // Tanpa pemindai / label tak tercetak: cari nama atau NIS santri (3 Nov 2026).
        $this->actingAs($this->petugas)->get(route('laundry.pemeriksaan', ['nomor' => 'ahmad']))->assertRedirect(route('laundry.periksa', $l->id));
        $this->actingAs($this->petugas)->get(route('laundry.pemeriksaan', ['nomor' => '242507001']))->assertRedirect(route('laundry.periksa', $l->id));
        $this->actingAs($this->petugas)->get(route('laundry.pemeriksaan', ['nomor' => 'Budi']))->assertSessionHas('error');
        // Saran jenis pakaian kini dropdown Alpine (1 Des 2026), bukan <datalist>: namanya ada di daftar JSON-nya.
        $this->actingAs($this->petugas)->get(route('laundry.periksa', $l->id))->assertOk()->assertSee('u0022Gamis', false)->assertDontSee('<datalist', false);
        $this->actingAs($this->petugas)->post(route('laundry.simpan_periksa', $l->id), ['berat' => '3.1', 'item' => [['id_jenis_pakaian' => '', 'jumlah' => '']]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'wajib'));
        $this->actingAs($this->petugas)->post(route('laundry.simpan_periksa', $l->id), ['berat' => '3.1', 'catatan' => 'Noda di gamis',
            'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 3], ['id_jenis_pakaian' => $this->handuk, 'jumlah' => 1]]])
            ->assertRedirect(route('laundry.pemeriksaan'))->assertSessionHas('cetak_label', $l->id);
        // Label sesudah diperiksa memuat daftar cucian + jumlah + kotak cek untuk packing (10 Nov 2026).
        $this->actingAs($this->petugas)->get(route('laundry.label', $l->id))->assertOk()
            ->assertSee('DAFTAR CUCIAN')->assertSeeInOrder(['>3<', 'Gamis', '>1<', 'Handuk'], false)->assertSee('4 potong')
            ->assertDontSee('Daftar cucian diisi di meja Pemeriksaan');
        $l->refresh();
        $this->assertSame(['diperiksa', '3.10', '3.40', 4, '[Pemeriksaan · Petugas Laundry] Noda di gamis'], [$l->status, (string) $l->berat, (string) $l->berat_terima, $l->jumlahPotong(), $l->catatan]);
        $this->assertSame($this->petugas->id_pengguna, (int) $l->diperiksa_oleh);
        $this->actingAs($this->petugas)->post(route('laundry.simpan_periksa', $l->id), ['berat' => '3', 'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 1]]])
            ->assertSessionHas('error'); // sudah diperiksa
        $this->assertSame($this->petugas->id_pengguna, (int) $l->diterima_oleh);

        // Belum Selesai → tak bisa diserahkan.
        $this->actingAs($this->petugas)->get(route('laundry.serahkan', ['kartu' => 'KARTU001']))->assertSee('Tidak ada cucian yang siap diambil');

        $this->actingAs($this->petugas)->post(route('laundry.majukan'), ['dari' => 'diperiksa', 'id' => [$l->id]])->assertSessionHas('status');
        $this->actingAs($this->petugas)->post(route('laundry.majukan'), ['dari' => 'diperiksa', 'id' => [$l->id]])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '1 dilewati')); // sudah dimajukan petugas lain
        $this->actingAs($this->petugas)->post(route('laundry.majukan'), ['dari' => 'diproses', 'id' => [$l->id]]);
        $this->assertSame('selesai', $l->refresh()->status);
        $this->assertNotNull($l->diproses_pada);

        // Siap Diambil (9 Des 2026): kantong Selesai belum bisa diserahkan sebelum sampai di bagian penyerahan.
        $this->actingAs($this->petugas)->post(route('laundry.simpan_serahkan'), ['kartu' => 'KARTU001', 'id' => [$l->id], 'kembali' => [$l->item->first()->id => 1]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'belum sampai di bagian penyerahan'));
        $this->actingAs($this->petugas)->post(route('laundry.majukan'), ['dari' => 'selesai', 'id' => [$l->id]])->assertSessionHasErrors('dari');
        $this->actingAs($this->petugas)->post(route('laundry.siapkan'), ['dari' => 'selesai', 'id' => [$l->id]])->assertSessionHas('status');
        $l->refresh();
        $this->assertSame('siap', $l->status);
        $this->assertSame($this->petugas->id_pengguna, (int) $l->siap_oleh);

        // Serahkan: handuk kurang 1 → catatan wajib.
        $handuk = $l->item->firstWhere('id_jenis_pakaian', $this->handuk);
        $this->actingAs($this->petugas)->get(route('laundry.serahkan', ['kartu' => 'KARTU001']))->assertSee($l->nomor)->assertSee('Handuk')
            ->assertSee('(tidak wajib)')->assertSee('>Cocok</button>', false); // cocokkan manual tanpa pemindai
        $this->actingAs($this->petugas)->post(route('laundry.simpan_serahkan'), ['kartu' => 'KARTU001', 'id' => [$l->id], 'kembali' => [$handuk->id => 0]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'kurang'));
        $this->assertSame('siap', $l->refresh()->status, 'gagal = tak ada yang berubah');
        $this->actingAs($this->petugas)->post(route('laundry.simpan_serahkan'), ['kartu' => 'KARTU001', 'id' => [$l->id], 'kembali' => [$handuk->id => 0],
            'catatan_serah' => 'Handuk dicari dulu'])->assertSessionHas('status');
        $l->refresh();
        $this->assertSame(['diserahkan', 'kartu', true], [$l->status, $l->cara_serah, $l->ada_kurang]);
        $this->assertSame(0, (int) $handuk->refresh()->jumlah_kembali);
        $this->actingAs($this->petugas)->get(route('laundry.show', $l->id))->assertOk()->assertSee('kurang 1')->assertSee('Handuk dicari dulu');
    }

    public function test_kartu_tertinggal_cari_manual_dan_tak_bisa_menyerahkan_kantong_orang_lain(): void
    {
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['cari' => 'Budi']))->assertSee('BUDI SANTOSO');
        $this->terima(['santri' => $this->budi->id])->assertSessionHas('status');
        $milikBudi = Laundry::sole();
        $this->assertSame('manual', $milikBudi->cara_terima);
        Laundry::whereKey($milikBudi->id)->update(['status' => 'siap']);

        $this->actingAs($this->petugas)->post(route('laundry.simpan_serahkan'), ['kartu' => 'KARTU001', 'id' => [$milikBudi->id]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'bukan milik'));
        $this->assertSame('siap', $milikBudi->refresh()->status);
    }

    /** 5 Des 2026: jenjang yang centang laundry-nya dilepas (SDTQ) — santrinya tak muncul & ditolak saat menerima. */
    public function test_jenjang_tanpa_laundry_tak_muncul_dan_ditolak_di_penerimaan(): void
    {
        Jenjang::create(['kode' => 'J001', 'nama' => 'SDTQ', 'urutan' => 1, 'jumlah_tingkat' => 6]);
        \Illuminate\Support\Facades\DB::table('pengaturan_laundry_jenjang')->insert(['kode_jenjang' => 'J001', 'aktif' => false]);
        $kecil = Santri::create(['no_pendaftaran' => 'L-SD1', 'nis' => '242507050', 'id_wali' => $this->ahmad->id_wali, 'nama' => 'Bilal Kecil',
            'jenis_kelamin' => 'L', 'kode_jenjang' => 'J001', 'tingkat' => 2, 'status' => 'aktif']);
        KartuSantri::create(['uid' => 'KARTUSD1', 'id_santri' => $kecil->id, 'status' => 'aktif']);

        $this->actingAs($this->petugas)->get(route('laundry.terima', ['cari' => 'Bilal']))->assertDontSee('BILAL KECIL');
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['cari' => 'Budi']))->assertSee('BUDI SANTOSO', false);
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['kartu' => 'KARTUSD1']))->assertSee('tidak memakai fasilitas laundry');
        $this->terima(['kartu' => 'KARTUSD1'])->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak memakai fasilitas laundry'));
        $this->terima(['santri' => $kecil->id])->assertSessionHas('error');
        $this->assertSame(0, Laundry::count());

        // Dicentang lagi → dilayani seperti biasa.
        \Illuminate\Support\Facades\DB::table('pengaturan_laundry_jenjang')->where('kode_jenjang', 'J001')->update(['aktif' => true]);
        $this->terima(['kartu' => 'KARTUSD1'])->assertSessionHas('status');
        $this->assertSame(1, Laundry::count());
    }

    /** 7 Des 2026: salah pilih santri saat penerimaan manual → kantong dipindah ke santri yang benar dari detail kantong. */
    public function test_pindahkan_kantong_ke_santri_lain(): void
    {
        $this->terima(['santri' => $this->budi->id])->assertSessionHas('status');
        $l = Laundry::sole();
        Laundry::whereKey($l->id)->update(['status' => 'diproses', 'label_dicetak_pada' => now(), 'label_dicetak_kali' => 1]);
        $siti = Santri::create(['no_pendaftaran' => 'L-P2', 'nis' => '242507010', 'id_wali' => $this->budi->id_wali, 'nama' => 'Ahmad Siti',
            'jenis_kelamin' => 'P', 'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);

        // Pencarian hanya santri aktif sebagian (ikhwan), tanpa pemilik sekarang.
        $this->actingAs($this->petugas)->get(route('laundry.show', [$l->id, 'cari_pindah' => 'Ahmad']))->assertOk()
            ->assertSee('Salah santri? Pindahkan ke santri lain')->assertSee('value="'.$this->ahmad->id.'"', false)
            ->assertDontSee('value="'.$siti->id.'"', false)->assertDontSee('value="'.$this->budi->id.'"', false);

        // Tanpa alasan & ke bagian lain → ditolak, tak berubah.
        $this->actingAs($this->petugas)->post(route('laundry.pindah_santri', $l->id), ['id_santri' => $this->ahmad->id])->assertSessionHasErrors('alasan');
        $this->actingAs($this->petugas)->post(route('laundry.pindah_santri', $l->id), ['id_santri' => $siti->id, 'alasan' => 'salah'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'bagian laundry lain'));
        $this->assertSame($this->budi->id, $l->refresh()->id_santri);

        $this->actingAs($this->petugas)->post(route('laundry.pindah_santri', $l->id), ['id_santri' => $this->ahmad->id, 'alasan' => 'Salah pilih nama saat terima'])
            ->assertSessionHas('status');
        $l->refresh();
        $this->assertSame([$this->ahmad->id, 'diproses', 'belum'], [$l->id_santri, $l->status, $l->statusCetakLabel()], 'label lama memuat nama lama → cetak ulang');
        $this->actingAs($this->petugas)->get(route('laundry.show', $l->id))->assertSee('Salah pilih nama saat terima')
            ->assertSee('BUDI SANTOSO (242507002)')->assertSee('AHMAD FAUZI (242507001)');

        // Sesudah diserahkan tak bisa dipindah lagi.
        Laundry::whereKey($l->id)->update(['status' => 'diserahkan']);
        $this->actingAs($this->petugas)->post(route('laundry.pindah_santri', $l->id), ['id_santri' => $this->budi->id, 'alasan' => 'x'])
            ->assertSessionHas('error');
        $this->assertSame($this->ahmad->id, $l->refresh()->id_santri);
    }

    public function test_batal_hanya_saat_diterima_dan_berat_wajar(): void
    {
        $this->terima(['kartu' => 'KARTU001', 'berat' => '0']);
        $this->assertSame(0, Laundry::count());
        $this->terima(['kartu' => 'KARTU001']);
        $l = Laundry::sole();
        $this->actingAs($this->petugas)->post(route('laundry.batal', $l->id), ['alasan' => 'Salah santri'])->assertSessionHas('status');
        $this->assertSame('dibatalkan', $l->refresh()->status);
        $this->actingAs($this->petugas)->post(route('laundry.batal', $l->id), ['alasan' => 'lagi'])->assertSessionHas('error');
    }

    public function test_papan_hak_akses_dan_instans_wafi_mart(): void
    {
        $this->terima(['kartu' => 'KARTU001']);
        $this->actingAs($this->petugas)->get(route('laundry.index'))->assertRedirect(route('laundry.papan', 'ikhwan'));
        $this->actingAs($this->petugas)->get(route('laundry.papan', 'ikhwan'))->assertOk()->assertSee('Papan Laundry Ikhwan')->assertSee('AHMAD FAUZI');
        $this->actingAs($this->petugas)->get(route('laundry.riwayat'))->assertOk()->assertSee('AHMAD FAUZI');
        $this->actingAs($this->petugas)->get(route('laundry.jenis'))->assertForbidden(); // master butuh hak sendiri
        $this->actingAs($this->petugas)->get(route('laundry.dashboard'))->assertForbidden(); // dashboard butuh hak sendiri

        $tamu = User::create(['username' => 'tamu', 'nama' => 'Tamu', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif']);
        $this->actingAs($tamu)->get(route('laundry.index'))->assertForbidden();

        config(['instans.kode' => 'wafimart']);
        Akses::lupakan();
        $this->assertFalse(\App\Support\Instans::modulHidup('laundry-ikhwan'), 'Wafi Mart tak punya santri — laundry mati di sana');
        $this->assertFalse(\App\Support\Instans::modulHidup('laundry-akhwat'));
    }

    public function test_petugas_ikhwan_tak_bisa_menyentuh_cucian_akhwat(): void
    {
        $w = Wali::first();
        $siti = Santri::create(['no_pendaftaran' => 'L-P1', 'nis' => '242507009', 'id_wali' => $w->id, 'nama' => 'Siti Aisyah', 'jenis_kelamin' => 'P',
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);
        KartuSantri::create(['uid' => 'KARTUP01', 'id_santri' => $siti->id, 'status' => 'aktif']);
        $petugasAkhwat = User::create(['username' => 'lnda', 'nama' => 'Petugas Akhwat', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $petugasAkhwat->id_pengguna, 'kode_modul' => 'laundry-akhwat', 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        $this->beriSemuaTahap($petugasAkhwat);
        Akses::lupakan();

        // Ikhwan menge-tap kartu akhwat → ditolak; namanya tak muncul di pencarian.
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['kartu' => 'KARTUP01']))->assertSee('dilayani laundry akhwat');
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['cari' => 'Siti']))->assertDontSee('SITI AISYAH');
        $this->terima(['kartu' => 'KARTUP01'])->assertSessionHas('error');
        $this->assertSame(0, Laundry::count());

        // Petugas akhwat menerimanya; petugas ikhwan tak melihat & tak bisa memajukan / membuka.
        Akses::lupakan();
        $this->actingAs($petugasAkhwat)->post(route('laundry.simpan_terima'), ['kartu' => 'KARTUP01', 'berat' => '2',
            'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 2]]])->assertSessionHas('status');
        $l = Laundry::sole();
        // Nomor per pusat penerimaan: akhwat LDA-, urutannya sendiri.
        $this->assertSame('LDA-'.now()->format('ym').'-0001', $l->nomor);
        Akses::lupakan();
        $this->terima(['kartu' => 'KARTU001'])->assertSessionHas('status');
        $this->assertSame('LDI-'.now()->format('ym').'-0001', Laundry::where('id_santri', $this->ahmad->id)->value('nomor'), 'ikhwan mulai dari 0001 sendiri');
        $this->actingAs($petugasAkhwat)->get(route('laundry.papan', 'akhwat'))->assertOk()->assertSee('SITI AISYAH');
        $this->actingAs($petugasAkhwat)->get(route('laundry.papan', 'ikhwan'))->assertForbidden();

        Akses::lupakan();
        $this->actingAs($this->petugas)->get(route('laundry.papan', 'akhwat'))->assertForbidden();
        $this->actingAs($this->petugas)->get(route('laundry.papan', 'ikhwan'))->assertDontSee('SITI AISYAH');
        $this->actingAs($this->petugas)->get(route('laundry.riwayat'))->assertDontSee('SITI AISYAH');
        $this->actingAs($this->petugas)->get(route('laundry.show', $l->id))->assertForbidden();
        $this->actingAs($this->petugas)->get(route('laundry.periksa', $l->id))->assertForbidden();
        $this->actingAs($this->petugas)->get(route('laundry.pemeriksaan', ['nomor' => $l->nomor]))->assertSessionHas('error');
        $this->actingAs($this->petugas)->post(route('laundry.simpan_periksa', $l->id), ['berat' => '2', 'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 2]]])->assertForbidden();
        $this->assertSame('diterima', $l->fresh()->status);
    }

    /** Paket 1 (3 Nov 2026): ubah data salah input — alasan wajib, jejak audit; batal sampai diperiksa. */
    public function test_ubah_data_dengan_alasan_dan_batal_sampai_diperiksa(): void
    {
        $this->terima(['kartu' => 'KARTU001']);
        $l = Laundry::sole();
        (new \App\Services\Modules\LaundryService)->periksa($l, '3.4', [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 3]], null, $this->petugas->id_pengguna);
        $this->actingAs($this->petugas)->get(route('laundry.show', $l->id))->assertOk()->assertSee('Ubah data')->assertSee('Cetak label kantong');

        $isi = ['berat' => '2.8', 'catatan' => 'Salah timbang', 'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 2], ['id_jenis_pakaian' => $this->handuk, 'jumlah' => 1]]];
        $this->actingAs($this->petugas)->put(route('laundry.ubah', $l->id), $isi)->assertSessionHasErrors('alasan');
        $this->actingAs($this->petugas)->put(route('laundry.ubah', $l->id), ['item' => []] + $isi + ['alasan' => 'x'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'wajib')); // sudah diperiksa → pakaian wajib
        $this->actingAs($this->petugas)->put(route('laundry.ubah', $l->id), $isi + ['alasan' => 'Salah input petugas'])->assertSessionHas('status');
        $l->refresh();
        $this->assertSame(['2.80', 3, 'Salah timbang'], [(string) $l->berat, $l->jumlahPotong(), $l->catatan]);
        $jejak = \Illuminate\Support\Facades\DB::table('activity_log')->where('aksi', 'ubah_laundry')->sole();
        $this->assertStringContainsString('Salah input petugas', $jejak->detail);
        $this->assertStringContainsString('Gamis 3', $jejak->detail);
        // Detail kantong menampilkan riwayat ubah data: siapa, alasan, lama → baru (1 Des 2026).
        $this->actingAs($this->petugas)->get(route('laundry.show', $l->id))->assertOk()
            ->assertSeeInOrder(['Riwayat ubah data', 'Petugas Laundry', 'Alasan: Salah input petugas', 'Catatan:', 'Salah timbang']);
        $this->actingAs($this->petugas)->put(route('laundry.ubah', $l->id), $isi + ['alasan' => 'lagi'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Tidak ada data yang berubah'));

        // Batal masih boleh saat Diperiksa; sesudah dicuci tidak.
        $l->update(['status' => 'diproses']);
        $this->actingAs($this->petugas)->post(route('laundry.batal', $l->id), ['alasan' => 'x'])->assertSessionHas('error');
        $l->update(['status' => 'diperiksa']);
        $this->actingAs($this->petugas)->post(route('laundry.batal', $l->id), ['alasan' => 'Salah santri'])->assertSessionHas('status');
        $this->actingAs($this->petugas)->put(route('laundry.ubah', $l->id), $isi + ['alasan' => 'x'])->assertSessionHas('error');
    }

    /** Audit 10 Nov 2026: bulan kuota, jenis pakaian nonaktif, koreksi berat penerimaan, tanggal riwayat ngawur. */
    public function test_temuan_audit_10_nov(): void
    {
        // Diterima 31 Okt malam, diperiksa 1 Nov: kuota yang dipakai = Oktober (bulan kantong diterima).
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-31 20:00'));
        $this->terima(['kartu' => 'KARTU001']);
        $l = Laundry::sole();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-01 08:00'));
        $this->actingAs($this->petugas)->get(route('laundry.periksa', $l->id))->assertOk()
            ->assertViewHas('kuota', fn ($k) => $k['periode'] === '2026-10');

        // Masih "diterima": koreksi berat ikut membetulkan berat penerimaan (label memakai angka itu).
        $this->actingAs($this->petugas)->put(route('laundry.ubah', $l->id), ['berat' => '2.9', 'alasan' => 'salah timbang',
            'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 3]]])->assertSessionHas('status');
        $this->assertSame(['2.90', '2.90'], [(string) $l->fresh()->berat, (string) $l->fresh()->berat_terima]);

        // Jenis pakaian dinonaktifkan sesudah dipakai: kantongnya tetap bisa diubah tanpa membuang barisnya.
        JenisPakaianLaundry::whereKey($this->gamis)->update(['aktif' => false]);
        $this->actingAs($this->petugas)->get(route('laundry.show', $l->id))->assertOk()->assertSee('u0022Gamis', false);
        $this->actingAs($this->petugas)->put(route('laundry.ubah', $l->id), ['berat' => '2.9', 'catatan' => 'noda', 'alasan' => 'catatan',
            'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 3]]])->assertSessionHas('status');
        $this->assertSame('noda', $l->fresh()->catatan);
        // Kantong LAIN tetap tak boleh memakai jenis yang nonaktif.
        $this->actingAs($this->petugas)->post(route('laundry.simpan_terima'), ['kartu' => 'KARTU001', 'berat' => '1',
            'item' => [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 1]]])->assertSessionHas('error', fn ($m) => str_contains($m, 'nonaktif'));

        // Tanggal ngawur di Riwayat → bawaan, bukan halaman galat.
        $this->actingAs($this->petugas)->get(route('laundry.riwayat', ['dari' => 'kemarin-lusa', 'sampai' => '2026-13-45']))->assertOk();
    }

    /** 2 Des 2026: cetak label MASSAL dari papan — urutan sesuai pilihan, bagian lain ditolak, batas sekali cetak. */
    public function test_cetak_label_massal_dari_papan(): void
    {
        $svc = new \App\Services\Modules\LaundryService;
        $a = $svc->terima($this->ahmad, '2', [], null, 'manual', $this->petugas->id_pengguna);
        $b = $svc->terima($this->budi, '3', [], null, 'manual', $this->petugas->id_pengguna);

        $this->actingAs($this->petugas)->get(route('laundry.papan', 'ikhwan'))->assertOk()
            ->assertSee('Pilih untuk cetak label')->assertSee('data-cetak="'.$a->id.'"', false)->assertSee('laundry\/label-massal', false);

        // Urutan mengikuti pilihan (B lalu A); satu halaman berisi keduanya + tombol cetak massal.
        $this->actingAs($this->petugas)->get(route('laundry.label_massal', ['id' => [$b->id, $a->id]]))->assertOk()
            ->assertSee('Label 2 kantong')->assertSee('Cetak 2 label')->assertSeeInOrder([$b->nomor, $a->nomor])
            ->assertSee('Cetak 2 label langsung (USB)')->assertDontSee('Detail kantong');

        // Tanpa pilihan / melebihi batas → galat validasi; kantong bagian akhwat → 403 bagi petugas ikhwan.
        $this->actingAs($this->petugas)->get(route('laundry.label_massal'))->assertSessionHasErrors('id');
        $this->actingAs($this->petugas)->get(route('laundry.label_massal', ['id' => range(1, \App\Http\Controllers\LaundryController::LABEL_MASSAL_MAKS + 1)]))
            ->assertSessionHasErrors('id');
        $siti = Santri::create(['no_pendaftaran' => 'L-P9', 'nis' => '9009', 'id_wali' => $this->ahmad->id_wali, 'nama' => 'Siti', 'jenis_kelamin' => 'P',
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);
        $p = $svc->terima($siti, '1', [], null, 'manual', $this->petugas->id_pengguna);
        $this->actingAs($this->petugas)->get(route('laundry.label_massal', ['id' => [$a->id, $p->id]]))->assertForbidden();
    }

    /** 2 Des 2026 (keputusan user B): status cetak label — dicatat, bertambah saat cetak ulang, usang bila diperiksa sesudahnya. */
    public function test_status_cetak_label(): void
    {
        $svc = new \App\Services\Modules\LaundryService;
        $a = $svc->terima($this->ahmad, '2', [], null, 'manual', $this->petugas->id_pengguna);
        $this->assertSame('belum', $a->fresh()->statusCetakLabel());
        $this->actingAs($this->petugas)->get(route('laundry.papan', 'ikhwan'))->assertSee('Label belum dicetak')->assertSee('data-label="belum"', false)
            ->assertSee('Pilih yang belum dicetak');
        // Halaman label membawa alamat pencatat & pertanyaan sesudah dialog cetak.
        $this->actingAs($this->petugas)->get(route('laundry.label', $a->id))->assertSee('sudah tercetak?')->assertSee('label-dicetak', false);

        $this->actingAs($this->petugas)->postJson(route('laundry.label_dicetak'), ['id' => [$a->id]])->assertOk()->assertJsonPath('ditandai', 1);
        $this->actingAs($this->petugas)->postJson(route('laundry.label_dicetak'), ['id' => [$a->id]])->assertOk();
        $a->refresh();
        $this->assertSame(['sudah', 2, $this->petugas->id_pengguna], [$a->statusCetakLabel(), (int) $a->label_dicetak_kali, (int) $a->label_dicetak_oleh]);
        $this->actingAs($this->petugas)->get(route('laundry.papan', 'ikhwan'))->assertSee('Label ✓ 2×');
        $this->actingAs($this->petugas)->get(route('laundry.show', $a->id))->assertSee('label dicetak 2×')->assertSee('oleh Petugas Laundry');

        // Diperiksa SESUDAH dicetak → label lama belum berisi daftar cucian → perlu cetak ulang.
        $this->travel(1)->minutes();
        $svc->periksa($a, '2', [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 1]], null, $this->petugas->id_pengguna);
        $this->assertSame('usang', $a->fresh()->statusCetakLabel());
        $this->actingAs($this->petugas)->get(route('laundry.papan', 'ikhwan'))->assertSee('Label perlu dicetak ulang');

        // Kantong bagian lain tak bisa ditandai; tanpa id → 422.
        $siti = Santri::create(['no_pendaftaran' => 'L-P8', 'nis' => '9008', 'id_wali' => $this->ahmad->id_wali, 'nama' => 'Siti', 'jenis_kelamin' => 'P',
            'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => 'aktif']);
        $p = $svc->terima($siti, '1', [], null, 'manual', $this->petugas->id_pengguna);
        $this->actingAs($this->petugas)->postJson(route('laundry.label_dicetak'), ['id' => [$p->id]])->assertForbidden();
        $this->actingAs($this->petugas)->postJson(route('laundry.label_dicetak'), [])->assertStatus(422);
    }

    /** 1 Des 2026: terima + periksa + cetak label dalam satu proses (satu petugas); warna pakaian opsional per baris. */
    public function test_satu_proses_terima_periksa_label_dengan_warna(): void
    {
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['kartu' => 'KARTU001']))->assertOk()->assertSee('Sekalian periksa');

        // Daftar pakaian kosong → ditolak, dan TIDAK ada kantong setengah jadi (satu transaksi).
        $this->actingAs($this->petugas)->post(route('laundry.simpan_terima'), ['kartu' => 'KARTU001', 'berat' => '2.5', 'langsung' => 1])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'wajib'));
        $this->assertSame(0, Laundry::count());

        // Jenis sama + warna sama (beda huruf besar) digabung; warna lain = baris sendiri; tanpa warna = baris sendiri.
        $this->actingAs($this->petugas)->post(route('laundry.simpan_terima'), ['kartu' => 'KARTU001', 'berat' => '2.5', 'langsung' => 1, 'catatan' => 'Kancing lepas',
            'item' => [['id_jenis_pakaian' => $this->gamis, 'warna' => 'Hitam', 'jumlah' => 2], ['id_jenis_pakaian' => $this->gamis, 'warna' => ' hitam ', 'jumlah' => 1],
                ['id_jenis_pakaian' => $this->gamis, 'warna' => 'putih', 'jumlah' => 1], ['id_jenis_pakaian' => $this->handuk, 'jumlah' => 1]]])
            ->assertRedirect(route('laundry.label', Laundry::sole()->id).'?cetak=1&lanjut=1');
        $l = Laundry::sole();
        $this->assertSame(['diperiksa', '2.50', '2.50'], [$l->status, (string) $l->berat, (string) $l->berat_terima]);
        $this->assertSame([$this->petugas->id_pengguna, $this->petugas->id_pengguna], [(int) $l->diterima_oleh, (int) $l->diperiksa_oleh]);
        $this->assertSame([['Gamis', 'Hitam', 3], ['Gamis', 'putih', 1], ['Handuk', null, 1]],
            $l->item()->orderBy('id')->get()->map(fn ($it) => [$it->nama_pakaian, $it->warna, $it->jumlah])->all());
        $this->assertSame('[Penerimaan · Petugas Laundry] Kancing lepas', $l->catatan);
        // Batas 200 berlaku sesudah baris kembar digabung (audit 1 Des 2026).
        $this->actingAs($this->petugas)->put(route('laundry.ubah', $l->id), ['berat' => '2.5', 'alasan' => 'uji',
            'item' => [['id_jenis_pakaian' => $this->gamis, 'warna' => 'hitam', 'jumlah' => 150], ['id_jenis_pakaian' => $this->gamis, 'warna' => 'Hitam', 'jumlah' => 100]]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'paling banyak 200'));

        // Label: daftar cucian berwarna, nama penerima = pemeriksa, tombol lanjut terima.
        $this->actingAs($this->petugas)->get(route('laundry.label', $l->id).'?lanjut=1')->assertOk()
            ->assertSeeInOrder(['Gamis', '· Hitam', 'Gamis', '· putih', 'Handuk'])->assertSee('Terima: Petugas Laundry · Periksa: Petugas Laundry')
            ->assertSee('Terima cucian berikutnya')
            // Cetak langsung USB (2 Des 2026): tombol, pengaturan, modul WebUSB, dan isi label versi gambar (dengan warna).
            ->assertSee('Cetak langsung (USB)')->assertSee('Pengaturan printer USB')->assertSee('window.PrinterUsb', false)
            ->assertSee('Gamis · Hitam', false);
        $this->actingAs($this->petugas)->get(route('laundry.show', $l->id))->assertOk()->assertSee('· Hitam');

        // Tanpa Tahap Pemeriksaan: pilihan tak tampil & ditolak bila dipaksa.
        HakAksesModul::where('id_pengguna', $this->petugas->id_pengguna)->where('kode_modul', 'laundry-tahap-pemeriksaan')->delete();
        Akses::lupakan();
        $this->actingAs($this->petugas)->get(route('laundry.terima', ['kartu' => 'KARTU001']))->assertOk()->assertDontSee('Sekalian periksa');
        $this->actingAs($this->petugas)->post(route('laundry.simpan_terima'), ['kartu' => 'KARTU001', 'berat' => '1', 'langsung' => 1,
            'item' => [['id_jenis_pakaian' => $this->handuk, 'jumlah' => 1]]])->assertSessionHas('error', fn ($m) => str_contains($m, 'Tahap Pemeriksaan'));
        $this->assertSame(1, Laundry::count());
    }

    /** Riwayat: saringan "Diubah" (9 Des 2026) — dari jejak ubah data, pemindahan santri, dan timbang ulang beda. */
    public function test_riwayat_saringan_diubah(): void
    {
        $svc = new \App\Services\Modules\LaundryService;
        $id = $this->petugas->id_pengguna;
        $berat = $svc->terima($this->ahmad, '2', [], null, 'manual', $id);
        $svc->ubah($berat, '2.5', [], null, 'Salah timbang', $id);
        $pindah = $svc->terima($this->ahmad, '3', [], null, 'manual', $id);
        $svc->pindahSantri($pindah, $this->budi->id, 'Salah pilih santri', $id);
        $timbang = $svc->terima($this->budi, '4', [], null, 'manual', $id);
        $svc->periksa($timbang, '3.5', [['id_jenis_pakaian' => $this->gamis, 'jumlah' => 2]], null, $id);
        $polos = $svc->terima($this->budi, '1', [], null, 'manual', $id);
        $lihat = fn (string $d) => $this->actingAs($this->petugas)->get(route('laundry.riwayat', ['diubah' => $d]))->assertOk();

        $lihat('semua')->assertSee($berat->nomor)->assertSee($pindah->nomor)->assertDontSee($timbang->nomor)->assertDontSee($polos->nomor)
            ->assertSee('diubah: berat')->assertSee('diubah: santri');
        $lihat('berat')->assertSee($berat->nomor)->assertDontSee($pindah->nomor);
        $lihat('santri')->assertSee($pindah->nomor)->assertDontSee($berat->nomor);
        $lihat('pakaian')->assertDontSee($berat->nomor)->assertDontSee($pindah->nomor);
        $lihat('timbang_ulang')->assertSee($timbang->nomor)->assertSee('timbang terima 4.00 kg')->assertDontSee($polos->nomor);
        $lihat('ngawur')->assertSee($polos->nomor);
    }
}
