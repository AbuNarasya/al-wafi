<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nama lembaga menjadi "Al Wafi International Islamic Boarding School" (keputusan user 23 Des 2026).
 *
 * - company_settings.nama_perusahaan (kuitansi, cetakan, laporan) diganti HANYA bila isinya masih
 *   nama lama — nama yang sudah diubah manual, atau "Wafi Mart" di instans Wafi Mart, tak tersentuh.
 * - Pertanyaan wawancara bawaan yang menyebut nama lama diperbarui, kecuali template yang sudah
 *   dipakai sesi wawancara (teks yang sudah ditanyakan tak boleh berubah).
 */
return new class extends Migration
{
    private const LAMA = ['al wafi islamic boarding school', 'al wafi', 'pesantren al wafi', 'pondok pesantren al wafi'];

    private const BARU = 'Al Wafi International Islamic Boarding School';

    public function up(): void
    {
        DB::table('company_settings')
            ->whereIn(DB::raw('lower(trim(nama_perusahaan))'), self::LAMA)
            ->update(['nama_perusahaan' => self::BARU]);

        DB::table('template_wawancara_pertanyaan')
            ->where('teks', 'like', '%Al Wafi Islamic Boarding School%')
            ->whereNotIn('id_bagian', DB::table('template_wawancara_bagian')->select('id')
                ->whereIn('id_template', DB::table('sesi_wawancara')->select('id_template')))
            ->update(['teks' => DB::raw("replace(teks, 'Al Wafi Islamic Boarding School', '".self::BARU."')")]);
    }

    public function down(): void
    {
        // Sengaja tak dikembalikan: nama lama mana yang dulu tertulis (AL/Al, dengan/tanpa "Islamic Boarding
        // School") tak tercatat, dan menebaknya bisa menimpa nama yang diubah manual sesudahnya.
    }
};
