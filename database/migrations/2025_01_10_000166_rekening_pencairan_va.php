<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekening bank tempat DOKU / Maja mencairkan dana VA, ditetapkan sekali di layar pengaturannya (disetujui user
 * 30 Des 2026). Kosong = layar settlement mengikuti rekening settlement terakhir, seperti sebelumnya.
 */
return new class extends Migration
{
    private const KOLOM = ['company_settings' => 'kode_coa_pencairan_doku', 'pengaturan_va_bsi' => 'kode_coa_pencairan'];

    public function up(): void
    {
        foreach (self::KOLOM as $tabel => $kolom) {
            Schema::table($tabel, function (Blueprint $t) use ($kolom) {
                $t->string($kolom)->nullable();
                $t->foreign($kolom)->references('kode_coa')->on('bank_accounts')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::KOLOM as $tabel => $kolom) {
            Schema::table($tabel, function (Blueprint $t) use ($kolom) {
                $t->dropForeign([$kolom]);
                $t->dropColumn($kolom);
            });
        }
    }
};
