<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\HakAksesModul;
use App\Models\JournalLine;
use App\Models\Level;
use App\Models\Mitra;
use App\Models\PenarikanMitra;
use App\Models\PenjualanMitra;
use App\Models\RelaxLayanan;
use App\Models\RelaxSesi;
use App\Models\User;
use App\Services\Modules\SaldoMitraService;
use App\Support\Akses;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * RELAX — POS layanan kursi pijat (mitra penyedia jasa, instans Wafi Mart).
 * Penghubung dompet ke ERP Al Wafi dipalsukan dengan Http::fake, sama seperti MitraKantinTest.
 */
class RelaxTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://erp.contoh.test';

    private const PIUTANG = '1.ZZRX.PIU';

    private const HUTANG = '2.ZZRX.HTM';

    private const BANK = '1.ZZRX.BNK';

    private User $staf;

    private Mitra $mitra;

    private User $akunMitra;

    private RelaxLayanan $pijat;

    protected function setUp(): void
    {
        parent::setUp();
        config(['instans.kode' => 'wafimart', 'penghubung.url' => self::URL, 'penghubung.rahasia' => str_repeat('k', 40),
            'penghubung.jeda_pastikan_ms' => 0]);
        Akses::lupakan();
        CoaGroup::create(['kode_grup' => 'ZZRX', 'nama_grup' => 'Relax']);
        foreach ([[self::PIUTANG, 'debet'], [self::HUTANG, 'kredit'], [self::BANK, 'debet']] as [$kd, $s]) {
            CoaDetail::create(['kode_coa' => $kd, 'nama_coa' => $kd, 'kode_grup' => 'ZZRX', 'jenis_saldo' => $s]);
        }
        CompanySettings::updateOrCreate(['id' => 1], ['id' => 1, 'nama_perusahaan' => 'Wafi Mart', 'periode_awal_pembukuan' => '2026-01-01',
            'kode_coa_kartu_santri' => self::PIUTANG, 'kode_coa_hutang_mitra' => self::HUTANG]);
        BankAccount::create(['kode_coa' => self::BANK, 'nama_rekening' => 'BSI Wafi Mart', 'jenis_rekening' => 'bank', 'status' => 'aktif']);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);

        $this->staf = User::create(['username' => 'kepala', 'nama' => 'Kepala Wafi Mart', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->staf->id_pengguna, 'kode_modul' => 'mitra-kantin', 'lihat' => true, 'buat' => true,
            'ubah' => true, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();

        $this->actingAs($this->staf)->post(route('mitra_kantin.store'), ['kode' => 'rx01', 'nama' => 'Relax Pijat Sehat', 'status' => 'aktif',
            'bank_nama' => 'BSI', 'bank_rekening' => '7123', 'bank_atas_nama' => 'Ani', 'penyedia_jasa' => '1'])->assertRedirect();
        $this->mitra = Mitra::sole();
        $this->actingAs($this->staf)->post(route('mitra_kantin.relax_layanan.store', $this->mitra), ['nama' => 'Pijat 30 menit', 'durasi_menit' => 30, 'harga' => 25000])->assertRedirect();
        $this->actingAs($this->staf)->post(route('mitra_kantin.relax_kursi.store', $this->mitra), ['nama' => 'Kursi 1'])->assertRedirect();
        $this->actingAs($this->staf)->post(route('mitra_kantin.akun.store', $this->mitra), ['username' => 'relaxani', 'sandi' => 'rahasia123'])->assertRedirect();
        $this->pijat = RelaxLayanan::sole();
        $this->akunMitra = User::where('username', 'relaxani')->sole();
    }

    private function fakePenghubung(): void
    {
        Http::fake([self::URL.'/*' => function (Request $r) {
            $url = $r->url();
            if (str_ends_with($url, '/potong')) {
                return Http::response(['nomor' => $r['nomor'], 'jenis' => 'potong', 'nominal' => $r['nominal'],
                    'nama' => 'AHMAD', 'sisa_saldo' => '50000.00', 'sisa_batas' => '5000.00']);
            }
            if (str_ends_with($url, '/kembalikan')) {
                return Http::response(['nomor' => $r['nomor'], 'jenis' => 'kembalikan', 'nominal' => $r['nominal'],
                    'nama' => 'AHMAD', 'sisa_saldo' => '65000.00']);
            }

            return Http::response(['nama' => 'AHMAD', 'nis' => '1001', 'sisa_batas' => '20000.00', 'perlu_pin' => false, 'punya_pin' => true]);
        }]);
    }

    private function token(): string
    {
        return $this->postJson('/api/relax/masuk', ['username' => 'relaxani', 'password' => 'rahasia123', 'perangkat' => 'Uji'])->assertOk()->json('token');
    }

    private function kursiId(): int
    {
        return \App\Models\RelaxKursi::where('id_mitra', $this->mitra->id)->value('id');
    }

    private function mulaiSesi(string $token, string $kunci = 'K-1'): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($token)->postJson('/api/relax/sesi', [
            'id_layanan' => $this->pijat->id, 'id_kursi' => $this->kursiId(), 'uid' => '0012345678', 'pin' => '482917', 'kunci' => $kunci,
        ]);
    }

    private function saldoAkun(string $coa): string
    {
        return Money::sub(JournalLine::where('kode_coa', $coa)->sum('debet'), JournalLine::where('kode_coa', $coa)->sum('kredit'));
    }

    public function test_staf_menandai_penyedia_jasa_dan_mengelola_layanan_kursi(): void
    {
        $this->assertTrue($this->mitra->fresh()->penyedia_jasa);
        $this->assertDatabaseHas('relax_layanan', ['id_mitra' => $this->mitra->id, 'nama' => 'Pijat 30 menit', 'durasi_menit' => 30]);
        $this->assertDatabaseHas('relax_kursi', ['id_mitra' => $this->mitra->id, 'nama' => 'Kursi 1']);

        // Layar staf: halaman mitra menampilkan kelola Relax; formulir mitra menampilkan centang penyedia jasa.
        $this->actingAs($this->staf)->get(route('mitra_kantin.show', $this->mitra))->assertOk()
            ->assertSee('Relax — Kursi Pijat')->assertSee('Pijat 30 menit')->assertSee('Kursi 1');
        $this->actingAs($this->staf)->get(route('mitra_kantin.edit', $this->mitra))->assertOk()
            ->assertSee('Penyedia jasa Relax (kursi pijat)');

        // Mitra yang TIDAK ditandai penyedia jasa ditolak saat masuk FE Relax.
        $this->actingAs($this->staf)->post(route('mitra_kantin.store'), ['kode' => 'kb02', 'nama' => 'Kantin Biasa', 'status' => 'aktif'])->assertRedirect();
        $biasa = Mitra::where('kode', 'KB02')->sole();
        $this->actingAs($this->staf)->post(route('mitra_kantin.akun.store', $biasa), ['username' => 'biasa', 'sandi' => 'rahasia123'])->assertRedirect();
        $this->postJson('/api/relax/masuk', ['username' => 'biasa', 'password' => 'rahasia123'])
            ->assertStatus(403)->assertJsonPath('message', 'Akun ini bukan penyedia jasa Relax — hubungi petugas Wafi Mart.');

        // Tanpa token & token salah → 401.
        $this->getJson('/api/relax/saya')->assertStatus(401);
        $this->withToken('salah')->getJson('/api/relax/saya')->assertStatus(401);

        $token = $this->token();
        $this->withToken($token)->getJson('/api/relax/saya')->assertOk()->assertJsonPath('mitra.kode', 'RX01');
        $this->withToken($token)->postJson('/api/relax/keluar')->assertOk();
        $this->withToken($token)->getJson('/api/relax/saya')->assertStatus(401);
    }

    public function test_mulai_sesi_memotong_dompet_lewat_penghubung_dan_mencatat_penjualan(): void
    {
        $this->fakePenghubung();
        $token = $this->token();
        $layanan = $this->withToken($token)->getJson('/api/relax/layanan')->assertOk();
        $this->assertEquals('25000.00', $layanan->json('layanan.0.harga'));
        $this->assertSame(30, $layanan->json('layanan.0.durasi_menit'));

        $r = $this->mulaiSesi($token)->assertStatus(201);
        $r->assertJsonPath('sesi.status', 'berhasil')->assertJsonPath('sesi.nama_layanan', 'Pijat 30 menit')
            ->assertJsonPath('sesi.nama_santri', 'AHMAD')->assertJsonPath('sesi.berjalan', true);
        $this->assertStringStartsWith('RX-', $r->json('sesi.nomor'));
        $this->assertGreaterThan(0, $r->json('sesi.sisa_detik'));

        $jual = PenjualanMitra::sole();
        $this->assertSame('berhasil', $jual->status);
        $this->assertSame('25000.00', Money::of($jual->total));
        $this->assertDatabaseHas('penjualan_mitra_rincian', ['id_penjualan_mitra' => $jual->id, 'nama' => 'Relax — Pijat 30 menit', 'jumlah' => 1]);
        $this->assertSame(1, RelaxSesi::where('id_penjualan_mitra', $jual->id)->count());

        // Penghubung menerima asal=relax + rincian layanan untuk portal wali.
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/potong') && $r['asal'] === 'relax'
            && $r['kode_toko'] === 'RX01' && $r['nama_toko'] === 'Relax Relax Pijat Sehat'
            && ($r['rincian']['barang'][0]['nama'] ?? '') === 'Relax — Pijat 30 menit');

        // Kursi yang sama tak bisa dipakai dua sesi sekaligus.
        $this->mulaiSesi($token, 'K-2')->assertStatus(422);

        // Daftar sesi aktif memuat sesi ini.
        $this->withToken($token)->getJson('/api/relax/sesi')->assertOk()->assertJsonCount(1, 'sesi');

        // Hentikan lebih awal: kursi bebas lagi, uang tidak kembali.
        $id = $r->json('sesi.id');
        $this->withToken($token)->postJson("/api/relax/sesi/{$id}/hentikan")->assertOk()->assertJsonPath('sesi.berjalan', false);
        $this->withToken($token)->getJson('/api/relax/sesi')->assertOk()->assertJsonCount(0, 'sesi');
        $this->assertSame('berhasil', $jual->fresh()->status);

        // Pemotongan ulang dengan kunci yang sama tidak memotong dua kali.
        $this->mulaiSesi($token, 'K-1')->assertStatus(201);
        $this->assertSame(1, PenjualanMitra::where('kunci_klien', 'K-1')->count());
        Http::assertSentCount(1);
    }

    public function test_kiosk_pasang_dengan_kode_dan_mulai_sesi(): void
    {
        $this->fakePenghubung();
        $token = $this->token();

        $kode = $this->withToken($token)->postJson('/api/relax/kiosk/kode', ['nama' => 'Tablet Kiosk 1'])->assertStatus(201)->json('kode');
        $this->assertSame(6, strlen($kode));
        $this->assertFalse($this->withToken($token)->getJson('/api/relax/kiosk')->assertOk()->json('perangkat.0.terpasang'));

        // Kode salah/kedaluwarsa ditolak.
        $this->postJson('/api/relax/kiosk/pasang', ['kode' => 'ZZZZZZ'])->assertStatus(422);

        $pasang = $this->postJson('/api/relax/kiosk/pasang', ['kode' => $kode])->assertOk();
        $kioskToken = $pasang->json('token');
        $this->assertSame('Relax Pijat Sehat', $pasang->json('mitra.nama'));

        // Kode sekali pakai.
        $this->postJson('/api/relax/kiosk/pasang', ['kode' => $kode])->assertStatus(422);

        // Tanpa token kiosk → 401.
        $this->flushHeaders();
        $this->getJson('/api/relax/kiosk/info')->assertStatus(401);
        $this->withHeaders(['X-Kiosk-Token' => $kioskToken])->getJson('/api/relax/kiosk/info')->assertOk()
            ->assertJsonCount(1, 'layanan')->assertJsonCount(1, 'kursi')->assertJsonPath('mitra.nama', 'Relax Pijat Sehat');

        // Kiosk boleh memulai sesi — pencatatnya akun mitra yang memasangkan kiosk.
        $r = $this->withHeaders(['X-Kiosk-Token' => $kioskToken, 'Accept' => 'application/json'])->postJson('/api/relax/kiosk/sesi', [
            'id_layanan' => $this->pijat->id, 'id_kursi' => $this->kursiId(), 'uid' => '0012345678', 'pin' => '482917', 'kunci' => 'K-9',
        ])->assertStatus(201)->assertJsonPath('sesi.status', 'berhasil');
        $this->assertSame($this->akunMitra->id_pengguna, PenjualanMitra::sole()->id_kasir);

        // Kiosk tidak bisa menarik saldo (token kiosk bukan token mitra).
        $this->withHeaders(['X-Kiosk-Token' => $kioskToken])->postJson('/api/relax/saldo/tarik', ['nominal' => 1000])->assertStatus(401);

        // Dicabut dari akun mitra → token kiosk mati.
        $this->flushHeaders();
        $perangkatId = $this->withToken($token)->getJson('/api/relax/kiosk')->json('perangkat.0.id');
        $this->withToken($token)->deleteJson("/api/relax/kiosk/{$perangkatId}")->assertOk();
        $this->flushHeaders();
        $this->withHeaders(['X-Kiosk-Token' => $kioskToken])->getJson('/api/relax/kiosk/info')->assertStatus(401);
    }

    public function test_batal_sesi_hari_yang_sama_mengembalikan_ke_dompet_santri(): void
    {
        $this->fakePenghubung();
        $token = $this->token();
        $id = $this->mulaiSesi($token)->assertStatus(201)->json('sesi.id');

        $this->withToken($token)->postJson("/api/relax/sesi/{$id}/batal", ['alasan' => 'Salah pilih paket'])
            ->assertOk()->assertJsonPath('sesi.status', 'batal')->assertJsonPath('sesi.berjalan', false);

        $jual = PenjualanMitra::sole();
        $this->assertSame('batal', $jual->status);
        $this->assertSame($jual->nomor.'-B', $jual->ref_dompet_batal);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/kembalikan') && $r['nomor_asal'] === $jual->nomor && $r['nominal'] === '25000.00');
    }

    public function test_saldo_penarikan_lewat_fe_dan_jurnal_penjualan(): void
    {
        $this->fakePenghubung();
        $token = $this->token();
        $this->mulaiSesi($token)->assertStatus(201);

        // Saldo hari ini masih tertahan (baru bisa ditarik besok).
        $this->withToken($token)->getJson('/api/relax/saldo')->assertOk()
            ->assertJsonPath('saldo.bisa_ditarik', '0.00')->assertJsonPath('saldo.tertahan', '25000.00');

        // Geser penjualan ke kemarin → bisa ditarik & masuk jurnal malam.
        PenjualanMitra::query()->update(['waktu' => now()->subDay()]);
        $this->withToken($token)->getJson('/api/relax/saldo')->assertOk()
            ->assertJsonPath('saldo.bisa_ditarik', '25000.00')->assertJsonPath('saldo.tertahan', '0.00');

        $tarik = $this->withToken($token)->postJson('/api/relax/saldo/tarik', ['nominal' => 10000, 'catatan' => 'Tarik pertama'])->assertStatus(201);
        $id = $tarik->json('penarikan.id');
        $this->assertSame('diajukan', $tarik->json('penarikan.status'));

        // Satu pengajuan menunggu dalam satu waktu.
        $this->withToken($token)->postJson('/api/relax/saldo/tarik', ['nominal' => 5000])->assertStatus(422);
        $this->withToken($token)->getJson('/api/relax/saldo')->assertOk()
            ->assertJsonPath('saldo.bisa_ditarik', '15000.00')->assertJsonPath('saldo.diajukan', '10000.00');

        // Batalkan pengajuan sendiri lalu ajukan lagi.
        $this->withToken($token)->postJson("/api/relax/saldo/tarik/{$id}/batal")->assertOk()->assertJsonPath('penarikan.status', 'dibatalkan');
        $this->assertSame('dibatalkan', PenarikanMitra::find($id)->status);

        // Jurnal ringkas malam memasukkan penjualan Relax: D Piutang ke Al Wafi / K Hutang ke Mitra Kantin.
        $hasil = app(SaldoMitraService::class)->jurnalPenjualan();
        $this->assertCount(1, $hasil);
        $this->assertSame('25000.00', $hasil[0]['total']);
        $this->assertSame('25000.00', $this->saldoAkun(self::PIUTANG));
        $this->assertSame('-25000.00', $this->saldoAkun(self::HUTANG));
    }

    public function test_mitra_bisa_menambah_dan_mengubah_layanan_dan_harganya(): void
    {
        $token = $this->token();
        $this->assertCount(1, $this->withToken($token)->getJson('/api/relax/kelola/layanan')->assertOk()->json('layanan'));

        // Tambah layanan baru.
        $baru = $this->withToken($token)->postJson('/api/relax/kelola/layanan', ['nama' => 'Pijat 15 menit', 'durasi_menit' => 15, 'harga' => 15000])
            ->assertStatus(201)->assertJsonPath('layanan.nama', 'Pijat 15 menit')->assertJsonPath('layanan.harga', '15000.00');
        $id = $baru->json('layanan.id');

        // Ubah nama, durasi, dan harga.
        $this->withToken($token)->putJson("/api/relax/kelola/layanan/{$id}", ['nama' => 'Pijat 20 menit', 'durasi_menit' => 20, 'harga' => 18000, 'aktif' => true])
            ->assertOk()->assertJsonPath('layanan.nama', 'Pijat 20 menit')->assertJsonPath('layanan.durasi_menit', 20)->assertJsonPath('layanan.harga', '18000.00');
        $this->assertDatabaseHas('relax_layanan', ['id' => $id, 'nama' => 'Pijat 20 menit', 'durasi_menit' => 20, 'harga' => '18000.00']);

        // Kasir langsung melihat harga terbaru.
        $kasir = collect($this->withToken($token)->getJson('/api/relax/layanan')->assertOk()->json('layanan'))->firstWhere('id', $id);
        $this->assertSame('18000.00', $kasir['harga']);

        // Menonaktifkan → hilang dari daftar kasir, tetap tampil di daftar kelola.
        $this->withToken($token)->putJson("/api/relax/kelola/layanan/{$id}", ['nama' => 'Pijat 20 menit', 'durasi_menit' => 20, 'harga' => 18000, 'aktif' => false])
            ->assertOk()->assertJsonPath('layanan.aktif', false);
        $this->assertNull(collect($this->withToken($token)->getJson('/api/relax/layanan')->json('layanan'))->firstWhere('id', $id));
        $this->assertNotNull(collect($this->withToken($token)->getJson('/api/relax/kelola/layanan')->json('layanan'))->firstWhere('id', $id));

        // Validasi: harga nol, durasi nol, nama kembar → 422.
        $this->withToken($token)->postJson('/api/relax/kelola/layanan', ['nama' => 'Gratis', 'durasi_menit' => 10, 'harga' => 0])->assertStatus(422);
        $this->withToken($token)->postJson('/api/relax/kelola/layanan', ['nama' => 'Nol', 'durasi_menit' => 0, 'harga' => 10000])->assertStatus(422);
        $this->withToken($token)->postJson('/api/relax/kelola/layanan', ['nama' => 'pijat 30 menit', 'durasi_menit' => 30, 'harga' => 10000])->assertStatus(422);

        // Mitra lain tak bisa mengubah layanan mitra ini (404).
        $this->actingAs($this->staf)->post(route('mitra_kantin.store'), ['kode' => 'rx99', 'nama' => 'Relax Lain', 'status' => 'aktif', 'penyedia_jasa' => '1'])->assertRedirect();
        $lain = Mitra::where('kode', 'RX99')->sole();
        $this->actingAs($this->staf)->post(route('mitra_kantin.relax_layanan.store', $lain), ['nama' => 'Pijat Lain', 'durasi_menit' => 30, 'harga' => 20000])->assertRedirect();
        $layananLain = RelaxLayanan::where('id_mitra', $lain->id)->sole();
        $this->withToken($token)->putJson("/api/relax/kelola/layanan/{$layananLain->id}", ['nama' => 'Bajak', 'durasi_menit' => 5, 'harga' => 1000])->assertNotFound();

        // Tanpa token → 401.
        $this->flushHeaders();
        $this->postJson('/api/relax/kelola/layanan', ['nama' => 'X', 'durasi_menit' => 5, 'harga' => 1000])->assertStatus(401);
    }

    public function test_tak_tersedia_di_instans_al_wafi(): void
    {
        config(['instans.kode' => 'alwafi']);
        $this->postJson('/api/relax/masuk', ['username' => 'relaxani', 'password' => 'rahasia123'])->assertStatus(404);
        $this->postJson('/api/relax/kiosk/pasang', ['kode' => 'ABCDEF'])->assertStatus(404);
    }
}
