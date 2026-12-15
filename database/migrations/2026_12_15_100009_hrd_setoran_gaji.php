<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 7b — setoran PPh 21 & iuran BPJS hasil penggajian, plus rekonsiliasi tagihan BPJS.
 *
 * Satu baris per (paket gaji, jenis): pph21 · bpjs_kesehatan · bpjs_ketenagakerjaan (JHT, JKK, JKM, JP).
 *   utang    = hasil payroll (dari ringkasan jurnal paket — total, tanpa angka per orang).
 *   tagihan  = BPJS: nominal tagihan asli yang diisi HRD; PPh 21: sama dengan utang.
 * Status:
 *   tagihan     → BPJS menunggu HRD mengisi tagihan asli.
 *   penyesuaian → tagihan ≠ utang; jurnal penyesuaian menunggu disetujui keuangan (bukan pengisi tagihan).
 *   siap        → siap disetor (selisih nol, atau penyesuaian sudah diposting).
 *   disetor     → keuangan mencatat setoran: D Utang PPh 21 / Utang BPJS, K Bank sebesar tagihan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_setoran_gaji', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_paket');
            $table->string('jenis', 25);
            $table->string('status', 15);
            $table->bigInteger('utang');
            $table->bigInteger('tagihan')->nullable();
            $table->unsignedInteger('tagihan_oleh')->nullable();
            $table->timestamp('tagihan_pada')->nullable();
            $table->string('catatan_tagihan')->nullable();
            $table->unsignedInteger('penyesuaian_journal_id')->nullable();
            $table->unsignedInteger('penyesuaian_oleh')->nullable();
            $table->timestamp('penyesuaian_pada')->nullable();
            $table->string('kode_coa_bank')->nullable();
            $table->date('tanggal_setor')->nullable();
            $table->string('bukti', 100)->nullable();
            $table->unsignedInteger('journal_entry_id')->nullable();
            $table->unsignedInteger('disetor_oleh')->nullable();
            $table->timestamp('disetor_pada')->nullable();
            $table->json('riwayat')->nullable();
            $table->timestamps();

            $table->unique(['id_paket', 'jenis']);
            $table->foreign('id_paket')->references('id')->on('hrd_paket_gaji')->cascadeOnDelete();
            foreach (['tagihan_oleh', 'penyesuaian_oleh', 'disetor_oleh'] as $k) {
                $table->foreign($k)->references('id_pengguna')->on('users')->nullOnDelete();
            }
            $table->foreign('kode_coa_bank')->references('kode_coa')->on('bank_accounts')->nullOnDelete();
            $table->foreign('penyesuaian_journal_id')->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
        });
        DB::statement("ALTER TABLE hrd_setoran_gaji ADD CONSTRAINT hrd_setoran_gaji_jenis_check CHECK (jenis IN ('pph21','bpjs_kesehatan','bpjs_ketenagakerjaan'))");
        DB::statement("ALTER TABLE hrd_setoran_gaji ADD CONSTRAINT hrd_setoran_gaji_status_check CHECK (status IN ('tagihan','penyesuaian','siap','disetor'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_setoran_gaji');
    }
};
