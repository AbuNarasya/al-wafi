<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RELAX — POS LAYANAN KURSI PIJAT (mitra penyedia jasa, instans Wafi Mart).
 *
 * Mitra yang ditandai `mitra.penyedia_jasa` boleh menjalankan POS Relax (FE terpisah di folder `relax/`):
 *  • `relax_layanan`  — paket layanan per mitra (nama, durasi menit, harga), diinput petugas Wafi Mart.
 *  • `relax_kursi`    — kursi pijat milik mitra.
 *  • `relax_sesi`     — satu sesi pemakaian kursi; penjualannya TETAP di `penjualan_mitra` (nomor `RX-…`),
 *                       jadi saldo, penarikan, laporan, jurnal & rekonsiliasi malam mitra ikut apa adanya.
 *  • `relax_perangkat` — tablet/HP kiosk yang dipasangkan ke mitra (kode pasang 15 menit → token perangkat).
 *  • `relax_token`    — token API (Bearer) untuk mitra yang masuk di FE Relax.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra', function (Blueprint $table) {
            $table->boolean('penyedia_jasa')->default(false);
        });

        Schema::create('relax_layanan', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_mitra');
            $table->foreign('id_mitra')->references('id')->on('mitra')->cascadeOnDelete();
            $table->string('nama', 100);
            $table->unsignedSmallInteger('durasi_menit');
            $table->decimal('harga', 14, 2);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX relax_layanan_nama_unik ON relax_layanan (id_mitra, lower(nama))');
        DB::statement('ALTER TABLE relax_layanan ADD CONSTRAINT relax_layanan_durasi_check CHECK (durasi_menit > 0)');
        DB::statement('ALTER TABLE relax_layanan ADD CONSTRAINT relax_layanan_harga_check CHECK (harga > 0)');

        Schema::create('relax_kursi', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_mitra');
            $table->foreign('id_mitra')->references('id')->on('mitra')->cascadeOnDelete();
            $table->string('nama', 100);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX relax_kursi_nama_unik ON relax_kursi (id_mitra, lower(nama))');

        Schema::create('relax_perangkat', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_mitra');
            $table->foreign('id_mitra')->references('id')->on('mitra')->cascadeOnDelete();
            $table->string('nama', 100);
            $table->string('kode_pasang', 12)->nullable()->unique();
            $table->timestamp('kode_kedaluwarsa')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('terakhir_dipakai')->nullable();
            $table->unsignedInteger('dibuat_oleh')->nullable();
            $table->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('relax_token', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_pengguna');
            $table->foreign('id_pengguna')->references('id_pengguna')->on('users')->cascadeOnDelete();
            $table->string('nama_perangkat', 100)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('terakhir_dipakai')->nullable();
            $table->timestamps();
        });

        Schema::create('relax_sesi', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_penjualan_mitra')->unique();
            $table->foreign('id_penjualan_mitra')->references('id')->on('penjualan_mitra')->cascadeOnDelete();
            $table->unsignedInteger('id_layanan')->nullable();
            $table->foreign('id_layanan')->references('id')->on('relax_layanan')->nullOnDelete();
            $table->unsignedInteger('id_kursi');
            $table->foreign('id_kursi')->references('id')->on('relax_kursi');
            $table->string('nama_layanan', 100);
            $table->unsignedSmallInteger('durasi_menit');
            $table->timestamp('mulai');
            $table->timestamp('selesai_rencana');
            $table->timestamp('dihentikan_pada')->nullable();
            $table->timestamps();
            $table->index(['id_kursi', 'selesai_rencana']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('relax_sesi');
        Schema::dropIfExists('relax_token');
        Schema::dropIfExists('relax_perangkat');
        Schema::dropIfExists('relax_kursi');
        Schema::dropIfExists('relax_layanan');
        Schema::table('mitra', function (Blueprint $table) {
            $table->dropColumn('penyedia_jasa');
        });
    }
};
