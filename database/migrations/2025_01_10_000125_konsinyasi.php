<?php

use App\Support\Instans;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KONSINYASI (barang titipan) Wafi Mart — keputusan user 30 Nov 2026: harga titip TETAP per barang; setoran ke
 * penitip disusun otomatis tiap periode (diatur per penitip) DAN bisa disusun manual.
 *
 * Kuncinya: akun persediaan barang titipan = akun "Hutang Konsinyasi" (kewajiban). Maka mesin yang sudah ada
 * langsung menjurnal dengan benar tanpa jalur khusus:
 *   terima titipan        → stok masuk, TANPA jurnal (barang milik penitip)
 *   terjual (tutup shift) → D HPP / K Hutang Konsinyasi sebesar harga titip (+ pendapatan bruto seperti biasa)
 *   retur pembeli layak   → D Hutang Konsinyasi / K HPP
 *   hilang/rusak (opname) → D Selisih / K Hutang Konsinyasi (toko yang menanggung)
 *   kembali ke penitip    → stok keluar, TANPA jurnal
 *   setoran terbit        → invoice vendor: D Hutang Konsinyasi / K Hutang Usaha → dibayar lewat Kas Keluar.
 * Mutasi berjurnal yang sudah masuk setoran ditandai `mutasi_persediaan.id_setoran_konsinyasi`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('kode_coa_hutang_konsinyasi')->nullable();
            $table->foreign('kode_coa_hutang_konsinyasi')->references('kode_coa')->on('coa_detail')->nullOnDelete();
        });

        Schema::table('vendors', function (Blueprint $table) {
            // Jadwal setoran penitip: null = bukan penitip / tanpa jadwal otomatis. Hari: 1–7 (Senin–Ahad) untuk
            // mingguan, 1–28 (tanggal) untuk bulanan.
            $table->string('konsinyasi_periode', 10)->nullable();
            $table->unsignedSmallInteger('konsinyasi_hari')->nullable();
        });
        DB::statement("ALTER TABLE vendors ADD CONSTRAINT vendors_konsinyasi_periode_check CHECK (konsinyasi_periode IS NULL OR konsinyasi_periode IN ('mingguan', 'bulanan'))");

        Schema::table('inventory', function (Blueprint $table) {
            $table->boolean('konsinyasi')->default(false);
            $table->string('kode_vendor_penitip')->nullable();
            $table->decimal('harga_titip', 18, 2)->nullable();
            $table->foreign('kode_vendor_penitip')->references('kode_vendor')->on('vendors');
        });

        // Penerimaan & pengembalian titipan (stok bergerak, tanpa jurnal).
        Schema::create('dokumen_titipan', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nomor', 30)->unique();
            $table->string('jenis', 10);            // terima | kembali
            $table->string('kode_vendor');
            $table->string('kode_lokasi');
            $table->date('tanggal');
            $table->text('keterangan')->nullable();
            $table->string('status', 10)->default('aktif');   // aktif | batal
            $table->text('alasan_batal')->nullable();
            $table->unsignedInteger('dibuat_oleh')->nullable();
            $table->timestamps();
            $table->foreign('kode_vendor')->references('kode_vendor')->on('vendors');
            $table->foreign('kode_lokasi')->references('kode')->on('lokasi_persediaan');
            $table->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        DB::statement("ALTER TABLE dokumen_titipan ADD CONSTRAINT dokumen_titipan_jenis_check CHECK (jenis IN ('terima', 'kembali'))");
        DB::statement("ALTER TABLE dokumen_titipan ADD CONSTRAINT dokumen_titipan_status_check CHECK (status IN ('aktif', 'batal'))");

        Schema::create('dokumen_titipan_detail', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_dokumen');
            $table->string('kode_persediaan');
            $table->decimal('kuantiti', 18, 4);
            $table->decimal('harga_titip', 18, 2);
            $table->decimal('nilai', 18, 2);
            $table->timestamps();
            $table->foreign('id_dokumen')->references('id')->on('dokumen_titipan')->cascadeOnDelete();
            $table->foreign('kode_persediaan')->references('kode_persediaan')->on('inventory');
        });

        Schema::create('setoran_konsinyasi', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nomor', 30)->unique();
            $table->string('kode_vendor');
            $table->date('sampai_tanggal');
            $table->decimal('total', 18, 2);
            $table->string('status', 10)->default('draf');    // draf | terbit | batal
            $table->boolean('otomatis')->default(false);
            $table->unsignedInteger('id_invoice')->nullable();
            $table->unsignedInteger('dibuat_oleh')->nullable();
            $table->unsignedInteger('diterbitkan_oleh')->nullable();
            $table->timestamp('diterbitkan_pada')->nullable();
            $table->text('alasan_batal')->nullable();
            $table->timestamps();
            $table->foreign('kode_vendor')->references('kode_vendor')->on('vendors');
            $table->foreign('id_invoice')->references('id_invoice')->on('invoices')->nullOnDelete();
            $table->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->foreign('diterbitkan_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->index(['kode_vendor', 'status']);
        });
        DB::statement("ALTER TABLE setoran_konsinyasi ADD CONSTRAINT setoran_konsinyasi_status_check CHECK (status IN ('draf', 'terbit', 'batal'))");

        Schema::create('setoran_konsinyasi_detail', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_setoran');
            $table->string('kode_persediaan');
            $table->decimal('kuantiti', 18, 4);   // bersih: terjual + hilang − retur pembeli
            $table->decimal('nilai', 18, 2);
            $table->timestamps();
            $table->foreign('id_setoran')->references('id')->on('setoran_konsinyasi')->cascadeOnDelete();
            $table->foreign('kode_persediaan')->references('kode_persediaan')->on('inventory');
        });

        Schema::table('mutasi_persediaan', function (Blueprint $table) {
            $table->unsignedInteger('id_setoran_konsinyasi')->nullable();
            $table->foreign('id_setoran_konsinyasi')->references('id')->on('setoran_konsinyasi')->nullOnDelete();
            $table->index('id_setoran_konsinyasi');
        });

        // Akun Hutang Konsinyasi — dibuat otomatis di instans Wafi Mart (pola sama dengan Hutang ke Mitra Kantin).
        if (! Instans::adalah('wafimart') || ! DB::table('coa_groups')->where('kode_grup', '2.1.01')->exists()) {
            return;
        }
        $kode = DB::table('coa_detail')->where('nama_coa', 'Hutang Konsinyasi')->value('kode_coa');
        if (! $kode) {
            $n = 3;
            while (DB::table('coa_detail')->where('kode_coa', sprintf('2.1.01.%03d', $n))->exists()) {
                $n++;
            }
            $kode = sprintf('2.1.01.%03d', $n);
            DB::table('coa_detail')->insert([
                'kode_coa' => $kode, 'nama_coa' => 'Hutang Konsinyasi', 'kode_grup' => '2.1.01',
                'jenis_saldo' => 'kredit', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('company_settings')->whereNull('kode_coa_hutang_konsinyasi')->update(['kode_coa_hutang_konsinyasi' => $kode]);
    }

    public function down(): void
    {
        Schema::table('mutasi_persediaan', function (Blueprint $table) {
            $table->dropForeign(['id_setoran_konsinyasi']);
            $table->dropColumn('id_setoran_konsinyasi');
        });
        Schema::dropIfExists('setoran_konsinyasi_detail');
        Schema::dropIfExists('setoran_konsinyasi');
        Schema::dropIfExists('dokumen_titipan_detail');
        Schema::dropIfExists('dokumen_titipan');
        Schema::table('inventory', function (Blueprint $table) {
            $table->dropForeign(['kode_vendor_penitip']);
            $table->dropColumn(['konsinyasi', 'kode_vendor_penitip', 'harga_titip']);
        });
        DB::statement('ALTER TABLE vendors DROP CONSTRAINT IF EXISTS vendors_konsinyasi_periode_check');
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn(['konsinyasi_periode', 'konsinyasi_hari']);
        });
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropForeign(['kode_coa_hutang_konsinyasi']);
            $table->dropColumn('kode_coa_hutang_konsinyasi');
        });
    }
};
