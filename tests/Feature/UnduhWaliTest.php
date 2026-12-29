<?php

namespace Tests\Feature;

use App\Models\Jenjang;
use App\Models\Level;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Unduhan daftar wali beserta ID & anaknya (29 Des 2026). */
class UnduhWaliTest extends TestCase
{
    use RefreshDatabase;

    private function pengguna(bool $admin): User
    {
        Level::firstOrCreate(['kode_level' => 'L1'], ['nama_level' => 'L1', 'max_transaksi' => null]);

        return User::create(['username' => $admin ? 'uw_admin' : 'uw_staf', 'nama' => 'Uji', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => $admin, 'status' => 'aktif']);
    }

    private function keluarga(string $nama, string $hp, array $anak): Wali
    {
        Jenjang::firstOrCreate(['kode' => 'SMP'], ['nama' => 'SMP', 'jumlah_tingkat' => 3]);
        $w = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => $nama, 'telepon_ibu' => $hp, 'email_ibu' => 'rahasia@contoh.id',
            'nama' => $nama, 'telepon' => $hp, 'status' => 'aktif']);
        foreach ($anak as $i => [$n, $status, $nis]) {
            Santri::create(['no_pendaftaran' => "{$hp}-{$i}", 'nis' => $nis, 'nama' => $n, 'jenis_kelamin' => 'L',
                'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => $status, 'id_wali' => $w->id]);
        }

        return $w;
    }

    public function test_satu_baris_per_keluarga_dengan_id_dan_anaknya(): void
    {
        $b = $this->keluarga('Ibu Beni', '08110001', [['Anak Satu', 'aktif', '0425'], ['Anak Dua', 'alumni', null], ['Anak Calon', 'calon', null]]);
        $a = $this->keluarga('Ibu Ani', '08110002', [['Anak Tiga', 'keluar', '777']]);
        $this->keluarga('Ibu Calon', '08110003', [['Hanya Calon', 'calon', null]]);
        $id = Santri::pluck('id', 'nama')->mapWithKeys(fn ($i, $n) => [mb_strtolower($n) => $i]);

        $admin = $this->pengguna(true);
        $isi = $this->actingAs($admin)->get(route('wali.unduh', ['format' => 'csv']))->assertOk()->streamedContent();
        $baris = array_map(fn ($l) => str_getcsv($l, ',', '"', ''), array_filter(explode("\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $isi)))));

        $this->assertSame(['No', 'ID Wali', 'Nama Wali', 'Anak', 'ID ERP Anak', 'NIS Anak'], $baris[0]);
        $this->assertCount(3, $baris, 'keluarga yang anaknya hanya calon tak ikut');
        $this->assertSame([(string) $a->id, (string) $id['anak tiga'], '777'], [$baris[1][1], $baris[1][4], $baris[1][5]]);
        $this->assertSame([(string) $b->id, 'anak dua, anak satu', $id['anak dua'].', '.$id['anak satu'], '-, 0425'],
            [$baris[2][1], mb_strtolower($baris[2][3]), $baris[2][4], $baris[2][5]], 'urutan nama, ID, dan NIS sejajar');
        $this->assertStringNotContainsString('rahasia@contoh.id', $isi);
        $this->assertStringNotContainsString('08110001', $isi);

        // Pencarian ikut terbawa; Excel terbit sebagai paket zip.
        $this->assertStringNotContainsString('Beni', $this->get(route('wali.unduh', ['format' => 'csv', 'q' => 'Ani']))->streamedContent());
        $this->assertStringStartsWith('PK', $this->get(route('wali.unduh', ['format' => 'xlsx']))->assertOk()->getContent());
        $this->get(route('wali.index', ['q' => 'Ani']))->assertOk()->assertSee('datawali\/unduh?q=Ani', false);
    }

    public function test_tanpa_hak_wali_ditolak(): void
    {
        $r = $this->actingAs($this->pengguna(false))->get(route('wali.unduh', ['format' => 'csv']));
        $this->assertNotSame(200, $r->getStatusCode());
    }
}
