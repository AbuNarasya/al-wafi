<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Akun pembayaran online DOKU dipilih dari layar Pengaturan Perusahaan (keputusan user 16 Des 2026),
 * supaya menyusun ulang COA bank tak perlu menyunting `.env` server:
 *
 *  • `kode_coa_doku`            — Rekening DOKU (penampung VA), merujuk bank_accounts.
 *  • `kode_coa_titipan_biaya_va` — Titipan biaya admin VA (akun kewajiban).
 *
 * Kosong = memakai `services.doku.kode_rekening` / `akun_biaya` (`.env`, lalu bawaan). Diisi dengan akun yang
 * sedang dipakai supaya keadaan sesudah migrasi persis sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('kode_coa_doku')->nullable();
            $table->foreign('kode_coa_doku')->references('kode_coa')->on('bank_accounts')->nullOnDelete();
            $table->string('kode_coa_titipan_biaya_va')->nullable();
            $table->foreign('kode_coa_titipan_biaya_va')->references('kode_coa')->on('coa_detail')->nullOnDelete();
        });

        if (! DB::table('company_settings')->where('id', 1)->exists()) {
            return;
        }
        $rek = (string) config('services.doku.kode_rekening');
        $biaya = (string) config('services.doku.akun_biaya');
        DB::table('company_settings')->where('id', 1)->update([
            'kode_coa_doku' => DB::table('bank_accounts')->where('kode_coa', $rek)->exists() ? $rek : null,
            'kode_coa_titipan_biaya_va' => DB::table('coa_detail')->where('kode_coa', $biaya)->exists() ? $biaya : null,
        ]);
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropForeign(['kode_coa_doku']);
            $table->dropForeign(['kode_coa_titipan_biaya_va']);
            $table->dropColumn(['kode_coa_doku', 'kode_coa_titipan_biaya_va']);
        });
    }
};
