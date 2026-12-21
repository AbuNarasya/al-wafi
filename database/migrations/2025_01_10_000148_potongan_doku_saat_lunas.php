<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POTONGAN DOKU DIJURNAL SAAT VA LUNAS (keputusan user 21 Des 2026, pilihan A). Ternyata DOKU memotong fee-nya
 * SEKETIKA (General Ledger DOKU: 105.500 → Ready to Settle 101.060), bukan baru saat settlement. Supaya saldo
 * Rekening DOKU di ERP sama persis dengan DOKU, potongan dibukukan saat lunas dari tarif potongan berlaku-mulai
 * (sama untuk semua bank); impor settlement tinggal mengoreksi bila fee di laporan berbeda dari tarif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarif_potongan_doku', function (Blueprint $t) {
            $t->id();
            $t->decimal('potongan', 15, 2);
            $t->dateTime('berlaku_mulai');
            $t->string('catatan', 500)->nullable();
            $t->unsignedInteger('dicatat_oleh')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index('berlaku_mulai');
        });
        // Potongan yang dijurnal saat lunas (null = dibukukan cara titipan: fee baru dijurnal saat settlement).
        Schema::table('transaksi_gateway', function (Blueprint $t) {
            $t->decimal('potongan_lunas', 15, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transaksi_gateway', fn (Blueprint $t) => $t->dropColumn('potongan_lunas'));
        Schema::dropIfExists('tarif_potongan_doku');
    }
};
