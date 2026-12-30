<?php

namespace Tests\Feature;

use App\Models\DompetSantri;
use App\Models\Jenjang;
use App\Models\KartuSantri;
use App\Models\Santri;
use App\Models\Wali;
use App\Services\Ise\SaldoLegacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Permintaan;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pembaca saldo Legacy (29 Des 2026): GET /santri/wallet, hanya membaca. */
class SaldoLegacyTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,Santri> */
    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ise.url' => 'https://ise.contoh/api/all', 'services.ise.kunci_dompet' => 'kunci-dompet-uji']);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        $wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu A', 'telepon_ibu' => '0811', 'nama' => 'Ibu A', 'telepon' => '0811', 'status' => 'aktif']);
        foreach (['Ahmad', 'Budi', 'Citra', 'Dodi', 'Eka', 'Fajar'] as $i => $nama) {
            $this->s[$nama] = Santri::create(['no_pendaftaran' => "ZZL-{$i}", 'nis' => "24250100{$i}", 'nama' => $nama, 'jenis_kelamin' => 'L',
                'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $wali->id]);
        }
        KartuSantri::create(['uid' => '0011491892', 'id_santri' => $this->s['Ahmad']->id, 'status' => 'aktif']);
        KartuSantri::create(['uid' => '0000000999', 'id_santri' => $this->s['Budi']->id, 'status' => 'aktif']);
        DompetSantri::updateOrCreate(['id_santri' => $this->s['Ahmad']->id], ['saldo' => '1000']);
    }

    private function baris(int $id, string $nama, ?string $cara, array $dompet): array
    {
        $w = array_map(fn ($d) => ['id' => $d[0], 'wallet_number' => $d[1], 'saldo' => $d[2], 'transaksi_terakhir' => $d[3] ?? '20:48:54 24/12/2026', 'source' => 'legacy'], $dompet);

        return ['id_erp' => $id, 'nis' => 'x', 'name' => $nama, 'status' => 'aktif', 'wallet_found' => $w !== [], 'match_method' => $cara,
            'saldo' => $w ? array_sum(array_column($w, 'saldo')) : null, 'wallet' => $w[0] ?? null, 'wallets' => $w];
    }

    private function jawab(array $data, array $meta = []): array
    {
        return ['success' => true, 'message' => 'ok', 'data' => $data, 'meta' => $meta + ['current_page' => 1, 'last_page' => 1, 'total' => count($data)]];
    }

    public function test_membandingkan_dan_menandai_yang_perlu_diperiksa_tanpa_mengubah_saldo(): void
    {
        $id = fn ($n) => $this->s[$n]->id;
        // Dua halaman: nomor halaman & total dari meta diikuti.
        $h1 = [
            $this->baris($id('Ahmad'), 'ahmad', 'name', [[118, '11491892', 38500]]),          // bersih: lewat nama tapi kartunya sama (nol depan diabaikan)
            $this->baris($id('Budi'), 'Budi', 'name', [[119, '555', 10000, '07:00:00 29/12/2026']]), // lewat nama + kartu beda
            $this->baris($id('Citra'), 'Citra', null, []),                                     // tanpa dompet
        ];
        $h2 = [
            $this->baris($id('Dodi'), 'Dodi', 'nis', [[120, '1', 5000], [121, '2', 2500]]),    // dua dompet
            $this->baris($id('Eka'), 'Eko', 'nis', [[120, '1', 5000]]),                        // nama beda + dompet dipakai Dodi
            $this->baris(999999, 'Asing', 'nis', [[130, '3', -700]]),                          // tak ada di ERP + minus
        ];                                                                                     // Fajar tak ada di ISE
        Http::fake(fn (Permintaan $r) => Http::response($this->jawab($r['page'] == 1 ? $h1 : $h2, ['last_page' => 2, 'total' => 6])));

        $l = app(SaldoLegacy::class);
        ['baris' => $baris, 'ringkas' => $r] = $l->bandingkan($l->tarik());

        $catatan = array_column($baris, 'catatan', 'nama'); // ERP menyimpan nama berhuruf besar
        $this->assertSame([], $catatan['AHMAD']);
        $this->assertSame(['dicocokkan lewat nama', 'nomor kartu beda'], $catatan['BUDI']);
        $this->assertSame(['dompet tidak ditemukan'], $catatan['CITRA']);
        $this->assertSame(['dompet lebih dari satu', 'dompet dipakai santri lain'], $catatan['DODI']);
        $this->assertSame(['nama beda', 'dompet dipakai santri lain'], $catatan['EKA']);
        $this->assertSame(['tidak ada di ISE'], $catatan['FAJAR']);
        $this->assertSame(['tidak ada di ERP', 'saldo minus'], $catatan['Asing']);
        $this->assertNull(array_column($baris, 'saldo_legacy', 'nama')['CITRA'], 'tanpa dompet bukan saldo nol');
        $this->assertSame(['60300.00', '38500.00', '21800.00', '1000.00'], [$r['total_legacy'], $r['total_siap'], $r['total_periksa'], $r['total_erp']]);
        $this->assertSame([6, 5, 6], [$r['terbaca'], $r['berdompet'], $r['perlu_periksa']]);
        $this->assertSame('2026-12-29 07:00:00', $r['transaksi_akhir']->format('Y-m-d H:i:s'));

        Http::assertSentCount(2);
        Http::assertSent(fn (Permintaan $p) => $p->method() === 'GET' && $p->hasHeader('X-Api-Key', 'kunci-dompet-uji') && ! str_contains($p->url(), 'kunci-dompet-uji'));
        $this->assertSame('1000.00', DompetSantri::where('id_santri', $id('Ahmad'))->value('saldo'));
    }

    public function test_perintah_menulis_rincian_dan_tak_menimpa_berkas(): void
    {
        Http::fake(['*' => Http::response($this->jawab([$this->baris($this->s['Ahmad']->id, '=Ahmad', 'rfid', [[118, '11491892', 38500]])]))]);
        $f = tempnam(sys_get_temp_dir(), 'leg');
        $this->assertSame(1, Artisan::call('ise:saldo-legacy', ['--berkas' => $f]), 'berkas yang sudah ada ditolak');
        unlink($f);
        $this->assertSame(0, Artisan::call('ise:saldo-legacy', ['--berkas' => $f]));
        $this->assertStringContainsString('Rp 38.500', Artisan::output());
        $isi = file_get_contents($f);
        unlink($f);
        $this->assertStringContainsString("AHMAD;'=Ahmad;38500;1000;rfid;11491892", $isi);
    }

    public function test_bacaan_tak_utuh_atau_ditolak_menggagalkan_laporan(): void
    {
        $a = $this->baris($this->s['Ahmad']->id, 'Ahmad', 'nis', [[1, '1', 100]]);
        $rusak = ['saldo' => null] + $a;
        $kasus = [
            [$this->jawab([$a], ['total' => 2]), 200, 'tidak utuh'],
            [$this->jawab([$a, $a]), 200, 'dua kali'],
            [$this->jawab([$rusak]), 200, 'tidak terbaca'],
            [['success' => true, 'data' => [$a]], 200, 'tidak sesuai'],
            [['success' => false, 'message' => 'Akses ditolak'], 403, 'alamat IP'],
            [['success' => false, 'message' => 'API key tidak valid'], 401, 'ISE_KUNCI_DOMPET'],
        ];
        $n = 0;
        Http::fake(function () use ($kasus, &$n) {
            return Http::response($kasus[$n][0], $kasus[$n][1]);
        });
        foreach ($kasus as $n => $k) {
            $this->assertSame(1, Artisan::call('ise:saldo-legacy'));
            $this->assertStringContainsString($k[2], Artisan::output());
        }

        config(['services.ise.kunci_dompet' => null]);
        $this->assertSame(1, Artisan::call('ise:saldo-legacy'));
        $this->assertStringContainsString('belum dipasang', Artisan::output());
    }
}
