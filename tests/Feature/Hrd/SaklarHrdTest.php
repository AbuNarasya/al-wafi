<?php

namespace Tests\Feature\Hrd;

use App\Support\Instans;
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
}
