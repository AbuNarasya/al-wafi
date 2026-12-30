<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Catatan verifikasi di layar transfer bank portal wali. Null = kalimat bawaan (MetodeBayar::CATATAN_TRANSFER). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_metode_bayar', fn (Blueprint $table) => $table->text('catatan_transfer')->nullable());
    }

    public function down(): void
    {
        Schema::table('pengaturan_metode_bayar', fn (Blueprint $table) => $table->dropColumn('catatan_transfer'));
    }
};
