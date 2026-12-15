<?php

namespace Tests\Feature\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\HakAksesModul;
use App\Models\Hrd\Brankas;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\PemegangKunci;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\BrankasTerkunci;
use App\Support\Akses;
use App\Support\Instans;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** HRD Fase 1 — brankas kunci data gaji (opsi B). */
class BrankasHrdTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI_A = 'sandi-brankas-ani';

    private const SANDI_B = 'sandi-brankas-budi';

    private const SANDI_IT = 'sandi-pemeliharaan-it';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        Akses::lupakan();
    }

    private function pengguna(string $u, bool $hakGaji = false, bool $admin = false): User
    {
        $user = User::create(['username' => $u, 'nama' => ucfirst($u), 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => $admin, 'status' => 'aktif'])->fresh();
        if ($hakGaji) {
            HakAksesModul::create(['id_pengguna' => $user->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true,
                'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        }
        Akses::lupakan();

        return $user;
    }

    /** Siapkan brankas sebagai $user lewat layar; kembalikan [kode cadangan, cookie kunci]. */
    private function siapkan(User $user, string $sandi = self::SANDI_A): array
    {
        $res = $this->actingAs($user)->post('/hrd/brankas/siapkan', ['sandi' => $sandi, 'sandi_confirmation' => $sandi, 'paham' => '1']);
        $res->assertOk()->assertSee('Kode Cadangan Brankas Gaji HRD');
        preg_match('/[A-Z2-7]{4}(?:-[A-Z2-7]{4}){7}/', $res->getContent(), $m);
        $this->assertNotEmpty($m, 'kode cadangan tampil');

        return [$m[0], $this->cookieKunci($res)];
    }

    /** Pengguna lain: sesi bersih (seperti peramban lain), lalu buka brankas dengan sandinya. */
    private function buka(User $user, string $sandi): ?string
    {
        $this->flushSession();
        $sebelum = LogAkses::where('kejadian', 'buka')->count();
        $res = $this->actingAs($user)->post('/hrd/brankas/buka', ['sandi' => $sandi]);

        // Berhasil = tercatat "buka". (Antrean cookie Laravel bertahan antar-permintaan di dalam satu test,
        // jadi ada-tidaknya cookie di jawaban bukan penanda yang andal.)
        return LogAkses::where('kejadian', 'buka')->count() > $sebelum ? $this->cookieKunci($res) : null;
    }

    private function cookieKunci(TestResponse $res): ?string
    {
        return $res->getCookie(BrankasHrd::COOKIE)?->getValue();
    }

    private function daftar(User $user, string $sandi): void
    {
        $this->flushSession();
        $this->actingAs($user)->post('/hrd/brankas/daftar', ['sandi' => $sandi, 'sandi_confirmation' => $sandi])->assertSessionHasNoErrors();
    }

    private function pegangan(User $user): PemegangKunci
    {
        return PemegangKunci::where('id_pengguna', $user->id_pengguna)->latest('id')->first();
    }

    public function test_modul_tertutup_selama_saklar_hrd_mati(): void
    {
        config(['hrd.aktif' => false]);
        $admin = $this->pengguna('admin', admin: true);

        $this->assertFalse(Instans::modulHidup('hrd-gaji'));
        $this->actingAs($admin)->get('/hrd/brankas')->assertNotFound();
        $this->actingAs($admin)->get('/beranda')->assertDontSee('Brankas Gaji');
    }

    public function test_modul_hrd_mati_di_instans_wafimart(): void
    {
        config(['instans.kode' => 'wafimart']);
        $this->assertFalse(Instans::modulHidup('hrd-gaji'));
    }

    public function test_siapkan_brankas_menampilkan_kode_sekali_dan_tak_menyimpan_rahasia_terbuka(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        [$kode] = $this->siapkan($ani);

        $b = Brankas::sole();
        $p = $this->pegangan($ani);
        $this->assertSame('aktif', $p->status);
        $this->assertSame('anggota', $p->jenis);
        // Tak ada kode cadangan / sandi dalam bentuk terbuka di baris mana pun.
        $semua = json_encode([$b->getAttributes(), $p->getAttributes(), DB::table('sessions')->get()]);
        $this->assertStringNotContainsString(str_replace('-', '', $kode), str_replace('-', '', $semua));
        $this->assertStringNotContainsString(self::SANDI_A, $semua);
        $this->assertTrue(LogAkses::where('kejadian', 'siapkan')->exists());

        // Tidak bisa disiapkan dua kali.
        $this->actingAs($ani)->post('/hrd/brankas/siapkan', ['sandi' => 'sandi-lain-12345', 'sandi_confirmation' => 'sandi-lain-12345', 'paham' => '1'])
            ->assertSessionHasErrors('sandi');
    }

    public function test_hanya_hak_eksplisit_yang_boleh_menyiapkan_admin_tidak(): void
    {
        $admin = $this->pengguna('admin', admin: true);
        $this->actingAs($admin)->get('/hrd/brankas')->assertOk()->assertSee('Brankas belum disiapkan');
        $this->actingAs($admin)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI_A, 'sandi_confirmation' => self::SANDI_A, 'paham' => '1'])
            ->assertForbidden();

        $biasa = $this->pengguna('biasa');
        $this->actingAs($biasa)->get('/hrd/brankas')->assertForbidden();
    }

    public function test_pendaftar_baru_harus_disetujui_anggota_lalu_bisa_membuka(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $budi = $this->pengguna('budi', hakGaji: true);
        $this->siapkan($ani);

        $this->daftar($budi, self::SANDI_B);
        $this->assertSame('menunggu', $this->pegangan($budi)->status);
        $this->assertNull($this->buka($budi, self::SANDI_B), 'belum disetujui → tak bisa membuka');

        $cAni = $this->buka($ani, self::SANDI_A);
        $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)
            ->post('/hrd/brankas/pemegang/'.$this->pegangan($budi)->id.'/setujui')->assertSessionHasNoErrors();
        $this->assertSame('aktif', $this->pegangan($budi)->status);

        $this->assertNotNull($this->buka($budi, self::SANDI_B));
    }

    public function test_menyetujui_butuh_brankas_terbuka(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $budi = $this->pengguna('budi', hakGaji: true);
        $this->siapkan($ani);
        $this->daftar($budi, self::SANDI_B);

        // Ani login tetapi brankas tak terbuka (sesi baru, tanpa cookie kunci).
        $this->flushSession();
        $this->actingAs($ani)->post('/hrd/brankas/pemegang/'.$this->pegangan($budi)->id.'/setujui');
        $this->assertSame('menunggu', $this->pegangan($budi)->status);
    }

    public function test_sesi_server_tanpa_cookie_peramban_tidak_membuka_brankas(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $this->siapkan($ani);
        $this->assertNotNull($this->buka($ani, self::SANDI_A));

        Route::middleware(['web', 'auth', 'brankas.hrd'])->get('/_uji-gaji', fn () => 'ISI GAJI');
        // Sesi masih memegang kunci terbungkus, tetapi cookie peramban tak dikirim → tetap terkunci.
        $this->actingAs($ani)->get('/_uji-gaji')->assertRedirect(route('hrd.brankas.index'));
    }

    public function test_gerbang_data_gaji_lolos_hanya_bila_brankas_terbuka(): void
    {
        Route::middleware(['web', 'auth', 'brankas.hrd'])->get('/_uji-gaji', fn () => 'ISI GAJI');
        $ani = $this->pengguna('ani', hakGaji: true);
        $admin = $this->pengguna('admin', admin: true);
        $this->siapkan($ani);

        $this->flushSession();
        $this->actingAs($admin)->get('/_uji-gaji')->assertRedirect(route('hrd.brankas.index'));

        $c = $this->buka($ani, self::SANDI_A);
        $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($ani)->get('/_uji-gaji')->assertOk()->assertSee('ISI GAJI');
    }

    public function test_sandi_salah_ditolak_dan_tercatat(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $this->siapkan($ani);

        $this->assertNull($this->buka($ani, 'bukan-sandinya-123'));
        $this->assertTrue(LogAkses::where('kejadian', 'sandi_salah')->where('id_pengguna', $ani->id_pengguna)->exists());
    }

    public function test_kolom_rahasia_terenkripsi_di_database_dan_terkunci_tanpa_brankas(): void
    {
        Schema::create('hrd_uji_gaji', function ($t) {
            $t->id();
            $t->text('gaji_pokok')->nullable();
        });
        $model = new class extends Model
        {
            protected $table = 'hrd_uji_gaji';

            public $timestamps = false;

            protected $guarded = [];

            protected $casts = ['gaji_pokok' => RahasiaHrd::class];
        };

        $ani = $this->pengguna('ani', hakGaji: true);
        $this->actingAs($ani);
        BrankasHrd::siapkan($ani, self::SANDI_A);

        $baris = $model->newQuery()->create(['gaji_pokok' => 4750000]);
        $mentah = DB::table('hrd_uji_gaji')->value('gaji_pokok');
        $this->assertStringStartsWith('hrd1:', $mentah);
        $this->assertStringNotContainsString('4750000', $mentah);
        $this->assertSame('4750000', $model->newQuery()->find($baris->id)->gaji_pokok);

        BrankasHrd::kunci();
        $this->expectException(BrankasTerkunci::class);
        $model->newQuery()->find($baris->id)->gaji_pokok;
    }

    public function test_terkunci_otomatis_setelah_30_menit_diam(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $this->siapkan($ani);
        $c = $this->buka($ani, self::SANDI_A);
        Route::middleware(['web', 'auth', 'brankas.hrd'])->get('/_uji-gaji', fn () => 'ISI GAJI');

        $this->travel(29)->minutes();
        $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($ani)->get('/_uji-gaji')->assertOk();
        $this->travel(31)->minutes();
        $this->withCookie(BrankasHrd::COOKIE, $c)->actingAs($ani)->get('/_uji-gaji')->assertRedirect(route('hrd.brankas.index'));
    }

    public function test_izin_pemeliharaan_it_berwaktu(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $it = $this->pengguna('it', admin: true);
        $this->siapkan($ani);

        $this->flushSession();
        $this->actingAs($it)->post('/hrd/brankas/pemeliharaan', ['alasan' => 'Memeriksa galat hitung gaji', 'lama_jam' => 2,
            'sandi' => self::SANDI_IT, 'sandi_confirmation' => self::SANDI_IT])->assertSessionHasNoErrors();
        $izin = $this->pegangan($it);
        $this->assertSame(['pemeliharaan', 'menunggu'], [$izin->jenis, $izin->status]);

        $cAni = $this->buka($ani, self::SANDI_A);
        $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)->post("/hrd/brankas/pemegang/{$izin->id}/setujui")->assertSessionHasNoErrors();

        $cIt = $this->buka($it, self::SANDI_IT);
        $this->assertNotNull($cIt);
        // IT tidak bisa menyetujui siapa pun (bukan anggota).
        $this->withCookie(BrankasHrd::COOKIE, $cIt)->actingAs($it)->post("/hrd/brankas/pemegang/{$izin->id}/cabut")->assertSessionHasErrors('pemegang');

        $this->travel(3)->hours();
        $this->assertNull($this->buka($it, self::SANDI_IT), 'izin lewat waktu → tak bisa membuka');
        $this->assertSame('berakhir', $izin->fresh()->status);
        $this->assertNull($izin->fresh()->kunci_data_tersegel);
    }

    public function test_jadwal_bersihkan_mengakhiri_izin_kedaluwarsa(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $it = $this->pengguna('it', admin: true);
        $this->siapkan($ani);
        $this->flushSession();
        $this->actingAs($it)->post('/hrd/brankas/pemeliharaan', ['alasan' => 'Migrasi data gaji', 'lama_jam' => 1,
            'sandi' => self::SANDI_IT, 'sandi_confirmation' => self::SANDI_IT]);
        $cAni = $this->buka($ani, self::SANDI_A);
        $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)->post('/hrd/brankas/pemegang/'.$this->pegangan($it)->id.'/setujui');

        $this->travel(2)->hours();
        $this->artisan('hrd:bersihkan-izin')->assertSuccessful();
        $this->assertSame('berakhir', $this->pegangan($it)->status);
    }

    public function test_cabut_anggota_dan_anggota_terakhir_tak_bisa_dicabut(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $budi = $this->pengguna('budi', hakGaji: true);
        $this->siapkan($ani);
        $cAni = $this->buka($ani, self::SANDI_A);
        $idAni = $this->pegangan($ani)->id;

        $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)->post("/hrd/brankas/pemegang/{$idAni}/cabut")->assertSessionHasErrors('pemegang');

        $this->daftar($budi, self::SANDI_B);
        $cAni = $this->buka($ani, self::SANDI_A);
        $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)->post('/hrd/brankas/pemegang/'.$this->pegangan($budi)->id.'/setujui');
        $cAni = $this->buka($ani, self::SANDI_A);
        $this->withCookie(BrankasHrd::COOKIE, $cAni)->actingAs($ani)->post('/hrd/brankas/pemegang/'.$this->pegangan($budi)->id.'/cabut')->assertSessionHasNoErrors();

        $this->assertSame('dicabut', $this->pegangan($budi)->status);
        $this->assertNull($this->buka($budi, self::SANDI_B));
    }

    public function test_ganti_sandi_brankas(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $this->siapkan($ani);
        $this->flushSession();
        $this->actingAs($ani)->post('/hrd/brankas/ganti-sandi', ['sandi_lama' => 'salah-sama-sekali', 'sandi' => 'sandi-baru-ani-1', 'sandi_confirmation' => 'sandi-baru-ani-1'])
            ->assertSessionHasErrors('sandi_lama');
        $this->actingAs($ani)->post('/hrd/brankas/ganti-sandi', ['sandi_lama' => self::SANDI_A, 'sandi' => 'sandi-baru-ani-1', 'sandi_confirmation' => 'sandi-baru-ani-1'])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->buka($ani, self::SANDI_A));
        $this->assertNotNull($this->buka($ani, 'sandi-baru-ani-1'));
    }

    public function test_pulihkan_dengan_kode_cadangan_membuka_data_lama(): void
    {
        $ani = $this->pengguna('ani', hakGaji: true);
        $citra = $this->pengguna('citra', hakGaji: true);
        $this->actingAs($ani);
        $kode = BrankasHrd::siapkan($ani, self::SANDI_A);
        $rahasia = BrankasHrd::enkripsi('NPWP 01.234.567.8-901.000');
        BrankasHrd::kunci();

        $this->flushSession();
        $this->actingAs($citra)->post('/hrd/brankas/pulihkan', ['kode_cadangan' => 'AAAA-BBBB', 'sandi' => 'sandi-citra-baru', 'sandi_confirmation' => 'sandi-citra-baru'])
            ->assertSessionHasErrors('kode_cadangan');
        $this->assertTrue(LogAkses::where('kejadian', 'cadangan_salah')->exists());

        // Diketik huruf kecil tanpa tanda pisah pun diterima.
        $this->actingAs($citra)->post('/hrd/brankas/pulihkan', ['kode_cadangan' => strtolower(str_replace('-', ' ', $kode)), 'sandi' => 'sandi-citra-baru', 'sandi_confirmation' => 'sandi-citra-baru'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['anggota', 'aktif'], [$this->pegangan($citra)->jenis, $this->pegangan($citra)->status]);
        $this->assertTrue(LogAkses::where('kejadian', 'pulih_cadangan')->exists());

        // Kunci data hasil pemulihan = kunci data lama: data yang dienkripsi sebelumnya terbaca kembali.
        $this->assertNotNull($this->buka($citra, 'sandi-citra-baru'));
        $this->assertSame('NPWP 01.234.567.8-901.000', BrankasHrd::dekripsi($rahasia));
    }
}
