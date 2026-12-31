<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\Donasi;
use App\Models\DompetWali;
use App\Models\JournalLine;
use App\Models\Jenjang;
use App\Models\Level;
use App\Models\MutasiDompet;
use App\Models\ProgramDonasi;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\TransaksiGateway;
use App\Models\User;
use App\Models\Wali;
use App\Services\Ledger\PostingService;
use App\Services\Modules\DanaService;
use App\Services\Modules\ProgramDonasiService;
use App\Services\PembayaranOnline\KlienDoku;
use App\Services\PortalWali\MenuPortal;
use App\Services\PortalWali\PinTransaksi;
use App\Services\Ppsb\DompetPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * PROGRAM DONASI (18 Des 2026): donasi umum → K Infaq & Sedekah; spesifik → K Titipan Donasi Spesifik bertanda dana
 * program; pencapaian & penggunaan dari buku besar; bayar dari Dompet Wali (PIN) atau VA DOKU; lonceng portal;
 * portal hanya menampilkan angka total.
 */
class ProgramDonasiTest extends TestCase
{
    use RefreshDatabase;

    private const GRP = 'ZZDN';

    private const REK = '1.1.01.003';

    private const BIAYA = '2.1.01.010';

    private const INFAQ = '4.2.01.002';

    private const TITIPAN = '2.1.01.012';

    private const PIN = '246813';

    private Wali $wali;

    private User $admin;

