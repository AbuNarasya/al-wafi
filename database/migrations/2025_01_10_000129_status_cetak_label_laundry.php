<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status cetak label kantong laundry (keputusan user 2 Des 2026): supaya cetak massal (maks 50) tak mencetak ganda.
 * Lewat printer USB dicatat otomatis per label yang terkirim; lewat dialog cetak dicatat sesudah petugas menjawab
 * "Labelnya sudah tercetak? Ya" (pilihan B). Cetak ulang tetap boleh — jumlahnya bertambah.
 * Kantong lama = belum pernah dicetak (tak ada catatannya).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laundry', function (Blueprint $table) {
            $table->timestamp('label_dicetak_pada')->nullable();
            $table->unsignedSmallInteger('label_dicetak_kali')->default(0);
            $table->unsignedInteger('label_dicetak_oleh')->nullable();
            $table->foreign('label_dicetak_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('laundry', function (Blueprint $table) {
            $table->dropForeign(['label_dicetak_oleh']);
            $table->dropColumn(['label_dicetak_pada', 'label_dicetak_kali', 'label_dicetak_oleh']);
        });
    }
};
