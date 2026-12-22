<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\JalurPendaftaran;
use App\Models\Jenjang;
use App\Models\Level;
use App\Models\PersetujuanTerm;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\TermTemplate;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\JenisBiayaService;
use App\Services\Modules\SuratPernyataanService;
use App\Services\Modules\TarifService;
use App\Services\PortalWali\PendaftaranPortal;
use App\Services\PortalWali\SaklarPendaftaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MembuatGelombang;
use Tests\TestCase;

/**
 * Surat pernyataan wali PER JENIS (22 Des 2026): SDTQ, SMP/SMA, SDTQ indent, SMP/SMA indent.
 * SDTQ = jenjang tak berasrama; indent = T.A masuk setelah T.A pendaftaran yang sedang dibuka.
 * Jenjang / T.A calon diubah sehingga jenisnya berganti → wali menyetujui ulang di portal.
 */
class SuratPernyataanJenisTest extends TestCase
{
    use MembuatGelombang;
    use RefreshDatabase;

    private const TA = '2027/2028';       // T.A pendaftaran yang sedang dibuka

    private const TA_INDENT = '2028/2029';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        SaklarPendaftaran::atur(true, null);

        CoaGroup::create(['kode_grup' => 'ZZSJ', 'nama_grup' => 'Surat']);
        CoaDetail::create(['kode_coa' => '4.ZZSJ.1', 'nama_coa' => 'Pendapatan', 'kode_grup' => 'ZZSJ', 'jenis_saldo' => 'kredit']);
        BusinessUnit::create(['kode_unit' => 'ZZSJU', 'nama_unit' => 'Unit']);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'zzsj_adm', 'nama' => 'Admin', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'status' => 'aktif']);

        TahunAjaran::create(['kode' => self::TA, 'status' => 'aktif', 'default_pendaftaran' => true,
            'tanggal_mulai' => '2027-07-01', 'tanggal_selesai' => '2028-06-30']);
        TahunAjaran::create(['kode' => self::TA_INDENT, 'status' => 'aktif',
            'tanggal_mulai' => '2028-07-01', 'tanggal_selesai' => '2029-06-30']);
        Jenjang::create(['kode' => 'J001', 'nama' => 'SDTQ', 'urutan' => 1, 'jumlah_tingkat' => 6, 'berasrama' => false]);
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3, 'tingkat_mulai' => 7]);
        JalurPendaftaran::create(['kode' => '001', 'nama' => 'Reguler', 'tampil_di_portal' => true]);

        foreach (['J001', 'J002'] as $j) {
            (new JenisBiayaService)->create(['kode' => "REG-{$j}", 'nama' => "Registrasi {$j}", 'tipe' => 'registrasi',
                'kode_jenjang' => $j, 'kode_coa_pendapatan' => '4.ZZSJ.1', 'kode_unit' => 'ZZSJU']);
            foreach ([self::TA, self::TA_INDENT] as $ta) {
                (new TarifService)->simpan($ta, $j, ['-' => ['registrasi' => ['nominal' => '500000']]]);
            }
        }
        foreach ([self::TA, self::TA_INDENT] as $ta) {
            $this->buatGelombang($ta, 'G1', ['nama' => 'Gelombang 1']);
        }
    }

    private function surat(string $jenis, string $isi = ''): TermTemplate
    {
        return (new SuratPernyataanService)->create(['jenis' => $jenis, 'judul' => "Surat {$jenis}",
            'isi' => $isi ?: "Ketentuan khusus {$jenis}.", 'berlaku_mulai' => '2026-12-01'], $this->admin->id_pengguna);
    }

    private function semuaSurat(): void
    {
        foreach (array_keys(SuratPernyataanService::JENIS) as $jenis) {
            $this->surat($jenis);
        }
    }

    private function keluarga(): Wali
    {
        return Wali::create([
            'kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak Hasan', 'telepon_ayah' => '081211110000',
            'email_ayah' => 'hasan@contoh.id', 'nama_ibu' => 'Ibu Hasanah', 'nama' => 'Bapak Hasan',
            'telepon' => '081211110000', 'status' => 'aktif',
        ]);
    }

    private function sebagaiWali(Wali $wali)
    {
        return $this->actingAs($wali, 'wali')->withSession(['portal.peran' => 'ayah', 'portal.punya_sandi' => true]);
    }

    private function daftar(Wali $wali, string $jenjang, string $ta, string $nama = 'Ahmad Faqih')
    {
        $surat = SuratPernyataanService::aktif(SuratPernyataanService::jenisUntuk($jenjang, $ta));

        return $this->sebagaiWali($wali)->post(route('portal.daftar'), [
            'tahun_ajaran' => $ta, 'gelombang' => 'G1', 'setuju' => '1',
            'versi_surat' => $surat?->versi ?? 1, 'sidik_surat' => $surat ? PendaftaranPortal::sidikSurat($surat) : null,
            'nama' => $nama, 'jenis_kelamin' => 'L', 'kode_jenjang' => $jenjang,
            'tingkat' => $jenjang === 'J001' ? 1 : 7, 'jalur' => '001',
        ]);
    }

    public function test_versi_dan_versi_aktif_dihitung_per_jenis(): void
    {
        $sdtq1 = $this->surat('sdtq');
        $smp1 = $this->surat('smp_sma');
        $sdtq2 = $this->surat('sdtq');

        $this->assertSame([1, 1, 2], [$sdtq1->versi, $smp1->versi, $sdtq2->versi]);
        $this->assertSame('aktif', $smp1->status, 'versi pertama sebuah jenis langsung aktif');

        (new SuratPernyataanService)->aktifkan($sdtq2->id);
        $this->assertSame('nonaktif', $sdtq1->refresh()->status);
        $this->assertSame('aktif', $smp1->refresh()->status, 'mengaktifkan SDTQ tak menyentuh SMP/SMA');
        $this->assertSame($sdtq2->id, SuratPernyataanService::aktif('sdtq')->id);
        $this->assertNull(SuratPernyataanService::aktif('smp_sma_indent'));
    }

    public function test_jenis_dari_jenjang_berasrama_dan_ta_pendaftaran(): void
    {
        $this->assertSame('sdtq', SuratPernyataanService::jenisUntuk('J001', self::TA));
        $this->assertSame('smp_sma', SuratPernyataanService::jenisUntuk('J002', self::TA));
        $this->assertSame('sdtq_indent', SuratPernyataanService::jenisUntuk('J001', self::TA_INDENT));
        $this->assertSame('smp_sma_indent', SuratPernyataanService::jenisUntuk('J002', self::TA_INDENT));
    }

    public function test_layar_staf_satu_tab_per_jenis_dan_versi_baru_ikut_tab(): void
    {
        $this->surat('smp_sma');

        $this->actingAs($this->admin)->get(route('surat_pernyataan.index', ['jenis' => 'sdtq_indent']))->assertOk()
            ->assertSee('data-tab-jenis="sdtq"', false)->assertSee('data-tab-jenis="smp_sma_indent"', false)
            ->assertSee('Belum ada surat pernyataan SDTQ indent')
            ->assertSee(route('surat_pernyataan.create', ['jenis' => 'sdtq_indent']), false);
        $this->actingAs($this->admin)->get(route('surat_pernyataan.create', ['jenis' => 'sdtq_indent']))->assertOk()
            ->assertSee('<option value="sdtq_indent" selected>', false);

        $this->actingAs($this->admin)->post(route('surat_pernyataan.store'), [
            'jenis' => 'sdtq_indent', 'judul' => 'Surat SDTQ Indent', 'isi' => 'Isi.', 'berlaku_mulai' => '2026-12-01',
        ])->assertRedirect(route('surat_pernyataan.index', ['jenis' => 'sdtq_indent']));
        $this->assertSame('aktif', TermTemplate::where('jenis', 'sdtq_indent')->sole()->status);

        $this->actingAs($this->admin)->post(route('surat_pernyataan.store'), [
            'jenis' => 'tk', 'judul' => 'X', 'isi' => 'Isi.', 'berlaku_mulai' => '2026-12-01',
        ])->assertSessionHasErrors('jenis');
    }

    public function test_formulir_membawa_semua_jenis_dan_tanda_indent(): void
    {
        $this->semuaSurat();

        $this->sebagaiWali($this->keluarga())->get(route('portal.daftar'))->assertOk()
            ->assertSee('Ketentuan khusus sdtq_indent.')->assertSee('Ketentuan khusus smp_sma.')
            // @js meng-escape kutip menjadi \u0022.
            ->assertSee('kelompok_surat\u0022:\u0022sdtq\u0022', false)->assertSee('indent\u0022:true', false);
    }

    public function test_calon_sdtq_indent_menyetujui_surat_sdtq_indent(): void
    {
        $this->semuaSurat();
        $wali = $this->keluarga();

        $this->daftar($wali, 'J001', self::TA_INDENT)->assertRedirect(route('portal.beranda'));

        $p = PersetujuanTerm::sole();
        $this->assertSame('sdtq_indent', $p->jenis_surat);
        $this->assertSame('Ketentuan khusus sdtq_indent.', $p->isi_umum);
        $this->assertSame(['J001', self::TA_INDENT], [$p->kode_jenjang_saat_setuju, $p->tahun_ajaran_saat_setuju]);
        $this->assertSame('disetujui', $p->status);
    }

    public function test_versi_surat_jenis_lain_ditolak_dan_jenis_tanpa_surat_tak_bisa_mendaftar(): void
    {
        $this->surat('smp_sma');
        $wali = $this->keluarga();

        // SDTQ belum punya surat aktif: pendaftar SDTQ ditolak, SMP tetap bisa.
        $this->daftar($wali, 'J001', self::TA)->assertSessionHas('error', fn ($m) => str_contains($m, 'belum tersedia'));
        $this->assertSame(0, Santri::count());
        $this->daftar($wali, 'J002', self::TA, 'Adik SMP')->assertRedirect(route('portal.beranda'));

        // Sidik surat SMP/SMA dikirim untuk calon SMP/SMA indent → ditolak (wali harus membaca surat yang benar).
        $this->surat('smp_sma_indent');
        $smp = SuratPernyataanService::aktif('smp_sma');
        $this->sebagaiWali($wali)->post(route('portal.daftar'), [
            'tahun_ajaran' => self::TA_INDENT, 'gelombang' => 'G1', 'setuju' => '1', 'versi_surat' => 1,
            'sidik_surat' => PendaftaranPortal::sidikSurat($smp), 'nama' => 'Adik Indent', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'J002', 'tingkat' => 7, 'jalur' => '001',
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'diperbarui panitia'));
        $this->assertSame(1, Santri::count());
    }

    public function test_ta_calon_diubah_wali_menyetujui_ulang_surat_jenis_baru(): void
    {
        $this->semuaSurat();
        $wali = $this->keluarga();
        $this->daftar($wali, 'J001', self::TA_INDENT);
        $santri = Santri::sole();
        $santri->update(['tahun_ajaran' => self::TA, 'pernyataan_cetak_diterima_pada' => now(), 'pernyataan_cetak_diterima_oleh' => $this->admin->id_pengguna]);

        $this->assertSame('sdtq', SuratPernyataanService::perluSetujuUlang($santri->refresh()));
        $this->sebagaiWali($wali)->get(route('portal.anak', $santri->id))->assertOk()
            ->assertSee('Surat pernyataan perlu disetujui ulang')->assertSee('Ketentuan khusus sdtq.');
        $this->actingAs($this->admin)->get(route('dokumen_santri.index', $santri->id))->assertOk()
            ->assertSee('data-perlu-setuju-ulang', false)->assertSee('Disetujui di portal: SDTQ indent');

        $baru = SuratPernyataanService::aktif('sdtq');
        $this->sebagaiWali($wali)->post(route('portal.surat_ulang', $santri->id), [
            'versi_surat' => $baru->versi, 'sidik_surat' => PendaftaranPortal::sidikSurat($baru), 'setuju' => '1',
        ])->assertRedirect(route('portal.anak', $santri->id));

        $this->assertSame(['diganti', 'disetujui'], PersetujuanTerm::orderBy('id')->pluck('status')->all());
        $berlaku = SuratPernyataanService::persetujuanBerlaku($santri);
        $this->assertSame(['sdtq', 'Ketentuan khusus sdtq.', self::TA], [$berlaku->jenis_surat, $berlaku->isi_umum, $berlaku->tahun_ajaran_saat_setuju]);
        $this->assertNull($santri->refresh()->pernyataan_cetak_diterima_pada, 'hard copy surat lama tak berlaku lagi');
        $this->assertNull(SuratPernyataanService::perluSetujuUlang($santri));

        // Sudah sesuai → tak bisa disetujui ulang lagi.
        $this->sebagaiWali($wali)->post(route('portal.surat_ulang', $santri->id), [
            'versi_surat' => $baru->versi, 'setuju' => '1',
        ])->assertSessionHas('error');
        $this->assertSame(2, PersetujuanTerm::count());
    }

    public function test_anak_keluarga_lain_tak_bisa_disetujui_ulang(): void
    {
        $this->semuaSurat();
        $wali = $this->keluarga();
        $this->daftar($wali, 'J001', self::TA_INDENT);
        $santri = Santri::sole();
        $santri->update(['tahun_ajaran' => self::TA]);

        $lain = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Orang Lain', 'telepon_ayah' => '081299990000',
            'email_ayah' => 'lain@contoh.id', 'nama' => 'Orang Lain', 'telepon' => '081299990000', 'status' => 'aktif']);
        $this->sebagaiWali($lain)->post(route('portal.surat_ulang', $santri->id), ['versi_surat' => 1, 'setuju' => '1'])->assertNotFound();
    }

    public function test_bergesernya_ta_pendaftaran_tidak_memaksa_setuju_ulang(): void
    {
        $this->semuaSurat();
        $wali = $this->keluarga();
        $this->daftar($wali, 'J001', self::TA_INDENT);
        $santri = Santri::sole();

        // Tahun berikutnya PSB membuka 2028/2029: calon indent tadi tetap memegang surat indent-nya.
        TahunAjaran::where('kode', self::TA)->update(['default_pendaftaran' => false]);
        TahunAjaran::where('kode', self::TA_INDENT)->update(['default_pendaftaran' => true]);
        $this->assertNull(SuratPernyataanService::perluSetujuUlang($santri->refresh()));

        // Jenjang pindah ke yang berasrama (T.A sama): indent dipertahankan → SMP/SMA indent.
        $santri->update(['kode_jenjang' => 'J002']);
        $this->assertSame('smp_sma_indent', SuratPernyataanService::perluSetujuUlang($santri->refresh()));

        // Santri sudah aktif: tak ada lagi kewajiban menyetujui ulang.
        $santri->update(['status' => 'aktif']);
        $this->assertNull(SuratPernyataanService::perluSetujuUlang($santri->refresh()));
    }
}