    private array $statusApi = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.doku.client_id' => 'BRN-UJI', 'services.doku.secret_key' => 'SK-UJI',
            'services.doku.production' => false, 'services.doku.biaya_va' => 4440]);

        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'zzdn_admin', 'nama' => 'Admin', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true, 'status' => 'aktif']);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        TahunAjaran::create(['kode' => '2026/2027', 'nama' => 'TA Uji']);
        CoaGroup::create(['kode_grup' => self::GRP, 'nama_grup' => 'Donasi']);
        foreach ([[self::REK, 'Rekening DOKU', 'debet'], [self::BIAYA, 'Titipan Biaya Admin PG', 'kredit'],
            [DompetPolicy::COA_TITIPAN['wali'], 'Titipan Dompet Wali', 'kredit'], [self::INFAQ, 'Infaq dan Sedekah', 'kredit'],
            [self::TITIPAN, 'Titipan Donasi Spesifik', 'kredit']] as [$k, $n, $s]) {
            CoaDetail::create(['kode_coa' => $k, 'nama_coa' => $n, 'kode_grup' => self::GRP, 'jenis_saldo' => $s]);
        }
        BankAccount::create(['kode_coa' => self::REK, 'nama_rekening' => 'Rekening DOKU', 'jenis_rekening' => 'bank',
            'nama_bank' => 'DOKU', 'status' => 'aktif']);
        CompanySettings::create(['id' => 1, 'nama_perusahaan' => 'Uji', 'periode_awal_pembukuan' => '2026-01-01',
            'kode_coa_donasi_umum' => self::INFAQ, 'kode_coa_donasi_spesifik' => self::TITIPAN]);

        $this->wali = $this->buatWali('Ibu Aminah', 'aminah@contoh.id');
        Santri::create(['no_pendaftaran' => 'ZZDN-1', 'nama' => 'Ahmad', 'jenis_kelamin' => 'L', 'kode_jenjang' => 'SMP',
            'tingkat' => 1, 'tahun_ajaran' => '2026/2027', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id]);
        DompetWali::create(['id_wali' => $this->wali->id, 'saldo' => 500000]);
        (new PinTransaksi($this->wali, 'ibu'))->simpan(self::PIN);

        Http::fake(function (PermintaanHttp $r) {
            if (str_ends_with($r->url(), '/checkout/v1/payment')) {
                $inv = $r['order']['invoice_number'];

                return Http::response(['message' => ['SUCCESS'], 'response' => [
                    'order' => ['invoice_number' => $inv, 'amount' => $r['order']['amount']],
                    'payment' => ['token_id' => 'TOKEN-'.$inv, 'url' => 'https://sandbox.doku.com/x/'.$inv, 'expired_date' => '20261017100000'],
                ]]);
            }
            if (preg_match('#/orders/v1/status/([^/]+)$#', $r->url(), $m)) {
                $s = $this->statusApi[urldecode($m[1])] ?? null;

                return $s ? Http::response($s) : Http::response(['error' => ['message' => 'Invoice not found']], 404);
            }

            return Http::response(['message' => ['SUCCESS']]);
        });
    }

    private function buatWali(string $nama, string $email): Wali
    {
        static $n = 0;
        $tel = '0811'.(++$n);

        return Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => $nama, 'telepon_ibu' => $tel, 'email_ibu' => $email,
            'nama' => $nama, 'telepon' => $tel, 'status' => 'aktif']);
    }

    private function sebagai(Wali $w): static
    {
        return $this->actingAs($w, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true]);
    }

    private function umum(): ProgramDonasi
    {
        return ProgramDonasi::where('jenis', 'umum')->sole();
    }

    private function programMasjid(array $ubah = []): ProgramDonasi
    {
        $this->actingAs($this->admin)->post(route('program_donasi.store'), $ubah + [
            'judul' => 'Bangun Masjid', 'deskripsi' => 'Masjid baru', 'target' => 10000000, 'status' => 'aktif',
        ])->assertSessionHasNoErrors();

        return ProgramDonasi::where('jenis', 'spesifik')->latest('id')->first();
    }

    public function test_program_spesifik_membuat_dana_terikat_dan_donasi_umum_sudah_ada(): void
    {
        $this->assertSame('aktif', $this->umum()->status);
        $p = $this->programMasjid();

        $this->assertSame('DON-001', $p->kode_dana);
        $this->assertSame('terikat_temporer', $p->dana->jenis);
        $this->assertSame('10000000.00', (string) $p->dana->target_nominal);
        $this->assertNotNull($p->diterbitkan_pada);
        $this->actingAs($this->admin)->get(route('program_donasi.index'))->assertOk()->assertSee('Bangun Masjid');
    }

    public function test_donasi_dari_dompet_wali_dijurnal_ke_titipan_bertanda_dana(): void
    {
        $p = $this->programMasjid();

        $this->sebagai($this->wali)->post(route('portal.donasi.dompet', $p->id), ['nominal' => 150000, 'pin' => self::PIN])
            ->assertRedirect(route('portal.donasi.riwayat'));

        $d = Donasi::sole();
        $this->assertSame(['dompet', '150000.00'], [$d->metode, (string) $d->nominal]);
        $this->assertSame('350000.00', (string) DompetWali::where('id_wali', $this->wali->id)->value('saldo'));
        $this->assertSame('donasi', MutasiDompet::sole()->jenis);
        $kredit = JournalLine::where('kode_coa', self::TITIPAN)->sole();
        $this->assertSame(['150000.00', 'DON-001'], [(string) $kredit->kredit, $kredit->kode_dana]);
        $this->assertSame('150000.00', (string) JournalLine::where('kode_coa', DompetPolicy::COA_TITIPAN['wali'])->sole()->debet);

        // Penggunaan lewat Kas Keluar: D Titipan Donasi Spesifik (dana) / K Kas.
        PostingService::postJournals([['referensi' => 'KK-1', 'tanggal' => now()->toDateString(), 'sumber_modul' => 'CashOut',
            'lines' => [['kode_coa' => self::TITIPAN, 'debet' => 40000, 'kredit' => 0, 'kode_dana' => 'DON-001'],
                ['kode_coa' => self::REK, 'debet' => 0, 'kredit' => 40000]]]]);
        $a = ProgramDonasiService::angka([$p->fresh()])[$p->id];
        $this->assertSame(['150000.00', '40000.00', '110000.00', 1], [$a['terkumpul'], $a['terpakai'], $a['sisa'], $a['persen']]);

        // Laporan Dana Terikat ikut membaca titipan program.
        $baris = collect((new DanaService)->laporan()['baris'])->firstWhere('kode_dana', 'DON-001');
        $this->assertSame(['150000.00', '40000.00'], [(string) $baris['diterima'], (string) $baris['terpakai']]);
    }

    public function test_pin_salah_dan_saldo_kurang_ditolak(): void
    {
        $p = $this->umum();
        $this->sebagai($this->wali)->post(route('portal.donasi.dompet', $p->id), ['nominal' => 10000, 'pin' => '000000'])
            ->assertSessionHas('error');
        $this->sebagai($this->wali)->post(route('portal.donasi.dompet', $p->id), ['nominal' => 900000, 'pin' => self::PIN])
            ->assertSessionHas('error');
        $this->assertSame(0, Donasi::count());
        $this->assertSame(0, JournalLine::count());
    }

    public function test_donasi_umum_lewat_va_dibukukan_ke_infaq_saat_lunas(): void
    {
        $p = $this->umum();
        $res = $this->sebagai($this->wali)->post(route('portal.donasi.online', $p->id), ['nominal' => 50000]);
        $t = TransaksiGateway::sole();
        $res->assertRedirect(route('portal.online.lihat', $t->order_id));
        $this->assertSame(['donasi', $p->id, '54440.00'], [$t->jenis, $t->id_program_donasi, (string) $t->total]);
        $this->assertSame(0, JournalLine::count());

        $this->statusApi[$t->order_id] = ['order' => ['invoice_number' => $t->order_id, 'amount' => 54440],
            'transaction' => ['status' => 'SUCCESS', 'date' => '2026-10-13T03:00:00Z', 'original_request_id' => 'R'],
            'service' => ['id' => 'VIRTUAL_ACCOUNT'], 'channel' => ['id' => 'VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI'],
            'virtual_account_info' => ['virtual_account_number' => '6059000012345678']];
        $body = json_encode(['order' => ['invoice_number' => $t->order_id, 'amount' => 1], 'transaction' => ['status' => 'SUCCESS']]);
        $ts = '2026-10-13T03:00:01Z';
        $this->call('POST', route('doku.notifikasi'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_CLIENT_ID' => 'BRN-UJI', 'HTTP_REQUEST_ID' => 'N1', 'HTTP_REQUEST_TIMESTAMP' => $ts,
            'HTTP_SIGNATURE' => KlienDoku::tandaTangan('BRN-UJI', 'N1', $ts, '/doku/notifikasi', $body)], $body)->assertOk();

        $this->assertSame('lunas', $t->fresh()->status);
        $d = Donasi::sole();
        $this->assertSame(['va', '50000.00', $t->id], [$d->metode, (string) $d->nominal, $d->id_transaksi_gateway]);
        $infaq = JournalLine::where('kode_coa', self::INFAQ)->sole();
        $this->assertSame(['50000.00', null], [(string) $infaq->kredit, $infaq->kode_dana]);
        $this->assertSame('54440.00', (string) JournalLine::where('kode_coa', self::REK)->sole()->debet);
        $this->assertSame('4440.00', (string) JournalLine::where('kode_coa', self::BIAYA)->sole()->kredit);
        $this->sebagai($this->wali)->get(route('portal.online.lihat', $t->order_id))->assertOk()->assertSee('Donasi Anda sudah tercatat');
    }

    public function test_lonceng_menyala_untuk_program_baru_dan_padam_setelah_dibuka(): void
    {
        $this->assertSame([], MenuPortal::lonceng($this->wali));
        $this->programMasjid();
        $this->assertArrayHasKey('donasi', MenuPortal::lonceng($this->wali->fresh()));
        $this->sebagai($this->wali)->get(route('portal.beranda'))->assertOk()->assertSee('Ada program donasi baru');

        $this->sebagai($this->wali)->get(route('portal.donasi'))->assertOk()->assertSee('Bangun Masjid');
        $this->assertSame([], MenuPortal::lonceng($this->wali->fresh()));

        // Draf tidak menyalakan lonceng dan tidak tampil.
        $this->programMasjid(['judul' => 'Karpet Masjid', 'status' => 'draf']);
        $this->assertSame([], MenuPortal::lonceng($this->wali->fresh()));
        $this->sebagai($this->wali)->get(route('portal.donasi'))->assertDontSee('Karpet Masjid');
    }

    public function test_portal_hanya_angka_total_tanpa_nama_donatur_dan_riwayat_milik_sendiri(): void
    {
        $p = $this->programMasjid();
        $this->sebagai($this->wali)->post(route('portal.donasi.dompet', $p->id), ['nominal' => 75000, 'pin' => self::PIN]);
        $lain = $this->buatWali('Bapak Lain', 'lain@contoh.id');

        $this->sebagai($lain)->get(route('portal.donasi.lihat', $p->id))->assertOk()
            ->assertSee('Rp 75.000')->assertDontSee('Ibu Aminah');
        $this->sebagai($lain)->get(route('portal.donasi.riwayat'))->assertOk()->assertSee('Belum ada donasi.');
        $this->sebagai($this->wali)->get(route('portal.donasi.riwayat'))->assertOk()->assertSee('Bangun Masjid')->assertSee('Rp 75.000');
        // Staf melihat nama keluarga pendonasi.
        $this->actingAs($this->admin)->get(route('program_donasi.edit', $p->id))->assertOk()->assertSee('Ibu Aminah');
    }

    public function test_program_selesai_dan_akun_kosong_menolak_donasi(): void
    {
        $p = $this->programMasjid();
        $this->actingAs($this->admin)->put(route('program_donasi.update', $p->id), [
            'judul' => 'Bangun Masjid', 'target' => 10000000, 'status' => 'selesai'])->assertSessionHasNoErrors();
        $this->sebagai($this->wali)->post(route('portal.donasi.dompet', $p->id), ['nominal' => 10000, 'pin' => self::PIN])
            ->assertSessionHas('error', 'Program donasi ini sudah ditutup.');
        $this->assertSame('selesai', $p->dana()->first()->status);

        CompanySettings::query()->update(['kode_coa_donasi_umum' => null]);
        $this->sebagai($this->wali)->post(route('portal.donasi.dompet', $this->umum()->id), ['nominal' => 10000, 'pin' => self::PIN])
            ->assertSessionHas('error', 'Donasi untuk program ini belum bisa diterima. Silakan hubungi pesantren.');
        $this->assertSame(0, Donasi::count());
    }

    public function test_kabar_penggunaan_tampil_di_portal_dan_program_berdonasi_tak_bisa_dihapus(): void
    {
        $p = $this->programMasjid();
        $this->actingAs($this->admin)->post(route('program_donasi.kabar.simpan', $p->id), [
            'tanggal' => now()->toDateString(), 'uraian' => 'Beli semen 20 sak', 'nominal' => 1300000])->assertSessionHasNoErrors();
        $this->sebagai($this->wali)->get(route('portal.donasi.lihat', $p->id))->assertSee('Beli semen 20 sak')->assertSee('Rp 1.300.000');

        $this->sebagai($this->wali)->post(route('portal.donasi.dompet', $p->id), ['nominal' => 10000, 'pin' => self::PIN]);
        $this->actingAs($this->admin)->delete(route('program_donasi.destroy', $p->id))->assertSessionHas('error');
        $this->assertNotNull($p->fresh());
        $this->actingAs($this->admin)->delete(route('program_donasi.destroy', $this->umum()->id))->assertSessionHas('error');
    }

    // ---- Transfer manual (30 Des 2026) ----

    private const BANK = '1.1.02.001';

    private function siapkanRekening(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        CoaDetail::create(['kode_coa' => self::BANK, 'nama_coa' => 'Bank Donasi', 'kode_grup' => self::GRP, 'jenis_saldo' => 'debet']);
        BankAccount::create(['kode_coa' => self::BANK, 'nama_rekening' => 'Bank Donasi', 'jenis_rekening' => 'bank', 'nama_bank' => 'Bank Uji',
            'no_rekening' => '000111', 'status' => 'aktif', 'tampil_di_portal' => true]);
    }

    private function kirimTransfer(ProgramDonasi $p, array $ubah = [])
    {
        return $this->sebagai($this->wali)->post(route('portal.donasi.transfer', $p->id), $ubah + ['kode_rekening' => self::BANK,
            'nominal' => 200000, 'tanggal' => now()->toDateString(), 'bukti' => \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg')]);
    }

    public function test_donasi_transfer_baru_dihitung_dan_dijurnal_setelah_diverifikasi_keuangan(): void
    {
        $this->siapkanRekening();
        $p = $this->programMasjid();
        $this->sebagai($this->wali)->get(route('portal.donasi.lihat', $p->id))->assertOk()
            ->assertSee('Transfer + bukti')->assertSee(\App\Support\MetodeBayar::CATATAN_TRANSFER);
        $this->kirimTransfer($p)->assertRedirect(route('portal.donasi.riwayat'))->assertSessionHas('status');

        $d = Donasi::sole();
        $this->assertSame(['transfer', 'menunggu_verifikasi', null], [$d->metode, $d->status, $d->journal_entry_id]);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($d->bukti_path);
        $this->assertSame(0, JournalLine::count());
        $this->assertSame('0.00', ProgramDonasiService::angka([$p])[$p->id]['terkumpul']);
        $this->sebagai($this->wali)->get(route('portal.donasi.riwayat'))->assertSee('Menunggu verifikasi')->assertSee('Total Rp 0');
        $this->sebagai($this->wali)->get(route('portal.donasi.lihat', $p->id))->assertSee('sedang diperiksa keuangan');

        // Keuangan: tampil di layar & tugas, bukti bisa dibuka, notifikasi terkirim.
        $this->actingAs($this->admin)->get(route('program_donasi.index'))->assertOk()
            ->assertSee('Donasi transfer menunggu verifikasi (1)')->assertSee('Ibu Aminah')->assertSee('0 donasi lewat portal');
        $this->actingAs($this->admin)->get(route('program_donasi.transfer.bukti', $d->id))->assertOk();
        $this->assertSame(1, \App\Models\Notification::where('jenis', ProgramDonasiService::TUGAS_TRANSFER)->where('id_pengguna', $this->admin->id_pengguna)->count());

        $this->actingAs($this->admin)->post(route('program_donasi.transfer.verifikasi', $d->id))->assertSessionHas('status');
        $d->refresh();
        $this->assertSame(['terverifikasi', $this->admin->id_pengguna], [$d->status, (int) $d->diverifikasi_oleh]);
        $this->assertNotNull($d->journal_entry_id);
        $this->assertSame('200000.00', (string) JournalLine::where('kode_coa', self::BANK)->sole()->debet);
        $kredit = JournalLine::where('kode_coa', self::TITIPAN)->sole();
        $this->assertSame(['200000.00', 'DON-001'], [(string) $kredit->kredit, $kredit->kode_dana]);
        $this->assertSame('200000.00', ProgramDonasiService::angka([$p])[$p->id]['terkumpul']);

        // Klik kedua & penolakan sesudahnya tak mengubah apa pun.
        $this->actingAs($this->admin)->post(route('program_donasi.transfer.verifikasi', $d->id))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('program_donasi.transfer.tolak', $d->id), ['alasan' => 'x'])->assertSessionHas('error');
        $this->assertSame(2, JournalLine::count());
        $this->assertSame('terverifikasi', $d->fresh()->status);
    }

    /** Transfer dari sebelum pembukuan: bertanggal hari pertama pembukuan, tanggal aslinya terbaca keuangan. */
    public function test_donasi_transfer_sebelum_pembukuan_membawa_tanggal_asli(): void
    {
        $this->siapkanRekening();
        CompanySettings::query()->update(['periode_awal_pembukuan' => now()->startOfMonth()]);
        $asli = now()->startOfMonth()->subDays(3);
        $this->kirimTransfer($this->programMasjid(), ['tanggal' => $asli->toDateString()])->assertSessionHas('status');
        $d = Donasi::sole();
        $this->assertSame(now()->startOfMonth()->toDateString(), $d->tanggal->toDateString());
        $this->actingAs($this->admin)->get(route('program_donasi.index'))->assertSee('Tanggal transfer sebenarnya '.$asli->format('d/m/Y').'.');
        $this->actingAs($this->admin)->post(route('program_donasi.transfer.verifikasi', $d->id))->assertSessionHas('status');
        $this->assertSame($d->tanggal->toDateString(), \Illuminate\Support\Carbon::parse(\App\Models\JournalEntry::sole()->tanggal)->toDateString());
    }

    public function test_donasi_transfer_ditolak_tanpa_jurnal_dan_wali_dikabari_alasannya(): void
    {
        config(['portal.terbatas' => false]);
        $this->siapkanRekening();
        $this->kirimTransfer($this->umum());
        $d = Donasi::sole();
        $this->actingAs($this->admin)->post(route('program_donasi.transfer.tolak', $d->id))->assertSessionHasErrors('alasan');
        $this->actingAs($this->admin)->post(route('program_donasi.transfer.tolak', $d->id), ['alasan' => 'Dana tidak ditemukan'])->assertSessionHas('status');

        $this->assertSame(['ditolak', 0], [$d->fresh()->status, JournalLine::count()]);
        $this->assertStringContainsString('Dana tidak ditemukan', \App\Models\NotifikasiWali::where('jenis', 'donasi_ditolak')->sole()->pesan);
        $this->sebagai($this->wali)->get(route('portal.donasi.riwayat'))->assertSee('Ditolak: Dana tidak ditemukan')->assertSee('Total Rp 0');
        $this->actingAs($this->admin)->get(route('program_donasi.index'))->assertDontSee('Donasi transfer menunggu verifikasi');
    }

    public function test_donasi_transfer_mengikuti_saklar_rekening_dan_hak_keuangan(): void
    {
        $this->siapkanRekening();
        $p = $this->umum();
        $this->kirimTransfer($p, ['nominal' => 5000])->assertSessionHas('error');
        $this->kirimTransfer($p, ['kode_rekening' => self::REK])->assertSessionHas('error');
        \Illuminate\Support\Facades\DB::table('pengaturan_metode_bayar')->update(['transfer' => false]);
        $this->kirimTransfer($p)->assertSessionHas('error');
        $this->sebagai($this->wali)->get(route('portal.donasi.lihat', $p->id))->assertOk()->assertDontSee('Transfer + bukti');
        $this->assertSame(0, Donasi::count());
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles('donasi-bukti'), 'bukti yang ditolak tak tertinggal');
        \Illuminate\Support\Facades\DB::table('pengaturan_metode_bayar')->update(['transfer' => true]);

        // Punya hak Program Donasi tetapi bukan tim keuangan → tak bisa memverifikasi.
        $this->kirimTransfer($p);
        $staf = User::create(['username' => 'zzdn_staf', 'nama' => 'Staf', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif']);
        \App\Models\HakAksesModul::create(['id_pengguna' => $staf->id_pengguna, 'kode_modul' => 'program-donasi',
            'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => true, 'menu' => true]);
        $this->actingAs($staf)->get(route('program_donasi.index'))->assertOk()->assertSee('menunggu keuangan');
        $this->actingAs($staf)->post(route('program_donasi.transfer.verifikasi', Donasi::sole()->id))->assertSessionHas('error');
        $this->assertSame(['menunggu_verifikasi', 0], [Donasi::sole()->status, JournalLine::count()]);

        // Bulannya tak bisa ditutup selama masih menunggu.
        $this->expectExceptionMessage('donasi transfer menunggu verifikasi');
        (new \App\Services\Modules\PeriodCloseService)->tutupBulan(now()->year, now()->month, $this->admin->id_pengguna, 'Admin');
    }
}
