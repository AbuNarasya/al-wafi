<?php

namespace Tests\Feature\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Hrd\Daycare;
use App\Models\Hrd\DaycareBulan;
use App\Models\Hrd\JenisPiutang;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PenundaanPotongan;
use App\Models\Hrd\SlipGaji;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\PinjamanKaryawan;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\JurnalGaji;
use App\Services\Hrd\Penggajian;
use App\Services\Hrd\TundaPotongan;
use App\Services\Modules\PinjamanKaryawanService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Satu aturan potong gaji (27 Des 2026): berapa kali & mulai kapan, penundaan memundurkan, piutang lain, jurnal otomatis. */
class PotongGajiTest extends TestCase
{
    use RefreshDatabase;

    private User $ani;

    private User $budi;

    private User $ahmad;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-01-10 09:00:00');
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->ani = $this->pengguna('ani', ['hrd-gaji', 'hrd-penundaan', 'pinjaman-karyawan', 'hrd-piutang']);
        $this->budi = $this->pengguna('budi', ['hrd-persetujuan-gaji', 'hrd-penundaan']);
        $this->ahmad = $this->pengguna('ahmad', []);
        HakAksesModul::create(['id_pengguna' => $this->ahmad->id_pengguna, 'kode_modul' => 'hrd-penundaan', 'lihat' => true, 'buat' => true, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $this->cookie = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => 'sandi-brankas-ani', 'sandi_confirmation' => 'sandi-brankas-ani', 'paham' => '1'])
            ->getCookie(BrankasHrd::COOKIE)->getValue();

