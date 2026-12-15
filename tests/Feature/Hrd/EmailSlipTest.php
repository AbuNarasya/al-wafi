<?php

namespace Tests\Feature\Hrd;

use App\Models\Bagian;
use App\Models\HakAksesModul;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\KirimanSlip;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\VerifikasiEmail;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Notifications\SlipGajiEmail;
use App\Notifications\VerifikasiEmailSlip;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\EmailSlip;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\Penggajian;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** HRD Fase 8b — slip gaji lewat email terverifikasi, PDF dikunci sandi buatan karyawan. */
class EmailSlipTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    private const SANDI_PDF = 'rahasia-ahmad-77';

    private User $ani;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Notification::fake();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->ani = User::create(['username' => 'ani', 'nama' => 'Ani HRD', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => true, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->ani->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $res = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI, 'sandi_confirmation' => self::SANDI, 'paham' => '1']);
        $this->cookie = $res->getCookie(BrankasHrd::COOKIE)->getValue();

        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        foreach (['K001' => 'Ahmad Fauzi', 'K002' => 'Siti Aminah'] as $kode => $nama) {
            Karyawan::create(['kode' => $kode, 'nama' => $nama, 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01']);
            GajiService::tetapkan(Karyawan::find($kode), '2026-01-01', ['GAPOK' => '8000000'], null, $this->ani);
        }
        KaryawanRahasia::create(['kode_karyawan' => 'K001', 'email' => 'ahmad@contoh.test', 'no_rekening' => '7123456789']);
    }

    private function terbuka(): static
    {
        // withCredentials: permintaan JSON (postJson) tidak membawa cookie tanpa ini.
        return $this->withCredentials()->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    private function buka(): void
    {
        $this->terbuka()->get('/hrd/penggajian')->assertOk();
    }

    /** HRD kirim tautan → token diambil dari email yang "terkirim". */
    private function tautanVerifikasi(string $kode = 'K001'): string
    {
        $this->terbuka()->post("/hrd/karyawan/{$kode}/verifikasi-email")->assertSessionHas('status');
        $tautan = null;
        Notification::assertSentOnDemand(VerifikasiEmailSlip::class, function ($n, $ch, AnonymousNotifiable $ke) use (&$tautan) {
            $tautan = $n->tautan;

            return $ke->routes['mail'] === 'ahmad@contoh.test';
        });

        return substr($tautan, strrpos($tautan, '/') + 1);
    }

    /** Karyawan (tanpa login) membuka tautan & membuat sandi PDF. */
    private function karyawanVerifikasi(string $token, string $sandi = self::SANDI_PDF): void
    {
        auth()->logout();
        $this->get("/slip-gaji/verifikasi/{$token}")->assertOk()->assertSee('Ahmad Fauzi')->assertSee('Sandi PDF');
        $this->post("/slip-gaji/verifikasi/{$token}", ['sandi' => $sandi, 'sandi_confirmation' => $sandi])->assertRedirect();
        $this->get("/slip-gaji/verifikasi/{$token}")->assertOk()->assertSee('sudah terverifikasi');
        $this->buka();
    }

    public function test_verifikasi_tanpa_brankas_menyegel_sandi_lalu_slip_terkirim_terkunci_sandi(): void
    {
        $this->assertSame('belum', EmailSlip::status(KaryawanRahasia::find('K001'), 'ahmad@contoh.test'));
        $token = $this->tautanVerifikasi();
        $this->assertSame('menunggu', EmailSlip::status(KaryawanRahasia::find('K001'), 'ahmad@contoh.test'));
        $this->karyawanVerifikasi($token);

        // Sandi tak pernah tersimpan terbuka: hanya segel, dan token tersimpan terenkripsi.
        $v = VerifikasiEmail::firstOrFail();
        $mentah = \DB::table('hrd_verifikasi_email')->first();
        $this->assertStringNotContainsString(self::SANDI_PDF, (string) $mentah->sandi_tersegel);
        $this->assertStringStartsWith('hrd1:', $mentah->token);
        $this->assertNotNull($v->dipakai_pada);
        $this->assertSame('terverifikasi', EmailSlip::status(KaryawanRahasia::find('K001'), 'ahmad@contoh.test'));

        // Tautan sekali pakai.
        auth()->logout();
        $this->get("/slip-gaji/verifikasi/{$token}")->assertOk()->assertSee('sudah tidak berlaku');
        $this->buka();

        // Paket belum disetujui → ditolak.
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $this->terbuka()->postJson("/hrd/penggajian/{$paket->id}/email/kirim", [])->assertStatus(422);

        $paket->update(['status' => 'disetujui']);
        $this->terbuka()->get("/hrd/penggajian/{$paket->id}/email")->assertOk()->assertSee('Siti Aminah')->assertSee('belum ada email');
        $j = $this->terbuka()->postJson("/hrd/penggajian/{$paket->id}/email/kirim", [])->assertOk()->json();
        $this->assertSame(1, $j['terkirim']);
        $this->assertSame(0, $j['sisa']);

        // Sandi telah diserap ke data rahasia; segel & token dibuang.
        $this->assertSame(self::SANDI_PDF, KaryawanRahasia::find('K001')->sandi_slip);
        $this->assertNull(\DB::table('hrd_verifikasi_email')->value('sandi_tersegel'));
        $this->assertNull(\DB::table('hrd_verifikasi_email')->value('token'));

        $pdf = null;
        Notification::assertSentOnDemand(SlipGajiEmail::class, function (SlipGajiEmail $n, $ch, AnonymousNotifiable $ke) use (&$pdf) {
            $pdf = $n->pdf;

            return $ke->routes['mail'] === 'ahmad@contoh.test' && $n->periode === 'Januari 2026';
        });
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('/Encrypt', $pdf);
        $this->assertStringNotContainsString('Ahmad Fauzi', $pdf);    // isi terenkripsi
        Notification::assertSentOnDemandTimes(SlipGajiEmail::class, 1);   // Siti tak berverifikasi → tak dikirim

        $k = KirimanSlip::sole();
        $this->assertSame('terkirim', $k->status);
        $this->assertSame('a****@contoh.test', $k->email_samaran);
        $this->assertTrue(LogAkses::where('kejadian', 'unduh')->where('keterangan', 'like', 'Email slip gaji Januari 2026%')->exists());

        // Langkah kedua tak mengirim dua kali; kirim ulang hanya bila diminta.
        $this->assertSame(0, $this->terbuka()->postJson("/hrd/penggajian/{$paket->id}/email/kirim", [])->json('terkirim'));
        $this->assertSame(1, $this->terbuka()->postJson("/hrd/penggajian/{$paket->id}/email/kirim", ['ulang' => true])->json('terkirim'));

        // Lampiran ikut di email.
        $mail = (new SlipGajiEmail('Ahmad', 'Januari 2026', 'Al Wafi', $pdf, 'slip.pdf'))->toMail(new AnonymousNotifiable);
        $this->assertCount(1, $mail->rawAttachments);
    }

    public function test_ganti_email_membatalkan_verifikasi_dan_sandi_lama_tak_dipakai(): void
    {
        $this->karyawanVerifikasi($this->tautanVerifikasi());
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $paket->update(['status' => 'disetujui']);

        $r = KaryawanRahasia::find('K001');
        $r->email = 'ahmad.baru@contoh.test';
        $r->save();
        $this->assertSame('belum', EmailSlip::status($r->fresh(), 'ahmad.baru@contoh.test'));
        $this->assertSame(0, $this->terbuka()->postJson("/hrd/penggajian/{$paket->id}/email/kirim", [])->json('terkirim'));
        // Segel dari tautan email LAMA tidak diserap untuk email baru.
        $this->assertNull(KaryawanRahasia::find('K001')->sandi_slip);
        Notification::assertSentOnDemandTimes(SlipGajiEmail::class, 0);
    }

    public function test_tautan_kedaluwarsa_ditolak_dan_hrd_mati_404(): void
    {
        $token = $this->tautanVerifikasi();
        VerifikasiEmail::query()->update(['kedaluwarsa_pada' => now()->subMinute()]);
        auth()->logout();
        $this->get("/slip-gaji/verifikasi/{$token}")->assertOk()->assertSee('sudah tidak berlaku');
        $this->post("/slip-gaji/verifikasi/{$token}", ['sandi' => 'abcdef12', 'sandi_confirmation' => 'abcdef12'])->assertSessionHasErrors('sandi');
        $this->assertNull(KaryawanRahasia::find('K001')->email_terverifikasi_hash);

        config(['hrd.aktif' => false]);
        $this->get("/slip-gaji/verifikasi/{$token}")->assertNotFound();
    }

    public function test_tautan_baru_menggugurkan_yang_lama_dan_tanpa_email_ditolak(): void
    {
        $lama = $this->tautanVerifikasi();
        $baru = $this->tautanVerifikasi();
        $this->assertNotSame($lama, $baru);
        $this->assertSame(1, VerifikasiEmail::count());
        $this->terbuka()->post('/hrd/karyawan/K002/verifikasi-email')->assertSessionHas('error');
    }
}
