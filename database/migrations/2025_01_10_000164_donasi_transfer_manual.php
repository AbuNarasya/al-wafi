<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DONASI LEWAT TRANSFER MANUAL (disetujui user 30 Des 2026): wali mengunggah bukti, keuangan memverifikasi, barulah
 * jurnalnya dibuat dan donasinya dihitung. VA & Dompet Wali tetap langsung `terverifikasi`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donasi', function (Blueprint $t) {
            $t->string('status', 20)->default('terverifikasi')->index();
            $t->string('kode_rekening')->nullable();
            $t->string('bukti_path')->nullable();
            $t->string('alasan_tolak')->nullable();
            $t->unsignedInteger('diverifikasi_oleh')->nullable();
            $t->timestamp('diverifikasi_pada')->nullable();
            $t->foreign('kode_rekening')->references('kode_coa')->on('bank_accounts');
            $t->foreign('diverifikasi_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        DB::statement('ALTER TABLE donasi DROP CONSTRAINT IF EXISTS donasi_metode_check');
        DB::statement("ALTER TABLE donasi ADD CONSTRAINT donasi_metode_check CHECK (metode IN ('va','dompet','transfer'))");
        DB::statement("ALTER TABLE donasi ADD CONSTRAINT donasi_status_check CHECK (status IN ('menunggu_verifikasi','terverifikasi','ditolak'))");
        // Hanya transfer yang mengantre verifikasi, dan ia wajib menyebut rekening penerima.
        DB::statement("ALTER TABLE donasi ADD CONSTRAINT donasi_transfer_check CHECK ((metode = 'transfer' AND kode_rekening IS NOT NULL) OR (metode <> 'transfer' AND status = 'terverifikasi'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE donasi DROP CONSTRAINT IF EXISTS donasi_transfer_check');
        DB::statement('ALTER TABLE donasi DROP CONSTRAINT IF EXISTS donasi_status_check');
        DB::statement('ALTER TABLE donasi DROP CONSTRAINT IF EXISTS donasi_metode_check');
        DB::statement("ALTER TABLE donasi ADD CONSTRAINT donasi_metode_check CHECK (metode IN ('va','dompet'))");
        Schema::table('donasi', function (Blueprint $t) {
            $t->dropForeign(['kode_rekening']);
            $t->dropForeign(['diverifikasi_oleh']);
            $t->dropColumn(['status', 'kode_rekening', 'bukti_path', 'alasan_tolak', 'diverifikasi_oleh', 'diverifikasi_pada']);
        });
    }
};
