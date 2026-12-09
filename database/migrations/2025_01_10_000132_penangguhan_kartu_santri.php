<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PENANGGUHAN KARTU SANTRI (9 Des 2026) — hukuman spam tap absensi, menggantikan cara ISE "mengubah nomor kartu".
 *
 *  • Melekat pada SANTRI (ganti kartu tak menghapus hukuman). Nomor kartu tak disentuh.
 *  • Berlaku selama mulai ≤ sekarang < sampai dan belum dicabut → pulih otomatis tanpa proses apa pun.
 *  • Pemakaian yang ditolak diatur lewat checklist `pengaturan_penangguhan_kartu.blokir`
 *    (bawaan: belanja Wafi Mart, jajan kantin, tarik tunai — keputusan user: hanya jajan yang diblokir).
 *  • `ref_ise` = id kejadian kiriman ISE → kiriman ulang tidak membuat penangguhan ganda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penangguhan_kartu', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_santri');
            $table->timestampTz('mulai');
            $table->timestampTz('sampai');
            $table->string('alasan', 500);
            $table->string('sumber', 10);   // ise | staf
            $table->string('ref_ise', 100)->nullable()->unique();
            $table->unsignedInteger('dicatat_oleh')->nullable();
            $table->timestampTz('dicabut_pada')->nullable();
            $table->unsignedInteger('dicabut_oleh')->nullable();
            $table->string('alasan_cabut', 500)->nullable();
            $table->timestamps();
            $table->index(['id_santri', 'sampai']);
            $table->foreign('id_santri')->references('id')->on('santri')->cascadeOnDelete();
            $table->foreign('dicatat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->foreign('dicabut_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        DB::statement("ALTER TABLE penangguhan_kartu ADD CONSTRAINT penangguhan_kartu_sumber_check CHECK (sumber IN ('ise','staf'))");
        DB::statement('ALTER TABLE penangguhan_kartu ADD CONSTRAINT penangguhan_kartu_rentang_check CHECK (sampai > mulai)');

        Schema::create('pengaturan_penangguhan_kartu', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->json('blokir');
            $table->unsignedSmallInteger('durasi_bawaan_jam')->default(24);
            $table->integer('diubah_oleh')->nullable();
            $table->timestamps();
        });
        DB::table('pengaturan_penangguhan_kartu')->insert([
            'id' => 1, 'blokir' => json_encode(['mart', 'kantin', 'tarik_tunai']), 'durasi_bawaan_jam' => 24,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan_penangguhan_kartu');
        Schema::dropIfExists('penangguhan_kartu');
    }
};
