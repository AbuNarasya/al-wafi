<?php

namespace Tests\Feature;

use App\Models\Jenjang;
use App\Models\Santri;
use App\Models\Wali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API baca data wali santri untuk ISE (29 Des 2026) — docs/integrasi-ise-walsan.md. */
class WalsanIseTest extends TestCase
{
    use RefreshDatabase;

    private const KUNCI = 'kunci-walsan-uji-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ise.kunci_walsan' => self::KUNCI, 'services.ise.token' => 'token-absensi-uji']);
        Jenjang::create(['kode' => 'J002', 'nama' => 'SMP', 'urutan' => 2, 'jumlah_tingkat' => 3]);
    }

    private function keluarga(string $nama, string $hp, array $anak): Wali
    {
        $w = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => $nama, 'telepon_ibu' => $hp, 'email_ibu' => 'rahasia@contoh.id',
            'nama_ayah' => 'Ayah Tersembunyi', 'nama' => $nama, 'telepon' => $hp, 'status' => 'aktif']);
        foreach ($anak as $i => [$n, $status]) {
            Santri::create(['no_pendaftaran' => "{$hp}-{$i}", 'nis' => $status === 'aktif' ? "{$hp}{$i}" : null, 'id_wali' => $w->id, 'nama' => $n,
                'jenis_kelamin' => 'L', 'kode_jenjang' => 'J002', 'tingkat' => 1, 'status' => $status]);
        }

        return $w;
    }

    private function ambil(array $p = [], ?string $kunci = self::KUNCI): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$kunci])->getJson('/api/ise/v1/walsan?'.http_build_query($p));
    }

    public function test_hanya_id_nama_wali_dan_anaknya(): void
    {
        $a = $this->keluarga('Ibu Aminah', '0811', [['Ahmad', 'aktif'], ['Zaid', 'alumni'], ['Calon Adik', 'calon']]);
        $this->keluarga('Ibu Calon', '0822', [['Hanya Calon', 'calon']]);

        [$ahmad, $zaid] = [Santri::where('nama', 'AHMAD')->sole(), Santri::where('nama', 'ZAID')->sole()];
        $r = $this->ambil()->assertOk()->assertExactJson([
            'data' => [['id_wali' => $a->id, 'nama' => 'Ibu Aminah', 'anak' => [
                ['id_erp' => $ahmad->id, 'nis' => '08110', 'nama' => 'AHMAD'],
                ['id_erp' => $zaid->id, 'nis' => null, 'nama' => 'ZAID'],
            ]]],
            'meta' => ['current_page' => 1, 'per_page' => 100, 'total' => 1, 'last_page' => 1],
        ]);
        $this->assertStringNotContainsString('rahasia@contoh.id', $r->getContent());
        $this->assertStringNotContainsString('Ayah Tersembunyi', $r->getContent());
    }

    public function test_halaman(): void
    {
        $id = collect(range(1, 3))->map(fn ($i) => $this->keluarga("Wali {$i}", "08{$i}", [["Anak {$i}", 'aktif']])->id);

        $this->ambil(['per_page' => 2, 'page' => 2])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_wali', $id[2])->assertJsonPath('meta.last_page', 2)->assertJsonPath('meta.total', 3);
        $this->ambil(['per_page' => 1001])->assertStatus(422);
        $this->ambil(['page' => 'x'])->assertStatus(422);
    }

    public function test_kunci_terpisah_dari_token_absensi(): void
    {
        $this->ambil(kunci: 'salah')->assertStatus(401);
        $this->ambil(kunci: 'token-absensi-uji')->assertStatus(401);
        $this->flushHeaders()->getJson('/api/ise/v1/walsan?api_key='.self::KUNCI)->assertStatus(401);
        // Kunci walsan tak membuka pintu ISE yang lain.
        $this->withHeaders(['Authorization' => 'Bearer '.self::KUNCI])->getJson('/api/ise/v1/kartu/penangguhan')->assertStatus(401);
    }

    public function test_batas_ip_dan_mati_tanpa_kunci(): void
    {
        config(['services.ise.ip_walsan' => '203.0.113.10']);
        $this->ambil()->assertStatus(403);
        // Header X-Forwarded-For buatan pengirim tak meloloskan.
        $this->withHeaders(['Authorization' => 'Bearer '.self::KUNCI, 'X-Forwarded-For' => '203.0.113.10'])
            ->getJson('/api/ise/v1/walsan')->assertStatus(403);
        $this->flushHeaders();
        config(['services.ise.ip_walsan' => '203.0.113.10, 127.0.0.1']);
        $this->ambil()->assertOk();
        config(['services.ise.kunci_walsan' => null]);
        $this->ambil(kunci: '')->assertStatus(404);
    }
}
