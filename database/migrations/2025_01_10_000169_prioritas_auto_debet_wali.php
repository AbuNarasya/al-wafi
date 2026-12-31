<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Urutan prioritas auto-debet pilihan wali (31 Des 2026, permintaan user): larik kunci jenis tagihan rutin,
 * terpenting lebih dulu — `spp` atau `jenis_biaya.kode`. Wajib dipilih saat wali mengaktifkan auto-debet di SANAD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wali', fn (Blueprint $t) => $t->jsonb('prioritas_auto_debet')->nullable());
    }

    public function down(): void
    {
        Schema::table('wali', fn (Blueprint $t) => $t->dropColumn('prioritas_auto_debet'));
    }
};
