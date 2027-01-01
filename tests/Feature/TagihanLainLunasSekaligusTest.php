<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\DompetWali;
use App\Models\JenisBiaya;
use App\Models\Jenjang;
use App\Models\Level;
use App\Models\Santri;
use App\Models\TagihanSantri;
use App\Models\TahunAjaran;
use App\Models\TipeBiaya;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\AutoDebetService;
use App\Services\Modules\PembayaranSantriService;
use App\Services\Ppsb\DompetPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * LUNAS SEKALIGUS untuk tagihan lain-lain.
 *
 * Sebelum ini laundry Rp 87.500 dengan saldo dompet Rp 40.000 TERPOTONG
 * Rp 40.000 dan berubah jadi tagihan cicilan — tanpa siapa pun menekan apa pun,
 * dan tanpa modul angsuran yang menaunginya. Sisanya lalu menggantung sebagai
 * "sebagian" yang tak pernah direncanakan siapa-siapa.
 *
 * Yang dijaga di sini termasuk batasnya: uang pangkal TETAP boleh dicicil (ia
 * punya modul Angsuran), dan SPP tetap boleh dibayar sebagian DI LOKET meski
 * auto-debetnya penuh-atau-tidak.
 */
class TagihanLainLunasSekaligusTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\NyalakanAutoDebet;

    private const GRP = 'ZZLS';

    private const PENDAPATAN = '4.ZZLS.1';

    private const PIUTANG = '1.ZZLS.1';

    private const KAS = '1.ZZLS.9';

    private const TA = '2026/2027';

    private User $petugas;

    private Wali $wali;

    private Santri $santri;

    protected function setUp(): void
    {
        parent::setUp();
        TipeBiaya::lupakan();
        $this->nyalakanAutoDebet();

        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->petugas = User::create([
            'username' => 'zzls_petugas', 'nama' => 'Petugas', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true, 'status' => 'aktif',
        ]);

        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        TahunAjaran::create(['kode' => self::TA, 'nama' => 'TA Uji']);
        BusinessUnit::create(['kode_unit' => 'ZZLSU', 'nama_unit' => 'Unit']);
        CoaGroup::create(['kode_grup' => self::GRP, 'nama_grup' => 'Lunas Sekaligus Uji']);
        CoaDetail::create(['kode_coa' => self::PENDAPATAN, 'nama_coa' => 'Pendapatan', 'kode_grup' => self::GRP, 'jenis_saldo' => 'kredit']);
        CoaDetail::create(['kode_coa' => self::PIUTANG, 'nama_coa' => 'Piutang', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        CoaDetail::create(['kode_coa' => self::KAS, 'nama_coa' => 'Kas', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        CoaDetail::create(['kode_coa' => DompetPolicy::COA_TITIPAN['wali'], 'nama_coa' => 'Titipan Wali', 'kode_grup' => self::GRP, 'jenis_saldo' => 'kredit']);
        BankAccount::create(['kode_coa' => self::KAS, 'nama_rekening' => 'Kas Loket', 'jenis_rekening' => 'tunai', 'status' => 'aktif']);

        foreach ([['lain', 'Lain-lain', 4], ['uang_pangkal', 'Uang Pangkal', 2]] as [$kode, $nama, $urut]) {
            TipeBiaya::firstOrCreate(['kode' => $kode],
                ['nama' => $nama, 'perilaku' => $kode, 'urutan' => $urut, 'bawaan' => true, 'status' => 'aktif']);
        }

        // LDR = bulanan (berulang) → ikut auto-debet; TOUR = sekali jalan → tidak (keputusan user 21 Des 2026).
        foreach ([['LDR', 'Laundry', 'lain'], ['TOUR', 'Study Tour', 'lain'], ['UP', 'Uang Pangkal', 'uang_pangkal']] as [$kode, $nama, $tipe]) {
            JenisBiaya::create([
                'kode' => $kode, 'nama' => $nama, 'tipe' => $tipe, 'berulang' => $kode === 'LDR',
                'kode_coa_pendapatan' => self::PENDAPATAN, 'kode_coa_piutang' => self::PIUTANG,
                'kode_unit' => 'ZZLSU', 'status' => 'aktif', 'pengakuan' => 'akrual',
                'cara_tagih' => null,
            ]);
        }

        $this->wali = Wali::create([
            'kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Uji', 'telepon_ayah' => '0899',
            'nama' => 'Bapak Uji', 'telepon' => '0899', 'status' => 'aktif', 'auto_debet' => true,
        ]);
        $this->santri = Santri::create([
            'no_pendaftaran' => 'UJI-1', 'nis' => '770001', 'nama' => 'Santri Uji',
            'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP', 'tingkat' => 1,
            'tahun_ajaran' => self::TA, 'tahun_ajaran_berjalan' => self::TA,
            'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id,
        ]);
    }

    private function tagihan(string $kodeJenis, string $perilaku, string $nominal): TagihanSantri
    {
        return TagihanSantri::create([
            'id_santri' => $this->santri->id, 'kode_jenis' => $kodeJenis, 'perilaku' => $perilaku,
            'kode_jenjang' => 'SMP', 'tahun_ajaran' => self::TA,
            'nominal' => $nominal, 'sisa' => $nominal, 'status' => 'belum_bayar', 'sudah_akrual' => true,
        ]);
    }

    private function isiDompet(string $saldo): DompetWali
    {
        return DompetWali::create(['id_wali' => $this->wali->id, 'saldo' => $saldo]);
    }

    public function test_auto_debet_tidak_memotong_tagihan_lain_bila_saldo_kurang(): void
    {
        $t = $this->tagihan('LDR', 'lain', '87500');
        $this->isiDompet('40000');

        $hasil = (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-09-01');

        $this->assertSame(0, $hasil['tagihan'], 'Saldo kurang: tak boleh terpotong sebagian.');
        $this->assertSame('belum_bayar', $t->fresh()->status);
        $this->assertSame(0, bccomp($t->fresh()->sisa, '87500', 2));
        $this->assertSame(0, bccomp(DompetWali::first()->saldo, '40000', 2), 'Saldonya utuh.');
    }

    /** Saklar umum mati: izin keluarga & saldo cukup pun tak dipotong; menyunting wali tak menghapus izinnya. */
    public function test_saklar_umum_mati_tak_memotong_siapa_pun(): void
    {
        $this->nyalakanAutoDebet(false);
        $t = $this->tagihan('LDR', 'lain', '87500');
        $this->isiDompet('100000');
        $hasil = (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-09-01');
        $this->assertSame([0, 'belum_bayar'], [$hasil['tagihan'], $t->refresh()->status]);
        $r = \App\Http\Requests\WaliRequest::create('/', 'PUT', ['auto_debet' => '0']);
        (fn () => $this->prepareForValidation())->call($r);
        $this->assertFalse($r->has('auto_debet'));
    }

    /** Dua tagihan laundry (lebih tua) + satu SPP; saldo cukup untuk SPP saja atau laundry saja. */
    private function sppDanLaundry(): array
    {
        TipeBiaya::firstOrCreate(['kode' => 'spp'], ['nama' => 'SPP', 'perilaku' => 'spp', 'urutan' => 1, 'bawaan' => true, 'status' => 'aktif']);
        TipeBiaya::lupakan();
        JenisBiaya::create(['kode' => 'SPP', 'nama' => 'SPP SMP', 'tipe' => 'spp', 'berulang' => true, 'kode_coa_pendapatan' => self::PENDAPATAN,
            'kode_coa_piutang' => self::PIUTANG, 'kode_unit' => 'ZZLSU', 'status' => 'aktif', 'pengakuan' => 'akrual']);
        $t = [];
        foreach ([['baru', 'LDR', 'lain', '150000', '2026-11'], ['lama', 'LDR', 'lain', '150000', '2026-10'], ['spp', 'SPP', 'spp', '1500000', '2026-12']] as [$k, $jenis, $perilaku, $nominal, $periode]) {
            $t[$k] = $this->tagihan($jenis, $perilaku, $nominal);
            $t[$k]->update(['periode' => $periode, 'jatuh_tempo' => "{$periode}-10"]);
        }

        return $t;
    }

    /** 31 Des 2026 (permintaan user): jenis pilihan wali didahulukan walau tagihannya lebih muda; sejenis tetap tertua dulu. */
    public function test_auto_debet_mengikuti_prioritas_pilihan_wali(): void
    {
        $t = $this->sppDanLaundry();
        $this->isiDompet('1600000');
        $this->wali->update(['prioritas_auto_debet' => ['spp', 'LDR']]);

        (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-12-31');
        $this->assertSame(['lunas', 'belum_bayar', 'belum_bayar'], [$t['spp']->refresh()->status, $t['lama']->refresh()->status, $t['baru']->refresh()->status]);

        // Saldo untuk satu laundry saja: yang tertua yang lunas.
        DompetWali::query()->update(['saldo' => '160000']);
        (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-12-31');
        $this->assertSame(['lunas', 'belum_bayar'], [$t['lama']->refresh()->status, $t['baru']->refresh()->status]);
    }

    public function test_prioritas_laundry_didahulukan_dan_prioritas_yang_tak_terjangkau_dilewati(): void
    {
        $t = $this->sppDanLaundry();
        $dompet = $this->isiDompet('1600000');
        $this->wali->update(['prioritas_auto_debet' => ['LDR', 'spp']]);
        (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-12-31');
        $this->assertSame(['lunas', 'lunas', 'belum_bayar'], [$t['lama']->refresh()->status, $t['baru']->refresh()->status, $t['spp']->refresh()->status]);
        $this->assertSame(0, bccomp($dompet->refresh()->saldo, '1300000', 2));

        // Prioritas pertama belum terjangkau → berikutnya yang cukup tetap dilunasi.
        $lagi = $this->tagihan('LDR', 'lain', '100000');
        $this->wali->update(['prioritas_auto_debet' => ['spp', 'LDR']]);
        (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-12-31');
        $this->assertSame(['lunas', 'belum_bayar'], [$lagi->refresh()->status, $t['spp']->refresh()->status]);
    }

    /** Mengaktifkan wajib menyebut SEMUA jenis tepat sekali; jenis yang baru ada sesudahnya masuk paling bawah. */
    public function test_mengaktifkan_wajib_memilih_prioritas_lengkap(): void
    {
        $this->wali->update(['auto_debet' => false]);
        $layanan = new AutoDebetService;
        foreach ([[], ['spp'], ['spp', 'spp'], ['spp', 'TOUR'], ['spp', 'LDR', 'LDR'], [['spp'], 'LDR']] as $salah) {
            try {
                $layanan->setIzin($this->wali->id, true, $salah);
                $this->fail('seharusnya ditolak: '.json_encode($salah));
            } catch (AppException $e) {
                $this->assertStringContainsString('urutan prioritas', $e->getMessage());
            }
        }
        $this->assertFalse($this->wali->refresh()->auto_debet);

        $layanan->setIzin($this->wali->id, true, ['LDR', 'spp']);
        $this->assertSame([true, ['LDR', 'spp']], [$this->wali->refresh()->auto_debet, $this->wali->prioritas_auto_debet]);

        $dasar = JenisBiaya::find('LDR')->only(['tipe', 'kode_coa_pendapatan', 'kode_coa_piutang', 'kode_unit', 'status', 'pengakuan']) + ['berulang' => true];
        Jenjang::create(['kode' => 'SMA', 'nama' => 'SMA', 'jumlah_tingkat' => 3]);
        JenisBiaya::create($dasar + ['kode' => 'EKS', 'nama' => 'Ekskul']);
        JenisBiaya::create($dasar + ['kode' => 'EKSA', 'nama' => 'Ekskul SMA', 'kode_jenjang' => 'SMA']);
        $this->assertSame(['LDR' => 'Laundry', 'spp' => 'SPP', 'EKS' => 'Ekskul'], AutoDebetService::urutanPrioritas($this->wali));

        // Mematikan tak menghapus urutannya.
        $layanan->setIzin($this->wali->id, false);
        $this->assertSame([false, ['LDR', 'spp']], [$this->wali->refresh()->auto_debet, $this->wali->prioritas_auto_debet]);
    }

    /** Staf melihat prioritas & hanya bisa mematikan — mengaktifkan tetap di tangan wali. */
    public function test_staf_tidak_bisa_mengaktifkan_hanya_mematikan(): void
    {
        $isian = ['kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Uji', 'telepon_ayah' => '0899', 'email_ayah' => 'bapak@contoh.id', 'nama_ibu' => 'Ibu Uji', 'status' => 'aktif'];
        $this->wali->update(['prioritas_auto_debet' => ['LDR', 'spp']]);
        $this->actingAs($this->petugas)->get(route('wali.edit', $this->wali->id))->assertOk()->assertSee('Laundry → SPP')->assertSee('name="auto_debet"', false);

        $this->actingAs($this->petugas)->put(route('wali.update', $this->wali->id), $isian + ['auto_debet' => '0'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertFalse($this->wali->refresh()->auto_debet);

        $this->actingAs($this->petugas)->get(route('wali.edit', $this->wali->id))->assertOk()->assertDontSee('name="auto_debet"', false);
        $this->actingAs($this->petugas)->put(route('wali.update', $this->wali->id), $isian + ['auto_debet' => '1'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertFalse($this->wali->refresh()->auto_debet);
    }

    public function test_auto_debet_melunasi_tagihan_lain_begitu_saldo_cukup(): void
    {
        $t = $this->tagihan('LDR', 'lain', '87500');
        $this->isiDompet('100000');

        $hasil = (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-09-01');

        $this->assertSame(1, $hasil['tagihan']);
        $this->assertSame('lunas', $t->fresh()->status);
    }

    /** 1 Jan 2027: satu keluarga gagal → yang lain tetap terpotong; kegagalannya dilaporkan, tak dilempar. */
    public function test_kegagalan_satu_keluarga_tak_menghentikan_yang_lain(): void
    {
        // Akrual tanpa akun piutang = penolakan AppException di tengah pemotongan.
        JenisBiaya::create(['kode' => 'RUSAK', 'nama' => 'Ekskul Rusak', 'tipe' => 'lain', 'berulang' => true, 'kode_coa_pendapatan' => self::PENDAPATAN,
            'kode_unit' => 'ZZLSU', 'status' => 'aktif', 'pengakuan' => 'akrual']);
        $rusak = $this->tagihan('RUSAK', 'lain', '30000');
        $rusak->update(['jatuh_tempo' => '2026-01-10']);
        $sendiri = $this->tagihan('LDR', 'lain', '20000');
        $dompet1 = $this->isiDompet('100000');

        $wali2 = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Dua', 'telepon_ibu' => '0898', 'nama' => 'Ibu Dua', 'telepon' => '0898', 'status' => 'aktif', 'auto_debet' => true]);
        $santri2 = $this->santri->replicate()->fill(['no_pendaftaran' => 'UJI-2', 'nis' => '770002', 'nama' => 'Santri Dua', 'id_wali' => $wali2->id]);
        $santri2->save();
        $lain = $this->tagihan('LDR', 'lain', '87500');
        $lain->update(['id_santri' => $santri2->id]);
        DompetWali::create(['id_wali' => $wali2->id, 'saldo' => '90000']);

        // Di dalam transaksi pemanggil (seperti penerbitan laundry): transaksinya harus tetap sehat.
        $hasil = \Illuminate\Support\Facades\DB::transaction(fn () => (new AutoDebetService)->jalankan($this->petugas->id_pengguna));

        $this->assertSame([2, 2, 1], [$hasil['tagihan'], $hasil['keluarga'], count($hasil['gagal'])]);
        $this->assertSame(0, bccomp($hasil['total'], '107500', 2));
        $this->assertStringContainsString('akun piutang', $hasil['gagal'][0]['sebab']);
        $this->assertSame(['belum_bayar', 'lunas', 'lunas'], [$rusak->refresh()->status, $sendiri->refresh()->status, $lain->refresh()->status]);
        $this->assertSame(0, bccomp($dompet1->refresh()->saldo, '80000', 2), 'yang gagal tak memotong saldo');

        $this->actingAs($this->petugas)->post(route('dompet.auto_debet'))
            ->assertSessionHas('status', fn ($p) => str_contains($p, '1 gagal') && str_contains($p, 'akun piutang'));
    }

    /** 1 Jan 2027: jadwal harian menyapu yang terlewat — dicatat atas nama wali, bertanggal hari ini, dikabarkan. */
    public function test_jadwal_harian_memotong_bertanggal_hari_ini_dan_mengabari_keluarga(): void
    {
        $this->wali->update(['email_ayah' => 'bapak@contoh.id']);
        $t = $this->tagihan('LDR', 'lain', '87500');
        $this->isiDompet('100000');

        $this->artisan('dompet:auto-debet')->expectsOutputToContain('1 tagihan dari 1 keluarga')->assertSuccessful();
        $p = \App\Models\PembayaranSantri::sole();
        $this->assertSame(['lunas', 'auto_debet', null, $this->wali->id, 'ayah'], [$t->refresh()->status, $p->metode, $p->dicatat_oleh, $p->dicatat_oleh_wali, $p->dicatat_oleh_peran]);
        $this->assertSame(now()->toDateString(), $p->tanggal->toDateString());
        $kabar = \App\Models\NotifikasiWali::where('jenis', 'auto_debet')->sole();
        $this->assertSame(['Auto-debet: Rp 87.500 dibayar dari Dompet Wali', 'tagihan'], [$kabar->judul, $kabar->kategori]);
        $this->assertStringContainsString('Sisa saldo Dompet Wali Rp 12.500', $kabar->pesan);

        // Diulang: tak ada yang dipotong, tak ada kabar baru.
        $this->artisan('dompet:auto-debet')->assertSuccessful();
        $this->assertSame([1, 1], [\App\Models\PembayaranSantri::count(), \App\Models\NotifikasiWali::where('jenis', 'auto_debet')->count()]);
        $this->assertContains('0 6 * * *', collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'dompet:auto-debet'))->pluck('expression')->all());
    }

    /** 1 Jan 2027: top-up bertanggal lampau (31 Des) tak boleh menjurnal pelunasannya di tahun yang lewat. */
    public function test_tanggal_potongan_tak_mundur_ke_tanggal_setoran(): void
    {
        $t = $this->tagihan('LDR', 'lain', '87500');
        $this->isiDompet('100000');
        (new AutoDebetService)->jalankan($this->petugas->id_pengguna, now()->subDays(5)->toDateString());
        $this->assertSame('lunas', $t->refresh()->status);
        $this->assertSame(now()->toDateString(), \App\Models\PembayaranSantri::sole()->tanggal->toDateString());
        $this->assertSame(now()->toDateString(), \App\Models\JournalEntry::sole()->tanggal->toDateString());
    }

    /** 21 Okt 2026 (opsi a): wali sedang membayar lewat VA → auto-debet tak ikut memotong dompet. */
    public function test_auto_debet_melewati_tagihan_yang_punya_va_menunggu(): void
    {
        $t = $this->tagihan('LDR', 'lain', '87500');
        $this->isiDompet('100000');
        \App\Models\TransaksiGateway::create(['order_id' => 'AW-UJI-1', 'id_wali' => $this->wali->id, 'peran' => 'ayah', 'jenis' => 'bayar_tagihan',
            'id_tagihan' => $t->id, 'nominal' => 87500, 'biaya' => 4440, 'total' => 91940, 'status' => 'menunggu']);

        $hasil = (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-09-01');

        $this->assertSame(0, $hasil['tagihan']);
        $this->assertSame('belum_bayar', $t->fresh()->status);
        $this->assertSame(0, bccomp(DompetWali::first()->saldo, '100000', 2));
    }

    /** 21 Des 2026 (keputusan user): auto-debet hanya untuk tagihan rutin bulanan — uang pangkal & lain-lain sekali jalan tak disentuh. */
    public function test_auto_debet_hanya_tagihan_rutin_bulanan(): void
    {
        $up = $this->tagihan('UP', 'uang_pangkal', '1000000');
        $tour = $this->tagihan('TOUR', 'lain', '50000');
        $this->isiDompet('2000000');

        $hasil = (new AutoDebetService)->jalankan($this->petugas->id_pengguna, '2026-09-01');

        $this->assertSame(0, $hasil['tagihan']);
        $this->assertSame('belum_bayar', $up->fresh()->status);
        $this->assertSame('belum_bayar', $tour->fresh()->status);
        $this->assertSame(0, bccomp(DompetWali::first()->saldo, '2000000', 2), 'Saldonya utuh.');
    }

    public function test_pembayaran_manual_sebagian_untuk_tagihan_lain_ditolak(): void
    {
        $t = $this->tagihan('LDR', 'lain', '87500');

        $this->expectException(AppException::class);
        $this->expectExceptionMessageMatches('/harus dilunasi sekaligus/');
        (new PembayaranSantriService)->catat([
            'id_tagihan' => $t->id, 'id_santri' => $this->santri->id,
            'tanggal' => '2026-09-01', 'nominal' => '40000',
            'kode_rekening' => self::KAS, 'metode' => 'tunai',
        ], $this->petugas->id_pengguna, 'kesantrian');
    }

    public function test_pembayaran_manual_penuh_untuk_tagihan_lain_diterima(): void
    {
        $t = $this->tagihan('LDR', 'lain', '87500');

        $bayar = (new PembayaranSantriService)->catat([
            'id_tagihan' => $t->id, 'id_santri' => $this->santri->id,
            'tanggal' => '2026-09-01', 'nominal' => '87500',
            'kode_rekening' => self::KAS, 'metode' => 'tunai',
        ], $this->petugas->id_pengguna, 'kesantrian');

        $this->assertSame(0, bccomp($bayar->nominal, '87500', 2));
    }
}
