<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POTONGAN AKTUAL PAYMENT GATEWAY (keputusan user 17 Des 2026). Biaya yang dipungut dari wali (tarif_biaya_va,
 * mis. Rp 5.000) boleh berbeda dari yang benar-benar dipotong penyedia (mis. DOKU Rp 4.440 = 4.000 + PPN 11%).
 * Selisihnya dibukukan ke akun Pendapatan Selisih Biaya Layanan, supaya saldo rekening penampung (1.1.01.002)
 * persis sama dengan dana yang ditransfer penyedia saat settlement.
 *
 *  • `potongan_gateway`  — per KANAL (doku; kelak va_bsi) dan opsional per BANK (kosong = semua bank),
 *                           dengan tanggal mulai berlaku. Tak ada baris = potongan dianggap sama dengan biaya.
 *  • `company_settings.kode_coa_selisih_biaya_va` — akun pendapatan selisih.
 *  • `transaksi_gateway.potongan` — potongan yang dipakai saat dibukukan (jejak).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('potongan_gateway', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kanal', 20)->default('doku');
            $table->string('bank', 20)->nullable();
            $table->decimal('potongan', 18, 2);
            $table->timestamp('berlaku_mulai');
            $table->text('catatan')->nullable();
            $table->unsignedInteger('dicatat_oleh')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->foreign('dicatat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->index(['kanal', 'berlaku_mulai']);
        });

        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('kode_coa_selisih_biaya_va')->nullable();
            $table->foreign('kode_coa_selisih_biaya_va')->references('kode_coa')->on('coa_detail')->nullOnDelete();
        });

        Schema::table('transaksi_gateway', function (Blueprint $table) {
            $table->decimal('potongan', 18, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transaksi_gateway', fn (Blueprint $t) => $t->dropColumn('potongan'));
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropForeign(['kode_coa_selisih_biaya_va']);
            $table->dropColumn('kode_coa_selisih_biaya_va');
        });
        Schema::dropIfExists('potongan_gateway');
    }
};
