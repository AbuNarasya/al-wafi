<?php

namespace Tests\Feature\Hrd;

use App\Console\Commands\ImporArtikelBantuan;
use App\Console\Commands\SinkronArtikelBantuan;
use App\Support\Instans;
use App\Support\Navigation;
use Tests\TestCase;

class SaklarHrdTest extends TestCase
{
    /** Bawaan di berkas config MATI — tak bergantung pada .env lokal (folder HRD menyalakannya untuk pratinjau). */
    public function test_saklar_hrd_bawaan_mati(): void
    {
        $this->assertStringContainsString("env('HRD_AKTIF', false)", file_get_contents(config_path('hrd.php')));
    }

    public function test_saklar_mati_menutup_semua_modul_hrd(): void
    {
        config(['hrd.aktif' => false]);
        $this->assertFalse(Instans::modulHidup('hrd-gaji'));

        config(['hrd.aktif' => true]);
        $this->assertTrue(Instans::modulHidup('hrd-gaji'));
    }

    /** Panduan HRD hanya masuk Asisten Bantuan saat modulnya hidup, dan tiap menu yang disebutnya memang ada. */
    public function test_artikel_bantuan_hrd_ikut_saklar_dan_menunya_ada(): void
    {
        $berkas = ['docs/bantuan-staf/hrd.md', 'staf'];
        config(['hrd.aktif' => false]);
        $this->assertNotContains($berkas, SinkronArtikelBantuan::daftarBerkas());
        config(['hrd.aktif' => true]);
        $this->assertContains($berkas, SinkronArtikelBantuan::daftarBerkas());

        $isi = str_replace("\r\n", "\n", (string) file_get_contents(base_path($berkas[0])));
        $artikel = ImporArtikelBantuan::urai($isi);
        $this->assertSame(substr_count($isi, "\n## "), count($artikel));
        foreach ($artikel as $a) {
            $this->assertNotEmpty($a['kata_kunci'], $a['judul']);
        }

        $label = array_column(array_filter(Navigation::ITEMS, fn ($n) => ($n['group'] ?? '') === 'HRD'), 'label');
        $label = [...$label, 'Karyawan', 'Pinjaman Karyawan']; // pindah rumah ke HRD saat saklar hidup
        preg_match_all('/HRD › ([^›*\n]+)/u', $isi, $cocok);
        $this->assertNotEmpty($cocok[1]);
        foreach (array_unique(array_map('trim', $cocok[1])) as $menu) {
            $this->assertContains($menu, $label, "Menu HRD › {$menu} tidak ada di sidebar");
        }
    }
}
