<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode masuk 6 digit untuk pewawancara yang memakai LAPTOP (22 Des 2026, keputusan user): tampil di samping QR
 * di layar staf, berlaku 10 menit, sekali pakai, hanya selama sesi belum terikat ke perangkat. Disimpan sebagai
 * HMAC (kunci aplikasi), tak pernah polos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sesi_wawancara', function (Blueprint $t) {
            $t->string('kode_masuk_hash', 64)->nullable()->index();
            $t->timestamp('kode_masuk_sampai')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sesi_wawancara', function (Blueprint $t) {
            $t->dropIndex(['kode_masuk_hash']);
            $t->dropColumn(['kode_masuk_hash', 'kode_masuk_sampai']);
        });
    }
};
