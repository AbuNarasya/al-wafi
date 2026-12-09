<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Models\HakAksesModul;
use App\Models\Jenjang;
use App\Models\Level;
use App\Models\PenangguhanKartu;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\KartuSantriService;
use App\Services\Modules\LayananDompetToko;
use App\Services\Modules\PenangguhanKartuService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * PENANGGUHAN KARTU SANTRI (9 Des 2026) — hukuman spam tap: hanya jajan yang ditolak (checklist),
 * lama bisa diatur, melekat pada santri, pulih otomatis, laporan dari ISE.
 */
class PenangguhanKartuTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-uji-ise-penangguhan';

    private Wali $wali;

    private Santri $ahmad;

    private User $staf;

    private PenangguhanKartuService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-09 08:00:00'));
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        $this->wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu Aminah', 'telepon_ibu' => '0811', 'email_ibu' => 'aminah@contoh.id',
            'nama' => 'Ibu Aminah', 'telepon' => '0811', 'status' => 'aktif']);
        $this->ahmad = Santri::create(['no_pendaftaran' => 'ZZPK-1', 'nis' => '242509001', 'nama' => 'AHMAD TANGGUH', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $this->wali->id]);
        $this->staf = User::create(['username' => 'stafpk', 'nama' => 'Staf Kartu', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->staf->id_pengguna, 'kode_modul' => 'kartu-santri', 'lihat' => true, 'buat' => true, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        (new KartuSantriService)->pasang($this->ahmad->id, '0012345678', $this->staf->id_pengguna);
        $this->svc = new PenangguhanKartuService;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tangguhkanStaf(string $jam = '4', ?string $sampai = null)
    {
        return $this->actingAs($this->staf)->post(route('kartu_santri.tangguhkan'),
            ['id_santri' => $this->ahmad->id, 'jam' => $jam, 'sampai' => $sampai, 'alasan' => 'Spam tap di gerbang']);
    }

    private function ditolak(callable $f): ?string
    {
        try {
            $f();

            return null;
        } catch (AppException $e) {
            return $e->getMessage();
        }
    }

    public function test_staf_menangguhkan_jajan_ditolak_lalu_pulih_otomatis(): void
    {
        $this->tangguhkanStaf('4')->assertSessionHas('status');
        $p = PenangguhanKartu::sole();
        $this->assertSame(['staf', '2026-12-09 12:00'], [$p->sumber, $p->sampai->format('Y-m-d H:i')]);

        $toko = app(LayananDompetToko::class);
        $pesan = $this->ditolak(fn () => $toko->cekKartu('0012345678', 5000, 'mart'));
        $this->assertStringContainsString('DITANGGUHKAN', (string) $pesan);
        $this->assertNotNull($this->ditolak(fn () => $toko->cekKartu('0012345678', 5000, 'kantin')));
        $this->assertNotNull($this->ditolak(fn () => PenangguhanKartuService::pastikanBoleh($this->ahmad->id, 'tarik_tunai')));
        // Cek saldo bukan transaksi — tetap boleh.
        $this->assertSame('AHMAD TANGGUH', $toko->cekSaldo('0012345678')['nama']);

        // Tanpa proses apa pun, lewat waktunya → kartu bisa dipakai lagi.
        Carbon::setTestNow(Carbon::parse('2026-12-09 12:00:01'));
        $this->assertNull(PenangguhanKartuService::berlaku($this->ahmad->id));
        $this->assertSame('AHMAD TANGGUH', $toko->cekKartu('0012345678', 5000, 'mart')['nama']);
    }

    public function test_checklist_menentukan_pemakaian_yang_ditolak(): void
    {
        $this->tangguhkanStaf('24');
        // Bawaan: laundry/klinik/perizinan tetap boleh, dengan keterangan untuk petugas.
        foreach (['laundry', 'klinik', 'perizinan'] as $guna) {
            $this->assertNull($this->ditolak(fn () => PenangguhanKartuService::pastikanBoleh($this->ahmad->id, $guna)));
            $this->assertStringContainsString('tetap boleh', (string) PenangguhanKartuService::peringatan($this->ahmad->id, $guna));
        }
        $this->assertNull(PenangguhanKartuService::peringatan($this->ahmad->id, 'mart'));   // ditolak, bukan diperingatkan

        // Kebijakan berubah: laundry ikut ditolak, Wafi Mart dilepas.
        $this->actingAs($this->staf)->post(route('kartu_santri.penangguhan_pengaturan'),
            ['blokir' => ['kantin', 'tarik_tunai', 'laundry'], 'durasi_bawaan_jam' => 6])->assertSessionHas('status');
        $this->assertSame(6, PenangguhanKartuService::pengaturan()['durasi_bawaan_jam']);
        $this->assertNotNull($this->ditolak(fn () => PenangguhanKartuService::pastikanBoleh($this->ahmad->id, 'laundry')));
        $this->assertSame('AHMAD TANGGUH', app(LayananDompetToko::class)->cekKartu('0012345678', 5000, 'mart')['nama']);

        // Isian liar diabaikan / ditolak.
        $this->actingAs($this->staf)->post(route('kartu_santri.penangguhan_pengaturan'),
            ['blokir' => ['bioskop'], 'durasi_bawaan_jam' => 6])->assertSessionHasErrors('blokir.0');
    }

    public function test_melekat_pada_santri_ganti_kartu_tetap_ditangguhkan(): void
    {
        $this->tangguhkanStaf('24');
        (new KartuSantriService)->pasang($this->ahmad->id, '0099887766', $this->staf->id_pengguna);   // kartu lama otomatis diblokir

        $this->assertNotNull($this->ditolak(fn () => app(LayananDompetToko::class)->cekKartu('0099887766', 5000, 'mart')));
    }

    public function test_ubah_lama_cabut_dan_tolak_ganda(): void
    {
        $this->tangguhkanStaf('', null)->assertSessionHasErrors('jam');
        $this->tangguhkanStaf('lain', '2026-12-10 07:30')->assertSessionHas('status');
        $p = PenangguhanKartu::sole();
        $this->assertSame('2026-12-10 07:30', $p->sampai->format('Y-m-d H:i'));

        // Penangguhan kedua selama yang pertama berlaku → ditolak (ubah lamanya saja).
        $this->tangguhkanStaf('4')->assertSessionHas('error');
        $this->assertSame(1, PenangguhanKartu::count());

        // Ubah: lama total 72 jam dihitung dari MULAI.
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));
        $this->actingAs($this->staf)->post(route('kartu_santri.penangguhan_ubah', $p->id), ['jam' => '72', 'alasan' => 'Diulangi'])->assertSessionHas('status');
        $this->assertSame('2026-12-12 08:00', $p->fresh()->sampai->format('Y-m-d H:i'));
        // Memendekkan sampai lewat → ditolak, harus "Cabut".
        $this->actingAs($this->staf)->post(route('kartu_santri.penangguhan_ubah', $p->id), ['jam' => '1', 'alasan' => 'x'])->assertSessionHas('error');

        $this->actingAs($this->staf)->post(route('kartu_santri.penangguhan_cabut', $p->id), ['alasan' => 'Sudah minta maaf'])->assertSessionHas('status');
        $p->refresh();
        $this->assertSame(['dicabut', $this->staf->id_pengguna], [$p->keadaan(), $p->dicabut_oleh]);
        $this->assertNull(PenangguhanKartuService::berlaku($this->ahmad->id));

        // Lama di luar batas ditolak.
        $this->tangguhkanStaf((string) (PenangguhanKartuService::MAKS_JAM + 1))->assertSessionHas('error');
    }

    public function test_hak_ubah_wajib(): void
    {
        HakAksesModul::where('id_pengguna', $this->staf->id_pengguna)->update(['ubah' => false]);
        Akses::lupakan();
        $this->tangguhkanStaf('4')->assertForbidden();
        $this->assertSame(0, PenangguhanKartu::count());
    }

    public function test_laporan_spam_dari_ise(): void
    {
        $kirim = fn (array $isi, ?string $token = self::TOKEN) => $this->withHeaders($token ? ['Authorization' => "Bearer {$token}"] : [])
            ->postJson('/api/ise/v1/kartu/tangguhkan', $isi);

        config(['services.ise.token' => '']);
        $kirim(['id' => 'SPAM-1', 'id_erp' => $this->ahmad->id])->assertNotFound();   // pintu mati tanpa token
        config(['services.ise.token' => self::TOKEN]);
        $kirim(['id' => 'SPAM-1', 'id_erp' => $this->ahmad->id], 'salah')->assertStatus(401);

        $r = $kirim(['id' => 'SPAM-1', 'id_erp' => $this->ahmad->id, 'waktu' => '2026-12-09T07:59:40+07:00', 'alasan' => '5 tap dalam 7 detik'])
            ->assertCreated()->assertJson(['status' => 'ditangguhkan', 'id_erp' => $this->ahmad->id]);
        $p = PenangguhanKartu::sole();
        $this->assertSame(['ise', 'SPAM-1', '2026-12-10 08:00'], [$p->sumber, $p->ref_ise, $p->sampai->format('Y-m-d H:i')]);   // lama bawaan 24 jam
        $this->assertStringContainsString('5 tap dalam 7 detik', $p->alasan);
        $this->assertStringContainsString('09/12 07.59', $p->alasan);

        // Kiriman ulang (id sama) & spam baru selama masih ditangguhkan → tidak ganda, TIDAK diperpanjang.
        Carbon::setTestNow(Carbon::parse('2026-12-09 15:00:00'));
        $kirim(['id' => 'SPAM-1', 'id_erp' => $this->ahmad->id])->assertOk()->assertJson(['status' => 'sudah_ditangguhkan']);
        $kirim(['id' => 'SPAM-2', 'nis' => '242509001'])->assertOk()->assertJson(['status' => 'sudah_ditangguhkan', 'sampai' => $r->json('sampai')]);
        $this->assertSame(1, PenangguhanKartu::count());

        $kirim(['id' => 'SPAM-3', 'id_erp' => 999999])->assertNotFound();
        $kirim(['id_erp' => $this->ahmad->id])->assertStatus(422);

        $this->withHeaders(['Authorization' => 'Bearer '.self::TOKEN])->getJson('/api/ise/v1/kartu/penangguhan')
            ->assertOk()->assertJson(['berlaku_untuk_absensi' => false, 'data' => [['id_erp' => $this->ahmad->id, 'nis' => '242509001']]]);

        // Sesudah hukuman habis, spam baru → penangguhan baru.
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));
        $kirim(['id' => 'SPAM-4', 'id_erp' => $this->ahmad->id])->assertCreated();
        $this->assertSame(2, PenangguhanKartu::count());
    }

    public function test_layar_staf_dan_portal_wali(): void
    {
        $this->tangguhkanStaf('4');

        $this->actingAs($this->staf)->get(route('kartu_santri.index'))->assertOk()->assertSee('Ditangguhkan s.d. 09/12 12.00');
        $this->actingAs($this->staf)->get(route('kartu_santri.index', ['tab' => 'penangguhan']))->assertOk()
            ->assertSee('AHMAD TANGGUH')->assertSee('Spam tap di gerbang')->assertSee('Cabut sekarang')
            ->assertSee('value="mart" checked', false);

        $this->actingAs($this->wali, 'wali')->withSession(['portal.peran' => 'ibu', 'portal.punya_sandi' => true])
            ->get(route('portal.anak', $this->ahmad->id))->assertOk()
            ->assertSee('Kartu sedang ditangguhkan sampai')->assertSee('belanja di kasir Wafi Mart');
    }
}
