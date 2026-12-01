<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Warna pakaian laundry (keputusan user 1 Des 2026): opsional, diketik bebas, per baris daftar pakaian. Jenis yang sama
 * dengan warna berbeda menjadi baris terpisah (Gamis hitam 2 · Gamis putih 1). Baris lama = tanpa warna.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laundry_item', function (Blueprint $table) {
            $table->string('warna', 50)->nullable()->after('nama_pakaian');
        });
    }

    public function down(): void
    {
        Schema::table('laundry_item', function (Blueprint $table) {
            $table->dropColumn('warna');
        });
    }
};
