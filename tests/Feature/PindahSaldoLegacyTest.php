<?php

namespace Tests\Feature;

use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\BusinessUnit;
use App\Models\CompanySettings;
use App\Models\DompetSantri;
use App\Models\DompetWali;
use App\Models\Jenjang;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Level;
use App\Models\MutasiDompet;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Services\Modules\OpeningBalanceService;
use App\Services\Modules\SaldoAwalTurunan;
use App\Services\Ppsb\DompetPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Saldo Wafi Pay → Dompet Santri sebagai saldo awal tanpa jurnal (30 Des 2026). */
class PindahSaldoLegacyTest extends TestCase
{
    use RefreshDatabase;

    private Santri $ahmad;

    private Santri $budi;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->staf = User::create(['username' => 'admin', 'nama' => 'Admin', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true, 'status' => 'aktif'])->fresh();
        BusinessUnit::create(['kode_unit' => 'U1', 'nama_unit' => 'Unit']);
        CompanySettings::create(['nama_perusahaan' => 'Uji', 'periode_awal_pembukuan' => '2027-01-01', 'kode_unit_neraca' => 'U1']);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        $wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu A', 'telepon_ibu' => '0811', 'nama' => 'Ibu A', 'telepon' => '0811', 'status' => 'aktif']);
        foreach (['ahmad' => '1', 'budi' => '2'] as $n => $nis) {
            $this->{$n} = Santri::create(['no_pendaftaran' => "ZZP-{$nis}", 'nis' => $nis, 'nama' => ucfirst($n), 'jenis_kelamin' => 'L',
                'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $wali->id]);
        }
        DompetSantri::updateOrCreate(['id_santri' => $this->budi->id], ['saldo' => '50000']);
    }

    private function jalankan(string $isi, int $total, int $jumlah, bool $sungguhan = true): int
    {
        $f = tempnam(sys_get_temp_dir(), 'pin');
        file_put_contents($f, "id_santri,nis,nama,saldo\n".$isi);
        $k = Artisan::call('dompet:pindah-saldo-legacy', ['berkas' => $f, '--total' => $total, '--jumlah' => $jumlah] + ($sungguhan ? ['--jalankan' => true] : []));
        unlink($f);

        return $k;
    }

    private function saldo(Santri $s): string
    {
        return (string) (DompetSantri::where('id_santri', $s->id)->value('saldo') ?? '0');
    }

    public function test_uji_coba_tak_menulis_lalu_saldo_ditambahkan_sekali_tanpa_jurnal(): void
    {
        $isi = "{$this->ahmad->id},1,AHMAD,7000\n{$this->budi->id},2,Budi,1500\n";
        $this->assertSame(0, $this->jalankan($isi, 8500, 2, false));
        $this->assertSame(0, MutasiDompet::count(), 'uji coba tak menulis');

        $this->assertSame(0, $this->jalankan($isi, 8500, 2));
        $this->assertSame(['7000.00', '51500.00'], [$this->saldo($this->ahmad), $this->saldo($this->budi)], 'saldo lama ditambah, bukan ditimpa');
        $m = MutasiDompet::where('id_dompet', DompetSantri::where('id_santri', $this->budi->id)->value('id'))->sole();
        $this->assertSame(['saldo_awal', '2026-12-31', '51500.00', null], [$m->jenis, $m->tanggal->toDateString(), $m->saldo_setelah, $m->journal_entry_id]);
        $this->assertSame(0, JournalEntry::count());
        $this->assertSame(0, \DB::table('notifikasi_wali')->count(), 'tak ada kabar serentak ke ratusan keluarga');

        $this->assertSame(1, $this->jalankan($isi, 8500, 2), 'kali kedua ditolak');
        $this->assertStringContainsString('sudah punya saldo awal', Artisan::output());
        $this->assertSame('7000.00', $this->saldo($this->ahmad));
        $this->actingAs($this->staf)->get(route('dompet.index'))->assertOk();
    }

    public function test_satu_baris_bermasalah_atau_total_beda_membatalkan_semuanya(): void
    {
        $a = $this->ahmad->id;
        $b = $this->budi->id;
        foreach ([
            ["{$a},1,Ahmad,7000\n{$b},9,Budi,1\n", 7001, 2, 'NIS berbeda'],
            ["{$a},1,Orang Lain,7000\n", 7000, 1, 'nama berbeda'],
            ["{$a},1,Ahmad,7000\n{$a},1,Ahmad,7000\n", 14000, 2, 'dua kali'],
            ["{$a},1,Ahmad,-5\n", 5, 1, 'bilangan bulat'],
            ["99999,1,Ahmad,5\n", 5, 1, 'tidak ditemukan'],
            ["{$a},1,Ahmad,7000\n", 7001, 1, '--total'],
            ["{$a},1,Ahmad,7000\n{$b},2,Budi,0\n", 7000, 2, '--jumlah'],
        ] as [$isi, $total, $jumlah, $pesan]) {
            $this->assertSame(1, $this->jalankan($isi, $total, $jumlah));
            $this->assertStringContainsString($pesan, Artisan::output());
        }
        $this->budi->update(['status' => 'keluar']);
        $this->assertSame(1, $this->jalankan("{$b},2,Budi,1\n", 1, 1));
        $this->assertSame(0, MutasiDompet::count());
    }

    public function test_dompet_wali_dengan_saldo_awal_lama_hanya_ditambah_bila_disebut(): void
    {
        $lama = $this->ahmad->id_wali;
        $baru = Wali::create(['kontak_utama' => 'ayah', 'nama_ayah' => 'Bapak B', 'telepon_ayah' => '0812', 'nama' => 'Bapak B', 'telepon' => '0812', 'status' => 'aktif'])->id;
        $d = DompetWali::create(['id_wali' => $lama, 'saldo' => '50000']);
        MutasiDompet::create(['nomor' => 'X1', 'pemilik' => 'wali', 'id_dompet' => $d->id, 'jenis' => 'saldo_awal', 'nominal' => 50000, 'saldo_setelah' => 50000,
            'tanggal' => '2026-12-31', 'keterangan' => 'Saldo awal', 'status' => 'terverifikasi', 'dicatat_oleh' => $this->staf->id_pengguna, 'saldo_awal' => true]);
        $jalan = function (string $isi, int $total, int $jumlah, array $opsi = []) {
            $f = tempnam(sys_get_temp_dir(), 'pin');
            file_put_contents($f, "id_wali,nama,saldo\n".$isi);
            $k = Artisan::call('dompet:pindah-saldo-legacy', ['berkas' => $f, '--wali' => true, '--total' => $total, '--jumlah' => $jumlah] + $opsi);
            unlink($f);

            return $k;
        };
        $isi = "{$lama},IBU A,150000\n{$baru},Bapak B,7000\n";
        $tulis = ['--jalankan' => true, '--tambahkan' => [$lama]];

        $this->assertSame(1, $jalan($isi, 157000, 2, ['--jalankan' => true]));
        $this->assertStringContainsString('--tambahkan', Artisan::output());
        $this->assertSame(1, $jalan("{$baru},Orang Lain,7000\n", 7000, 1, $tulis));
        $this->assertSame(1, $jalan("{$baru},Bapak B,1\n{$baru},Bapak B,1\n", 2, 2, $tulis));
        $this->assertSame(1, $jalan($isi, 157001, 2, $tulis));
        $this->assertSame(0, $jalan($isi, 157000, 2, ['--tambahkan' => [$lama]]), 'uji coba');
        $this->assertSame(1, MutasiDompet::count(), 'belum ada yang ditulis');

        $this->assertSame(0, $jalan($isi, 157000, 2, $tulis));
        $this->assertSame(['200000.00', '7000.00'], [(string) DompetWali::where('id_wali', $lama)->value('saldo'), (string) DompetWali::where('id_wali', $baru)->value('saldo')]);
        $m = MutasiDompet::where('id_dompet', $d->id)->sole();
        $this->assertSame(['200000.00', '200000.00', 'Saldo pindahan Wafi Pay 150.000 + saldo di ERP 50.000'], [$m->nominal, $m->saldo_setelah, $m->keterangan]);
        $this->assertSame(0, JournalEntry::count());
        $this->assertSame('207000.00', array_column((new SaldoAwalTurunan)->baris(), null, 'kode_coa')[DompetPolicy::COA_TITIPAN['wali']]['saldo']);

        $this->assertSame(1, $jalan($isi, 157000, 2, $tulis), 'kali kedua ditolak walau disebut di --tambahkan');
        $this->assertStringContainsString('sudah pernah masuk', Artisan::output());
    }

    public function test_saldo_dompet_menjadi_baris_turunan_dan_masuk_jurnal_pembuka(): void
    {
        CoaGroup::create(['kode_grup' => 'ZZP', 'nama_grup' => 'Uji']);
        foreach ([[DompetPolicy::COA_TITIPAN['santri'], 'Titipan Uang Saku', 'kredit'], [DompetPolicy::COA_TITIPAN['wali'], 'Titipan Dompet Wali', 'kredit'], ['1.ZZP', 'Bank', 'debet']] as [$k, $n, $s]) {
            CoaDetail::firstOrCreate(['kode_coa' => $k], ['nama_coa' => $n, 'kode_grup' => 'ZZP', 'jenis_saldo' => $s, 'status' => 'aktif']);
        }
        // Dompet yang sudah terisi & jurnalnya dihapus: isi wali 100.000, 50.000 pindah ke uang saku Budi.
        $w = DompetWali::create(['id_wali' => $this->budi->id_wali, 'saldo' => '50000']);
        $ds = DompetSantri::where('id_santri', $this->budi->id)->value('id');
        foreach ([['wali', $w->id, 'topup', 100000], ['wali', $w->id, 'distribusi_keluar', -50000], ['santri', $ds, 'distribusi_masuk', 50000]] as $i => [$p, $d, $j, $n]) {
            MutasiDompet::create(['nomor' => "X{$i}", 'pemilik' => $p, 'id_dompet' => $d, 'jenis' => $j, 'nominal' => $n, 'saldo_setelah' => 0,
                'tanggal' => '2026-12-17', 'status' => 'terverifikasi', 'dicatat_oleh' => $this->staf->id_pengguna, 'saldo_awal' => true]);
        }
        $this->assertSame(0, $this->jalankan("{$this->ahmad->id},1,Ahmad,7000\n", 7000, 1));

        $t = array_column((new SaldoAwalTurunan)->baris(), null, 'kode_coa');
        $this->assertSame('57000.00', $t[DompetPolicy::COA_TITIPAN['santri']]['saldo']);
        $this->assertSame('50000.00', $t[DompetPolicy::COA_TITIPAN['wali']]['saldo']);
        $this->assertSame([(float) DompetSantri::sum('saldo'), (float) DompetWali::sum('saldo')], [57000.0, 50000.0]);

        $s = new OpeningBalanceService;
        $s->addLine(['kode_coa' => '1.ZZP', 'jenis_saldo' => 'debet', 'saldo' => '107000']);
        $e = $s->post($this->staf->id_pengguna);
        $this->assertSame('57000.00', (string) JournalLine::where('entry_id', $e->id)->where('kode_coa', DompetPolicy::COA_TITIPAN['santri'])->value('kredit'));
        $this->assertSame(1, $this->jalankan("{$this->budi->id},2,Budi,5\n", 5, 1), 'sesudah finalisasi ditolak');
    }
}
