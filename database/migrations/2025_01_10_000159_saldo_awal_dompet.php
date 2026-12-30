<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SALDO AWAL DOMPET (keputusan user 30 Des 2026) — saldo Wafi Pay (Legacy) masuk ke Dompet Santri TANPA JURNAL
 * dan diakui lewat jurnal pembuka 2027.
 *
 *  • jenis `saldo_awal` = saldo pindahan yang dimasukkan DompetService::saldoAwalSantri().
 *  • kolom `saldo_awal` = mutasi ini tak berjurnal dan dihitung SaldoAwalTurunan ke akun titipannya — sama artinya
 *    dengan kolom `saldo_awal` di dokumen lain. Bisa juga menandai mutasi lama yang jurnalnya dihapus.
 */
return new class extends Migration
{
    private const JENIS = "'topup','distribusi_keluar','distribusi_masuk','tabung_keluar','tabung_masuk','bayar_tagihan','jajan','tarik','donasi'";

    public function up(): void
    {
        Schema::table('mutasi_dompet', fn (Blueprint $t) => $t->boolean('saldo_awal')->default(false));
        DB::statement('ALTER TABLE mutasi_dompet DROP CONSTRAINT IF EXISTS mutasi_dompet_jenis_check');
        DB::statement('ALTER TABLE mutasi_dompet ADD CONSTRAINT mutasi_dompet_jenis_check CHECK (jenis IN ('.self::JENIS.",'saldo_awal'))");
        // Satu dompet satu saldo awal: perintah pemindahan tak mungkin menambah dua kali.
        DB::statement("CREATE UNIQUE INDEX mutasi_dompet_saldo_awal_sekali ON mutasi_dompet (pemilik, id_dompet) WHERE jenis = 'saldo_awal'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS mutasi_dompet_saldo_awal_sekali');
        DB::statement('ALTER TABLE mutasi_dompet DROP CONSTRAINT IF EXISTS mutasi_dompet_jenis_check');
        DB::statement('ALTER TABLE mutasi_dompet ADD CONSTRAINT mutasi_dompet_jenis_check CHECK (jenis IN ('.self::JENIS.'))');
        Schema::table('mutasi_dompet', fn (Blueprint $t) => $t->dropColumn('saldo_awal'));
    }
};