        CoaGroup::create(['kode_grup' => 'ZZ', 'nama_grup' => 'Uji Gaji']);
        foreach (['5.ZZ.1' => 'Beban Gaji', '5.ZZ.9' => 'Beban BPJS', '2.ZZ.1' => 'Utang Gaji', '2.ZZ.2' => 'Utang PPh 21', '2.ZZ.3' => 'Utang BPJS', '2.ZZ.4' => 'Utang Lain',
            '4.ZZ.1' => 'Penjualan Seragam', '4.ZZ.2' => 'Pendapatan Daycare', '1.ZZ.1' => 'Piutang Karyawan', '1.ZZ.2' => 'Piutang Seragam', '1.ZZ.9' => 'Kas'] as $kode => $nama) {
            CoaDetail::create(['kode_coa' => $kode, 'nama_coa' => $nama, 'kode_grup' => 'ZZ', 'jenis_saldo' => in_array($kode[0], ['2', '4'], true) ? 'kredit' : 'debet']);
        }
        BankAccount::create(['kode_coa' => '1.ZZ.9', 'nama_rekening' => 'Kas Besar', 'jenis_rekening' => 'tunai', 'status' => 'aktif']);
        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad Fauzi', 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01', 'id_pengguna' => $this->ahmad->id_pengguna]);
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '8000000'], null, $this->ani);
    }

    private function pengguna(string $nama, array $modul): User
    {
        $u = User::create(['username' => $nama, 'nama' => ucfirst($nama), 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        foreach ($modul as $m) {
            HakAksesModul::create(['id_pengguna' => $u->id_pengguna, 'kode_modul' => $m, 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        }

        return $u;
    }

    private function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    private function petakan(): void
    {
        $this->actingAs($this->budi)->post('/hrd/akun-penggajian', [
            'akun' => ['utang_gaji' => '2.ZZ.1', 'utang_pph21' => '2.ZZ.2', 'utang_bpjs' => '2.ZZ.3', 'beban_bpjs' => '5.ZZ.9', 'pendapatan_daycare' => '4.ZZ.2'],
            'komponen' => KomponenGaji::pluck('jenis', 'kode')->map(fn ($j) => $j === 'potongan' ? '2.ZZ.4' : '5.ZZ.1')->all(),
        ])->assertSessionHas('status');
        $this->terbuka()->get('/hrd/penggajian')->assertOk();
    }

    private function pinjaman(int $kali = 6, string $mulai = '2026-01', int $pokok = 3000000): PinjamanKaryawan
    {
        return app(PinjamanKaryawanService::class)->create(['kode_karyawan' => 'K001', 'tanggal' => '2026-01-05', 'pokok' => (string) $pokok, 'kode_coa_piutang' => '1.ZZ.1',
            'cara_bayar' => 'potong_gaji', 'kali_potong' => $kali, 'mulai_potong' => $mulai], $this->ani->id_pengguna);
    }

    private function cicilan(PaketGaji $p): array
    {
        return SlipGaji::where('id_paket', $p->id)->firstOrFail()->dataRincian()['cicilan'];
    }

    private function proses(string $bulan): PaketGaji
    {
        return JurnalGaji::setujui(JurnalGaji::ajukan(Penggajian::buatPaket($bulan, $this->ani), $this->ani), $this->budi);
    }

    private function ditolak(callable $f, string $pesan): void
    {
        try {
            $f();
        } catch (AppException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());

            return;
        }
        $this->fail("Seharusnya ditolak: {$pesan}");
    }

    public function test_dipotong_berturut_turut_sampai_lunas_mulai_bulannya(): void
    {
        $this->petakan();
        $p = $this->pinjaman(kali: 3, mulai: '2026-02', pokok: 1000000);
        $this->assertSame([], $this->cicilan($this->proses('2026-01')));
        foreach ([['2026-02', 333334, 1], ['2026-03', 333334, 2], ['2026-04', 333332, 3]] as [$bulan, $nominal, $ke]) {
            $c = $this->cicilan($paket = $this->proses($bulan))[0];
            $this->assertSame([$nominal, $ke, 3], [$c['nominal'], $c['ke'], $c['kali']], $bulan);
            $this->assertEquals($nominal, JournalLine::where('entry_id', $paket->journal_entry_id)->where('kode_coa', '1.ZZ.1')->sum('kredit'));
        }
        $this->assertSame('lunas', $p->fresh()->status);
        $this->assertSame([], $this->cicilan(Penggajian::buatPaket('2026-05', $this->ani)));
    }

    public function test_penundaan_disetujui_memundurkan_tanpa_menumpuk(): void
    {
        $this->petakan();
        $p = $this->pinjaman(kali: 2, pokok: 1000000);
        $kunci = "pinjaman-{$p->id}";
        $this->actingAs($this->ahmad)->get('/hrd/penundaan')->assertOk()->assertSee('Rp 500.000 per gajian')->assertDontSee('Setujui');
        $this->actingAs($this->ahmad)->post('/hrd/penundaan', ['kunci' => $kunci, 'bulan' => '2026-01', 'alasan' => 'Anak sakit'])->assertSessionHas('status');
        $this->actingAs($this->ahmad)->post('/hrd/penundaan', ['kunci' => $kunci, 'bulan' => '2026-01', 'alasan' => 'Lagi'])->assertSessionHas('error');
        $t = PenundaanPotongan::sole();

        $this->terbuka()->get('/hrd/penggajian');
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $this->assertSame(500000, $this->cicilan($jan)[0]['nominal']);   // belum diputus = belum berlaku
        $this->ditolak(fn () => JurnalGaji::ajukan($jan, $this->ani), 'belum diputus');

        $this->actingAs($this->ahmad)->post("/hrd/penundaan/{$t->id}/putuskan", ['putusan' => 'setuju'])->assertForbidden();
        $this->actingAs($this->budi)->get('/hrd/penundaan')->assertOk()->assertSee('Ahmad Fauzi')->assertSee('Setujui');
        $this->actingAs($this->budi)->post("/hrd/penundaan/{$t->id}/putuskan", ['putusan' => 'tolak'])->assertSessionHas('error');
        $this->actingAs($this->budi)->post("/hrd/penundaan/{$t->id}/putuskan", ['putusan' => 'setuju'])->assertSessionHas('status');

        $this->terbuka()->get('/hrd/penggajian');
        $jan = JurnalGaji::setujui(JurnalGaji::ajukan($jan->fresh(), $this->ani), $this->budi);
        $c = $this->cicilan($jan)[0];
        $this->assertSame([0, true], [$c['nominal'], $c['ditunda']]);
        $this->ditolak(fn () => TundaPotongan::batalkan($t->fresh(), $this->budi), 'sudah diajukan');
        $this->ditolak(fn () => TundaPotongan::ajukan($kunci, '2026-01', 'x', $this->ani), 'sudah diajukan');
        foreach (['2026-02' => 1, '2026-03' => 2] as $bulan => $ke) {
            $c = $this->cicilan($this->proses($bulan))[0];
            $this->assertSame([500000, $ke], [$c['nominal'], $c['ke']]);
        }
        $this->assertSame('lunas', $p->fresh()->status);
    }

    public function test_penundaan_tak_bisa_diputus_pengaju_dan_karyawan_tak_menyentuh_milik_orang(): void
    {
        $milikAhmad = $this->pinjaman();
        Karyawan::create(['kode' => 'K002', 'nama' => 'Orang Lain', 'status' => 'aktif', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01']);
        $lain = $this->pinjaman();
        $lain->update(['kode_karyawan' => 'K002']);
        $this->ditolak(fn () => TundaPotongan::ajukan("pinjaman-{$lain->id}", '2026-01', 'x', $this->ahmad), 'tidak ditemukan');
        $this->actingAs($this->ahmad)->get('/hrd/penundaan')->assertDontSee('Orang Lain')->assertDontSee($lain->nomor);
        $t = TundaPotongan::ajukan("pinjaman-{$milikAhmad->id}", '2026-02', 'diminta lisan', $this->ani);
        $this->ditolak(fn () => TundaPotongan::putuskan($t, true, null, $this->ani), 'petugas HRD lain');
        TundaPotongan::putuskan($t, false, 'Sudah dua kali', $this->budi);
        $this->assertSame(['ditolak', 'Sudah dua kali'], [$t->fresh()->status, $t->fresh()->catatan_putusan]);
    }

    public function test_tunai_tak_masuk_slip_dan_ganti_cara_membagi_sisanya(): void
    {
        $svc = app(PinjamanKaryawanService::class);
        $isi = ['kode_karyawan' => 'K001', 'tanggal' => '2026-01-05', 'pokok' => '1200000', 'kode_coa_piutang' => '1.ZZ.1', 'posting_pencairan' => '0'];
        // Penanda dropdown berpencarian hanya ada di halaman modul HRD.
        $this->actingAs($this->ani)->get('/pinjaman-karyawan/buat')->assertOk()->assertSee('Berapa kali potong gaji')->assertSee('data-cari-dropdown', false);
        $this->actingAs($this->ani)->get('/beranda')->assertOk()->assertDontSee('data-cari-dropdown', false);
        $this->actingAs($this->ani)->post('/pinjaman-karyawan', $isi + ['cara_bayar' => 'potong_gaji'])->assertSessionHasErrors(['kali_potong', 'mulai_potong']);
        $this->actingAs($this->ani)->post('/pinjaman-karyawan', $isi + ['cara_bayar' => 'tunai', 'termin' => [['nominal' => '1200000', 'jatuh_tempo' => '2026-01-20']]])->assertSessionHasNoErrors();
        $p = PinjamanKaryawan::sole();
        $this->terbuka()->get('/hrd/penggajian');
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $this->assertSame([], $this->cicilan($jan));

        $svc->bayar($p->id, ['tanggal' => '2026-01-08', 'nominal' => '200000', 'cara' => 'tunai', 'kode_rekening' => '1.ZZ.9'], $this->ani->id_pengguna);
        $this->ditolak(fn () => $svc->bayar($p->id, ['tanggal' => '2026-01-08', 'nominal' => '1', 'cara' => 'potong_gaji', 'kode_coa_lawan' => '5.ZZ.1'], $this->ani->id_pengguna), 'otomatis');
        $this->actingAs($this->ani)->post("/pinjaman-karyawan/{$p->id}/cara", ['cara_bayar' => 'potong_gaji', 'kali_potong' => '4', 'mulai_potong' => '2026-01'])->assertSessionHas('status');
        $this->assertSame(0, $p->termin()->count());
        $this->terbuka()->get('/hrd/penggajian');
        Penggajian::hitungUlang($jan);
        $c = $this->cicilan($jan)[0];
        $this->assertSame([250000, 1, 4], [$c['nominal'], $c['ke'], $c['kali']]);
        $this->actingAs($this->ani)->get("/pinjaman-karyawan/{$p->id}")->assertOk()->assertSee('Potong gaji 4 kali')->assertDontSee('Akun Beban Gaji');
    }

    public function test_piutang_lain_dijurnal_dipotong_dan_bisa_dibatalkan(): void
    {
        $this->petakan();
        $this->actingAs($this->ani)->get('/hrd/piutang/jenis')->assertForbidden();
        $jenis = ['nama' => 'Seragam', 'kode_coa_piutang' => '1.ZZ.2', 'kode_coa_lawan' => '4.ZZ.1', 'aktif' => '1'];
        $this->actingAs($this->budi)->post('/hrd/piutang/jenis', ['kode_coa_piutang' => '1.ZZ.9'] + $jenis)->assertSessionHasErrors('kode_coa_piutang');
        $this->actingAs($this->budi)->post('/hrd/piutang/jenis', $jenis)->assertSessionHas('status');
        $this->actingAs($this->budi)->get('/hrd/piutang/jenis')->assertOk()->assertSee('Piutang Seragam');
        $isi = ['kode_karyawan' => 'K001', 'id_jenis_piutang' => JenisPiutang::value('id'), 'tanggal' => '2026-01-06', 'pokok' => '400000', 'posting_pencairan' => '1',
            'cara_bayar' => 'potong_gaji', 'kali_potong' => '2', 'mulai_potong' => '2026-01'];
        $this->actingAs($this->ani)->get('/hrd/piutang/buat')->assertOk()->assertSee('Seragam');
        $this->actingAs($this->ani)->post('/hrd/piutang', $isi)->assertSessionHasNoErrors();
        $p = PinjamanKaryawan::sole();
        $this->assertStringStartsWith('PTK-', $p->nomor);
        $this->assertSame(['1.ZZ.2' => 400000.0, '4.ZZ.1' => -400000.0], JournalLine::orderBy('kode_coa')->get()->mapWithKeys(fn ($l) => [$l->kode_coa => (float) $l->debet - (float) $l->kredit])->all());

        // Dua layar, dua hak: dokumennya tak terbuka lewat alamat yang lain.
        $this->actingAs($this->ani)->get("/pinjaman-karyawan/{$p->id}")->assertNotFound();
        $this->actingAs($this->ani)->post("/pinjaman-karyawan/{$p->id}/bayar", ['tanggal' => '2026-01-07', 'nominal' => '1', 'cara' => 'tunai', 'kode_rekening' => '1.ZZ.9'])->assertNotFound();
        $this->actingAs($this->ani)->get('/pinjaman-karyawan')->assertDontSee($p->nomor);
        $this->actingAs($this->ani)->get('/hrd/piutang')->assertOk()->assertSee($p->nomor)->assertSee('Seragam');

        $this->terbuka()->get('/hrd/penggajian');
        $paket = $this->proses('2026-01');
        $this->assertEquals(200000, JournalLine::where('entry_id', $paket->journal_entry_id)->where('kode_coa', '1.ZZ.2')->where('keterangan', 'like', '%Seragam')->sum('kredit'));
        $this->assertEquals(200000, (float) $p->fresh()->sisa);
        $this->actingAs($this->ani)->post("/hrd/piutang/{$p->id}/batal", ['alasan' => 'x'])->assertSessionHas('error');   // sudah dipotong
        JurnalGaji::batalkan($paket, $this->budi, 'Salah');
        $this->assertEquals(400000, (float) $p->fresh()->sisa);
        $this->actingAs($this->ani)->post("/hrd/piutang/{$p->id}/batal", ['alasan' => 'Salah orang'])->assertSessionHas('status');
        $this->assertSame('void', $p->fresh()->status);
        $this->assertEquals(0, JournalLine::where('kode_coa', '1.ZZ.2')->selectRaw('sum(debet - kredit) as n')->value('n'));
        $this->actingAs($this->ani)->get("/hrd/piutang/{$p->id}")->assertOk()->assertSee('Salah orang');
    }

    public function test_daycare_bisa_dicicil(): void
    {
        $d = Daycare::create(['periode' => '2026-01-01', 'kode_karyawan' => 'K001', 'nama_anak' => 'Hafsah', 'nominal' => 600000]);
        DaycareBulan::create(['periode' => '2026-01-01', 'dikunci_pada' => now()]);
        $slip = fn (PaketGaji $p) => array_map(fn ($t) => [$t['nominal'], $t['ke'], $t['kali']], SlipGaji::where('id_paket', $p->id)->firstOrFail()->dataRincian()['terhubung']);
        $this->terbuka()->get('/hrd/potongan')->assertOk()->assertSee('Daycare Hafsah')->assertSee('sekaligus');
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $this->assertSame([[600000, 1, 1]], $slip($jan));
        $this->terbuka()->post("/hrd/potongan/layanan/daycare/{$d->id}", ['kali' => '3', 'mulai' => '2026-02'])->assertSessionHas('status');
        $this->terbuka()->post('/hrd/potongan/layanan/daycare/999', ['kali' => '3', 'mulai' => '2026-02'])->assertNotFound();
        Penggajian::hitungUlang($jan);
        $this->assertSame([], $slip($jan));
        $this->assertSame([[200000, 1, 3]], $slip(Penggajian::buatPaket('2026-02', $this->ani)));
        $this->assertSame([[200000, 2, 3]], $slip(Penggajian::buatPaket('2026-03', $this->ani)));
        $this->terbuka()->get('/hrd/penggajian/'.$jan->id)->assertOk();
        $this->assertSame(0, JournalEntry::count());
    }
}
