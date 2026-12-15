<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 6b — pemetaan akun, pengajuan & persetujuan keuangan, jurnal penggajian.
 *
 *  - hrd_komponen_gaji.kode_coa: akun BEBAN (komponen pendapatan) atau akun KREDIT (komponen potongan,
 *    mis. utang koperasi). Diisi keuangan.
 *  - hrd_akun_penggajian: akun tetap per kunci — utang_gaji, utang_pph21, utang_bpjs, beban_bpjs.
 *  - hrd_paket_gaji: ringkasan jurnal yang diajukan (TERBUKA — dijumlah per akun & bagian, tanpa nama),
 *    jejak pengajuan/keputusan, jurnal yang terposting, riwayat peristiwa.
 *  - pembayaran_pinjaman_karyawan.id_paket_gaji: cicilan potong gaji yang lahir dari paket gaji (jurnalnya
 *    = jurnal gaji itu sendiri, bukan jurnal terpisah).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrd_komponen_gaji', function (Blueprint $table) {
            $table->string('kode_coa')->nullable()->after('dasar_bpjs');
            $table->foreign('kode_coa')->references('kode_coa')->on('coa_detail')->nullOnDelete();
        });

        Schema::create('hrd_akun_penggajian', function (Blueprint $table) {
            $table->string('kunci', 30)->primary();
            $table->string('kode_coa')->nullable();
            $table->unsignedInteger('diubah_oleh')->nullable();
            $table->timestamps();

            $table->foreign('kode_coa')->references('kode_coa')->on('coa_detail')->nullOnDelete();
            $table->foreign('diubah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::table('hrd_paket_gaji', function (Blueprint $table) {
            $table->json('ringkasan_jurnal')->nullable();
            $table->unsignedInteger('diajukan_oleh')->nullable();
            $table->timestamp('diajukan_pada')->nullable();
            $table->unsignedInteger('diputus_oleh')->nullable();
            $table->timestamp('diputus_pada')->nullable();
            $table->text('catatan_keuangan')->nullable();
            $table->unsignedInteger('journal_entry_id')->nullable();
            $table->json('riwayat')->nullable();

            $table->foreign('diajukan_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->foreign('diputus_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
        });

        Schema::table('pembayaran_pinjaman_karyawan', function (Blueprint $table) {
            $table->unsignedBigInteger('id_paket_gaji')->nullable();
            $table->foreign('id_paket_gaji')->references('id')->on('hrd_paket_gaji')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran_pinjaman_karyawan', fn (Blueprint $t) => $t->dropConstrainedForeignId('id_paket_gaji'));
        Schema::table('hrd_paket_gaji', function (Blueprint $table) {
            $table->dropForeign(['diajukan_oleh']);
            $table->dropForeign(['diputus_oleh']);
            $table->dropForeign(['journal_entry_id']);
            $table->dropColumn(['ringkasan_jurnal', 'diajukan_oleh', 'diajukan_pada', 'diputus_oleh', 'diputus_pada', 'catatan_keuangan', 'journal_entry_id', 'riwayat']);
        });
        Schema::dropIfExists('hrd_akun_penggajian');
        Schema::table('hrd_komponen_gaji', fn (Blueprint $t) => $t->dropConstrainedForeignId('kode_coa'));
    }
};
