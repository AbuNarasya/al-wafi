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

        $hrd = array_filter(Navigation::items(), fn ($n) => ($n['group'] ?? '') === 'HRD');
        $label = array_map(fn ($n) => $n['sub'].' › '.$n['label'], $hrd);
        // Tiap menu HRD punya sub yang terdaftar — sub asing membuat menunya hilang dari sidebar tanpa galat.
        $this->assertSame(['Pengaturan', 'Rekrutmen', 'Karyawan', 'Payroll', 'Administrasi'], array_values(array_unique(array_column($hrd, 'sub'))));
        $this->assertSame(['/karyawan', '/karyawan/nonaktif', '/hrd/kontrak', '/pinjaman-karyawan', '/hrd/piutang', '/hrd/potongan', '/hrd/penundaan'], array_slice(array_column(array_filter($hrd, fn ($n) => $n['sub'] === 'Karyawan'), 'url'), 0, 7));
        $subModul = array_column(array_filter(\App\Support\ModulRegistry::aktif(), fn ($m) => $m['grup'] === 'HRD'), 'sub', 'kode');
        $this->assertSame([], array_diff($subModul, \App\Support\ModulRegistry::SUB_ORDER['HRD']));
        $this->assertCount(16, $subModul);
        preg_match_all('/HRD › ([^›*\n]+› [^›*\n]+)/u', $isi, $cocok);
        $this->assertNotEmpty($cocok[1]);
        foreach (array_unique(array_map('trim', $cocok[1])) as $menu) {
            $this->assertContains($menu, $label, "Menu HRD › {$menu} tidak ada di sidebar");
        }
    }
}
