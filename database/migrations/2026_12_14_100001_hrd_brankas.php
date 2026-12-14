<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 1 — BRANKAS KUNCI DATA GAJI (keputusan user 14 Des 2026, opsi B).
 *
 * Seluruh data gaji per orang dienkripsi dengan SATU kunci data acak. Kunci itu tak pernah tersimpan
 * terbuka: tiap pemegang punya pasangan kunci (libsodium box) yang kunci rahasianya dibungkus kata sandi
 * brankas pemegang (Argon2id), lalu kunci data DISEGEL ke kunci publiknya. Pendaftar baru menyetel sandinya
 * sendiri; anggota yang brankasnya terbuka tinggal menyegel kunci data untuknya (tanpa sandi sementara).
 * Kunci cadangan (amplop, dipegang user) membungkus kunci data secara terpisah di hrd_brankas.
 *
 * Tabel berawalan hrd_ & migrasi bertanggal sendiri (2026_12_14_…) supaya tak bertabrakan dengan
 * nomor urut migrasi ERP selama HRD dikembangkan di cabang fitur/hrd.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Satu baris: penanda brankas sudah disiapkan + pembungkus kunci cadangan.
        Schema::create('hrd_brankas', function (Blueprint $table) {
            $table->id();
            $table->text('pemeriksa');                 // teks baku tersegel kunci data → bukti kunci data benar
            $table->text('cadangan_terbungkus');       // kunci data dibungkus kunci turunan kode cadangan
            $table->string('cadangan_garam', 64);
            $table->unsignedInteger('dibuat_oleh')->nullable();
            $table->timestamps();

            $table->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_pemegang_kunci', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_pengguna');
            $table->enum('jenis', ['anggota', 'pemeliharaan']);
            $table->enum('status', ['menunggu', 'aktif', 'ditolak', 'dicabut', 'berakhir'])->default('menunggu');
            $table->text('kunci_publik')->nullable();
            $table->text('rahasia_terbungkus')->nullable();   // kunci rahasia box, dibungkus sandi brankas
            $table->string('garam', 64)->nullable();
            $table->text('kunci_data_tersegel')->nullable();  // terisi saat disetujui; dikosongkan saat berakhir
            $table->text('alasan')->nullable();               // izin pemeliharaan IT
            $table->unsignedSmallInteger('lama_jam')->nullable();
            $table->timestamp('berlaku_sampai')->nullable();
            $table->unsignedInteger('diputus_oleh')->nullable();
            $table->timestamp('diputus_pada')->nullable();
            $table->timestamps();

            $table->foreign('id_pengguna')->references('id_pengguna')->on('users')->cascadeOnDelete();
            $table->foreign('diputus_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->index(['status', 'jenis']);
        });
        // Paling banyak satu permintaan/pegangan yang masih hidup per pengguna.
        DB::statement("CREATE UNIQUE INDEX hrd_pemegang_kunci_satu_hidup ON hrd_pemegang_kunci (id_pengguna) WHERE status IN ('menunggu','aktif')");

        Schema::create('hrd_log_akses', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_pengguna')->nullable();
            $table->string('kejadian', 40);
            $table->text('keterangan')->nullable();
            $table->string('alamat_ip', 45)->nullable();
            $table->timestamp('dibuat_pada')->useCurrent();

            $table->foreign('id_pengguna')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->index('dibuat_pada');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_log_akses');
        Schema::dropIfExists('hrd_pemegang_kunci');
        Schema::dropIfExists('hrd_brankas');
    }
};
