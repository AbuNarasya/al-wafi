<?php

namespace Tests\Feature\Hrd;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\Bagian;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PembayaranGaji;
use App\Models\Hrd\SlipGaji;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BayarGaji;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\JurnalGaji;
use App\Services\Hrd\Penggajian;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** HRD Fase 7a — cara bayar (setelan HRD), siapkan / tarik, catat bayar & batal bayar (keuangan), berkas transfer. */
class PembayaranGajiTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    private User $ani;

    private User $budi;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->ani = User::create(['username' => 'ani', 'nama' => 'Ani HRD', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => true, 'status' => 'aktif'])->fresh();
        $this->budi = User::create(['username' => 'budi', 'nama' => 'Budi Keuangan', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->ani->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        HakAksesModul::create(['id_pengguna' => $this->budi->id_pengguna, 'kode_modul' => 'hrd-persetujuan-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $res = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI, 'sandi_confirmation' => self::SANDI, 'paham' => '1']);
        $this->cookie = $res->getCookie(BrankasHrd::COOKIE)->getValue();

        CoaGroup::create(['kode_grup' => 'ZZ', 'nama_grup' => 'Uji Gaji']);
        foreach ([
            '5.ZZ.1' => 'Beban Gaji Pokok', '5.ZZ.2' => 'Beban Tunjangan', '5.ZZ.9' => 'Beban BPJS', '1.ZZ.5' => 'Bank Gaji',
            '2.ZZ.1' => 'Utang Gaji', '2.ZZ.2' => 'Utang PPh 21', '2.ZZ.3' => 'Utang BPJS', '2.ZZ.4' => 'Utang Koperasi',
        ] as $kode => $nama) {
            CoaDetail::create(['kode_coa' => $kode, 'nama_coa' => $nama, 'kode_grup' => 'ZZ', 'jenis_saldo' => $kode[0] === '2' ? 'kredit' : 'debet']);
        }
        BankAccount::create(['kode_coa' => '1.ZZ.5', 'nama_rekening' => 'Rekening Gaji', 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);

        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        foreach (['K001' => 'Ahmad Fauzi', 'K002' => 'Siti Aminah'] as $kode => $nama) {
            Karyawan::create(['kode' => $kode, 'nama' => $nama, 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01']);
        }
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '6000000', 'TJAB' => '1000000'], null, $this->ani);
        GajiService::tetapkan(Karyawan::find('K002'), '2026-01-01', ['GAPOK' => '4000000'], null, $this->ani);
        KaryawanRahasia::create(['kode_karyawan' => 'K001', 'nama_bank' => 'BSI', 'no_rekening' => '7123-456-789', 'atas_nama_rekening' => 'AHMAD FAUZI']);
        KaryawanRahasia::create(['kode_karyawan' => 'K002', 'nama_bank' => 'BSI', 'no_rekening' => '7987654321']);
    }

    private function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    /** Permintaan pengguna lain mengunci brankas di proses test; buka lagi lewat satu permintaan ber-cookie. */
    private function buka(): void
    {
        $this->terbuka()->get('/hrd/penggajian')->assertOk();
    }

    /** Paket Januari 2026 yang sudah disetujui keuangan; brankas terbuka lagi sesudahnya. */
    private function paketDisetujui(): PaketGaji
    {
        $komponen = KomponenGaji::pluck('jenis', 'kode')->map(fn ($j, $k) => $j === 'potongan' ? '2.ZZ.4' : ($k === 'GAPOK' ? '5.ZZ.1' : '5.ZZ.2'))->all();
        $this->actingAs($this->budi)->post('/hrd/akun-penggajian', [
            'akun' => ['utang_gaji' => '2.ZZ.1', 'utang_pph21' => '2.ZZ.2', 'utang_bpjs' => '2.ZZ.3', 'beban_bpjs' => '5.ZZ.9'],
            'komponen' => $komponen,
        ])->assertSessionHas('status');
        $this->buka();
        $paket = JurnalGaji::ajukan(Penggajian::buatPaket('2026-01', $this->ani), $this->ani);
        $paket = JurnalGaji::setujui($paket, $this->budi);
        $this->buka();

        return $paket;
    }

    /** Keuangan memilih lewat layarnya, TANPA brankas. */
    private function pilih(PaketGaji $paket, array $pilihan, string $metode = 'transfer'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->budi)->post("/hrd/pembayaran-gaji/{$paket->id}/pilih", ['metode' => $metode, 'pilihan' => json_encode($pilihan)]);
    }

    private function serahkan(PaketGaji $paket): \Illuminate\Testing\TestResponse
    {
        return $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/serahkan");
    }

    /** Satu gelombang siap dibayar berisi seluruh sisa semua karyawan, menurut cara yang berlaku. */
    private function siapkanSemua(PaketGaji $paket): PembayaranGaji
    {
        if (BayarGaji::cara() === 'rincian') {
            $this->serahkan($paket)->assertSessionHas('status');
        }
        $sisa = collect(BayarGaji::pilihan($paket->fresh())['orang'])->map(fn ($o) => $o['sisa'])->filter()->all();
        $this->pilih($paket, $sisa)->assertSessionHas('status');
        $p = PembayaranGaji::latest('id')->firstOrFail();
        $this->buka();
        if ($p->status === 'diminta') {
            $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/penuhi")->assertSessionHas('status');
        }

        return $p->fresh();
    }

    private function bersih(): int
    {
        return (int) SlipGaji::all()->sum(fn ($s) => $s->dataRincian()['bersih']);
    }

    public function test_cara_bayar_wajib_dipilih_dan_perubahannya_dicatat(): void
    {
        $paket = $this->paketDisetujui();
        $this->serahkan($paket)->assertSessionHas('error');
        $this->pilih($paket, [$this->slip('K001')->id => 50])->assertSessionHas('error', fn ($m) => str_contains($m, 'belum memilih cara'));
        $this->assertSame(0, PembayaranGaji::count());

        $this->terbuka()->get('/hrd/pembayaran-gaji')->assertOk()->assertSee('Belum dipilih');
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'lain'])->assertSessionHasErrors('cara');
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'berkas'])->assertSessionHas('status');
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'berkas']);
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'rincian']);
        $this->assertSame('rincian', BayarGaji::cara());
        $log = LogAkses::where('kejadian', 'pengaturan')->orderBy('id')->pluck('keterangan');
        $this->assertCount(2, $log);   // simpan tanpa perubahan tak dicatat
        $this->assertStringContainsString('belum dipilih', $log[0]);

        // Setelan hanya untuk pemegang brankas: keuangan tak bisa mengubahnya.
        $this->actingAs($this->budi)->post('/hrd/pembayaran-gaji/cara', ['cara' => 'berkas'])->assertRedirect();
        $this->assertSame('rincian', BayarGaji::cara());
    }

    public function test_cara_rincian_serahkan_pilih_bayar_batal_bayar_dan_tarik(): void
    {
        $paket = $this->paketDisetujui();
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'rincian']);
        // Sebelum daftarnya diserahkan, keuangan tak melihat gaji siapa pun dan tak bisa memilih.
        $this->actingAs($this->budi)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertOk()->assertSee('Menunggu HRD menyerahkan daftar gaji')->assertDontSee('Pilih siapa yang dibayar');
        $this->pilih($paket, [$this->slip('K001')->id => 1000])->assertSessionHas('error', fn ($m) => str_contains($m, 'belum menyerahkan'));
        $this->buka();
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar")->assertOk()->assertSee('Serahkan ke keuangan');
        $this->serahkan($paket)->assertSessionHas('status');
        $this->assertSame(1, LogAkses::where('kejadian', 'unduh')->where('keterangan', 'like', 'Daftar gaji bersih%')->count());
        $this->actingAs($this->budi)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertOk()->assertSee('Pilih siapa yang dibayar')->assertSee(number_format($net = $paket->fresh()->daftar_bayar[$this->slip('K002')->id]['bersih'], 0, ',', '.'));
        $this->buka();
        $this->assertSame($this->net('K002'), $net);

        $p = $this->siapkanSemua($paket);
        $this->assertSame(['siap', 'rincian', 2, $this->bersih()], [$p->status, $p->cara, $p->jumlah_orang, $p->total]);
        $this->assertSame([$this->budi->id_pengguna, $this->ani->id_pengguna], [$p->dipilih_oleh, $p->disiapkan_oleh]);
        $this->assertSame('7123456789', collect($p->rincian)->firstWhere('kode', 'K001')['no_rekening']);   // tanda baca dibuang
        $this->assertSame('Siti Aminah', collect($p->rincian)->firstWhere('kode', 'K002')['atas_nama']);    // atas nama kosong → nama
        // Dua kali dipilih ditolak.
        $this->pilih($paket, [$this->slip('K001')->id => 1000])->assertSessionHas('error');

        // Keuangan melihat rincian per orang (cara A) tanpa brankas.
        $this->actingAs($this->budi)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertOk()->assertSee('Siti Aminah')->assertSee('7123456789')->assertSee('Catat pembayaran');

        // Yang menyerahkan daftarnya tak boleh mencatat pembayarannya.
        try {
            BayarGaji::bayar($p, $this->ani, '1.ZZ.5', '2026-01-28');
            $this->fail('Penyiap tak boleh mencatat pembayarannya sendiri.');
        } catch (AppException $e) {
            $this->assertSame(403, $e->status);
        }

        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$p->id}", ['kode_coa_bank' => '', 'tanggal' => '2026-01-28'])->assertSessionHasErrors('kode_coa_bank');
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$p->id}", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-01-28'])->assertSessionHas('status')->assertRedirect("/hrd/pembayaran-gaji/{$paket->id}");
        $p->refresh();
        $paket->refresh();
        $this->assertSame(['dibayar', 'dibayar', '1.ZZ.5'], [$p->status, $paket->status, $p->kode_coa_bank]);
        $entry = JournalEntry::findOrFail($p->journal_entry_id);
        $this->assertSame(['Penggajian', 'BG-2026-01'], [$entry->sumber_modul, $entry->referensi]);
        $baris = JournalLine::where('entry_id', $entry->id)->get()->keyBy('kode_coa');
        $this->assertEquals($p->total, (float) $baris['2.ZZ.1']->debet);
        $this->assertEquals($p->total, (float) $baris['1.ZZ.5']->kredit);
        $this->assertNull($paket->daftar_bayar);   // lunas → daftar gaji terbuka dihapus
        // Utang gaji lunas: kredit akrual = debet pembayaran.
        $this->assertEquals(0, (float) JournalLine::where('kode_coa', '2.ZZ.1')->sum('kredit') - (float) JournalLine::where('kode_coa', '2.ZZ.1')->sum('debet'));

        // Paket yang sudah dibayar tak bisa dibatalkan persetujuannya.
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batalkan", ['catatan' => 'x'])->assertSessionHas('error');

        // Batal bayar: jurnal dibalik, kembali siap / disetujui.
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$p->id}/batal", ['catatan' => 'Salah rekening sumber'])->assertSessionHas('status');
        $this->assertSame('void', $entry->fresh()->status);
        $p->refresh();
        $this->assertSame(['siap', null, 'disetujui'], [$p->status, $p->journal_entry_id, $paket->fresh()->status]);

        // HRD menarik pembayaran yang belum dicatat → rincian terbuka dihapus, boleh disiapkan ulang.
        $this->buka();
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/tarik")->assertSessionHas('status');
        $this->assertSame(['batal', null], [$p->fresh()->status, $p->fresh()->rincian]);
        $this->siapkanSemua($paket);
        $this->assertSame(1, PembayaranGaji::where('status', 'siap')->count());

        // Keuangan salah memilih: ia membatalkannya sendiri, dan gelombang yang batal tak lagi memuat rinciannya.
        $p = PembayaranGaji::where('status', 'siap')->firstOrFail();
        $this->actingAs($this->budi)->post("/hrd/pembayaran-gaji/{$paket->id}/gelombang/{$p->id}/batal")->assertSessionHas('status');
        $this->assertSame(['batal', null], [$p->fresh()->status, $p->fresh()->rincian]);

        // HRD menarik daftarnya: keuangan tak bisa memilih lagi.
        $this->buka();
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/tarik-daftar")->assertSessionHas('status');
        $this->assertNull($paket->fresh()->daftar_bayar);
        $this->pilih($paket, [$this->slip('K001')->id => 1000])->assertSessionHas('error');

        // Tanpa hak: ditolak.
        $tamu = User::create(['username' => 'tamu', 'nama' => 'Tamu', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif']);
        $this->actingAs($tamu)->post("/hrd/pembayaran-gaji/{$paket->id}/pilih", ['metode' => 'transfer', 'pilihan' => '{"1":1}'])->assertForbidden();
    }

    public function test_menu_pembayaran_gaji_dipakai_bersama_menurut_hak(): void
    {
        $paket = $this->paketDisetujui();
        $this->actingAs($this->budi)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertOk()->assertSee('Menunggu HRD memilih cara bayar gaji');
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'rincian']);
        $this->assertSame(1, BayarGaji::menungguHrd());
        $this->siapkanSemua($paket);
        $this->assertSame(0, BayarGaji::menungguHrd());

        // Admin yang juga anggota HRD: keduanya tampil.
        $this->terbuka()->get('/hrd/pembayaran-gaji')->assertOk()->assertSee('Cara bayar')->assertSee('Menunggu dibayar');
        // HRD saja dengan brankas terbuka: setelan cara bayar & penyiapan, bukan halaman pencatatan keuangan.
        $this->ani->forceFill(['is_admin' => false])->save();
        $this->terbuka()->get('/hrd/pembayaran-gaji')->assertOk()->assertSee('Cara bayar')->assertSee('Bagian HRD')->assertDontSee('Menunggu dibayar');
        $this->terbuka()->get("/hrd/pembayaran-gaji/{$paket->id}")->assertForbidden();

        // Keuangan dan admin: gelombang yang menunggu, tanpa brankas, tanpa bagian HRD dan tanpa nama orang di daftarnya.
        $admin = User::create(['username' => 'adm', 'nama' => 'Admin Uji', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);
        foreach ([$this->budi, $admin] as $u) {
            $this->flushSession();
            $this->actingAs($u)->get('/hrd/pembayaran-gaji')->assertOk()->assertSee('Menunggu dibayar')->assertSee('Gelombang 1')
                ->assertSee("/hrd/pembayaran-gaji/{$paket->id}#gelombang-", false)->assertDontSee('Riwayat perubahan cara bayar')
                ->assertDontSee("/hrd/penggajian/{$paket->id}/bayar", false)->assertDontSee('Siti Aminah')->assertDontSee('Buka brankas');
            $this->actingAs($u)->get("/hrd/penggajian/{$paket->id}/bayar")->assertRedirect('/hrd/brankas');
        }
        $this->actingAs($this->budi)->get("/hrd/persetujuan-gaji/{$paket->id}")->assertOk()->assertSee('1 gelombang menunggu dicatat')->assertDontSee('Siti Aminah');

        // HRD dengan brankas terkunci dialihkan membukanya; tanpa hak apa pun ditolak.
        $this->actingAs($this->ani)->get('/hrd/pembayaran-gaji')->assertRedirect('/hrd/brankas');
        $tamu = User::create(['username' => 'tamu', 'nama' => 'Tamu', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif']);
        $this->actingAs($tamu)->get('/hrd/pembayaran-gaji')->assertForbidden();
        $this->actingAs($tamu)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertForbidden();
    }

    public function test_cara_berkas_keuangan_memilih_persen_tanpa_melihat_gaji_dan_berkas_dijaga(): void
    {
        $paket = $this->paketDisetujui();
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'berkas']);
        $this->serahkan($paket)->assertSessionHas('error');   // daftar gaji hanya milik cara A
        [$a, $b] = [$this->slip('K001')->id, $this->slip('K002')->id];
        [$na, $nb] = [$this->net('K001'), $this->net('K002')];

        // Layar keuangan: nama dan persen, tanpa rupiah maupun rekening per orang.
        $this->actingAs($this->budi)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertOk()->assertSee('Siti Aminah')->assertSee('100%')
            ->assertDontSee(number_format($nb, 0, ',', '.'))->assertDontSee((string) $nb)->assertDontSee('7987654321');
        $this->pilih($paket, [$a => 101])->assertSessionHas('error');
        $this->pilih($paket, [$a => 33, $b => 100])->assertSessionHas('status');
        $p = PembayaranGaji::firstOrFail();
        $this->assertSame(['diminta', 2, 0, null, $this->budi->id_pengguna], [$p->status, $p->jumlah_orang, $p->total, $p->disiapkan_oleh, $p->dipilih_oleh]);
        $this->pilih($paket, [$a => 68])->assertSessionHas('error');   // sisanya tinggal 67%
        // Belum disiapkan HRD: tak bisa dicatat.
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$p->id}", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-01-28'])->assertSessionHas('error');
        $this->assertSame(1, BayarGaji::menungguHrd());

        // HRD melihat nominalnya lalu menyiapkan; bagian terakhir mengambil seluruh sisa sehingga tak ada rupiah tertinggal.
        $this->buka();
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar")->assertOk()->assertSee('Menunggu HRD')->assertSee('33%')->assertSee(number_format((int) round($na * 0.33), 0, ',', '.'));
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/penuhi")->assertSessionHas('status');
        $this->assertSame((int) round($na * 0.33) + $nb, $p->fresh()->total);
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/penuhi")->assertSessionHas('error');
        $this->pilih($paket, [$a => 67])->assertSessionHas('status');
        $g2 = PembayaranGaji::latest('id')->first();
        $this->buka();
        $g2 = BayarGaji::penuhi($g2, $this->ani);
        $this->assertSame($this->bersih(), $p->fresh()->total + $g2->total);
        $this->assertSame(0, (int) BayarGaji::posisi($paket)->sum('sisa'));

        // Ditolak HRD → namanya bisa dipilih lagi; lalu semuanya dalam satu gelombang.
        BayarGaji::tarik($g2, $this->ani);
        BayarGaji::tarik($p->fresh(), $this->ani);
        $p = $this->siapkanSemua($paket);
        $this->assertNull($p->rincian);
        $this->assertSame(64, strlen($p->sidik));
        $this->assertSame($this->bersih(), $p->total);
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}")->assertOk()->assertSee('Buka pembayaran')->assertSee('menunggu dicatat keuangan');
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar")->assertOk()->assertSee('Siap dibayar')->assertSee('Unduh berkas transfer (CSV)')->assertSee('Tarik pembayaran');
        $this->terbuka()->get('/hrd/pembayaran-gaji')->assertOk()->assertSee('Januari 2026')->assertSee('Menunggu dibayar');

        $this->actingAs($this->budi)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertOk()
            ->assertSee(number_format($p->total, 0, ',', '.'))->assertDontSee(number_format($nb, 0, ',', '.'))->assertDontSee('7987654321');
        $this->actingAs($this->budi)->get("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$p->id}/rincian")->assertNotFound();

        $this->buka();
        $res = $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/berkas")->assertOk();
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $isi = $res->getContent();
        $this->assertStringStartsWith('No,Nama,Bank,"No Rekening","Atas Nama",Nominal,Keterangan', $isi);
        $this->assertStringContainsString('2,"Siti Aminah",BSI,7987654321,"Siti Aminah",', $isi);
        $this->assertStringContainsString('"Gaji Januari 2026"', $isi);
        $this->assertSame(1, LogAkses::where('kejadian', 'unduh')->where('keterangan', 'like', 'Berkas transfer gaji%')->count());

        // Rekening berubah sesudah disiapkan → berkas ditolak, harus disiapkan ulang.
        $this->buka();
        KaryawanRahasia::find('K002')->update(['no_rekening' => '7000000001']);
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/berkas")->assertSessionHas('error');

        // Berkas hanya dari balik brankas (di test ini sesi bersama: permintaan Budi mengosongkan separuh kunci Ani).
        $this->actingAs($this->budi)->get("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/berkas")->assertRedirect()->assertDontSee('7000000001');
    }

    public function test_rekening_belum_lengkap_ditolak_dan_batalkan_persetujuan_menarik_pembayaran(): void
    {
        KaryawanRahasia::find('K002')->update(['no_rekening' => null]);
        $paket = $this->paketDisetujui();
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'rincian']);
        $this->serahkan($paket)->assertSessionHas('status');
        $b = $this->slip('K002')->id;
        $this->pilih($paket, [$b => 1000])->assertSessionHas('error', fn ($m) => str_contains($m, 'Siti Aminah'));
        $this->assertSame(0, PembayaranGaji::count());

        // Rekening dilengkapi: HRD diingatkan memperbarui daftarnya.
        $this->buka();
        KaryawanRahasia::find('K002')->update(['no_rekening' => '7987654321']);
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar")->assertOk()->assertSee('Perbarui daftar');
        $this->serahkan($paket)->assertSessionHas('status');
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar")->assertOk()->assertDontSee('Perbarui daftar');
        $this->pilih($paket, [$b => 1000])->assertSessionHas('status');
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batalkan", ['catatan' => 'Salah PTKP'])->assertSessionHas('status');
        $this->assertSame('draf', $paket->fresh()->status);
        $this->assertSame(['batal', null], [PembayaranGaji::first()->status, PembayaranGaji::first()->rincian]);
        $this->assertNull($paket->fresh()->daftar_bayar);
    }

    // ── Tahap D: bertahap ────────────────────────────────────────────────

    private function slip(string $kode): SlipGaji
    {
        return SlipGaji::where('kode_karyawan', $kode)->firstOrFail();
    }

    private function net(string $kode): int
    {
        return (int) $this->slip($kode)->dataRincian()['bersih'];
    }

    /** Status terbuka satu karyawan, dibaca dengan brankas TERKUNCI. */
    private function statusBayar(PaketGaji $paket, string $kode): string
    {
        return BayarGaji::statusOrang($paket)[$this->slip($kode)->id]['status'];
    }

    public function test_bertahap_didahulukan_dicicil_sampai_lunas_dan_jurnalnya_cocok(): void
    {
        $paket = $this->paketDisetujui();
        BayarGaji::aturCara('rincian', $this->ani);
        [$a, $b] = [$this->slip('K001')->id, $this->slip('K002')->id];
        [$na, $nb] = [$this->net('K001'), $this->net('K002')];

        // Gelombang 1: K001 separuh. Gelombang 2: sisa K001 + K002 penuh.
        $separuh = intdiv($na, 2);
        $this->serahkan($paket);
        $this->pilih($paket, [$a => (string) $separuh])->assertSessionHas('status');
        $g1 = PembayaranGaji::firstOrFail();
        $this->assertSame([1, 1, $separuh], [$g1->gelombang, $g1->jumlah_orang, $g1->total]);
        // Yang sudah disiapkan ikut mengurangi sisa: melebihi sisa ditolak.
        $this->pilih($paket, [$a => $na - $separuh + 1])->assertSessionHas('error', fn ($m) => str_contains($m, 'Ahmad Fauzi'));
        $g2 = BayarGaji::pilih($paket, $this->budi, [$a => $na - $separuh, $b => $nb]);
        $this->assertSame([2, 2, $na - $separuh + $nb], [$g2->gelombang, $g2->jumlah_orang, $g2->total]);

        // Gelombang 2 dibayar LEBIH DULU: K002 lunas, K001 belum (gelombang 1 masih menunggu).
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$g2->id}", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-01-27'])->assertSessionHas('status');
        $this->assertSame(['sebagian', 'sebagian', 'lunas'], [$paket->fresh()->status, $this->statusBayar($paket, 'K001'), $this->statusBayar($paket, 'K002')]);
        $this->assertSame('BG-2026-01-2', JournalEntry::find($g2->fresh()->journal_entry_id)->referensi);
        $this->assertSame([$separuh, $separuh], [BayarGaji::ringkasan($paket->fresh())['sisa'], BayarGaji::sisaUtangJurnal($paket->fresh())]);
        $this->actingAs($this->budi)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertOk()->assertSee('Cocok: sisa Utang Gaji')->assertSee('Pilih siapa yang dibayar')->assertSee('Dibayar sebagian');
        // Persetujuan tak bisa dibatalkan selama ada gelombang yang dibayar.
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batalkan", ['catatan' => 'x'])->assertSessionHas('error', fn ($m) => str_contains($m, 'Batalkan dulu semua pembayarannya'));

        // Slip menampilkan yang sudah dibayar dan sisanya; layar & laporan tetap terbuka saat status sebagian.
        $this->buka();
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/slip/{$a}")->assertOk()->assertSee('Dibayar 27/01/2026')->assertSee('Sisa belum dibayar');
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/cetak?slip={$a}")->assertOk()->assertSee('Sisa yang belum dibayar')->assertDontSee('DRAF');
        $posisi = BayarGaji::posisi($paket)[$a];
        $this->assertSame([$na - $separuh, $separuh, 0, 'sebagian'], [$posisi['dibayar'], $posisi['disiapkan'], $posisi['sisa'], $posisi['status']]);

        // Gelombang 1 ditarik: sisa K001 terbuka lagi dan ia tetap "sebagian" walau gelombang 2 tadinya melunasi.
        BayarGaji::tarik($g1->fresh(), $this->ani);
        $this->assertSame('sebagian', $this->statusBayar($paket, 'K001'));
        $this->assertSame($separuh, BayarGaji::posisi($paket)[$a]['sisa']);
        $g3 = BayarGaji::pilih($paket, $this->budi, [$a => $separuh]);
        $this->assertSame([3, 1, $separuh], [$g3->gelombang, $g3->jumlah_orang, $g3->total]);
        BayarGaji::bayar($g3, $this->budi, '1.ZZ.5', '2026-01-30');
        $this->assertSame(['dibayar', 'lunas', 0], [$paket->fresh()->status, $this->statusBayar($paket, 'K001'), BayarGaji::sisaUtangJurnal($paket->fresh())]);

        // Batal bayar satu gelombang: kembali sebagian, sisa utang muncul lagi.
        BayarGaji::batalBayar($g2->fresh(), $this->budi, 'Salah tanggal');
        $this->assertSame(['sebagian', 'belum'], [$paket->fresh()->status, $this->statusBayar($paket, 'K002')]);
        $this->assertSame(BayarGaji::ringkasan($paket->fresh())['sisa'], BayarGaji::sisaUtangJurnal($paket->fresh()));
    }

    public function test_gaji_tunai_dari_kas_dengan_tanda_terima(): void
    {
        KaryawanRahasia::find('K002')->update(['no_rekening' => null]);
        CoaDetail::create(['kode_coa' => '1.ZZ.1', 'nama_coa' => 'Kas Gaji', 'kode_grup' => 'ZZ', 'jenis_saldo' => 'debet']);
        BankAccount::create(['kode_coa' => '1.ZZ.1', 'nama_rekening' => 'Kas Yayasan', 'jenis_rekening' => 'tunai', 'status' => 'aktif']);
        $paket = $this->paketDisetujui();
        BayarGaji::aturCara('berkas', $this->ani);
        $b = $this->slip('K002')->id;

        // Rekening kosong menghalangi transfer, tidak menghalangi tunai.
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar")->assertOk()->assertSee('rekening belum lengkap, hanya bisa tunai');
        $this->pilih($paket, [$b => 100])->assertSessionHas('status');
        $t = PembayaranGaji::firstOrFail();
        $this->buka();
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/{$t->id}/penuhi")->assertSessionHas('error', fn ($m) => str_contains($m, 'Siti Aminah'));
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/{$t->id}/tarik")->assertSessionHas('status');
        $this->pilih($paket, [$b => 100], 'tunai')->assertSessionHas('status');
        $p = PembayaranGaji::latest('id')->firstOrFail();
        $this->buka();
        $p = BayarGaji::penuhi($p, $this->ani);
        // Nominal per orang cara B tersimpan terenkripsi, tak ada yang terbuka.
        $o = \DB::table('hrd_pembayaran_gaji_orang')->where('id_pembayaran', $p->id)->first();
        $this->assertStringNotContainsString((string) $p->total, (string) $o->nominal);
        $this->assertNull($o->nominal_terbuka);
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/tanda-terima")->assertOk()->assertSee('TANDA TERIMA GAJI TUNAI')->assertSee('Siti Aminah')
            ->assertSee(number_format($p->total, 0, ',', '.'))->assertDontSee('Ahmad Fauzi');
        $this->assertSame(1, LogAkses::where('keterangan', 'like', 'Tanda terima gaji%')->count());
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar/{$p->id}/berkas")->assertSessionHas('error');

        // Cara berkas: keuangan tak bisa membuka tanda terimanya, dan hanya boleh memakai kas.
        $this->actingAs($this->budi)->get("/hrd/pembayaran-gaji/{$paket->id}")->assertOk()->assertSee('Kas Yayasan')->assertDontSee('Rekening Gaji');
        $this->actingAs($this->budi)->get("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$p->id}/tanda-terima")->assertNotFound();
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$p->id}", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-01-28'])->assertSessionHas('error');
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar/{$p->id}", ['kode_coa_bank' => '1.ZZ.1', 'tanggal' => '2026-01-28'])->assertSessionHas('status');
        $this->assertEquals($p->total, (float) JournalLine::where('kode_coa', '1.ZZ.1')->sum('kredit'));
        $this->assertSame('sebagian', $paket->fresh()->status);
    }

    public function test_isian_keliru_ditolak_dan_pembayaran_lama_tanpa_nominal_terbaca_penuh(): void
    {
        $paket = $this->paketDisetujui();
        BayarGaji::aturCara('rincian', $this->ani);
        $a = $this->slip('K001')->id;
        $this->serahkan($paket);
        $url = "/hrd/pembayaran-gaji/{$paket->id}/pilih";
        foreach (['{}', '[]', '{"999999":1000}', '{"'.$a.'":0}', '{"'.$a.'":"-5"}', '{"'.$a.'":[1]}'] as $isi) {
            $this->actingAs($this->budi)->post($url, ['metode' => 'transfer', 'pilihan' => $isi])->assertSessionHas('error');
        }
        $this->actingAs($this->budi)->post($url, ['metode' => 'cek', 'pilihan' => json_encode([$a => 1000])])->assertSessionHasErrors('metode');
        $this->assertSame(0, PembayaranGaji::count());

        // Pembayaran sebelum ada gelombang: baris orangnya dibuat migrasi tanpa nominal.
        $p = $this->siapkanSemua($paket);
        $p->orang()->update(['nominal' => null, 'nominal_terbuka' => null]);
        BayarGaji::bayar($p, $this->budi, '1.ZZ.5', '2026-01-28');
        $posisi = BayarGaji::posisi($paket);
        $this->assertSame([$this->bersih(), 0], [$posisi->sum('dibayar'), $posisi->sum('sisa')]);
        $this->assertSame(['dibayar', 'lunas'], [$paket->fresh()->status, $this->statusBayar($paket, 'K001')]);
        // Gelombang milik paket lain tak bisa dibuka lewat alamat paket ini.
        $this->terbuka()->post('/hrd/penggajian/'.($paket->id + 1)."/bayar/{$p->id}/tarik")->assertNotFound();
    }

    public function test_berganti_cara_di_tengah_jalan_tidak_membuka_gaji_dan_tidak_membayar_dua_kali(): void
    {
        $paket = $this->paketDisetujui();
        BayarGaji::aturCara('rincian', $this->ani);
        [$a, $b] = [$this->slip('K001')->id, $this->slip('K002')->id];
        $na = $this->net('K001');
        $this->serahkan($paket);
        $this->pilih($paket, [$a => 1000000])->assertSessionHas('status');

        // A → B: daftar yang sudah diserahkan ditarik; separuh gaji tetap dihitung dari gaji bersih.
        $this->buka();
        BayarGaji::aturCara('berkas', $this->ani);
        $this->assertNull($paket->fresh()->daftar_bayar);
        $this->pilih($paket, [$a => 50])->assertSessionHas('status');
        $diminta = PembayaranGaji::latest('id')->first();

        // B → A selagi permintaannya masih menunggu, lalu HRD memenuhinya: sisa yang dilihat keuangan ikut berkurang.
        $this->buka();
        BayarGaji::aturCara('rincian', $this->ani);
        BayarGaji::serahkan($paket->fresh(), $this->ani);
        $p = BayarGaji::penuhi($diminta, $this->ani);
        $this->assertSame((int) round($na / 2), $p->total);
        $sisa = $na - 1000000 - $p->total;
        $this->assertSame($sisa, BayarGaji::pilihan($paket->fresh())['orang'][$a]['sisa']);
        $this->pilih($paket, [$a => $sisa + 1])->assertSessionHas('error');
        $this->pilih($paket, [$a => $sisa, $b => 1])->assertSessionHas('status');
    }
}
