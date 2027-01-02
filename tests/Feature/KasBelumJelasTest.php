<?php

namespace Tests\Feature;

use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationIsian;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\Dana;
use App\Models\Donasi;
use App\Models\DompetWali;
use App\Models\HakAksesModul;
use App\Models\JenisBiaya;
use App\Models\Jenjang;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\KasBelumJelas;
use App\Models\Level;
use App\Models\MutasiDompet;
use App\Models\PembayaranSantri;
use App\Models\ProgramDonasi;
use App\Models\Santri;
use App\Models\TagihanSantri;
use App\Models\TahunAjaran;
use App\Models\TipeBiaya;
use App\Models\User;
use App\Models\Wali;
use App\Services\Ledger\PostingService;
use App\Services\Modules\KasBelumJelasService;
use App\Services\Ppsb\DompetPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * KAS MASUK BELUM TERIDENTIFIKASI (2 Jan 2027) — dicatat manual, lalu dimutasikan ke pemiliknya.
 *
 * Yang dijaga: uang yang sama tak tercatat dua kali; bank didebet sekali; uang belum jelas = saldo akun penampungnya.
 */
class KasBelumJelasTest extends TestCase
{
    use RefreshDatabase;

    private const BANK = '1.ZZRK.1';

    private const BANK2 = '1.ZZRK.2';

    private const PENAMPUNG = '2.ZZRK.1';

    private const PENDAPATAN = '4.ZZRK.1';

    private const INFAK = '4.ZZRK.2';

    private const DONASI = '2.ZZRK.2';

    private User $admin;

    private Wali $wali;

    private Santri $santri;

