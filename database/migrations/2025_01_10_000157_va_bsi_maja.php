<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VA BSI HOST-TO-HOST LEWAT MAJA (24 Des 2026, disetujui user) — berdampingan dengan DOKU & Transfer + bukti.
 *
 *  • `transaksi_gateway.penyedia` (doku | bsi): pesanan lama = doku. `nomor_invoice` = nomor invoice di Maja
 *    (wajib untuk inquiry & pembatalan); `notifikasi_pada` = terakhir Maja memberi tahu (penanda "tanyakan lagi").
 *  • `pengaturan_va_bsi`: satu baris — akun, biaya, batas bayar, format nomor VA, petunjuk bayar. Kunci di `.env`.
 *  • `pengaturan_metode_bayar.bsi`: saklar, bawaan MATI.
 *  • Hak baru `pg-bsi` disalin dari pemegang `pg-doku`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaksi_gateway', function (Blueprint $t) {
            $t->string('penyedia', 10)->default('doku');
            $t->string('nomor_invoice', 64)->nullable();
            $t->timestamp('notifikasi_pada')->nullable();
            $t->index(['penyedia', 'status']);
        });
        DB::statement("ALTER TABLE transaksi_gateway ADD CONSTRAINT transaksi_gateway_penyedia_check CHECK (penyedia IN ('doku','bsi'))");
        // Satu nomor VA BSI = satu pesanan; nomornya tak pernah dipakai ulang.
        DB::statement("CREATE UNIQUE INDEX transaksi_gateway_va_bsi ON transaksi_gateway (nomor_va) WHERE penyedia = 'bsi'");

        Schema::create('pengaturan_va_bsi', function (Blueprint $t) {
            $t->increments('id');
            $t->string('kode_coa_penampung')->nullable();       // "VA BSI dalam proses" — uang lunas yang belum cair
            $t->string('kode_coa_titipan_biaya')->nullable();   // kosong = sama dengan DOKU
            $t->string('kode_coa_selisih')->nullable();         // kosong = sama dengan DOKU
            $t->decimal('biaya', 18, 2)->nullable();            // biaya layanan yang dipungut dari wali; 0 = gratis
            $t->unsignedInteger('menit_kedaluwarsa')->nullable();
            $t->string('awalan_va', 12)->nullable();            // awalan nomor yang dikirim ke Maja
            $t->unsignedSmallInteger('panjang_va')->nullable(); // panjang nomor (termasuk awalan)
            $t->string('awalan_tampil', 12)->nullable();        // kode institusi di depan nomor yang dilihat wali
            $t->text('petunjuk_bayar')->nullable();
            $t->timestamps();
            $t->foreign('kode_coa_penampung')->references('kode_coa')->on('bank_accounts');
            $t->foreign('kode_coa_titipan_biaya')->references('kode_coa')->on('coa_detail');
            $t->foreign('kode_coa_selisih')->references('kode_coa')->on('coa_detail');
        });

        Schema::table('pengaturan_metode_bayar', fn (Blueprint $t) => $t->boolean('bsi')->default(false));

        foreach (DB::table('hak_akses_modul')->where('kode_modul', 'pg-doku')->get() as $h) {
            $baris = (array) $h;
            unset($baris['id'], $baris['id_pengguna'], $baris['kode_modul']);
            DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => 'pg-bsi'], $baris);
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->where('kode_modul', 'pg-bsi')->delete();
        Schema::table('pengaturan_metode_bayar', fn (Blueprint $t) => $t->dropColumn('bsi'));
        Schema::dropIfExists('pengaturan_va_bsi');
        DB::statement('DROP INDEX IF EXISTS transaksi_gateway_va_bsi');
        DB::statement('ALTER TABLE transaksi_gateway DROP CONSTRAINT IF EXISTS transaksi_gateway_penyedia_check');
        Schema::table('transaksi_gateway', function (Blueprint $t) {
            $t->dropIndex(['penyedia', 'status']);
            $t->dropColumn(['penyedia', 'nomor_invoice', 'notifikasi_pada']);
        });
    }
};
