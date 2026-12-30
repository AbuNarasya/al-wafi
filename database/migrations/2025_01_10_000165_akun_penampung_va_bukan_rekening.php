<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Akun penampung VA (DOKU & BSI) adalah akun aset "uang dalam perjalanan", BUKAN rekening (keputusan user 30 Des 2026):
 * kunci asingnya pindah dari `bank_accounts` ke `coa_detail`. Setiap pembayaran VA juga mengingat akun penampungnya
 * sendiri, supaya settlement mengosongkan akun yang benar walau setelannya sudah diganti.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $t) {
            $t->dropForeign(['kode_coa_doku']);
            $t->foreign('kode_coa_doku')->references('kode_coa')->on('coa_detail')->nullOnDelete();
        });
        Schema::table('pengaturan_va_bsi', function (Blueprint $t) {
            $t->dropForeign(['kode_coa_penampung']);
            $t->foreign('kode_coa_penampung')->references('kode_coa')->on('coa_detail');
        });
        Schema::table('transaksi_gateway', function (Blueprint $t) {
            $t->string('kode_coa_penampung')->nullable();
            $t->foreign('kode_coa_penampung')->references('kode_coa')->on('coa_detail');
        });

        // Pembayaran lama: akunnya dibaca dari catatan yang dibuatnya; donasi dari baris debet aset di jurnalnya.
        DB::statement("UPDATE transaksi_gateway t SET kode_coa_penampung = c.kode_coa FROM coa_detail c
            WHERE t.status = 'lunas' AND c.kode_coa = COALESCE(
                (SELECT p.kode_rekening FROM pembayaran_santri p WHERE p.id = t.id_pembayaran),
                (SELECT m.kode_rekening FROM mutasi_dompet m WHERE m.id = t.id_mutasi),
                (SELECT l.kode_coa FROM journal_entries e JOIN journal_lines l ON l.entry_id = e.id
                  WHERE e.referensi = t.order_id AND l.debet > 0 AND l.kode_coa LIKE '1%' ORDER BY l.id LIMIT 1))");

        // Sinkron artikel mencocokkan judul: tanpa ini artikel berjudul lama tertinggal dengan petunjuk usang.
        DB::table('artikel_bantuan')->where('audiens', 'staf')->where('judul', 'Bagaimana mengganti akun (COA) Rekening DOKU?')
            ->update(['judul' => 'Bagaimana mengganti akun (COA) penampung DOKU?']);
    }

    public function down(): void
    {
        Schema::table('transaksi_gateway', function (Blueprint $t) {
            $t->dropForeign(['kode_coa_penampung']);
            $t->dropColumn('kode_coa_penampung');
        });
        // Akun yang bukan rekening tak bisa dirujuk lagi oleh kunci asing lama.
        DB::statement('UPDATE company_settings SET kode_coa_doku = NULL WHERE kode_coa_doku NOT IN (SELECT kode_coa FROM bank_accounts)');
        DB::statement('UPDATE pengaturan_va_bsi SET kode_coa_penampung = NULL WHERE kode_coa_penampung NOT IN (SELECT kode_coa FROM bank_accounts)');
        Schema::table('company_settings', function (Blueprint $t) {
            $t->dropForeign(['kode_coa_doku']);
            $t->foreign('kode_coa_doku')->references('kode_coa')->on('bank_accounts')->nullOnDelete();
        });
        Schema::table('pengaturan_va_bsi', function (Blueprint $t) {
            $t->dropForeign(['kode_coa_penampung']);
            $t->foreign('kode_coa_penampung')->references('kode_coa')->on('bank_accounts');
        });
    }
};
