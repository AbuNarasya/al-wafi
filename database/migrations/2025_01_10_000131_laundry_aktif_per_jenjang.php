<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laundry per jenjang bisa dimatikan (5 Des 2026 — SDTQ tak punya fasilitas laundry). Tak ada baris / aktif = true →
 * jenjang dilayani seperti biasa; aktif = false → santrinya tak muncul & ditolak di Terima Cucian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_laundry_jenjang', function (Blueprint $table) {
            $table->boolean('aktif')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_laundry_jenjang', fn (Blueprint $table) => $table->dropColumn('aktif'));
    }
};
