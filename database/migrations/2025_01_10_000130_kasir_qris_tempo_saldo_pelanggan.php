<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KASIR WAFI MART — tiga cara bayar baru (keputusan user 3 Des 2026):
 *
 *  • QRIS statis: `penjualan.ref_bayar` (nomor referensi notifikasi merchant), akun penampung
 *    `company_settings.kode_coa_qris`. Tak masuk laci; jurnal D Penampung QRIS / K Pendapatan.
 *  • TEMPO: pelanggan = master customers (`boleh_tempo`, `batas_tempo`), struk menyimpan `kode_customer` +
 *    `nama_pengambil`; jurnal D Piutang (akun piutang customer, cadangan `kode_coa_piutang_tempo`) / K Pendapatan.
 *    Tagihan bulanan `tagihan_tempo` mengumpulkan struk dari shift yang sudah ditutup; pelunasan (boleh cicil)
 *    di `pembayaran_tagihan_tempo` — D Kas / K Piutang.
 *  • SALDO PELANGGAN (karyawan): kartu RFID + saldo di customers, top-up TUNAI di kasir (masuk laci) →
 *    D Kas / K Titipan Saldo Pelanggan (`kode_coa_saldo_pelanggan`); belanja → D Titipan / K Pendapatan.
 *    Riwayat saldo di `mutasi_saldo_pelanggan`.
 *
 * `penjualan.metode` & `retur_penjualan.metode` tetap teks: nilai baru qris / tempo / saldo tanpa CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            foreach (['kode_coa_qris', 'kode_coa_piutang_tempo', 'kode_coa_saldo_pelanggan'] as $kolom) {
                $table->string($kolom)->nullable();
                $table->foreign($kolom)->references('kode_coa')->on('coa_detail')->nullOnDelete();
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('boleh_tempo')->default(false);
            $table->decimal('batas_tempo', 18, 2)->nullable();
            // Kartu & saldo (karyawan). UID disimpan bersih (huruf besar, tanpa spasi).
            $table->string('uid_kartu', 80)->nullable()->unique();
            $table->boolean('kartu_diblokir')->default(false);
            $table->decimal('saldo', 18, 2)->default(0);
            $table->decimal('batas_harian', 18, 2)->nullable();
            $table->string('pin_hash')->nullable();
            $table->unsignedSmallInteger('pin_gagal')->default(0);
            $table->timestamp('pin_terkunci_sampai')->nullable();
        });
        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_saldo_tak_negatif CHECK (saldo >= 0)');

        Schema::create('tagihan_tempo', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->string('kode_customer');
            $table->date('periode');                     // tanggal 1 bulan tagihan
            $table->date('tanggal');
            $table->date('jatuh_tempo')->nullable();
            $table->decimal('total', 18, 2);             // struk − retur
            $table->decimal('terbayar', 18, 2)->default(0);
            $table->enum('status', ['terbit', 'lunas', 'batal'])->default('terbit');
            $table->text('keterangan')->nullable();
            $table->unsignedBigInteger('id_pengguna')->nullable();
            $table->timestamps();

            $table->foreign('kode_customer')->references('kode_customer')->on('customers');
            $table->index(['kode_customer', 'status']);
        });

        Schema::create('pembayaran_tagihan_tempo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_tagihan')->constrained('tagihan_tempo');
            $table->date('tanggal');
            $table->decimal('nominal', 18, 2);
            $table->string('kode_coa_kas');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('keterangan')->nullable();
            $table->unsignedBigInteger('id_pengguna')->nullable();
            $table->timestamps();

            $table->foreign('kode_coa_kas')->references('kode_coa')->on('coa_detail');
        });

        Schema::create('mutasi_saldo_pelanggan', function (Blueprint $table) {
            $table->id();
            $table->string('kode_customer');
            $table->string('nomor', 30)->nullable()->unique();   // nomor struk top-up (TU-…)
            $table->timestamp('waktu');
            $table->enum('jenis', ['topup', 'belanja', 'batal', 'retur', 'koreksi']);
            $table->decimal('nominal', 18, 2);                     // + masuk, − keluar
            $table->decimal('saldo_setelah', 18, 2);
            $table->unsignedBigInteger('id_shift')->nullable();
            $table->unsignedBigInteger('id_penjualan')->nullable();
            $table->unsignedBigInteger('id_retur')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('keterangan')->nullable();
            $table->unsignedBigInteger('id_pengguna')->nullable();
            $table->timestamps();

            $table->foreign('kode_customer')->references('kode_customer')->on('customers');
            $table->foreign('id_shift')->references('id_shift')->on('shift_kasir');
            $table->index(['kode_customer', 'waktu']);
            $table->index(['id_shift', 'jenis']);
        });

        Schema::table('penjualan', function (Blueprint $table) {
            $table->string('ref_bayar', 64)->nullable();
            $table->string('kode_customer')->nullable();
            $table->string('nama_pengambil')->nullable();
            $table->unsignedBigInteger('id_tagihan_tempo')->nullable();
            $table->unsignedBigInteger('id_mutasi_saldo')->nullable();

            $table->foreign('kode_customer')->references('kode_customer')->on('customers');
            $table->foreign('id_tagihan_tempo')->references('id')->on('tagihan_tempo')->nullOnDelete();
            $table->foreign('id_mutasi_saldo')->references('id')->on('mutasi_saldo_pelanggan');
            $table->index(['kode_customer', 'metode', 'id_tagihan_tempo']);
        });
        Schema::table('retur_penjualan', function (Blueprint $table) {
            $table->unsignedBigInteger('id_mutasi_saldo')->nullable();
            $table->foreign('id_mutasi_saldo')->references('id')->on('mutasi_saldo_pelanggan');
        });
        Schema::table('shift_kasir', function (Blueprint $table) {
            $table->decimal('total_qris', 18, 2)->default(0);
            $table->decimal('total_tempo', 18, 2)->default(0);
            $table->decimal('total_saldo', 18, 2)->default(0);
            $table->decimal('total_topup', 18, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('shift_kasir', fn (Blueprint $t) => $t->dropColumn(['total_qris', 'total_tempo', 'total_saldo', 'total_topup']));
        Schema::table('retur_penjualan', function (Blueprint $t) {
            $t->dropForeign(['id_mutasi_saldo']);
            $t->dropColumn('id_mutasi_saldo');
        });
        Schema::table('penjualan', function (Blueprint $t) {
            $t->dropForeign(['kode_customer']);
            $t->dropForeign(['id_tagihan_tempo']);
            $t->dropForeign(['id_mutasi_saldo']);
            $t->dropIndex(['kode_customer', 'metode', 'id_tagihan_tempo']);
            $t->dropColumn(['ref_bayar', 'kode_customer', 'nama_pengambil', 'id_tagihan_tempo', 'id_mutasi_saldo']);
        });
        Schema::dropIfExists('mutasi_saldo_pelanggan');
        Schema::dropIfExists('pembayaran_tagihan_tempo');
        Schema::dropIfExists('tagihan_tempo');
        DB::statement('ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_saldo_tak_negatif');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['boleh_tempo', 'batas_tempo', 'uid_kartu', 'kartu_diblokir', 'saldo',
            'batas_harian', 'pin_hash', 'pin_gagal', 'pin_terkunci_sampai']));
        Schema::table('company_settings', function (Blueprint $t) {
            foreach (['kode_coa_qris', 'kode_coa_piutang_tempo', 'kode_coa_saldo_pelanggan'] as $kolom) {
                $t->dropForeign([$kolom]);
            }
            $t->dropColumn(['kode_coa_qris', 'kode_coa_piutang_tempo', 'kode_coa_saldo_pelanggan']);
        });
    }
};
