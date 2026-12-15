<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 8b — slip gaji lewat email terverifikasi (K7, keputusan user 15 Des 2026).
 *
 *  - hrd_karyawan_rahasia.email & .sandi_slip: TERENKRIPSI kunci brankas. sandi_slip = sandi PDF slip yang
 *    dibuat KARYAWAN sendiri saat verifikasi.
 *  - .email_terverifikasi_hash (HMAC alamat) & _pada: terbuka, supaya status terbaca tanpa brankas. Alamat
 *    diganti → HMAC tak cocok lagi → otomatis "belum terverifikasi".
 *  - hrd_verifikasi_email: tautan verifikasi. Karyawan membuka tautan TANPA brankas, jadi sandi yang ia buat
 *    disegel dengan kunci turunan token-nya (sandi_tersegel); token-nya sendiri disimpan terenkripsi kunci
 *    brankas, sehingga hanya HRD (brankas terbuka) yang kelak bisa membuka segel & memindahkannya ke sandi_slip.
 *  - hrd_kiriman_slip: jejak setiap slip yang dikirim lewat email (berhasil / gagal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrd_karyawan_rahasia', function (Blueprint $table) {
            $table->text('email')->nullable();
            $table->text('sandi_slip')->nullable();
            $table->string('email_terverifikasi_hash', 64)->nullable();
            $table->timestamp('email_terverifikasi_pada')->nullable();
        });

        Schema::create('hrd_verifikasi_email', function (Blueprint $table) {
            $table->id();
            $table->string('kode_karyawan');
            $table->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $table->string('email_hash', 64);
            $table->string('token_hash', 64)->unique();
            $table->text('token')->nullable();   // dikosongkan setelah sandi diserap
            $table->text('sandi_tersegel')->nullable();
            $table->timestamp('kedaluwarsa_pada');
            $table->timestamp('dipakai_pada')->nullable();
            $table->unsignedInteger('dikirim_oleh')->nullable();
            $table->timestamp('dibuat_pada')->useCurrent();
            $table->index('kode_karyawan');
        });

        Schema::create('hrd_kiriman_slip', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_slip')->constrained('hrd_slip_gaji')->cascadeOnDelete();
            $table->string('kode_karyawan');
            $table->string('email_samaran');
            $table->string('status', 10);
            $table->string('pesan')->nullable();
            $table->unsignedInteger('dikirim_oleh')->nullable();
            $table->timestamp('dikirim_pada')->useCurrent();
            $table->index('id_slip');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_kiriman_slip');
        Schema::dropIfExists('hrd_verifikasi_email');
        Schema::table('hrd_karyawan_rahasia', function (Blueprint $table) {
            $table->dropColumn(['email', 'sandi_slip', 'email_terverifikasi_hash', 'email_terverifikasi_pada']);
        });
    }
};
