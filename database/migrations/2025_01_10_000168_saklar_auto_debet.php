<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saklar umum auto-debet Dompet Wali (31 Des 2026, permintaan user) — bawaan MATI. Izin per keluarga
 * (`wali.auto_debet`) tidak disentuh: ia berlaku lagi begitu saklarnya dinyalakan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', fn (Blueprint $t) => $t->boolean('auto_debet_aktif')->default(false));
    }

    public function down(): void
    {
        Schema::table('company_settings', fn (Blueprint $t) => $t->dropColumn('auto_debet_aktif'));
    }
};
