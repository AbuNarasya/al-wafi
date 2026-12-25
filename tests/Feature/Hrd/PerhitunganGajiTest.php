<?php

namespace Tests\Feature\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\HakAksesModul;
use App\Models\Hrd\HariLibur;
use App\Models\Hrd\Jabatan;
use App\Models\Hrd\JabatanKaryawan;
use App\Models\Hrd\KepesertaanBpjs;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\Pendidikan;
use App\Models\Hrd\Pengalihan;
use App\Models\Hrd\PolaKerja;
use App\Models\Hrd\Rapel;
use App\Models\Hrd\SlipGaji;
use App\Models\Hrd\TarifKomponen;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\HitungKomponen;
use App\Services\Hrd\JurnalGaji;
use App\Services\Hrd\LaporanGaji;
use App\Services\Hrd\PengalihanGaji;
use App\Services\Hrd\Penggajian;
use App\Services\Hrd\Prorata;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** HRD Lanjutan tahap B — cara hitung komponen, mode manual, prorata, pengalihan, rapel, BPJS manual. */
class PerhitunganGajiTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    private User $ani;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->ani = User::create(['username' => 'ani', 'nama' => 'Ani', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->ani->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true, 'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $res = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI, 'sandi_confirmation' => self::SANDI, 'paham' => '1']);
        $this->cookie = $res->getCookie(BrankasHrd::COOKIE)->getValue();

        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        foreach (['K001' => 'Ahmad Fauzi', 'K002' => 'Budi Santoso'] as $kode => $nama) {
            Karyawan::create(['kode' => $kode, 'nama' => $nama, 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2019-07-01']);
            KepesertaanBpjs::create(['kode_karyawan' => $kode, 'kesehatan' => false, 'jht' => false, 'jp' => false, 'jkk' => false, 'jkm' => false]);
            GajiService::tetapkan(Karyawan::find($kode), '2026-01-01', ['GAPOK' => '3000000'], null, $this->ani);
        }
    }

    private function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    private function komponen(string $kode, string $cara, array $lain = []): KomponenGaji
    {
        return KomponenGaji::create($lain + ['kode' => $kode, 'nama' => "Uji {$kode}", 'jenis' => 'pendapatan', 'cara_hitung' => $cara,
            'sifat' => KomponenGaji::sifatDari($cara), 'kena_pph' => true, 'objek_pph' => 'teratur', 'dasar_bpjs' => false, 'urutan' => 50, 'aktif' => true]);
    }

    private function tarif(string $kode, string $kunci, ?int $n, string $mulai = '2026-01-01'): void
    {
        TarifKomponen::create(['kode_komponen' => $kode, 'kunci' => $kunci, 'berlaku_mulai' => $mulai, 'nominal' => $n]);
    }

    private function slip(PaketGaji $p, string $kode = 'K001'): SlipGaji
    {
        return SlipGaji::where('id_paket', $p->id)->where('kode_karyawan', $kode)->firstOrFail();
    }

    /** @return array<string,int> kode → jumlah nominal baris slip */
    private function angka(SlipGaji $s): array
    {
        return collect($s->fresh()->dataRincian()['komponen'])->groupBy('kode')->map(fn ($g) => $g->sum('nominal'))->all();
    }

    private function nilai(string $tanggal, array $satuan = [], string $kode = 'K001'): array
    {
        return array_map(fn ($b) => $b['nominal'], (new HitungKomponen)->nilai(Karyawan::find($kode), Carbon::parse($tanggal), $satuan)['baris']);
    }

    public function test_tiap_cara_hitung_memakai_data_karyawan_pada_tanggalnya(): void
    {
        $this->komponen('XPEND', 'pendidikan');
        $this->tarif('XPEND', 's1', 500000);
        $this->tarif('XPEND', 's2', 800000);
        $this->komponen('XMASA', 'masa_kerja');
        $this->tarif('XMASA', '0', 100000);
        $this->tarif('XMASA', '5', 250000);
        $this->tarif('XMASA', '7', 400000);
        $this->komponen('XJAB', 'jabatan');
        $this->komponen('XJAM', 'satuan', ['satuan' => 'jam']);
        $this->tarif('XJAM', 'umum', 50001);
        $this->komponen('XPERSEN', 'persen', ['kode_dasar' => 'GAPOK', 'persen' => '7.50']);
        foreach (['Kepala Uji' => 300000, 'Wali Kelas Uji' => 200000, 'Lama Uji' => 900000] as $nama => $n) {
            $j = Jabatan::create(['nama' => $nama, 'jenis' => 'struktural']);
            $this->tarif('XJAB', (string) $j->id, $n);
            JabatanKaryawan::create(['kode_karyawan' => 'K001', 'id_jabatan' => $j->id, 'mulai' => '2020-01-01', 'selesai' => $nama === 'Lama Uji' ? '2026-01-15' : null]);
        }
        Pendidikan::create(['kode_karyawan' => 'K001', 'jenjang' => 's1', 'institusi' => 'X', 'diakui_mulai' => '2020-01-01']);
        Pendidikan::create(['kode_karyawan' => 'K001', 'jenjang' => 's2', 'institusi' => 'X', 'diakui_mulai' => '2026-03-01']);

        $jan = $this->nilai('2026-01-31', ['XJAM' => '12,5']);
        $this->assertSame([500000, 250000, 500000, 225000], [$jan['XPEND'], $jan['XMASA'], $jan['XJAB'], $jan['XPERSEN']]);
        $this->assertSame(625013, $jan['XJAM'], '12,5 × 50.001 = 625.012,5 dibulatkan ke atas');
        // Ijazah S2 diakui Maret; genap 7 tahun pada 1 Juli.
        $this->assertSame(800000, $this->nilai('2026-03-31')['XPEND']);
        $this->assertSame([250000, 400000], [$this->nilai('2026-06-30')['XMASA'], $this->nilai('2026-07-31')['XMASA']]);
        // Tarif baru hanya berlaku sejak tanggalnya; nominal tersimpan terenkripsi.
        $this->tarif('XPEND', 's1', null, '2026-02-01');
        $this->assertArrayNotHasKey('XPEND', $this->nilai('2026-02-28'));
        $this->assertSame(500000, $this->nilai('2026-01-31')['XPEND']);
        $this->assertStringStartsWith('hrd1:', DB::table('hrd_tarif_komponen')->value('nominal'));
        // Tanpa ijazah diakui: tidak dapat tunjangan, dan alasannya disebut.
        $h = (new HitungKomponen)->nilai(Karyawan::find('K002'), Carbon::parse('2026-01-31'));
        $this->assertArrayNotHasKey('XPEND', $h['baris']);
        $this->assertStringContainsString('pendidikan yang diakui', implode(' ', $h['catatan']));
    }

    public function test_manual_menang_dan_bisa_dikembalikan_ke_otomatis(): void
    {
        $this->komponen('XMASA', 'masa_kerja');
        $this->tarif('XMASA', '0', 100000);
        $this->komponen('XSAJA', 'masa_kerja', ['mode_bawaan' => 'manual']);
        $this->tarif('XSAJA', '0', 70000);
        $this->assertSame(100000, $this->nilai('2026-01-31')['XMASA']);
        $this->assertArrayNotHasKey('XSAJA', $this->nilai('2026-01-31'), 'bawaan manual: hanya yang diatur per orang');

        $kirim = fn (string $tgl, array $gaji, array $mode) => $this->terbuka()->post(route('hrd.gaji.tetapkan', 'K001'),
            ['berlaku_mulai' => $tgl, 'gaji' => $gaji, 'mode' => $mode])->assertSessionHasNoErrors();
        $kirim('2026-02-01', ['GAPOK' => '3000000', 'XMASA' => '175000', 'XSAJA' => ''], ['XMASA' => 'manual', 'XSAJA' => 'otomatis']);
        $feb = $this->nilai('2026-02-28');
        $this->assertSame([175000, 70000], [$feb['XMASA'], $feb['XSAJA']]);
        $this->assertSame(100000, $this->nilai('2026-01-31')['XMASA'], 'Januari tak ikut berubah');

        $kirim('2026-03-01', ['XMASA' => ''], ['XMASA' => 'manual']);
        $this->assertArrayNotHasKey('XMASA', $this->nilai('2026-03-31'), 'manual dikosongkan = tidak diberikan');
        $kirim('2026-04-01', ['XMASA' => '999'], ['XMASA' => 'otomatis']);
        $this->assertSame(100000, $this->nilai('2026-04-30')['XMASA']);

        $this->travelTo('2026-04-15 09:00');
        $this->terbuka()->get('/hrd/gaji/K001')->assertOk()->assertSee('kembali otomatis')->assertSee('Rp&nbsp;100.000', false);
    }

    public function test_prorata_hari_kerja_dan_kalender(): void
    {
        // Juni 2026: 22 hari kerja Senin–Jumat; masuk Senin 15 Juni → 12 hari kerja, 16 hari kalender.
        $this->komponen('XKAL', 'tetap', ['prorata' => true, 'dasar_prorata' => 'kalender']);
        $this->komponen('XUTUH', 'tetap', ['prorata' => false]);
        Karyawan::whereKey('K001')->update(['tanggal_masuk' => '2026-06-15']);
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '3000000', 'XKAL' => '3000000', 'XUTUH' => '90000'], null, $this->ani);
        $jun = Penggajian::buatPaket('2026-06', $this->ani);
        $this->assertEquals(['GAPOK' => 1636364, 'XKAL' => 1600000, 'XUTUH' => 90000], $this->angka($this->slip($jun)));
        $this->assertSame(3000000, $this->angka($this->slip($jun, 'K002'))['GAPOK'], 'sebulan penuh tak diprorata');

        // Libur 16–17 Juni mengurangi pembagi & hari aktif: 10/20. Pola enam hari: 14−2 / 26−2.
        HariLibur::create(['nama' => 'Libur', 'mulai' => '2026-06-16', 'selesai' => '2026-06-17']);
        Penggajian::hitungUlang($jun);
        $this->assertSame(1500000, $this->angka($this->slip($jun))['GAPOK']);
        $enam = PolaKerja::where('bawaan', false)->firstOrFail();
        $this->terbuka()->post('/hrd/pola-kerja/karyawan', ['karyawan' => ['K001'], 'id_pola_kerja' => $enam->id])->assertSessionHas('status');
        $this->assertSame(['dasar' => 'kerja', 'aktif' => 12, 'total' => 24], Prorata::untuk(Karyawan::find('K001'), Carbon::parse('2026-06-01')));

        // Bawaan diganti kalender.
        $this->terbuka()->post('/hrd/pola-kerja/dasar', ['dasar' => 'kalender'])->assertSessionHas('status');
        Penggajian::hitungUlang($jun);
        $this->assertSame(1600000, $this->angka($this->slip($jun))['GAPOK']);

        // Keluar 10 Juni → 10/30, dan nilainya diambil pada hari terakhir bekerja.
        Karyawan::whereKey('K002')->update(['tanggal_keluar' => '2026-06-10']);
        GajiService::tetapkan(Karyawan::find('K002'), '2026-06-20', ['GAPOK' => '9000000'], null, $this->ani);
        Penggajian::hitungUlang($jun);
        $this->assertSame(1000000, $this->angka($this->slip($jun, 'K002'))['GAPOK']);
    }

    public function test_isian_satuan_timpa_dan_massal(): void
    {
        $this->komponen('XJAM', 'satuan', ['satuan' => 'jam']);
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $s = $this->slip($jan);
        $simpan = fn (array $gaji, array $lain = []) => $this->terbuka()->put("/hrd/penggajian/{$jan->id}/slip/{$s->id}", ['gaji' => $gaji] + $lain);

        $simpan(['satuan' => ['XJAM' => '10']])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Tarif "Uji XJAM" belum ada', implode(' ', $s->fresh()->dataRincian()['peringatan']));
        $this->tarif('XJAM', 'umum', 40000);
        GajiService::tetapkan(Karyawan::find('K002'), '2026-01-01', ['XJAM' => '60000'], null, $this->ani, ['XJAM' => 'manual']);

        $this->terbuka()->post("/hrd/penggajian/{$jan->id}/isian-massal", ['komponen' => 'XJAM', 'gaji' => [
            $s->id => '10', $this->slip($jan, 'K002')->id => '2,5']])->assertSessionHas('status');
        Penggajian::hitungUlang($jan);
        $this->assertSame([400000, 150000], [$this->angka($s)['XJAM'], $this->angka($this->slip($jan, 'K002'))['XJAM']]);
        $this->assertSame([], $s->fresh()->dataRincian()['peringatan']);
        $this->terbuka()->post("/hrd/penggajian/{$jan->id}/isian-massal", ['komponen' => 'XJAM', 'gaji' => [$s->id => 'sepuluh']])->assertSessionHasErrors();

        // Isian khusus bulan ini menggantikan hitungan, bertahan saat dihitung ulang, dan nol tetap terlihat di layar Periksa.
        $simpan(['satuan' => ['XJAM' => '10'], 'timpa' => ['GAPOK' => '2500000', 'XJAM' => '0']])->assertSessionHasNoErrors();
        Penggajian::hitungUlang($jan);
        $this->assertSame([2500000, 0], [$this->angka($s)['GAPOK'], $this->angka($s)['XJAM']]);
        $manual = Penggajian::daftarManual($jan->slip()->with('karyawan')->get());
        $this->assertEqualsCanonicalizing([[2500000, 3000000], [0, 400000]], array_map(fn ($m) => [$m['nominal'], $m['otomatis']], $manual));
        $this->assertNotContains('Uji XJAM', array_column(LaporanGaji::dataSlip($s->fresh())['pendapatan'], 0), 'baris nol tidak dicetak');
        $simpan(['satuan' => ['XJAM' => '10'], 'timpa' => ['GAPOK' => '']])->assertSessionHasNoErrors();
        $this->assertSame(3000000, $this->angka($s)['GAPOK']);
        foreach (["slip/{$s->id}", 'periksa', 'isian-massal', 'rapel'] as $u) {
            $this->terbuka()->get("/hrd/penggajian/{$jan->id}/{$u}")->assertOk();
        }
    }

    public function test_pengalihan_guru_pengganti_menjaga_total(): void
    {
        $this->komponen('XJAM', 'satuan', ['satuan' => 'jam']);
        $this->tarif('XJAM', 'umum', 40000);
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['XJAM' => '50000'], null, $this->ani, ['XJAM' => 'manual']);
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        Penggajian::isiMassal($jan, 'XJAM', [$this->slip($jan)->id => '20', $this->slip($jan, 'K002')->id => '10']);

        $data = ['tanggal' => '2026-01-12', 'kode_komponen' => 'XJAM', 'dari' => 'K001', 'kepada' => 'K002', 'jumlah' => '3', 'alasan' => 'Sakit'];
        $this->terbuka()->post('/hrd/pengalihan', $data)->assertSessionHas('status');
        $this->assertSame([850000, 550000], [$this->angka($this->slip($jan))['XJAM'], $this->angka($this->slip($jan, 'K002'))['XJAM']], 'memakai tarif yang digantikan');
        $label = array_column($this->slip($jan)->dataRincian()['komponen'], 'label');
        $this->assertContains('Uji XJAM dialihkan ke Budi Santoso', $label);
        // Nama orang tak boleh ikut ke `nama` — dipakai jurnal yang dibaca keuangan.
        $this->assertStringNotContainsString('Budi', implode(' ', array_column($this->slip($jan)->dataRincian()['komponen'], 'nama')));
        $this->terbuka()->get('/hrd/pengalihan?bulan=2026-01')->assertOk()->assertSee('Budi Santoso');

        // Melebihi jam yang dimiliki, dan ke diri sendiri, ditolak.
        $this->terbuka()->post('/hrd/pengalihan', ['jumlah' => '17,5'] + $data)->assertSessionHas('error');
        $this->terbuka()->post('/hrd/pengalihan', ['kepada' => 'K001'] + $data)->assertSessionHas('error');
        // Jam diturunkan setelahnya → peringatan menahan pengajuan.
        Penggajian::isiMassal($jan, 'XJAM', [$this->slip($jan)->id => '2']);
        $this->assertSame(1, $this->slip($jan)->jumlah_peringatan);

        $jan->update(['status' => 'diajukan']);
        $p = Pengalihan::firstOrFail();
        $this->terbuka()->delete("/hrd/pengalihan/{$p->id}")->assertSessionHas('error');
        $jan->update(['status' => 'draf']);
        PengalihanGaji::hapus($p);
        $this->assertSame([100000, 400000], [$this->angka($this->slip($jan))['XJAM'], $this->angka($this->slip($jan, 'K002'))['XJAM']]);
    }

    public function test_pengalihan_nominal_untuk_tunjangan_bukan_satuan(): void
    {
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $data = ['tanggal' => '2026-01-12', 'kode_komponen' => 'GAPOK', 'dari' => 'K001', 'kepada' => 'K002', 'gaji' => ['nominal' => '250000'], 'alasan' => 'Uji'];
        $this->terbuka()->post('/hrd/pengalihan', $data)->assertSessionHas('status');
        $this->assertSame([2750000, 3250000], [$this->angka($this->slip($jan))['GAPOK'], $this->angka($this->slip($jan, 'K002'))['GAPOK']]);
        $this->assertStringStartsWith('hrd1:', DB::table('hrd_pengalihan')->value('nominal'));
        $this->terbuka()->post('/hrd/pengalihan', ['gaji' => ['nominal' => '2800000']] + $data)->assertSessionHas('error');
    }

    public function test_rapel_diusulkan_diputus_dan_tidak_terulang(): void
    {
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        Penggajian::buatPaket('2026-02', $this->ani);
        PaketGaji::query()->update(['status' => 'disetujui']);
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '3200000'], null, $this->ani);

        $mar = Penggajian::buatPaket('2026-03', $this->ani);
        $usul = Rapel::orderBy('bulan')->get();
        $this->assertSame([['K001', '2026-01-01', 200000], ['K001', '2026-02-01', 200000]],
            $usul->map(fn ($r) => [$r->kode_karyawan, $r->bulan->toDateString(), (int) $r->nominal])->all());
        $this->assertSame(3200000, $this->angka($this->slip($mar))['GAPOK'], 'usulan belum masuk slip');
        try {
            JurnalGaji::ajukan($mar, $this->ani);
            $this->fail('usulan yang belum diputus harus menahan pengajuan');
        } catch (AppException $e) {
            $this->assertStringContainsString('usulan rapel', $e->getMessage());
        }

        $id = Rapel::orderBy('bulan')->pluck('id');
        $this->terbuka()->post("/hrd/penggajian/{$mar->id}/rapel/putuskan", ['id' => [$id[0]], 'status' => 'diterima'])->assertSessionHas('status');
        $this->terbuka()->post("/hrd/penggajian/{$mar->id}/rapel/putuskan", ['id' => [$id[1]], 'status' => 'ditolak'])->assertSessionHas('status');
        $this->assertSame(3400000, $this->angka($this->slip($mar))['GAPOK']);
        $this->assertContains('Rapel Gaji Pokok (untuk Januari 2026)', array_column(LaporanGaji::dataSlip($this->slip($mar))['pendapatan'], 0));

        // Dihitung ulang & bulan berikutnya: yang diterima & ditolak tak diusulkan lagi, slip lama tak berubah.
        Penggajian::hitungUlang($mar);
        $mar->update(['status' => 'disetujui']);
        Penggajian::buatPaket('2026-04', $this->ani);
        $this->assertSame(0, Rapel::where('status', 'usulan')->count());
        $this->assertSame(3000000, $this->angka($this->slip($jan))['GAPOK']);

        // Gaji diturunkan mundur → koreksi minus; mengeluarkan slip melepas rapelnya.
        GajiService::tetapkan(Karyawan::find('K002'), '2026-02-01', ['GAPOK' => '2900000'], null, $this->ani);
        $apr = PaketGaji::whereDate('periode', '2026-04-01')->firstOrFail();
        Penggajian::hitungUlang($apr);
        $this->assertEquals(['2026-02-01' => -100000, '2026-03-01' => -100000],
            Rapel::where('status', 'usulan')->get()->mapWithKeys(fn ($r) => [$r->bulan->toDateString() => (int) $r->nominal])->all());
        Penggajian::keluarkanSlip($this->slip($apr, 'K002'));
        $this->assertSame(0, Rapel::where('id_paket', $apr->id)->count());
    }

    public function test_rapel_memakai_prorata_lama_dan_melewati_isian_bulan_itu(): void
    {
        $this->komponen('XJAM', 'satuan', ['satuan' => 'jam']);
        $this->tarif('XJAM', 'umum', 40000);
        Karyawan::whereKey('K001')->update(['tanggal_masuk' => '2026-01-17']);   // 15/31 kalender
        $jan = tap(Penggajian::buatPaket('2026-01', $this->ani), function ($p) {
            $this->terbuka()->post('/hrd/pola-kerja/dasar', ['dasar' => 'kalender']);
            Penggajian::isiMassal($p, 'XJAM', [$this->slip($p)->id => '10', $this->slip($p, 'K002')->id => '10']);
        });
        Penggajian::simpanIsian($this->slip($jan, 'K002'), ['LEMBUR' => '70000'], [], ['XJAM' => '10'], ['GAPOK' => '1000000']);
        Penggajian::hitungUlang($jan);
        $this->assertSame(1451613, $this->angka($this->slip($jan))['GAPOK']);
        $jan->update(['status' => 'dibayar']);

        // Setelan prorata berganti lagi: rapel tetap memakai 15/31 yang tersimpan.
        $this->terbuka()->post('/hrd/pola-kerja/dasar', ['dasar' => 'kerja']);
        foreach (['K001', 'K002'] as $k) {
            GajiService::tetapkan(Karyawan::find($k), '2026-01-01', ['GAPOK' => '3100000'], null, $this->ani);
        }
        TarifKomponen::query()->where('kode_komponen', 'XJAM')->first()->update(['nominal' => 45000]);
        Penggajian::buatPaket('2026-02', $this->ani);
        $ada = Rapel::get()->mapWithKeys(fn ($r) => [$r->kode_karyawan.'/'.$r->kode_komponen => (int) $r->nominal])->all();
        $this->assertEquals(['K001/GAPOK' => 1500000 - 1451613, 'K001/XJAM' => 50000, 'K002/XJAM' => 50000], $ada, 'gaji pokok K002 bulan itu diketik manual');
    }

    public function test_rapel_manual_menutup_usulan(): void
    {
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $jan->update(['status' => 'disetujui']);
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '3200000'], null, $this->ani);
        $feb = Penggajian::buatPaket('2026-02', $this->ani);
        $data = ['kode_karyawan' => 'K001', 'kode_komponen' => 'GAPOK', 'bulan' => '2026-01', 'arah' => 'kurang', 'gaji' => ['nominal' => '200000'], 'alasan' => 'Kenaikan terlambat'];
        $url = "/hrd/penggajian/{$feb->id}/rapel";
        $this->terbuka()->post($url, ['bulan' => '2026-02'] + $data)->assertSessionHas('error');
        $this->terbuka()->post($url, $data)->assertSessionHas('status');
        $this->assertSame(['manual'], Rapel::pluck('jenis')->all(), 'selisih yang sudah ditutup tak diusulkan lagi');
        $this->assertSame(3400000, $this->angka($this->slip($feb))['GAPOK']);
        $this->terbuka()->delete($url.'/'.Rapel::value('id'))->assertSessionHas('status');
        $this->assertSame(['usulan'], Rapel::pluck('status')->all());
    }

    public function test_bpjs_manual_wajib_alasan_dan_tidak_hilang(): void
    {
        KepesertaanBpjs::whereKey('K001')->update(['jht' => true]);
        KomponenGaji::whereKey('GAPOK')->update(['dasar_bpjs' => true]);
        DB::table('hrd_aturan_bpjs')->where('program', 'jht')->delete();
        DB::table('hrd_aturan_bpjs')->insert(['program' => 'jht', 'berlaku_mulai' => '2020-01-01', 'tarif_yayasan' => '3.70', 'tarif_pegawai' => '2.00']);
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $s = $this->slip($jan);
        $this->assertSame([60000, 111000], [$s->dataRincian()['bpjs']['potongan_gaji'], $s->dataRincian()['bpjs']['beban_yayasan']]);

        $kirim = fn (array $bpjs, ?string $alasan) => $this->terbuka()->put("/hrd/penggajian/{$jan->id}/slip/{$s->id}", ['gaji' => ['bpjs' => $bpjs], 'alasan_bpjs' => $alasan]);
        $isi = ['jht' => ['yayasan' => '100000', 'pegawai' => '50000'], 'kesehatan' => ['yayasan' => '80000', 'pegawai' => '20000'], 'jp' => ['yayasan' => '', 'pegawai' => '']];
        $kirim($isi, null)->assertSessionHas('error');
        $kirim(['jht' => ['yayasan' => '100000', 'pegawai' => '']], 'x')->assertSessionHas('error');
        $kirim($isi, 'Tagihan resmi berbeda')->assertSessionMissing('error');
        Penggajian::hitungUlang($jan);
        $b = $s->fresh()->dataRincian()['bpjs'];
        $this->assertSame([70000, 180000, 80000], [$b['potongan_gaji'], $b['beban_yayasan'], $b['premi_bruto']]);
        $this->assertSame(3000000 - 70000 - $s->fresh()->dataRincian()['pph']['pph'], $s->fresh()->dataRincian()['bersih']);
        $this->assertCount(2, Penggajian::daftarManual(collect([$s->fresh('karyawan')])));
    }

    public function test_potongan_kena_pph_mengurangi_bruto(): void
    {
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '10000000', 'POTKOP' => '4000000'], null, $this->ani);
        KomponenGaji::whereKey('POTKOP')->update(['kena_pph' => false]);
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $this->assertSame(10000000, $this->slip($jan)->dataRincian()['pph']['bruto']);
        KomponenGaji::whereKey('POTKOP')->update(['kena_pph' => true]);
        Penggajian::hitungUlang($jan);
        $this->assertSame(6000000, $this->slip($jan)->dataRincian()['pph']['bruto']);
    }

    public function test_aturan_master_komponen_dan_tabel_tarif(): void
    {
        $isi = ['kode' => 'XTRANS', 'nama' => 'Kehadiran', 'jenis' => 'pendapatan', 'cara_hitung' => 'satuan', 'objek_pph' => 'teratur', 'urutan' => 10, 'aktif' => '1', 'prorata' => '1'];
        $this->actingAs($this->ani)->post('/hrd/komponen-gaji', $isi)->assertSessionHasErrors('satuan');
        $this->actingAs($this->ani)->post('/hrd/komponen-gaji', $isi + ['satuan' => 'hari'])->assertSessionHasNoErrors();
        $c = KomponenGaji::find('XTRANS');
        $this->assertSame(['tidak_tetap', false], [$c->sifat, $c->prorata]);
        $this->actingAs($this->ani)->post('/hrd/komponen-gaji', ['kode' => 'XP', 'cara_hitung' => 'persen', 'persen' => '5', 'kode_dasar' => 'XTRANS'] + $isi)->assertSessionHasErrors('kode_dasar');
        $this->actingAs($this->ani)->post('/hrd/komponen-gaji', ['kode' => 'XP', 'cara_hitung' => 'persen', 'persen' => '5', 'kode_dasar' => 'GAPOK'] + $isi)->assertSessionHasNoErrors();
        // Gaji pokok jadi dasar persentase → tak boleh dijadikan isian bulanan.
        $this->actingAs($this->ani)->put('/hrd/komponen-gaji/GAPOK', ['cara_hitung' => 'bulanan'] + array_diff_key($isi, ['kode' => 1]))->assertSessionHasErrors('cara_hitung');

        $this->terbuka()->post('/hrd/komponen-gaji/XTRANS/tarif', ['berlaku_mulai' => '2026-01-01', 'gaji' => ['umum' => '25000', 'asing' => '1']])->assertSessionHasNoErrors();
        $this->assertSame(['umum'], TarifKomponen::pluck('kunci')->all());
        $this->komponen('XMASA', 'masa_kerja');
        $this->terbuka()->post('/hrd/komponen-gaji/XMASA/tarif', ['berlaku_mulai' => '2026-01-01', 'tahun_baru' => ['0', '5', ''], 'gaji_baru' => ['10000', '20000', '']])->assertSessionHasNoErrors();
        $this->assertSame(['XTRANS' => ['umum' => 25000], 'XMASA' => [0 => 10000, 5 => 20000]], (new HitungKomponen)->tarif(Carbon::parse('2026-02-01')));
        $this->travelTo('2026-02-01 09:00');
        $this->terbuka()->get('/hrd/komponen-gaji/XMASA/tarif')->assertOk()->assertSee('Mulai 5 tahun');
        $this->terbuka()->get('/hrd/komponen-gaji/GAPOK/tarif')->assertNotFound();
        $this->actingAs($this->ani)->get('/hrd/komponen-gaji')->assertOk()->assertSee('Tabel tarif');
        $this->actingAs($this->ani)->get('/hrd/komponen-gaji/XP/edit')->assertOk();
        $this->actingAs($this->ani)->get('/hrd/pola-kerja')->assertOk()->assertSee('Lima hari');
        // Angka tarif di balik brankas.
        $this->flushSession();
        $this->actingAs($this->ani)->withUnencryptedCookies([])->get('/hrd/pengalihan')->assertRedirect();
    }

    public function test_pola_kerja_selalu_punya_satu_bawaan(): void
    {
        $lama = PolaKerja::where('bawaan', true)->firstOrFail();
        $this->actingAs($this->ani)->delete("/hrd/pola-kerja/{$lama->id}")->assertSessionHas('error');
        $this->actingAs($this->ani)->post('/hrd/pola-kerja', ['nama' => 'Sif', 'hari' => ['7', '1'], 'bawaan' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['Sif'], PolaKerja::where('bawaan', true)->pluck('nama')->all());
        $this->assertSame([1, 7], PolaKerja::where('nama', 'Sif')->value('hari'));
        $this->actingAs($this->ani)->post('/hrd/pola-kerja/libur', ['nama' => 'Idul Fitri', 'mulai' => '2026-03-20', 'selesai' => '2026-03-19'])->assertSessionHasErrors('selesai');
        $this->actingAs($this->ani)->post('/hrd/pola-kerja/libur', ['nama' => 'Tahun Baru', 'mulai' => '2027-01-01'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-01', HariLibur::firstOrFail()->selesai->toDateString());
    }
}
