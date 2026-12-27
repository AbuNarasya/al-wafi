<?php

namespace Tests\Feature\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Hrd\Daycare;
use App\Models\Hrd\Keluarga;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PotonganKaryawan;
use App\Models\Hrd\PotonganTercatat;
use App\Models\Hrd\SlipGaji;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\PembayaranSantri;
use App\Models\Santri;
use App\Models\TagihanSantri;
use App\Models\TipeBiaya;
use App\Models\User;
use App\Models\Wali;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\DaycareService;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\JurnalGaji;
use App\Services\Hrd\Penggajian;
use App\Services\Hrd\PotonganAnak;
use App\Services\Reports\PenerimaanKesantrianService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MembuatTarif;
use Tests\TestCase;

/** HRD Lanjutan tahap C — daftar ulang anak & daycare lewat potong gaji: slip, penundaan, jurnal, pembayaran santri, pembatalan. */
class PotonganTerhubungTest extends TestCase
{
    use MembuatTarif;
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    private User $ani;

    private User $budi;

    private User $dini;

    private string $cookie;

    private TagihanSantri $tagihan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        TipeBiaya::lupakan();
        Storage::fake('local');
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $buat = fn ($u, $admin = false) => User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => $admin, 'status' => 'aktif'])->fresh();
        [$this->ani, $this->budi, $this->dini] = [$buat('ani', true), $buat('budi'), $buat('dini')];
        foreach ([[$this->ani, 'hrd-gaji'], [$this->budi, 'hrd-persetujuan-gaji'], [$this->dini, 'hrd-daycare']] as [$u, $m]) {
            HakAksesModul::create(['id_pengguna' => $u->id_pengguna, 'kode_modul' => $m, 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        }
        Akses::lupakan();
        $this->cookie = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI, 'sandi_confirmation' => self::SANDI, 'paham' => '1'])
            ->getCookie(BrankasHrd::COOKIE)->getValue();

        CoaGroup::create(['kode_grup' => 'ZZ', 'nama_grup' => 'Uji Gaji']);
        foreach (['5.ZZ.1' => 'Beban Gaji', '5.ZZ.9' => 'Beban BPJS', '2.ZZ.1' => 'Utang Gaji', '2.ZZ.2' => 'Utang PPh 21', '2.ZZ.3' => 'Utang BPJS', '2.ZZ.4' => 'Utang Lain',
            '4.ZZ.1' => 'Pendapatan Daftar Ulang', '4.ZZ.2' => 'Pendapatan Daycare', '4.ZZ.3' => 'Pendapatan Laundry', '1.ZZ.1' => 'Piutang Santri'] as $kode => $nama) {
            CoaDetail::create(['kode_coa' => $kode, 'nama_coa' => $nama, 'kode_grup' => 'ZZ', 'jenis_saldo' => in_array($kode[0], ['2', '4'], true) ? 'kredit' : 'debet']);
        }
        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad Fauzi', 'jenis_kelamin' => 'L', 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01']);
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '5000000'], null, $this->ani);

        TipeBiaya::firstOrCreate(['kode' => 'daftar_ulang'], ['nama' => 'Daftar Ulang', 'perilaku' => 'daftar_ulang', 'urutan' => 3, 'bawaan' => true, 'status' => 'aktif']);
        \App\Models\BusinessUnit::create(['kode_unit' => 'ZZU', 'nama_unit' => 'Unit Uji']);
        $this->buatBiaya(['kode' => 'DU', 'nama' => 'Daftar Ulang', 'tipe' => 'daftar_ulang', 'kode_coa_pendapatan' => '4.ZZ.1', 'kode_coa_piutang' => '1.ZZ.1', 'kode_unit' => 'ZZU']);
        $w = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Ahmad Fauzi', 'telepon_ayah' => '0811', 'nama' => 'Ahmad Fauzi', 'telepon' => '0811', 'status' => 'aktif']);
        \App\Models\TahunAjaran::create(['kode' => '2025/2026', 'status' => 'aktif']);
        \App\Models\TahunAjaran::create(['kode' => '2026/2027', 'status' => 'aktif']);
        \App\Models\Jenjang::create(['kode' => 'J1', 'nama' => 'SMP', 'urutan' => 1, 'jumlah_tingkat' => 3]);
        $s = Santri::create(['kode_jenjang' => 'J1', 'tingkat' => 1, 'no_pendaftaran' => 'P-1', 'nis' => '1001', 'id_wali' => $w->id, 'nama' => 'Zaid', 'jenis_kelamin' => 'L', 'status' => 'aktif', 'tahun_ajaran' => '2025/2026']);
        Keluarga::create(['kode_karyawan' => 'K001', 'nama' => 'Zaid', 'hubungan' => 'anak', 'id_santri' => $s->id]);
        $this->tagihan = TagihanSantri::create(['id_santri' => $s->id, 'kode_jenjang' => 'J1', 'kode_jenis' => 'DU', 'perilaku' => 'daftar_ulang', 'tahun_ajaran' => '2026/2027',
            'nominal' => '1000000', 'sisa' => '1000000', 'status' => 'belum_bayar'])->fresh();
    }

    private function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    private function buka(): void
    {
        $this->terbuka()->get('/hrd/penggajian')->assertOk();
    }

    private function petakan(array $tambahan = []): void
    {
        $this->actingAs($this->budi)->post('/hrd/akun-penggajian', [
            'akun' => $tambahan + ['utang_gaji' => '2.ZZ.1', 'utang_pph21' => '2.ZZ.2', 'utang_bpjs' => '2.ZZ.3', 'beban_bpjs' => '5.ZZ.9'],
            'komponen' => KomponenGaji::pluck('jenis', 'kode')->map(fn ($j) => $j === 'potongan' ? '2.ZZ.4' : '5.ZZ.1')->all(),
        ])->assertSessionHas('status');
        $this->buka();
    }

    private function rencana(int $total = 1000000, int $bulan = 3): PotonganKaryawan
    {
        return PotonganAnak::buat(['kode_karyawan' => 'K001', 'id_tagihan' => $this->tagihan->id, 'total' => $total, 'jumlah_bulan' => $bulan, 'mulai' => '2026-01', 'catatan' => null], null, $this->ani);
    }

    private function daycare(int $nominal = 300000, bool $kunci = true): Daycare
    {
        $p = Carbon::parse('2026-01-01');
        $d = DaycareService::tambah($p, ['kode_karyawan' => 'K001', 'nama_anak' => 'Hafsah', 'hari' => '20', 'nominal' => $nominal, 'catatan' => null], $this->dini);
        if ($kunci) {
            DaycareService::kunci($p, $this->dini);
        }

        return $d;
    }

    /** @return array<string,int> kunci => nominal di slip paket itu */
    private function potongan(PaketGaji $p): array
    {
        return array_column(SlipGaji::where('id_paket', $p->id)->firstOrFail()->dataRincian()['terhubung'] ?? [], 'nominal', 'kunci');
    }

    private function kredit(int $entry, string $coa): float
    {
        return (float) JournalLine::where('entry_id', $entry)->where('kode_coa', $coa)->sum('kredit');
    }

    public function test_cicilan_daftar_ulang_setujui_mengurangi_tagihan_dan_batalkan_mengembalikan(): void
    {
        $r = $this->rencana();
        $this->petakan(['pendapatan_daycare' => '4.ZZ.2']);
        $this->daycare();
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $this->assertSame(["daftar_ulang-{$r->id}" => 333334, 'daycare-'.Daycare::value('id') => 300000], $this->potongan($paket));
        $s = SlipGaji::firstOrFail()->dataRincian();

        $paket = JurnalGaji::ajukan($paket, $this->ani);
        $this->assertStringNotContainsStringIgnoringCase('Zaid', json_encode($paket->ringkasan_jurnal));
        $paket = JurnalGaji::setujui($paket, $this->budi);
        $this->assertSame(1, JournalEntry::count());
        $this->assertEquals([333334, 300000, $s['bersih']], [$this->kredit($paket->journal_entry_id, '4.ZZ.1'), $this->kredit($paket->journal_entry_id, '4.ZZ.2'), $this->kredit($paket->journal_entry_id, '2.ZZ.1')]);
        $this->assertEquals([666666, 'sebagian'], [(float) $this->tagihan->fresh()->sisa, $this->tagihan->fresh()->status]);
        $b = PembayaranSantri::sole();
        $this->assertSame(['potong_gaji', 'terverifikasi', $paket->id, $paket->journal_entry_id], [$b->sumber, $b->status, $b->id_paket_gaji, $b->journal_entry_id]);

        // Laporan penerimaan kesantrian tetap cocok dengan buku besar walau tak ada jurnal kedua.
        $this->assertTrue(app(PenerimaanKesantrianService::class)->laporan('2026-01-01', '2026-01-31')['pembanding']['cocok']);

        // Bulan berikut: cicilan kedua saja; daycare Januari sudah lunas.
        $feb = Penggajian::buatPaket('2026-02', $this->ani);
        $this->assertSame(["daftar_ulang-{$r->id}" => 333334], $this->potongan($feb));
        Penggajian::hapusPaket($feb);

        JurnalGaji::batalkan($paket, $this->budi, 'Salah hitung');
        $this->assertEquals([1000000, 'belum_bayar'], [(float) $this->tagihan->fresh()->sisa, $this->tagihan->fresh()->status]);
        $this->assertSame(['void', 0], [$b->fresh()->status, PotonganTercatat::count()]);
    }

    /** SPP anak pun bisa dipilih; selama masih dipotong dari gaji, auto-debet dompet tak menyentuhnya. */
    public function test_spp_anak_lewat_potong_gaji_tak_ikut_auto_debet(): void
    {
        TipeBiaya::firstOrCreate(['kode' => 'spp'], ['nama' => 'SPP', 'perilaku' => 'spp', 'urutan' => 4, 'bawaan' => true, 'status' => 'aktif']);
        $this->buatBiaya(['kode' => 'SPP', 'nama' => 'SPP', 'tipe' => 'spp', 'kode_coa_pendapatan' => '4.ZZ.1', 'kode_coa_piutang' => '1.ZZ.1', 'kode_unit' => 'ZZU']);
        $spp = fn (string $bln) => TagihanSantri::create(['id_santri' => $this->tagihan->id_santri, 'kode_jenjang' => 'J1', 'kode_jenis' => 'SPP', 'perilaku' => 'spp', 'tahun_ajaran' => '2025/2026',
            'periode' => $bln, 'nominal' => '400000', 'sisa' => '400000', 'status' => 'belum_bayar'])->fresh();
        [$jan, $feb] = [$spp('2026-01'), $spp('2026-02')];
        $this->terbuka()->get('/hrd/potongan')->assertOk()->assertSee(PotonganAnak::namaTagihan($jan));
        $r = PotonganAnak::buat(['kode_karyawan' => 'K001', 'id_tagihan' => $jan->id, 'total' => 400000, 'jumlah_bulan' => 1, 'mulai' => '2026-01', 'catatan' => null], null, $this->ani);
        $this->buka();
        $this->assertSame(["daftar_ulang-{$r->id}" => 400000], $this->potongan(Penggajian::buatPaket('2026-01', $this->ani)));

        CoaDetail::create(['kode_coa' => \App\Services\Ppsb\DompetPolicy::COA_TITIPAN['wali'], 'nama_coa' => 'Titipan Wali', 'kode_grup' => 'ZZ', 'jenis_saldo' => 'kredit']);
        $w = Wali::firstOrFail();
        $w->update(['auto_debet' => true]);
        \App\Models\DompetWali::create(['id_wali' => $w->id, 'saldo' => '900000']);
        app(\App\Services\Modules\AutoDebetService::class)->jalankan($this->ani->id_pengguna);
        $this->assertEquals([400000, 0], [(float) $jan->fresh()->sisa, (float) $feb->fresh()->sisa]);

        PotonganAnak::hentikan($r, 'Dibayar wali', $this->ani);
        app(\App\Services\Modules\AutoDebetService::class)->jalankan($this->ani->id_pengguna);
        $this->assertEquals(0, (float) $jan->fresh()->sisa);
    }

    public function test_dipotong_lebih_kecil_tidak_menumpuk_dan_tak_dipotong_dua_kali_oleh_dua_draf(): void
    {
        $r = $this->rencana(bulan: 2);
        $k = "daftar_ulang-{$r->id}";
        $jan = Penggajian::buatPaket('2026-01', $this->ani);
        $this->assertSame([$k => 500000], $this->potongan($jan));
        // Draf Februari tahu Januari sudah memotong 500 rb.
        $feb = Penggajian::buatPaket('2026-02', $this->ani);
        $this->assertSame([$k => 500000], $this->potongan($feb));

        // HRD mengurangi potongan Januari lewat layar slip → Februari tetap satu bagian, pelunasannya mundur.
        $s = SlipGaji::where('id_paket', $jan->id)->firstOrFail();
        $this->terbuka()->get("/hrd/penggajian/{$jan->id}/slip/{$s->id}")->assertOk()->assertSee("gaji[terhubung][{$k}]", false);
        $this->terbuka()->put("/hrd/penggajian/{$jan->id}/slip/{$s->id}", ['gaji' => ['terhubung' => [$k => '100000']]])->assertSessionHas('status');
        $this->assertSame([$k => 100000], $this->potongan($jan));
        Penggajian::hitungUlang($feb->fresh());
        $this->assertSame([$k => 500000], $this->potongan($feb));
    }

    public function test_wali_sudah_membayar_membatasi_potongan_dan_menolak_persetujuan(): void
    {
        $this->rencana(bulan: 1);
        $this->petakan();
        $paket = JurnalGaji::ajukan(Penggajian::buatPaket('2026-01', $this->ani), $this->ani);
        $this->tagihan->update(['sisa' => '200000', 'status' => 'sebagian']);   // wali membayar sesudah paket diajukan
        try {
            JurnalGaji::setujui($paket, $this->budi);
            $this->fail('Potongan melebihi sisa tagihan harus ditolak.');
        } catch (AppException $e) {
            $this->assertStringContainsString('lebih kecil', $e->getMessage());
        }
        $this->assertSame([0, 'diajukan', 0], [JournalEntry::count(), $paket->fresh()->status, PotonganTercatat::count()]);
        $paket = JurnalGaji::tolak($paket->fresh(), $this->budi, 'Hitung ulang');
        Penggajian::hitungUlang($paket);
        $this->assertSame([200000], array_values($this->potongan($paket)));
    }

    public function test_akun_daycare_hanya_wajib_bila_dipakai(): void
    {
        $this->petakan();
        $this->assertSame([], JurnalGaji::kekuranganAkun());
        $this->daycare();
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        try {
            JurnalGaji::ajukan($paket, $this->ani);
            $this->fail('Akun daycare belum diisi.');
        } catch (AppException $e) {
            $this->assertStringContainsString('belum diisi', $e->getMessage());
        }
        $this->petakan(['pendapatan_daycare' => '4.ZZ.2']);
        $this->assertSame('diajukan', JurnalGaji::ajukan($paket->fresh(), $this->ani)->status);
    }

    public function test_peringatan_batas_tidak_menahan_pengajuan(): void
    {
        $this->rencana(bulan: 1);
        $this->petakan();
        $this->terbuka()->post('/hrd/potongan/batas', ['batas' => '10'])->assertSessionHas('status');
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $this->assertTrue((bool) SlipGaji::firstOrFail()->dataRincian()['lewat_batas']);
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}")->assertOk()->assertSee('melewati batas 10%');
        $this->assertSame('diajukan', JurnalGaji::ajukan($paket->fresh(), $this->ani)->status);
        $this->actingAs($this->budi)->get("/hrd/persetujuan-gaji/{$paket->id}")->assertOk()->assertSee('Tagihan anak karyawan')->assertDontSee('ZAID');
    }

    public function test_layar_rencana_menyimpan_persetujuan_dan_menolak_yang_tidak_sah(): void
    {
        $this->terbuka()->get('/hrd/potongan')->assertOk()->assertSee('ZAID')->assertSee('Ahmad Fauzi');
        $isi = ['id_tagihan' => $this->tagihan->id, 'kode_karyawan' => 'K001', 'total' => '1500000', 'jumlah_bulan' => '4', 'mulai' => '2026-01'];
        $this->terbuka()->post('/hrd/potongan', $isi + ['berkas' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHas('error');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->terbuka()->post('/hrd/potongan', ['total' => '800000', 'berkas' => UploadedFile::fake()->create('setuju.pdf', 10, 'application/pdf')] + $isi)->assertSessionHas('status');
        $r = PotonganKaryawan::sole();
        $this->assertSame(['persetujuan', 4], [$r->dokumen->jenis, $r->jumlah_bulan]);
        $this->terbuka()->get("/hrd/potongan/{$r->id}/berkas")->assertOk();
        $this->terbuka()->post('/hrd/potongan', ['total' => '100000'] + $isi)->assertSessionHas('error');   // satu tagihan satu rencana

        Karyawan::create(['kode' => 'K002', 'nama' => 'Bukan Orang Tua', 'status' => 'aktif', 'tanggal_masuk' => '2020-01-01']);
        $this->terbuka()->post("/hrd/potongan/{$r->id}/hentikan", ['alasan' => 'Dibayar tunai'])->assertSessionHas('status');
        $this->assertSame('berhenti', $r->fresh()->status);

        // Surat persetujuan boleh menyusul, sekali saja; yang ditolak tak meninggalkan berkas.
        $pdf = fn () => ['persetujuan' => UploadedFile::fake()->create('susulan.pdf', 10, 'application/pdf')];
        $this->terbuka()->post('/hrd/potongan', ['total' => '100000'] + $isi)->assertSessionHas('status');
        $baru = PotonganKaryawan::where('status', 'aktif')->sole();
        $this->terbuka()->get('/hrd/potongan')->assertSee('Unggah persetujuan');
        $this->terbuka()->post("/hrd/potongan/{$baru->id}/berkas")->assertSessionHasErrors('persetujuan');
        $this->terbuka()->post("/hrd/potongan/{$baru->id}/berkas", $pdf())->assertSessionHas('status');
        $this->assertSame(['persetujuan', 'K001', 'susulan.pdf'], [$baru->fresh()->dokumen->jenis, $baru->fresh()->dokumen->kode_karyawan, $baru->fresh()->dokumen->nama_asli]);
        $this->terbuka()->get('/hrd/potongan')->assertDontSee('Unggah persetujuan');
        $jumlah = count(Storage::disk('local')->allFiles());
        $this->terbuka()->post("/hrd/potongan/{$baru->id}/berkas", $pdf())->assertSessionHas('error');
        $this->assertCount($jumlah, Storage::disk('local')->allFiles());
        PotonganAnak::hentikan($baru->fresh(), 'uji', $this->ani);
        $this->terbuka()->post('/hrd/potongan', ['kode_karyawan' => 'K002', 'total' => '100000'] + $isi)->assertSessionHas('error');
        $this->terbuka()->get('/hrd/potongan')->assertOk()->assertSee('Dibayar tunai');

        $this->actingAs($this->dini)->get('/hrd/potongan')->assertRedirect();
    }

    public function test_petugas_daycare_mengisi_mengunci_tanpa_melihat_gaji(): void
    {
        $isi = ['bulan' => '2026-01', 'kode_karyawan' => 'K001', 'nama_anak' => 'Hafsah', 'hari' => '12,5', 'nominal' => '250000'];
        $this->actingAs($this->dini)->post('/hrd/daycare/kunci', ['bulan' => '2026-01'])->assertSessionHas('error');
        $this->actingAs($this->dini)->post('/hrd/daycare', $isi)->assertSessionHas('status');
        $this->actingAs($this->dini)->post('/hrd/daycare', ['nama_anak' => 'hafsah'] + $isi)->assertSessionHas('error');
        $d = Daycare::sole();
        $this->assertSame(12.5, (float) $d->hari);
        $this->actingAs($this->dini)->get('/hrd/daycare?bulan=2026-01')->assertOk()->assertSee('12,5')->assertDontSee('5.000.000');
        $this->actingAs($this->dini)->get('/hrd/penggajian')->assertRedirect();   // gaji tetap di balik brankas

        // Belum dikunci → tidak masuk slip.
        $this->buka();
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $this->assertSame([], $this->potongan($paket));
        $this->actingAs($this->dini)->post('/hrd/daycare/kunci', ['bulan' => '2026-01'])->assertSessionHas('status');
        $this->actingAs($this->dini)->delete("/hrd/daycare/{$d->id}")->assertSessionHas('error');
        $this->actingAs($this->dini)->post('/hrd/daycare', ['nama_anak' => 'Lain'] + $isi)->assertSessionHas('error');

        $this->petakan(['pendapatan_daycare' => '4.ZZ.2']);
        Penggajian::hitungUlang($paket->fresh());
        $this->assertSame(["daycare-{$d->id}" => 250000], $this->potongan($paket));
        JurnalGaji::ajukan($paket->fresh(), $this->ani);
        $this->actingAs($this->dini)->post('/hrd/daycare/buka', ['bulan' => '2026-01'])->assertSessionHas('error');   // sudah diajukan
        JurnalGaji::tolak($paket->fresh(), $this->budi, 'x');
        $this->actingAs($this->dini)->post('/hrd/daycare/buka', ['bulan' => '2026-01'])->assertSessionHas('status');
        $this->actingAs($this->dini)->delete("/hrd/daycare/{$d->id}")->assertSessionHas('status');
        $this->actingAs($this->budi)->get('/hrd/daycare')->assertForbidden();
    }

    public function test_karyawan_beriwayat_potongan_tidak_bisa_dihapus(): void
    {
        $this->daycare();
        $this->actingAs($this->ani)->delete('/karyawan/K001')->assertSessionHas('error');
        $this->assertNotNull(Karyawan::find('K001'));
    }
}
