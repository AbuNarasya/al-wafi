<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saklar "Pendaftaran baru lewat portal" (keputusan user 16 Des 2026): selama MATI, portal tidak bisa
 * membuat akun keluarga baru dan wali lama tidak bisa mendaftarkan santri baru. Bawaan MATI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan_pendaftaran_portal', function (Blueprint $t) {
            $t->unsignedSmallInteger('id')->primary();
            $t->boolean('buka')->default(false);
            $t->unsignedBigInteger('diubah_oleh')->nullable();
            $t->timestamps();
        });
        DB::table('pengaturan_pendaftaran_portal')->insert(['id' => 1, 'buka' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan_pendaftaran_portal');
    }
};
