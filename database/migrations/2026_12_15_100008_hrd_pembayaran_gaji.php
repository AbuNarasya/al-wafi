<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 7a — pembayaran (transfer) gaji bersih.
 *
 *  - hrd_pengaturan: setelan HRD (kunci → nilai), mis. `cara_bayar_gaji` = rincian | berkas. Diubah HRD di balik
 *    brankas; setiap perubahan dicatat di log akses brankas.
 *  - hrd_pembayaran_gaji: satu pembayaran per paket yang disiapkan HRD lalu dicatat keuangan.
 *      cara `rincian` → `rincian` berisi daftar TERBUKA (nama, rekening, nominal) untuk bendahara.
 *      cara `berkas`  → `rincian` kosong; keuangan hanya melihat total. `sidik` = sha256 isi berkas CSV saat
 *                       disiapkan — unduhan berikutnya ditolak bila datanya sudah berubah.
 *    Status: siap → dibayar (jurnal D Utang Gaji / K Bank); batal bayar = jurnal dibalik, kembali siap;
 *    ditarik HRD selagi siap = batal. Hanya satu pembayaran siap/dibayar per paket (indeks unik parsial).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_pengaturan', function (Blueprint $table) {
            $table->string('kunci', 50)->primary();
            $table->string('nilai')->nullable();
            $table->unsignedInteger('diubah_oleh')->nullable();
            $table->timestamps();

            $table->foreign('diubah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_pembayaran_gaji', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_paket');
            $table->string('cara', 10);
            $table->string('status', 10)->default('siap');
            $table->unsignedInteger('jumlah_orang');
            $table->bigInteger('total');
            $table->json('rincian')->nullable();
            $table->string('sidik', 64)->nullable();
            $table->unsignedInteger('disiapkan_oleh')->nullable();
            $table->timestamp('disiapkan_pada')->nullable();
            $table->string('kode_coa_bank')->nullable();
            $table->date('tanggal_bayar')->nullable();
            $table->unsignedInteger('journal_entry_id')->nullable();
            $table->unsignedInteger('dibayar_oleh')->nullable();
            $table->timestamp('dibayar_pada')->nullable();
            $table->json('riwayat')->nullable();
            $table->timestamps();

            $table->foreign('id_paket')->references('id')->on('hrd_paket_gaji')->cascadeOnDelete();
            $table->foreign('disiapkan_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->foreign('dibayar_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->foreign('kode_coa_bank')->references('kode_coa')->on('bank_accounts')->nullOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
        });
        DB::statement("ALTER TABLE hrd_pembayaran_gaji ADD CONSTRAINT hrd_pembayaran_gaji_cara_check CHECK (cara IN ('rincian','berkas'))");
        DB::statement("ALTER TABLE hrd_pembayaran_gaji ADD CONSTRAINT hrd_pembayaran_gaji_status_check CHECK (status IN ('siap','dibayar','batal'))");
        DB::statement("CREATE UNIQUE INDEX hrd_pembayaran_gaji_satu_aktif ON hrd_pembayaran_gaji (id_paket) WHERE status <> 'batal'");
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_pembayaran_gaji');
        Schema::dropIfExists('hrd_pengaturan');
    }
};
