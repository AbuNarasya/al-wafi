<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor mutasi dompet dari penghitung database (audit SANAD 31 Des 2026), menggantikan "nomor terbesar bulan ini + 1" yang
 * macet sesudah 9.999 per bulan (sebagai teks, 10000 < 9999) dan berebut nomor bila dua transaksi bersamaan. Penghitungnya
 * menerus antar bulan, mulai sesudah nomor terbesar yang pernah dipakai, jadi tak mungkin bertabrakan dengan nomor lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        $akhir = (int) DB::scalar("SELECT COALESCE(MAX(substring(nomor from '^DMP-[0-9]{4}-([0-9]{1,15})$')::bigint), 0) FROM mutasi_dompet");
        // Dimiliki kolom `nomor`: ikut terhapus bersama tabelnya (migrate:fresh tak menghapus sequence lepas).
        DB::statement('CREATE SEQUENCE nomor_mutasi_dompet_seq START WITH '.($akhir + 1).' OWNED BY mutasi_dompet.nomor');

        Schema::table('donasi', fn (Blueprint $t) => $t->string('catatan')->nullable());
    }

    public function down(): void
    {
        Schema::table('donasi', fn (Blueprint $t) => $t->dropColumn('catatan'));
        DB::statement('DROP SEQUENCE IF EXISTS nomor_mutasi_dompet_seq');
    }
};
