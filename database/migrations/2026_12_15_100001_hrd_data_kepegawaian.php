<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 2 — DATA KEPEGAWAIAN (disetujui user 15 Des 2026).
 *
 * 1. Kolom TERBUKA ditambahkan ke `karyawan` — semuanya boleh kosong, jadi baris lama & kode ERP yang
 *    membaca karyawan (pinjaman, kasir) tak terpengaruh. Status kepegawaian & PTKP berupa varchar biasa
 *    (bukan enum+CHECK): daftar pilihannya dijaga aplikasi, supaya menambah pilihan tak butuh migrasi.
 * 2. Kolom RAHASIA (NPWP & rekening gaji) di tabel TERPISAH `hrd_karyawan_rahasia`, dienkripsi kunci data
 *    brankas (cast RahasiaHrd). Dipisah supaya model Karyawan tetap bisa dibaca/diserialkan di mana pun
 *    walau brankas terkunci — hanya relasi `rahasia` yang butuh brankas terbuka.
 * 3. `hrd_riwayat_karyawan` — jejak perubahan per kolom. Kolom rahasia dicatat TANPA nilainya.
 * 4. `hrd_brankas.versi` — naik tiap kunci data dirotasi; sesi yang memegang kunci versi lama otomatis
 *    terkunci.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('karyawan', function (Blueprint $table) {
            $table->date('tanggal_masuk')->nullable();
            $table->date('tanggal_keluar')->nullable();
            $table->string('status_kepegawaian', 20)->nullable();
            $table->string('golongan', 50)->nullable();
            $table->string('kode_unit')->nullable();
            $table->string('jenis_kelamin', 1)->nullable();
            $table->string('status_ptkp', 10)->nullable();
            $table->string('no_bpjs_kesehatan', 30)->nullable();
            $table->string('no_bpjs_ketenagakerjaan', 30)->nullable();

            $table->foreign('kode_unit')->references('kode_unit')->on('business_units')->nullOnDelete();
        });

        Schema::create('hrd_karyawan_rahasia', function (Blueprint $table) {
            $table->string('kode_karyawan')->primary();
            $table->text('npwp')->nullable();
            $table->text('nama_bank')->nullable();
            $table->text('no_rekening')->nullable();
            $table->text('atas_nama_rekening')->nullable();
            $table->timestamps();

            $table->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
        });

        Schema::create('hrd_riwayat_karyawan', function (Blueprint $table) {
            $table->id();
            $table->string('kode_karyawan');
            $table->unsignedInteger('id_pengguna')->nullable();
            $table->string('sumber', 20);          // form | impor
            $table->string('kolom', 40);           // '*' = data dibuat
            $table->text('nilai_lama')->nullable();
            $table->text('nilai_baru')->nullable();
            $table->boolean('rahasia')->default(false); // nilai sengaja tak dicatat
            $table->timestamp('dibuat_pada')->useCurrent();

            $table->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $table->foreign('id_pengguna')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->index(['kode_karyawan', 'dibuat_pada']);
        });

        Schema::table('hrd_brankas', function (Blueprint $table) {
            $table->unsignedInteger('versi')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('hrd_brankas', fn (Blueprint $table) => $table->dropColumn('versi'));
        Schema::dropIfExists('hrd_riwayat_karyawan');
        Schema::dropIfExists('hrd_karyawan_rahasia');
        Schema::table('karyawan', function (Blueprint $table) {
            $table->dropForeign(['kode_unit']);
            $table->dropColumn(['tanggal_masuk', 'tanggal_keluar', 'status_kepegawaian', 'golongan', 'kode_unit',
                'jenis_kelamin', 'status_ptkp', 'no_bpjs_kesehatan', 'no_bpjs_ketenagakerjaan']);
        });
    }
};
