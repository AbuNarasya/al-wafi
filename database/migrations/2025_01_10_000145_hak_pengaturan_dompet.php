<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan dompet santri (setor tunai langsung ke Dompet Santri & batas belanja kartu harian bawaan) pindah dari
 * Pengaturan Perusahaan ke modul Dompet & Tabungan, 18 Des 2026. Hak ubahnya BARU (`pengaturan-dompet`), diberikan
 * kepada pemegang hak `company-settings` supaya yang berwenang mengubah tetap sama (keputusan user, Pilihan B).
 * Nilainya tetap di `company_settings`.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('hak_akses_modul')->where('kode_modul', 'company-settings')->get() as $h) {
            $baris = (array) $h;
            unset($baris['id']);
            DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => 'pengaturan-dompet'],
                array_diff_key($baris, array_flip(['id_pengguna', 'kode_modul'])) + ['kode_modul' => 'pengaturan-dompet']);
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->where('kode_modul', 'pengaturan-dompet')->delete();
    }
};
