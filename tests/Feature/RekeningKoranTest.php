<?php

namespace Tests\Feature;

use App\Models\BankAccount;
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
use App\Models\RekeningKoranBaris;
use App\Models\Santri;
use App\Models\SettlementGateway;
use App\Models\TagihanSantri;
use App\Models\TahunAjaran;
use App\Models\TipeBiaya;
use App\Models\User;
use App\Models\Wali;
use App\Services\Ledger\PostingService;
use App\Services\Modules\BookTransferService;
use App\Services\Modules\KasBelumJelasService;
use App\Services\Modules\RekeningKoranService;
use App\Services\Ppsb\DompetPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UnggahRekeningKoran;
use Tests\TestCase;

/**
 * REKONSILIASI REKENING KORAN & KAS MASUK BELUM TERIDENTIFIKASI (2 Jan 2027).
 *
 * Yang dijaga: tak ada yang dibukukan sebelum Proses; uang yang sama tak tercatat dua kali; saldo bank di ERP menyusul
 * rekening koran; baris DOKU terkunci; uang belum jelas selalu sama dengan saldo akun penampungnya.
 */
class RekeningKoranTest extends TestCase
{
    use RefreshDatabase;
    use UnggahRekeningKoran;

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

    private function kas(int $nominal = 500000, string $pengirim = 'AMINAH CONTOH'): KasBelumJelas
    {
        return (new KasBelumJelasService)->catat(['kode_rekening' => self::BANK, 'tanggal' => '2026-12-22', 'nominal' => $nominal, 'pengirim' => $pengirim], $this->admin->id_pengguna);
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

    // ---- Rekonsiliasi ----

    public function test_tiap_jenis_baris_mendapat_rekomendasi_dan_deskripsi_aslinya_tampil(): void
    {
        $keluar = $this->jurnal('KasKeluar', '2026-12-22', '1.ZZRK.9', self::BANK, 75000, 'Beli alat tulis');
        $this->bukti($this->tagihan(), 500000);
        $koran = $this->unggahKoran([
            ['2026-12-22 08:00:00', 'FT1\\BNK', 'BIFAST - TRF Dari - Bank BCA AMINAH CONTOH', 500000, 'CR'],
            ['2026-12-22 09:00:00', 'FT2\\BNK', 'Pemindahbukuan Trf Dari - ORANG TAK DIKENAL', 325000, 'CR'],
            ['2026-12-22 10:00:00', 'FT3\\BNK', 'Pindah Buku - TRF Dari - YAYASAN CONTOH', 2000000, 'CR'],
            ['2026-12-22 11:00:00', 'FT4\\BNK', '0080000-NUSA SATU INTI ARTHA-142156', 900000, 'CR'],
            ['2026-12-22 12:00:00', 'FT5\\BNK', 'Bayar alat tulis', 75000, 'DB'],
            ['2026-12-22 13:00:00', 'FT6\\BNK', 'Biaya BIFAST', 2500, 'DB'],
        ]);
        $this->assertSame(['antrean', 'belum_jelas', 'pindah_buku', 'doku', 'cocok', 'nanti'], $this->saran($koran));
        $baris = (new RekeningKoranService)->susun($koran)['baris'];
        $this->assertSame([self::BANK2, [$keluar->id], false], [$baris[2]['lawan'], $baris[4]['entry_ids'], $baris[4]['ragu']]);

        $this->get(route('rekening_koran.show', $koran->id))->assertOk()
            ->assertSee('BIFAST - TRF Dari - Bank BCA AMINAH CONTOH')->assertSee('0080000-NUSA SATU INTI ARTHA-142156')->assertSee('Biaya BIFAST')
            ->assertSee('Pencairan dari DOKU dilakukan melalui Settlement DOKU')->assertSee('Dikunci');
        $this->get(route('rekening_koran.index'))->assertOk()->assertSee('6 baris');
        $this->assertSame(0, KasBelumJelas::count());
        $this->assertSame(1, JournalEntry::count(), 'pratinjau tak membukukan apa pun');
    }

    public function test_proses_membukukan_sekali_dan_saldo_erp_menyusul_bank(): void
    {
        $baris = [
            ['2026-12-22 09:00:00', 'FT2\\BNK', 'Pemindahbukuan Trf Dari - ORANG TAK DIKENAL', 325000, 'CR'],
            ['2026-12-22 10:00:00', 'FT3\\BNK', 'Pindah Buku - TRF Dari - YAYASAN CONTOH', 2000000, 'CR'],
            ['2026-12-22 13:00:00', 'FT6\\BNK', 'Biaya BIFAST', 2500, 'DB'],
        ];
        $koran = $this->unggahKoran($baris);
        $r = (new RekeningKoranService)->susun($koran)['ringkasan'];
        $this->assertSame(['2322500.00', '2325000.00', '-2500.00', '0.00'], [$r['selisih'], $r['masuk'], $r['keluar'], $r['sisa']]);

        $this->prosesKoran($koran)->assertSessionMissing('gagalKoran')->assertSessionHas('status');
        $this->assertSame([2325000.0, -2000000.0, -325000.0], $this->saldo(self::BANK, self::BANK2, self::PENAMPUNG));
        $kas = KasBelumJelas::sole();
        $this->assertSame(['ORANG TAK DIKENAL', 'FT2', '2026-12-22', 'Pemindahbukuan Trf Dari - ORANG TAK DIKENAL'], [$kas->pengirim, $kas->ft_bank, $kas->tanggal->toDateString(), $kas->keterangan]);

        // Diunggah & diproses lagi: tak bertambah. Yang tersisa hanya biaya bank.
        $this->assertSame($koran->id, $this->unggahKoran($baris)->id);
        $this->prosesKoran($koran);
        $this->assertSame(2, JournalEntry::count());
        $this->assertSame('-2500.00', (new RekeningKoranService)->susun($koran)['ringkasan']['selisih']);

        // Void kasnya → barisnya terbuka lagi.
        $this->actingAs($this->admin)->delete(route('kas_belum_jelas.void', $kas->id), ['alasan' => 'uji'])->assertSessionMissing('error');
        $this->assertSame('belum_jelas', $this->saran($koran)[0]);
    }

    public function test_pindah_buku_di_dua_rekening_koran_hanya_dicatat_sekali(): void
    {
        $satu = $this->unggahKoran([['2026-12-22 10:00:00', 'FT3\\BNK', 'Pindah Buku - TRF Dari - YAYASAN CONTOH', 2000000, 'CR']]);
        $this->prosesKoran($satu);
        $dua = $this->unggahKoran([['2026-12-22 10:00:00', 'FT3\\BNK', 'Pindah Buku - TRF Ke - PESANTREN UJI', 2000000, 'DB']], rekening: '7000000002', pemilik: 'YAYASAN CONTOH');
        $this->assertSame(['cocok'], $this->saran($dua));
        $this->prosesKoran($dua);
        $this->assertSame(1, JournalEntry::where('sumber_modul', 'PindahBuku')->count());
    }

    public function test_pindah_buku_yang_sudah_dicatat_staf_dikenali(): void
    {
        $id = (new BookTransferService)->create(['kode_rekening_asal' => self::BANK2, 'kode_rekening_tujuan' => self::BANK, 'nominal' => 2000000, 'tanggal' => '2026-12-22', 'keterangan' => 'operasional'], $this->admin->id_pengguna)['id'];
        $koran = $this->unggahKoran([['2026-12-22 10:00:00', 'FT3\\BNK', 'TRF Dari - YAYASAN CONTOH', 2000000, 'CR']]);
        $this->assertSame(['cocok'], $this->saran($koran));
        $this->prosesKoran($koran);
        $this->assertSame([[$id]], RekeningKoranBaris::pluck('entry_ids')->all());
    }

    public function test_baris_doku_terkunci_walau_isian_dipalsukan(): void
    {
        $koran = $this->unggahKoran([['2026-12-22 11:00:00', 'FT4\\BNK', '0080000-NUSA SATU INTI ARTHA-142156', 900000, 'CR']]);
        $this->prosesKoran($koran, ['FT4' => ['pilih' => 'belum_jelas']]);
        $this->assertSame([0, 0], [KasBelumJelas::count(), JournalEntry::count()]);
        $this->assertSame(['doku'], $this->saran($koran));

        // Laporan settlement DOKU-nya lalu diunggah (di modulnya sendiri): jumlah sama → cocok.
        SettlementGateway::create(['kanal' => 'doku', 'batch_id' => 'B-UJI', 'tanggal_cair' => '2026-12-22', 'kode_rekening_tujuan' => self::BANK, 'jumlah_transaksi' => 1,
            'total_amount' => 850000, 'total_fee' => 0, 'total_cair' => 850000, 'total_biaya' => 0, 'total_selisih' => 0, 'status' => 'aktif', 'dicatat_oleh' => $this->admin->id_pengguna]);
        $this->get(route('rekening_koran.show', $koran->id))->assertSee('selisih Rp 50.000');
        $this->jurnal('SettlementDoku', '2026-12-22', self::BANK, self::INFAK, 900000, 'Settlement DOKU');
        $this->assertSame(['cocok'], $this->saran($koran));
    }

    public function test_staf_boleh_menandai_doku_dan_mengembalikannya(): void
    {
        $koran = $this->unggahKoran([['2026-12-22 11:00:00', 'FT4\\BNK', 'KLIRING MASUK 88123', 900000, 'CR']]);
        $this->prosesKoran($koran, ['FT4' => ['pilih' => 'doku']]);
        $this->assertSame(['doku'], $this->saran($koran));
        $this->prosesKoran($koran, ['FT4' => ['pilih' => 'nanti']]);
        $this->assertSame(['belum_jelas'], $this->saran($koran));
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_dilewati_wajib_beralasan_tetap_dihitung_dan_bisa_dibuka(): void
    {
        $koran = $this->unggahKoran([['2026-12-22 13:00:00', 'FT6\\BNK', 'Biaya BIFAST', 2500, 'DB']]);
        $this->prosesKoran($koran, ['FT6' => ['pilih' => 'lewati']])->assertSessionHas('gagalKoran');
        $this->prosesKoran($koran, ['FT6' => ['pilih' => 'lewati', 'catatan' => 'dicatat akhir bulan']])->assertSessionMissing('gagalKoran');
        $this->assertSame('-2500.00', (new RekeningKoranService)->susun($koran)['ringkasan']['keluar']);
        $b = RekeningKoranBaris::sole();
        $this->assertSame(['selesai', 'dicatat akhir bulan'], [$b->status, $b->catatan]);
        $this->post(route('rekening_koran.buka', $b->id))->assertSessionMissing('error');
        $this->assertSame('menunggu', $b->fresh()->status);
    }

    /** Buktinya baru diverifikasi orang lain sesudah layar dibuka → keputusan lama tak boleh membukukan uangnya lagi. */
    public function test_keadaan_berubah_sesudah_layar_dibuka_tak_dibukukan(): void
    {
        $koran = $this->unggahKoran([['2026-12-22 08:00:00', 'FT1\\BNK', 'TRF Dari - AMINAH CONTOH', 500000, 'CR']]);
        $id = RekeningKoranBaris::sole()->id;
        $p = $this->bukti($this->tagihan(), 500000);
        $this->actingAs($this->admin)->post(route('pembayaran_kesantrian.verifikasi', $p->id))->assertSessionMissing('error');
        $this->post(route('rekening_koran.proses', $koran->id), ['pilihan' => json_encode([$id => ['saran' => 'belum_jelas', 'pilih' => 'belum_jelas']])])->assertSessionHas('gagalKoran');
        $this->assertSame(0, KasBelumJelas::count());
        $this->assertSame(['cocok'], $this->saran($koran));
    }

    public function test_nama_menentukan_pasangan_saat_nominalnya_sama(): void
    {
        $lain = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Zulaikha Lestari', 'telepon_ibu' => '0822', 'email_ibu' => 'z@contoh.id', 'nama' => 'Zulaikha Lestari', 'telepon' => '0822', 'status' => 'aktif']);
        $a = $this->bukti($this->tagihan(), 500000);
        $anak = Santri::create(['no_pendaftaran' => 'ZZRK-2', 'nama' => 'KHALID', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP', 'tingkat' => 1, 'tahun_ajaran' => '2026/2027', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $lain->id]);
        $t = $this->tagihan(500000, '2026-11');
        $t->update(['id_santri' => $anak->id]);
        $b = $this->bukti($t->fresh(), 500000);
        $koran = $this->unggahKoran([
            ['2026-12-22 08:00:00', 'FT1\\BNK', 'TRF Dari - ZULAIKHA LESTARI', 500000, 'CR'],
            ['2026-12-22 08:10:00', 'FT2\\BNK', 'TRF Dari - AMINAH CONTOH', 500000, 'CR'],
            ['2026-12-22 08:20:00', 'FT3\\BNK', 'TRF Dari - SESEORANG LAGI', 500000, 'CR'],
        ]);
        $isi = (new RekeningKoranService)->susun($koran)['baris'];
        $this->assertStringContainsString($b->nomor, $isi[0]['teks']);
        $this->assertStringContainsString($a->nomor, $isi[1]['teks']);
        $this->assertSame('belum_jelas', $isi[2]['jenis']);
    }

    public function test_berkas_salah_ditolak(): void
    {
        $kirim = fn (...$a) => $this->actingAs($this->admin)->post(route('rekening_koran.unggah'), ['berkas' => $this->koran(...$a)]);
        $baris = [['2026-12-22 08:00:00', 'FT1\\BNK', 'TRF Dari - SESEORANG', 500000, 'CR']];
        $kirim([], 'Bukan FT')->assertSessionHas('error');
        $kirim($baris, rekening: '999')->assertSessionHas('error');
        $kirim($baris, akhir: 1)->assertSessionHas('error');
        $this->assertSame(0, RekeningKoranBaris::count());
    }

    // ---- Kas masuk belum teridentifikasi ----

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
        $this->actingAs($this->admin)->get(route('kas_belum_jelas.index'))->assertOk()->assertSee('Pilih akun penampungnya dulu');
        $this->post(route('kas_belum_jelas.simpan'), ['kode_rekening' => self::BANK, 'tanggal' => '2026-12-22', 'nominal' => 1000])->assertSessionHas('error');
        $this->put(route('kas_belum_jelas.akun'), ['kode_coa' => self::INFAK])->assertSessionHas('error');
        $this->put(route('kas_belum_jelas.akun'), ['kode_coa' => self::PENAMPUNG])->assertSessionMissing('error');
        $this->post(route('kas_belum_jelas.simpan'), ['kode_rekening' => self::BANK, 'tanggal' => '2026-12-22', 'nominal' => 1000])->assertSessionMissing('error');
        $this->get(route('kas_belum_jelas.index'))->assertOk()->assertDontSee('di luar layar ini');
        $this->jurnal('JurnalUmum', '2026-12-22', self::BANK, self::PENAMPUNG, 7000, 'liar');
        $this->get(route('kas_belum_jelas.index'))->assertOk()->assertSee('di luar layar ini');
    }

    public function test_hak_akses_dan_tim_keuangan_ditegakkan(): void
    {
        $kas = $this->kas();
        $staf = User::create(['username' => 'zzrk_staf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'tim_keuangan' => false, 'status' => 'aktif']);
        $this->actingAs($staf)->get(route('rekening_koran.index'))->assertForbidden();
        foreach (['kas-belum-jelas', 'rekening-koran'] as $m) {
            HakAksesModul::create(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => $m, 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true]);
        }
        $this->actingAs($staf->fresh())->get(route('kas_belum_jelas.show', $kas->id))->assertOk()->assertDontSee('Mutasikan ke');
        $this->post(route('kas_belum_jelas.mutasikan', $kas->id), ['tujuan' => 'akun', 'kode_coa' => self::INFAK, 'nominal' => 1000, 'tanggal' => '2026-12-24'])->assertSessionHas('error');
        $this->assertSame('500000.00', (string) $kas->fresh()->sisa);
    }
}
