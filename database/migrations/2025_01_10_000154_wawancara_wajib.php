<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saklar "Wawancara wajib sebelum Selesai Seleksi" (22 Des 2026, keputusan user): menyala = calon baru bisa
 * diselesaikan seleksinya bila punya minimal satu sesi wawancara berstatus selesai. Bawaan MATI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_pendaftaran_portal', function (Blueprint $t) {
            $t->boolean('wawancara_wajib')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_pendaftaran_portal', function (Blueprint $t) {
            $t->dropColumn('wawancara_wajib');
        });
    }
};
