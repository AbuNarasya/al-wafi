<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NOMOR VA BSI TETAP PER KELUARGA (keputusan user 30 Des 2026) — dulu tiap pesanan mendapat nomor baru.
 *
 *  • `wali.nomor_va_bsi` dibuat sekali (KlienMaja::nomorVa) dan tak pernah berubah.
 *  • Nomor yang sama dipakai banyak pesanan, tetapi hanya SATU yang boleh menunggu dibayar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wali', fn (Blueprint $t) => $t->string('nomor_va_bsi', 20)->nullable()->unique());
        DB::statement('DROP INDEX IF EXISTS transaksi_gateway_va_bsi');
        DB::statement("CREATE UNIQUE INDEX transaksi_gateway_va_bsi_aktif ON transaksi_gateway (nomor_va) WHERE penyedia = 'bsi' AND status = 'menunggu'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS transaksi_gateway_va_bsi_aktif');
        // Gagal bila sebuah nomor sudah dipakai lebih dari sekali — memang tak bisa kembali ke aturan lama.
        DB::statement("CREATE UNIQUE INDEX transaksi_gateway_va_bsi ON transaksi_gateway (nomor_va) WHERE penyedia = 'bsi'");
        Schema::table('wali', fn (Blueprint $t) => $t->dropColumn('nomor_va_bsi'));
    }
};
