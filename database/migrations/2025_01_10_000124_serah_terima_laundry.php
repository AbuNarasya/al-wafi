<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SERAH TERIMA LAUNDRY antar-tim (keputusan user 30 Nov 2026) — dua langkah:
 *   1. penyerah memilih kantong di papan → dokumen `menunggu`;
 *   2. penerima (orang lain) mencentang kantong yang benar-benar diterima → `diterima`.
 *
 * Arah `ke_proses`   : tim penerimaan → tim proses, kantong `diperiksa` (diterima → status `diproses`).
 * Arah `ke_penyerahan`: tim proses → tim penerimaan/penyerahan, kantong `selesai` (status tetap; tercatat sudah kembali).
 * Kantong yang tak dicentang penerima tetap di penyerah (detail.diterima = false) dan boleh diserahkan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_serah_terima', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nomor', 30)->unique();
            $table->enum('bagian', ['ikhwan', 'akhwat']);
            $table->enum('arah', ['ke_proses', 'ke_penyerahan']);
            $table->enum('status', ['menunggu', 'diterima', 'dibatalkan']);
            $table->text('catatan')->nullable();
            $table->text('catatan_terima')->nullable();
            $table->unsignedInteger('dibuat_oleh')->nullable();
            $table->timestamp('dibuat_pada');
            $table->unsignedInteger('diputus_oleh')->nullable();
            $table->timestamp('diputus_pada')->nullable();
            $table->timestamps();

            $table->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->foreign('diputus_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->index(['status', 'bagian']);
        });

        Schema::create('laundry_serah_terima_detail', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_serah_terima');
            $table->unsignedInteger('id_laundry');
            // null = belum diputus · true = diterima · false = tidak diterima (tetap di penyerah)
            $table->boolean('diterima')->nullable();
            $table->timestamps();

            $table->foreign('id_serah_terima')->references('id')->on('laundry_serah_terima')->cascadeOnDelete();
            $table->foreign('id_laundry')->references('id')->on('laundry')->cascadeOnDelete();
            $table->unique(['id_serah_terima', 'id_laundry']);
            $table->index('id_laundry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_serah_terima_detail');
        Schema::dropIfExists('laundry_serah_terima');
    }
};
