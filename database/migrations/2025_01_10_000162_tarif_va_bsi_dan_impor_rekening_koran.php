<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TARIF VA BSI BERJADWAL & PENCAIRAN DARI REKENING KORAN (permintaan user 30 Des 2026).
 *
 *  • `tarif_va_bsi`: biaya yang dipungut dari wali (jenis `biaya`) dan potongan Maja per transaksi (jenis `potongan`),
 *    masing-masing dengan tanggal mulai berlaku — menggantikan kolom `pengaturan_va_bsi.biaya`.
 *  • `transaksi_gateway.ft_bank`: nomor FT di rekening koran; satu baris bank hanya bisa dibukukan sekali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarif_va_bsi', function (Blueprint $t) {
            $t->id();
            $t->string('jenis', 10);
            $t->decimal('nominal', 15, 2);
            $t->dateTime('berlaku_mulai');
            $t->string('catatan', 500)->nullable();
            $t->unsignedInteger('dicatat_oleh')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['jenis', 'berlaku_mulai']);
        });
        DB::statement("ALTER TABLE tarif_va_bsi ADD CONSTRAINT tarif_va_bsi_jenis_check CHECK (jenis IN ('biaya','potongan'))");
        DB::statement("INSERT INTO tarif_va_bsi (jenis, nominal, berlaku_mulai, catatan, created_at)
            SELECT 'biaya', biaya, now(), 'Dari pengaturan sebelumnya', now() FROM pengaturan_va_bsi WHERE biaya IS NOT NULL ORDER BY id LIMIT 1");
        Schema::table('pengaturan_va_bsi', fn (Blueprint $t) => $t->dropColumn('biaya'));
        Schema::table('transaksi_gateway', fn (Blueprint $t) => $t->string('ft_bank', 40)->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('transaksi_gateway', fn (Blueprint $t) => $t->dropColumn('ft_bank'));
        Schema::table('pengaturan_va_bsi', fn (Blueprint $t) => $t->decimal('biaya', 18, 2)->nullable());
        DB::statement("UPDATE pengaturan_va_bsi SET biaya = (SELECT nominal FROM tarif_va_bsi WHERE jenis = 'biaya' AND berlaku_mulai <= now() ORDER BY berlaku_mulai DESC, id DESC LIMIT 1)");
        Schema::dropIfExists('tarif_va_bsi');
    }
};
