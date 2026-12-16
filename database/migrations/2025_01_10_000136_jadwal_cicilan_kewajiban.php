<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cicilan rutin bulanan di atas Register Kewajiban (bank_loans) — 16 Des 2026.
 *
 *  • bank_loans mendapat setelan cicilan: nominal per bulan, tanggal jatuh tempo
 *    tiap bulan, rekening & unit bawaan saat membayar dari Pengingat Cicilan.
 *  • jadwal_cicilan = satu baris per termin (jatuh tempo, pokok, margin). Nominal
 *    termin = pokok + margin.
 *  • pembayaran_cicilan menautkan Kas Keluar yang dibuat dari Pengingat ke termin
 *    yang dituju. Kas Keluar manual (tanpa tautan) dihitung ke termin bulan
 *    tanggalnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_loans', function (Blueprint $table) {
            $table->decimal('cicilan_per_bulan', 18, 2)->nullable();
            $table->unsignedSmallInteger('hari_jatuh_tempo')->nullable();
            $table->string('kode_rekening_bayar')->nullable();
            $table->string('kode_unit_bayar')->nullable();
            // Bagian untuk baris beban margin — PostingService mewajibkan Bagian di akun Beban.
            $table->string('kode_bagian_bayar')->nullable();

            $table->foreign('kode_rekening_bayar')->references('kode_coa')->on('bank_accounts')->nullOnDelete();
            $table->foreign('kode_unit_bayar')->references('kode_unit')->on('business_units')->nullOnDelete();
            $table->foreign('kode_bagian_bayar')->references('kode_bagian')->on('bagian')->nullOnDelete();
        });

        Schema::create('jadwal_cicilan', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_bank_loan');
            $table->unsignedSmallInteger('termin_ke');
            $table->date('jatuh_tempo');
            $table->decimal('pokok', 18, 2);
            $table->decimal('margin', 18, 2)->default(0);
            $table->timestamps();

            $table->foreign('id_bank_loan')->references('id')->on('bank_loans')->cascadeOnDelete();
            $table->unique(['id_bank_loan', 'termin_ke']);
        });

        Schema::create('pembayaran_cicilan', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_bank_loan');
            $table->unsignedInteger('id_cash_out')->unique();
            $table->unsignedSmallInteger('termin_ke');
            $table->timestamps();

            $table->foreign('id_bank_loan')->references('id')->on('bank_loans')->cascadeOnDelete();
            $table->foreign('id_cash_out')->references('kode_transaksi')->on('cash_out')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pembayaran_cicilan');
        Schema::dropIfExists('jadwal_cicilan');
        Schema::table('bank_loans', function (Blueprint $table) {
            $table->dropForeign(['kode_rekening_bayar']);
            $table->dropForeign(['kode_unit_bayar']);
            $table->dropForeign(['kode_bagian_bayar']);
            $table->dropColumn(['cicilan_per_bulan', 'hari_jatuh_tempo', 'kode_rekening_bayar', 'kode_unit_bayar', 'kode_bagian_bayar']);
        });
    }
};