    protected function setUp(): void
    {
        parent::setUp();
        TipeBiaya::lupakan();
        $this->travelTo('2026-12-24 08:00:00');
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'zzrk_keu', 'nama' => 'Keuangan', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true, 'status' => 'aktif']);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        TahunAjaran::create(['kode' => '2026/2027', 'nama' => 'TA Uji']);
        BusinessUnit::create(['kode_unit' => 'ZZRKU', 'nama_unit' => 'Unit']);
        CoaGroup::create(['kode_grup' => 'ZZRK', 'nama_grup' => 'Uji']);
        foreach ([[self::BANK, 'Bank Satu', 'debet'], [self::BANK2, 'Bank Dua', 'debet'], ['1.ZZRK.9', 'Piutang SPP', 'debet'], [self::PENAMPUNG, 'Kas Masuk Belum Teridentifikasi', 'kredit'],
            [self::DONASI, 'Dana Donasi', 'kredit'], [self::PENDAPATAN, 'Pendapatan SPP', 'kredit'], [self::INFAK, 'Pendapatan Infak', 'kredit'], ['5.ZZRK.1', 'Beban', 'debet'],
            [DompetPolicy::COA_TITIPAN['wali'], 'Titipan Wali', 'kredit']] as [$k, $n, $s]) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => 'ZZRK', 'jenis_saldo' => $s]);
        }
        BankAccount::create(['kode_coa' => self::BANK, 'nama_rekening' => 'BSI (7000000001) - Pesantren Uji', 'no_rekening' => '7000-000-001', 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);
        BankAccount::create(['kode_coa' => self::BANK2, 'nama_rekening' => 'BSI (7000000002) - Yayasan Contoh', 'no_rekening' => '7000000002', 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);
        CompanySettings::create(['id' => 1, 'nama_perusahaan' => 'Uji', 'periode_awal_pembukuan' => '2026-01-01', 'kode_coa_kas_belum_jelas' => self::PENAMPUNG,
            'kode_coa_donasi_spesifik' => self::DONASI, 'kode_coa_donasi_umum' => self::INFAK]);
        TipeBiaya::firstOrCreate(['kode' => 'spp'], ['nama' => 'SPP', 'perilaku' => 'spp', 'urutan' => 1, 'bawaan' => true, 'status' => 'aktif']);
        JenisBiaya::create(['kode' => 'SPP', 'nama' => 'SPP', 'tipe' => 'spp', 'kode_coa_pendapatan' => self::PENDAPATAN, 'kode_coa_piutang' => '1.ZZRK.9', 'kode_unit' => 'ZZRKU', 'status' => 'aktif']);
        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Aminah Contoh', 'telepon_ibu' => '0811', 'email_ibu' => 'aminah@contoh.id', 'nama' => 'Aminah Contoh', 'telepon' => '0811', 'status' => 'aktif']);
        $this->santri = Santri::create(['no_pendaftaran' => 'ZZRK-1', 'nis' => 'ZZ1', 'nama' => 'BUDIMAN CONTOH', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'tingkat' => 1, 'tahun_ajaran' => '2026/2027', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id]);
    }

    private function tagihan(int $nominal = 500000, string $periode = '2026-12'): TagihanSantri
    {
        return TagihanSantri::create(['id_santri' => $this->santri->id, 'kode_jenis' => 'SPP', 'perilaku' => 'spp', 'kode_jenjang' => 'SMP', 'tahun_ajaran' => '2026/2027',
            'periode' => $periode, 'nominal' => $nominal, 'sisa' => $nominal, 'status' => 'belum_bayar']);
    }

    private function bukti(TagihanSantri $t, int $nominal): PembayaranSantri
    {
        static $n = 0;

        return PembayaranSantri::create(['nomor' => 'BYR-UJI-'.(++$n), 'id_santri' => $t->id_santri, 'id_tagihan' => $t->id, 'tanggal' => '2026-12-22', 'nominal' => $nominal,
            'kode_rekening' => self::BANK, 'metode' => 'Transfer bank', 'status' => 'menunggu_verifikasi', 'dicatat_oleh' => $this->admin->id_pengguna]);
    }

    private function kas(int $nominal = 500000, string $deskripsi = 'TRF Dari - AMINAH CONTOH'): KasBelumJelas
    {
        return (new KasBelumJelasService)->catat(['kode_rekening' => self::BANK, 'tanggal' => '2026-12-22', 'nominal' => $nominal, 'deskripsi' => $deskripsi], $this->admin->id_pengguna);
    }

    private function mutasikan(KasBelumJelas $k, array $d)
    {
        return $this->actingAs($this->admin)->post(route('kas_belum_jelas.mutasikan', $k->id), $d + ['tanggal' => '2026-12-24']);
    }

    /** @return list<float> debet − kredit */
    private function saldo(string ...$kode): array
    {
        return array_map(fn ($k) => round((float) JournalLine::where('kode_coa', $k)->sum('debet') - (float) JournalLine::where('kode_coa', $k)->sum('kredit'), 2), $kode);
    }

    private function jurnal(string $sumber, string $tanggal, string $debet, string $kredit, int $nominal, string $ket): JournalEntry
    {
        return PostingService::postJournal(['referensi' => 'UJI-'.uniqid(), 'tanggal' => $tanggal, 'sumber_modul' => $sumber, 'id_pengguna' => $this->admin->id_pengguna, 'keterangan' => $ket,
            'lines' => [['kode_coa' => $debet, 'debet' => $nominal, 'kredit' => '0', 'kode_unit' => 'ZZRKU'], ['kode_coa' => $kredit, 'debet' => '0', 'kredit' => $nominal, 'kode_unit' => 'ZZRKU']]]);
    }

    private function isian(array $ganti = []): array
    {
        return $ganti + ['kode_rekening' => self::BANK, 'tanggal' => '2026-12-22', 'waktu' => '14:05:33', 'nominal' => 325000, 'no_referensi' => 'ft2abc',
            'deskripsi' => 'Pemindahbukuan Trf Dari - ORANG TAK DIKENAL', 'keterangan' => 'ditanyakan ke grup wali'];
    }

    // ---- Mencatat ----

    public function test_catat_manual_menyimpan_waktu_referensi_deskripsi_dan_keterangan(): void
    {
        $this->actingAs($this->admin)->get(route('kas_belum_jelas.index'))->assertOk()->assertSee('name="waktu"', false)->assertSee('name="no_referensi"', false)
            ->assertSee('Deskripsi di rekening koran')->assertDontSee('Nama pengirim');
        $this->post(route('kas_belum_jelas.simpan'), $this->isian())->assertSessionHasNoErrors()->assertSessionMissing('error');
        $kas = KasBelumJelas::sole();
        $this->assertSame(['22/12/2026 14:05:33', 'FT2ABC', 'Pemindahbukuan Trf Dari - ORANG TAK DIKENAL', 'ditanyakan ke grup wali'], [$kas->waktuMasuk(), $kas->no_referensi, $kas->deskripsi, $kas->keterangan]);
        $this->assertSame([325000.0, -325000.0], $this->saldo(self::BANK, self::PENAMPUNG));
        $this->get(route('kas_belum_jelas.index', ['q' => 'ft2abc']))->assertOk()->assertSee('14:05:33')->assertSee('ORANG TAK DIKENAL');
        $this->get(route('kas_belum_jelas.show', $kas->id))->assertOk()->assertSee('22/12/2026 14:05:33')->assertSee('nomor referensi FT2ABC');

        // Waktu teks bebas & boleh kosong; deskripsi wajib; masa depan ditolak.
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['waktu' => '', 'no_referensi' => '']))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['waktu' => '14.05 WIB', 'no_referensi' => '']))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['deskripsi' => '']))->assertSessionHasErrors('deskripsi');
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['tanggal' => '2026-12-25', 'no_referensi' => 'X']))->assertSessionHasErrors('tanggal');
        $this->assertSame(3, KasBelumJelas::count());
    }

    public function test_nomor_referensi_kembar_ditolak_kecuali_rekening_lain_atau_sudah_void(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('kas_belum_jelas.simpan'), $this->isian())->assertSessionMissing('error');
        $kas = KasBelumJelas::sole();
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['no_referensi' => ' FT2abc ']))->assertSessionHas('error');
        $this->assertStringContainsString($kas->nomor, session('error'));
        $this->assertSame([1, 325000.0], [KasBelumJelas::count(), $this->saldo(self::BANK)[0]]);
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['kode_rekening' => self::BANK2]))->assertSessionMissing('error');
        $this->delete(route('kas_belum_jelas.void', $kas->id), ['alasan' => 'salah nominal'])->assertSessionMissing('error');
        $this->post(route('kas_belum_jelas.simpan'), $this->isian())->assertSessionMissing('error');
        $this->assertSame(3, KasBelumJelas::count());
    }

    public function test_akun_diganti_hanya_berlaku_untuk_catatan_baru(): void
    {
        CoaDetail::create(['kode_coa' => '2.ZZRK.7', 'nama_coa' => 'Penampung Baru', 'kode_grup' => 'ZZRK', 'jenis_saldo' => 'kredit']);
        $lama = $this->kas();
        $this->actingAs($this->admin)->get(route('kas_belum_jelas.index'))->assertOk()->assertSee('Pengaturan akun')->assertSee('Diposting ke Kas Masuk Belum Teridentifikasi');
        $this->put(route('kas_belum_jelas.akun'), ['kode_coa' => '2.ZZRK.7'])->assertSessionMissing('error');
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['nominal' => 1000]))->assertSessionMissing('error');
        $this->assertSame([-500000.0, -1000.0], $this->saldo(self::PENAMPUNG, '2.ZZRK.7'));
        // Catatan lama tetap keluar dari akun lamanya, dan akun lama itu tak bisa jadi tujuan langsung.
        $this->assertArrayNotHasKey(self::PENAMPUNG, KasBelumJelasService::pilihanAkunTujuan());
        $this->mutasikan($lama, ['tujuan' => 'akun', 'kode_coa' => self::INFAK, 'nominal' => 500000])->assertSessionMissing('error');
        $this->assertSame([0.0, -1000.0], $this->saldo(self::PENAMPUNG, '2.ZZRK.7'));
    }

    // ---- Lewat Rekonsiliasi Bank ----

    private function draf(float $saldoBank, string $tanggal = '2026-12-23'): BankReconciliation
    {
        $this->actingAs($this->admin)->post(route('bank_reconciliation.store'), ['kode_coa' => self::BANK, 'tanggal' => $tanggal, 'saldo_bank' => $saldoBank])->assertSessionMissing('error');

        return BankReconciliation::where('status', 'draft')->sole();
    }

    private function kirimKas(BankReconciliation $r, array $ganti = [])
    {
        return $this->post(route('bank_reconciliation.kas_masuk', $r->id), array_diff_key($this->isian($ganti), ['kode_rekening' => 1]));
    }

    private function sesuaikan(BankReconciliation $r, array $ganti = [])
    {
        return $this->post(route('bank_reconciliation.adjustment', $r->id), $ganti + ['kode_coa_lawan' => '5.ZZRK.1', 'kode_bagian' => 'ZZBG', 'tanggal_penyesuaian' => '2026-12-20',
            'nominal_penyesuaian' => 12500.75, 'arah' => 'kurang', 'keterangan_penyesuaian' => 'Biaya admin']);
    }

    public function test_rekonsiliasi_menampung_isian_lalu_memposting_serentak_pada_tanggalnya(): void
    {
        Bagian::create(['kode_bagian' => 'ZZBG', 'nama_bagian' => 'Keuangan Uji', 'status' => 'aktif']);
        $this->jurnal('JurnalUmum', '2026-12-10', self::BANK, self::INFAK, 1000000, 'Infak');
        $r = $this->draf(1312499.25);   // 1.000.000 + 325.000 − 12.500,75
        $item = $r->items()->sole();
        $this->post(route('bank_reconciliation.toggle', [$r->id, $item->id]), ['cleared' => 1]);

        $this->kirimKas($r)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->sesuaikan($r, ['kode_bagian' => ''])->assertSessionHas('error');           // beban wajib berbagian
        $this->sesuaikan($r)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame([0, 1, 1000000.0], [KasBelumJelas::count(), JournalEntry::count(), $this->saldo(self::BANK)[0]], 'draf belum menjurnal apa pun');
        $this->get(route('bank_reconciliation.show', $r->id))->assertOk()->assertSee('ORANG TAK DIKENAL')->assertSee('Keuangan Uji')->assertSee('Simpan & posting')->assertDontSee('Belum cocok');

        $this->post(route('bank_reconciliation.finalize', $r->id))->assertSessionMissing('error');
        $kas = KasBelumJelas::sole();
        $this->assertSame(['2026-12-22', '14:05:33', 'FT2ABC', 325000.0], [$kas->tanggal->toDateString(), $kas->waktu, $kas->no_referensi, (float) $kas->sisa]);
        $this->assertSame([1312499.25, -325000.0, 12500.75], $this->saldo(self::BANK, self::PENAMPUNG, '5.ZZRK.1'));
        $adj = JournalEntry::where('sumber_modul', 'RekonsiliasiBank')->sole();
        $this->assertSame(['2026-12-20', 'ZZBG'], [substr((string) $adj->tanggal, 0, 10), $adj->lines->firstWhere('kode_coa', '5.ZZRK.1')->kode_bagian]);
        $this->assertSame('selesai', $r->fresh()->status);
        $this->get(route('bank_reconciliation.show', $r->id))->assertOk()->assertSee($kas->nomor);
        $this->post(route('bank_reconciliation.finalize', $r->id))->assertSessionHas('error');
        $this->assertSame(1, KasBelumJelas::count());

        // Mutasinya tak menyentuh bank; rekonsiliasi berikutnya tak memuat ulang yang sudah cocok.
        $this->mutasikan($kas, ['tujuan' => 'akun', 'kode_coa' => self::INFAK, 'nominal' => 325000])->assertSessionMissing('error');
        $this->assertSame(0, $this->draf(1312499.25, '2026-12-24')->items()->count());
    }

    public function test_draf_muat_ulang_ubah_hapus_dan_pengaman_isian(): void
    {
        $r = $this->draf(0);
        $this->actingAs($this->admin)->post(route('bank_reconciliation.store'), ['kode_coa' => self::BANK, 'tanggal' => '2026-12-24', 'saldo_bank' => 1])->assertSessionHas('error');

        $this->kirimKas($r)->assertSessionMissing('error');
        $i = $r->isian()->sole();
        $this->kirimKas($r)->assertSessionHas('error');                                          // referensi kembar di draf yang sama
        $this->kirimKas($r, ['tanggal' => '2026-12-24', 'no_referensi' => 'LAIN'])->assertSessionHas('error');  // lewat cut-off
        $this->kirimKas($r, ['nominal' => 400000, 'id_isian' => $i->id])->assertSessionMissing('error');
        $this->assertSame([1, 400000.0], [$r->isian()->count(), (float) $i->fresh()->nominal]);
        $this->get(route('bank_reconciliation.show', ['id' => $r->id, 'ubah' => $i->id]))->assertOk()->assertSee('Simpan perubahan');

        foreach ([self::PENAMPUNG, self::BANK] as $tertutup) {
            $this->sesuaikan($r, ['kode_coa_lawan' => $tertutup, 'kode_bagian' => ''])->assertSessionHas('error');
        }
        // Jurnal yang menyusul: diposting pun ditolak sampai dimuat.
        $this->delete(route('bank_reconciliation.isian.hapus', [$r->id, $i->id]))->assertSessionMissing('error');
        $this->jurnal('JurnalUmum', '2026-12-21', self::BANK, self::INFAK, 70000, 'Menyusul');
        $this->get(route('bank_reconciliation.show', $r->id))->assertSee('1 transaksi baru di buku besar');
        $this->post(route('bank_reconciliation.finalize', $r->id))->assertSessionHas('error');
        $this->post(route('bank_reconciliation.muat_ulang', $r->id))->assertSessionMissing('error');
        $this->post(route('bank_reconciliation.muat_ulang', $r->id));
        $this->assertSame([1, 70000.0], [$r->items()->count(), (float) $r->fresh()->saldo_buku]);

        $this->kirimKas($r);
        $this->delete(route('bank_reconciliation.destroy', $r->id))->assertSessionMissing('error');
        $this->assertSame([0, 0], [BankReconciliationIsian::count(), KasBelumJelas::count()]);
    }

    public function test_posting_gagal_satu_berarti_tak_ada_yang_terposting(): void
    {
        $r = $this->draf(325000);
        $this->kirimKas($r);
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['tanggal' => '2026-12-24', 'nominal' => 9000]))->assertSessionMissing('error');  // referensi sama, lebih dulu tercatat
        $this->post(route('bank_reconciliation.finalize', $r->id))->assertSessionHas('error');
        $this->assertSame(['draft', 1, 1], [$r->fresh()->status, KasBelumJelas::count(), JournalEntry::count()]);
    }

    public function test_pilihan_cepat_mengisi_formulir_penyesuaian(): void
    {
        $r = $this->draf(0);
        $this->put(route('bank_reconciliation.pilihan_cepat'), ['akun_admin' => self::PENAMPUNG])->assertSessionHas('error');
        $this->put(route('bank_reconciliation.pilihan_cepat'), ['akun_admin' => '5.ZZRK.1'])->assertSessionMissing('error');
        $this->get(route('bank_reconciliation.index'))->assertOk()->assertSee('1 dari 3 akun sudah diatur');
        $this->get(route('bank_reconciliation.show', ['id' => $r->id, 'cepat' => 'admin']))->assertOk()->assertSee('Biaya admin bank')->assertSee("coa: '5.ZZRK.1'", false)->assertDontSee('Pajak bagi hasil');
    }

    public function test_peringatan_uang_yang_sudah_punya_pintu_sendiri(): void
    {
        $this->bukti($this->tagihan(), 325000);
        $this->actingAs($this->admin)->post(route('kas_belum_jelas.simpan'), $this->isian())->assertSessionHas('peringatan');
        $this->assertSame(0, KasBelumJelas::count());
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['tetap' => 1]))->assertSessionMissing('peringatan');
        $this->assertSame(1, KasBelumJelas::count());

        $r = $this->draf(0);
        $this->kirimKas($r, ['nominal' => 4200000, 'no_referensi' => 'FT9', 'deskripsi' => 'MB - BPI 3513123456789 Trf Dari - SESEORANG'])->assertSessionMissing('error');
        $this->get(route('bank_reconciliation.show', $r->id))->assertOk()->assertSee('Deskripsinya seperti pencairan VA BSI')->assertSee('1 bukti,');

        // Arah sebaliknya: dana settlement dengan nomor FT atau nominal & tanggal yang sama.
        $this->assertCount(1, KasBelumJelasService::kembaranSettlement([['tanggal' => '2026-12-23', 'nominal' => '1', 'ft' => 'FT2ABC']]));
        $this->assertCount(1, KasBelumJelasService::kembaranSettlement([['tanggal' => '2026-12-22', 'nominal' => '4200000']]));
        $this->assertSame([], KasBelumJelasService::kembaranSettlement([['tanggal' => '2026-12-23', 'nominal' => '4200000', 'ft' => 'FTLAIN']]));
    }

    public function test_modul_rekening_koran_sudah_dicabut(): void
    {
        $this->actingAs($this->admin)->get('/rekening-koran')->assertNotFound();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('rekening_koran'));
        $this->get(route('pencairan_bsi.index'))->assertOk()->assertSee('Impor rekening koran BSI');
    }
    // ---- Mutasikan ----

    public function test_mutasikan_ke_tagihan_dibagi_dua_lalu_dibatalkan(): void
    {
        $t = $this->tagihan(300000);
        $kas = $this->kas();
        $this->actingAs($this->admin)->get(route('kas_belum_jelas.show', [$kas->id, 'cari' => 'budiman']))->assertOk()->assertSee('BUDIMAN CONTOH')->assertSee('sisa Rp 300.000');

        $this->mutasikan($kas, ['tujuan' => 'tagihan', 'id_tagihan' => $t->id, 'nominal' => 300000])->assertSessionMissing('error');
        $this->assertSame(['lunas', '200000.00'], [$t->fresh()->status, (string) $kas->fresh()->sisa]);
        $this->mutasikan($kas, ['tujuan' => 'dompet', 'id_wali' => $this->wali->id, 'nominal' => 200000])->assertSessionMissing('error');
        $this->assertSame(200000.0, (float) DompetWali::where('id_wali', $this->wali->id)->value('saldo'));
        // Bank hanya didebet sekali, yaitu saat uangnya dicatat.
        $this->assertSame([500000.0, 0.0], $this->saldo(self::BANK, self::PENAMPUNG));
        $this->assertNull(KasBelumJelasService::selisihBuku());
        $this->delete(route('kas_belum_jelas.void', $kas->id), ['alasan' => 'uji'])->assertSessionHas('error');

        foreach ($kas->mutasi()->get() as $m) {
            $this->delete(route('kas_belum_jelas.mutasi.void', [$kas->id, $m->id]), ['alasan' => 'salah orang'])->assertSessionMissing('error');
        }
        $this->assertSame(['belum_bayar', '300000.00', '500000.00'], [$t->fresh()->status, (string) $t->fresh()->sisa, (string) $kas->fresh()->sisa]);
        $this->assertSame([0.0, 500000.0, -500000.0], [(float) DompetWali::where('id_wali', $this->wali->id)->value('saldo'), ...$this->saldo(self::BANK, self::PENAMPUNG)]);
        $this->get(route('kas_belum_jelas.show', $kas->id))->assertOk()->assertSee('Dibatalkan');
    }

    public function test_mutasikan_ke_infak_program_dan_pengembalian(): void
    {
        $kas = $this->kas(600000);
        Dana::create(['kode_dana' => 'ZZD', 'nama_dana' => 'Masjid', 'jenis' => 'terikat_temporer', 'status' => 'aktif']);
        $p = ProgramDonasi::create(['judul' => 'Masjid', 'jenis' => 'spesifik', 'kode_dana' => 'ZZD', 'status' => 'aktif']);
        $this->mutasikan($kas, ['tujuan' => 'akun', 'kode_coa' => self::INFAK, 'kode_unit' => 'ZZRKU', 'nominal' => 100000])->assertSessionMissing('error');
        $this->mutasikan($kas, ['tujuan' => 'donasi', 'id_program' => $p->id, 'nominal' => 200000])->assertSessionMissing('error');
        $this->mutasikan($kas, ['tujuan' => 'kembali', 'nominal' => 300000])->assertSessionHas('error');
        $this->mutasikan($kas, ['tujuan' => 'kembali', 'nominal' => 300000, 'catatan' => 'salah transfer, ke rekening asal'])->assertSessionMissing('error');
        $this->assertSame([300000.0, 0.0, -100000.0, -200000.0], $this->saldo(self::BANK, self::PENAMPUNG, self::INFAK, self::DONASI));
        $this->assertSame('ZZD', JournalLine::where('kode_coa', self::DONASI)->sole()->kode_dana);
        $this->get(route('kas_belum_jelas.index', ['status' => 'selesai']))->assertOk()->assertSee($kas->nomor);
    }

    public function test_akun_tagihan_dompet_dan_rekening_tak_bisa_jadi_tujuan_langsung(): void
    {
        $kas = $this->kas();
        foreach ([self::PENDAPATAN, '1.ZZRK.9', self::BANK2, self::PENAMPUNG, self::DONASI, DompetPolicy::COA_TITIPAN['wali'], '5.ZZRK.1'] as $kode) {
            $this->mutasikan($kas, ['tujuan' => 'akun', 'kode_coa' => $kode, 'nominal' => 1000])->assertSessionHas('error');
        }
        $this->mutasikan($kas, ['tujuan' => 'akun', 'kode_coa' => self::INFAK, 'nominal' => 500001])->assertSessionHas('error');
        $this->mutasikan($kas, ['tujuan' => 'akun', 'kode_coa' => self::INFAK, 'nominal' => 1000, 'tanggal' => '2026-12-21'])->assertSessionHas('error');
        $this->assertSame('500000.00', (string) $kas->fresh()->sisa);
    }

    /** Uangnya sudah dicatat, lalu wali mengirim bukti: layar verifikasi memperingatkan, dan "Pakai uang ini" tak mendebet bank lagi. */
    public function test_bukti_menyusul_memakai_uang_yang_sudah_dicatat(): void
    {
        $kas = $this->kas();
        $t = $this->tagihan();
        $p = $this->bukti($t, 500000);
        $this->actingAs($this->admin)->get(route('pembayaran_kesantrian.index'))->assertOk()->assertSee('Uang sebesar ini sudah tercatat')->assertSee($kas->nomor);
        $this->get(route('kas_belum_jelas.show', $kas->id))->assertOk()->assertSee($p->nomor)->assertSee('nama cocok');
        $this->mutasikan($kas, ['tujuan' => 'bukti', 'bukti' => "PembayaranSantri:{$p->id}"])->assertSessionMissing('error');
        $this->assertSame(['terverifikasi', 'lunas', '0.00'], [$p->fresh()->status, $t->fresh()->status, (string) $kas->fresh()->sisa]);
        $this->assertSame([500000.0, 0.0], $this->saldo(self::BANK, self::PENAMPUNG));
        $this->get(route('pembayaran_kesantrian.index'))->assertDontSee('Uang sebesar ini sudah tercatat');
    }

    public function test_peringatan_juga_di_topup_dompet_dan_donasi(): void
    {
        $kas = $this->kas();
        $dompet = DompetWali::create(['id_wali' => $this->wali->id, 'saldo' => 0]);
        $m = MutasiDompet::create(['nomor' => 'MDP-UJI', 'pemilik' => 'wali', 'id_dompet' => $dompet->id, 'jenis' => 'topup', 'nominal' => 500000, 'saldo_setelah' => 0, 'tanggal' => '2026-12-22',
            'kode_rekening' => self::BANK, 'status' => 'menunggu_verifikasi', 'dicatat_oleh' => $this->admin->id_pengguna]);
        $p = ProgramDonasi::where('jenis', 'umum')->first() ?? ProgramDonasi::create(['judul' => 'Umum', 'jenis' => 'umum', 'status' => 'aktif']);
        $d = Donasi::create(['nomor' => 'DON-UJI', 'id_program' => $p->id, 'id_wali' => $this->wali->id, 'peran' => 'ibu', 'nominal' => 500000, 'tanggal' => '2026-12-22', 'metode' => 'transfer', 'kode_rekening' => self::BANK, 'status' => 'menunggu_verifikasi']);
        $this->actingAs($this->admin)->get(route('dompet.index'))->assertOk()->assertSee('Uang sebesar ini sudah tercatat');
        $this->get(route('program_donasi.index'))->assertOk()->assertSee('Uang sebesar ini sudah tercatat');

        $this->mutasikan($kas, ['tujuan' => 'bukti', 'bukti' => "Donasi:{$d->id}"])->assertSessionMissing('error');
        $this->assertSame([500000.0, 0.0, -500000.0], $this->saldo(self::BANK, self::PENAMPUNG, self::INFAK));
        $this->delete(route('kas_belum_jelas.mutasi.void', [$kas->id, $kas->mutasi()->sole()->id]), ['alasan' => 'salah'])->assertSessionMissing('error');
        $this->assertSame(['ditolak', '500000.00'], [$d->fresh()->status, (string) $kas->fresh()->sisa]);

        $this->mutasikan($kas, ['tujuan' => 'bukti', 'bukti' => "MutasiDompet:{$m->id}"])->assertSessionMissing('error');
        $this->assertSame([500000.0, 500000.0, 0.0], [(float) $dompet->fresh()->saldo, ...$this->saldo(self::BANK, self::PENAMPUNG)]);
    }

    public function test_akun_penampung_belum_dipilih_dan_jurnal_liar_diperingatkan(): void
    {
        CompanySettings::query()->update(['kode_coa_kas_belum_jelas' => null]);
        $this->actingAs($this->admin)->get(route('kas_belum_jelas.index'))->assertOk()->assertSee('Pilih akunnya dulu sebelum mencatat');
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['nominal' => 1000]))->assertSessionHas('error');
        $this->put(route('kas_belum_jelas.akun'), ['kode_coa' => self::INFAK])->assertSessionHas('error');
        $this->put(route('kas_belum_jelas.akun'), ['kode_coa' => self::PENAMPUNG])->assertSessionMissing('error');
        $this->post(route('kas_belum_jelas.simpan'), $this->isian(['nominal' => 1000]))->assertSessionMissing('error');
        $this->get(route('kas_belum_jelas.index'))->assertOk()->assertDontSee('di luar layar ini');
        $this->jurnal('JurnalUmum', '2026-12-22', self::BANK, self::PENAMPUNG, 7000, 'liar');
        $this->get(route('kas_belum_jelas.index'))->assertOk()->assertSee('di luar layar ini');
    }

    public function test_hak_akses_dan_tim_keuangan_ditegakkan(): void
    {
        $kas = $this->kas();
        $staf = User::create(['username' => 'zzrk_staf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'tim_keuangan' => false, 'status' => 'aktif']);
        $this->actingAs($staf)->get(route('kas_belum_jelas.index'))->assertForbidden();
        HakAksesModul::create(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => 'kas-belum-jelas', 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true]);
        $this->actingAs($staf->fresh())->get(route('kas_belum_jelas.show', $kas->id))->assertOk()->assertDontSee('Mutasikan ke');
        $this->post(route('kas_belum_jelas.mutasikan', $kas->id), ['tujuan' => 'akun', 'kode_coa' => self::INFAK, 'nominal' => 1000, 'tanggal' => '2026-12-24'])->assertSessionHas('error');
        $this->assertSame('500000.00', (string) $kas->fresh()->sisa);
    }
}
