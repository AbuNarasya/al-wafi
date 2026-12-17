<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan payment gateway DOKU pindah ke modul sendiri (KEUANGAN › Pengaturan Payment Gateway › DOKU), 17 Des 2026.
 *
 * - `company_settings.menit_kedaluwarsa_va`: batas bayar VA dalam menit; NULL = `.env` DOKU_KEDALUWARSA_JAM (bawaan 24 jam).
 * - Hak baru `pg-doku` diberikan kepada pemegang hak `company-settings` (dulu layar DOKU ada di sana), salinan apa adanya.
 *   Nilai akun & tarif TIDAK dipindah tabel — hanya layarnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->unsignedInteger('menit_kedaluwarsa_va')->nullable();
        });

        foreach (DB::table('hak_akses_modul')->where('kode_modul', 'company-settings')->get() as $h) {
            $baris = (array) $h;
            unset($baris['id']);
            DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => 'pg-doku'],
                array_diff_key($baris, array_flip(['id_pengguna', 'kode_modul'])) + ['kode_modul' => 'pg-doku']);
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->where('kode_modul', 'pg-doku')->delete();
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('menit_kedaluwarsa_va');
        });
    }
};
