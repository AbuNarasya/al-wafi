<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SETTLEMENT DOKU DARI LAPORAN (keputusan user 17 Des 2026, menggantikan "potongan aktual" 000141).
 *
 * Fee DOKU baru pasti saat settlement, dan saldo di dashboard DOKU tetap penuh sampai dana cair. Maka saat VA
 * lunas hanya jurnal penerimaan (Rekening DOKU = nominal + biaya); saat settlement staf mengunggah laporan
 * XLSX DOKU dan terbit SATU jurnal per batch:
 *   D Bank penerima Σ dana cair · D Titipan Biaya Admin Σ biaya · K Rekening DOKU Σ amount · K/D Pendapatan Selisih.
 *
 *  • `settlement_gateway` — satu baris per batch DOKU (Batch ID unik → laporan yang sama tak bisa diimpor dua kali).
 *  • `transaksi_gateway.id_settlement` — penanda sudah di-settle; `potongan` kini = fee AKTUAL dari laporan.
 *  • Transaksi lunas yang sudah ada dibukukan dengan cara lama (potongan dijurnal saat lunas): `potongan` diisi
 *    = biaya bila masih kosong, dan impor menolaknya (settlement-nya dicatat manual).
 *  • `potongan_gateway` (000141) dibuang — tak dipakai lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlement_gateway', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kanal', 20)->default('doku');
            $table->string('batch_id', 200);
            $table->date('tanggal_cair');
            $table->unsignedInteger('jumlah_transaksi');
            $table->decimal('total_amount', 18, 2);
            $table->decimal('total_fee', 18, 2);
            $table->decimal('total_cair', 18, 2);
            $table->decimal('total_biaya', 18, 2);
            $table->decimal('total_selisih', 18, 2);
            $table->string('kode_rekening_tujuan');
            $table->unsignedInteger('journal_entry_id')->nullable();
            $table->string('nama_berkas')->nullable();
            $table->string('status', 10)->default('aktif'); // aktif | void
            $table->unsignedInteger('dicatat_oleh')->nullable();
            $table->timestamps();
            $table->foreign('kode_rekening_tujuan')->references('kode_coa')->on('bank_accounts');
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('dicatat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        // Satu batch aktif per Batch ID — batch yang di-void boleh diimpor ulang.
        DB::statement("CREATE UNIQUE INDEX settlement_gateway_batch_aktif ON settlement_gateway (kanal, batch_id) WHERE status = 'aktif'");

        Schema::table('transaksi_gateway', function (Blueprint $table) {
            $table->unsignedInteger('id_settlement')->nullable();
            $table->foreign('id_settlement')->references('id')->on('settlement_gateway')->nullOnDelete();
        });
        DB::table('transaksi_gateway')->where('status', 'lunas')->whereNull('potongan')->update(['potongan' => DB::raw('biaya')]);

        Schema::dropIfExists('potongan_gateway');
    }

    public function down(): void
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
        });
        Schema::table('transaksi_gateway', function (Blueprint $table) {
            $table->dropForeign(['id_settlement']);
            $table->dropColumn('id_settlement');
        });
        Schema::dropIfExists('settlement_gateway');
    }
};
