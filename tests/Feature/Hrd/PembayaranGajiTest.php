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

    private function bersih(): int
    {
        return (int) SlipGaji::all()->sum(fn ($s) => $s->dataRincian()['bersih']);
    }

    public function test_cara_bayar_wajib_dipilih_dan_perubahannya_dicatat(): void
    {
        $paket = $this->paketDisetujui();
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/siapkan")->assertSessionHas('error');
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

    public function test_cara_rincian_siapkan_bayar_batal_bayar_dan_tarik(): void
    {
        $paket = $this->paketDisetujui();
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'rincian']);
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/siapkan")->assertSessionHas('status');
        $p = PembayaranGaji::firstOrFail();
        $this->assertSame(['siap', 'rincian', 2, $this->bersih()], [$p->status, $p->cara, $p->jumlah_orang, $p->total]);
        $this->assertSame('7123456789', collect($p->rincian)->firstWhere('kode', 'K001')['no_rekening']);   // tanda baca dibuang
        $this->assertSame('Siti Aminah', collect($p->rincian)->firstWhere('kode', 'K002')['atas_nama']);    // atas nama kosong → nama
        // Dua kali disiapkan ditolak.
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/siapkan")->assertSessionHas('error');

        // Keuangan melihat rincian per orang (cara A) tanpa brankas.
        $this->actingAs($this->budi)->get("/hrd/persetujuan-gaji/{$paket->id}")->assertOk()->assertSee('Siti Aminah')->assertSee('7123456789')->assertSee('Catat pembayaran');

        // Penyiap tak boleh mencatat sendiri.
        try {
            BayarGaji::bayar($p, $this->ani, '1.ZZ.5', '2026-01-28');
            $this->fail('Penyiap tak boleh mencatat pembayarannya sendiri.');
        } catch (AppException $e) {
            $this->assertSame(403, $e->status);
        }

        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar", ['kode_coa_bank' => '', 'tanggal' => '2026-01-28'])->assertSessionHasErrors('kode_coa_bank');
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/bayar", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-01-28'])->assertSessionHas('status');
        $p->refresh();
        $paket->refresh();
        $this->assertSame(['dibayar', 'dibayar', '1.ZZ.5'], [$p->status, $paket->status, $p->kode_coa_bank]);
        $entry = JournalEntry::findOrFail($p->journal_entry_id);
        $this->assertSame(['Penggajian', 'BG-2026-01'], [$entry->sumber_modul, $entry->referensi]);
        $baris = JournalLine::where('entry_id', $entry->id)->get()->keyBy('kode_coa');
        $this->assertEquals($p->total, (float) $baris['2.ZZ.1']->debet);
        $this->assertEquals($p->total, (float) $baris['1.ZZ.5']->kredit);
        // Utang gaji lunas: kredit akrual = debet pembayaran.
        $this->assertEquals(0, (float) JournalLine::where('kode_coa', '2.ZZ.1')->sum('kredit') - (float) JournalLine::where('kode_coa', '2.ZZ.1')->sum('debet'));

        // Paket yang sudah dibayar tak bisa dibatalkan persetujuannya.
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batalkan", ['catatan' => 'x'])->assertSessionHas('error');

        // Batal bayar: jurnal dibalik, kembali siap / disetujui.
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batal-bayar", ['catatan' => 'Salah rekening sumber'])->assertSessionHas('status');
        $this->assertSame('void', $entry->fresh()->status);
        $p->refresh();
        $this->assertSame(['siap', null, 'disetujui'], [$p->status, $p->journal_entry_id, $paket->fresh()->status]);

        // HRD menarik pembayaran yang belum dicatat → rincian terbuka dihapus, boleh disiapkan ulang.
        $this->buka();
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/tarik")->assertSessionHas('status');
        $this->assertSame(['batal', null], [$p->fresh()->status, $p->fresh()->rincian]);
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/siapkan")->assertSessionHas('status');
        $this->assertSame(1, PembayaranGaji::where('status', 'siap')->count());
    }

    public function test_cara_berkas_keuangan_hanya_melihat_total_dan_berkas_dijaga(): void
    {
        $paket = $this->paketDisetujui();
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'berkas']);
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/siapkan")->assertSessionHas('status');
        $p = PembayaranGaji::firstOrFail();
        $this->assertNull($p->rincian);
        $this->assertSame(64, strlen($p->sidik));
        $this->assertSame($this->bersih(), $p->total);
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}")->assertOk()->assertSee('Siap dibayar')->assertSee('Unduh berkas transfer (CSV)')->assertSee('Tarik pembayaran');
        $this->terbuka()->get('/hrd/pembayaran-gaji')->assertOk()->assertSee('Januari 2026')->assertSee('B — berkas');

        $this->actingAs($this->budi)->get("/hrd/persetujuan-gaji/{$paket->id}")->assertOk()
            ->assertSee(number_format($p->total, 0, ',', '.'))->assertDontSee('Siti Aminah')->assertDontSee('7987654321');
        $this->actingAs($this->budi)->get("/hrd/persetujuan-gaji/{$paket->id}/rincian-bayar")->assertNotFound();

        $this->buka();
        $res = $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar/berkas")->assertOk();
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $isi = $res->getContent();
        $this->assertStringStartsWith('No,Nama,Bank,"No Rekening","Atas Nama",Nominal,Keterangan', $isi);
        $this->assertStringContainsString('2,"Siti Aminah",BSI,7987654321,"Siti Aminah",', $isi);
        $this->assertStringContainsString('"Gaji Januari 2026"', $isi);
        $this->assertSame(1, LogAkses::where('kejadian', 'unduh')->where('keterangan', 'like', 'Berkas transfer gaji%')->count());

        // Rekening berubah sesudah disiapkan → berkas ditolak, harus disiapkan ulang.
        $this->buka();
        KaryawanRahasia::find('K002')->update(['no_rekening' => '7000000001']);
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/bayar/berkas")->assertSessionHas('error');

        // Berkas hanya dari balik brankas (di test ini sesi bersama: permintaan Budi mengosongkan separuh kunci Ani).
        $this->actingAs($this->budi)->get("/hrd/penggajian/{$paket->id}/bayar/berkas")->assertRedirect()->assertDontSee('7000000001');
    }

    public function test_rekening_belum_lengkap_ditolak_dan_batalkan_persetujuan_menarik_pembayaran(): void
    {
        KaryawanRahasia::find('K002')->update(['no_rekening' => null]);
        $paket = $this->paketDisetujui();
        $this->terbuka()->post('/hrd/pembayaran-gaji/cara', ['cara' => 'rincian']);
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/bayar/siapkan")->assertSessionHas('error', fn ($m) => str_contains($m, 'Siti Aminah'));
        $this->assertSame(0, PembayaranGaji::count());

        KaryawanRahasia::find('K002')->update(['no_rekening' => '7987654321']);
        BayarGaji::siapkan($paket->fresh(), $this->ani);
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batalkan", ['catatan' => 'Salah PTKP'])->assertSessionHas('status');
        $this->assertSame('draf', $paket->fresh()->status);
        $this->assertSame(['batal', null], [PembayaranGaji::first()->status, PembayaranGaji::first()->rincian]);
    }
}
