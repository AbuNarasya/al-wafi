<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KLINIK TANPA KARTU (15 Des 2026, keputusan user "cara B"): santri yang tidak membawa kartu boleh dicari lewat nama/NIS,
 * tetapi kunjungannya DITANDAI dan alasannya WAJIB diisi — jejak audit seperti penyerahan tarik tunai tanpa kartu.
 *  kartu  → santri dikenali dari kartu RFID yang ditap (bawaan, seluruh data lama)
 *  manual → dipilih petugas dari pencarian nama; alasan_tanpa_kartu terisi
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kunjungan_klinik', function (Blueprint $table) {
            $table->string('cara_identifikasi', 10)->default('kartu');
            $table->string('alasan_tanpa_kartu', 255)->nullable();
        });
        DB::statement("ALTER TABLE kunjungan_klinik ADD CONSTRAINT kunjungan_klinik_cara_identifikasi_check
            CHECK (cara_identifikasi IN ('kartu','manual'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE kunjungan_klinik DROP CONSTRAINT IF EXISTS kunjungan_klinik_cara_identifikasi_check');
        Schema::table('kunjungan_klinik', function (Blueprint $table) {
            $table->dropColumn(['cara_identifikasi', 'alasan_tanpa_kartu']);
        });
    }
};
