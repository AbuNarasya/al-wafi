<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SATU ATURAN POTONG GAJI untuk seluruh kewajiban karyawan (keputusan user 27 Des 2026).
 *
 * Yang disepakati hanya BERAPA KALI potong gaji dan mulai gaji bulan apa. Tak ada jadwal: tiap paket gaji memotong satu
 * bagian sampai lunas, dan bulan yang ditunda memundurkan pelunasannya, bukan menumpuk. Jadwal termin hanya untuk
 * pinjaman yang dibayar di luar potong gaji.
 *
 * 1. `pinjaman_karyawan` + cara bayar. Baris ber-`id_jenis_piutang` = piutang selain pinjaman (seragam, ganti rugi, …).
 * 2. `hrd_jenis_piutang`: jenis piutang lain beserta akunnya, diisi keuangan.
 * 3. `hrd_cara_potong`: cicilan daycare / kelebihan laundry. Tak ada barisnya = dipotong sekaligus.
 * 4. `hrd_penundaan_potongan`: pengajuan penundaan dari karyawan, diputus HRD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_jenis_piutang', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 60)->unique();
            $t->string('kode_coa_piutang');
            $t->string('kode_coa_lawan');                           // yang dikredit saat piutangnya dicatat
            $t->boolean('aktif')->default(true);
            $t->unsignedInteger('diubah_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_coa_piutang')->references('kode_coa')->on('coa_detail')->restrictOnDelete();
            $t->foreign('kode_coa_lawan')->references('kode_coa')->on('coa_detail')->restrictOnDelete();
            $t->foreign('diubah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::table('pinjaman_karyawan', function (Blueprint $t) {
            $t->foreignId('id_jenis_piutang')->nullable()->index()->constrained('hrd_jenis_piutang')->restrictOnDelete();
            $t->string('cara_bayar', 12)->default('tunai');         // tunai | potong_gaji
            $t->unsignedSmallInteger('kali_potong')->nullable();
            $t->date('mulai_potong')->nullable();                   // bulan gaji pertama (tanggal 1)
            $t->decimal('dasar_potong', 18, 2)->nullable();         // sisa saat potong gaji disepakati; dibagi kali_potong
        });
        DB::statement("ALTER TABLE pinjaman_karyawan ADD CONSTRAINT pinjaman_karyawan_cara_bayar_check CHECK (cara_bayar = 'tunai'
            OR (cara_bayar = 'potong_gaji' AND kali_potong > 0 AND mulai_potong IS NOT NULL AND dasar_potong > 0))");
        // Pinjaman berjadwal yang selama ini ikut dipotong otomatis tetap dipotong.
        DB::statement("UPDATE pinjaman_karyawan p SET cara_bayar = 'potong_gaji', kali_potong = t.n, mulai_potong = date_trunc('month', t.awal)::date, dasar_potong = p.pokok
            FROM (SELECT id_pinjaman, count(*) AS n, min(jatuh_tempo) AS awal FROM termin_pinjaman_karyawan GROUP BY id_pinjaman) t
            WHERE t.id_pinjaman = p.id AND p.status = 'aktif'");

        Schema::create('hrd_cara_potong', function (Blueprint $t) {
            $t->id();
            $t->string('jenis', 15);                                // daycare | laundry
            $t->unsignedBigInteger('id_sumber');
            $t->unsignedSmallInteger('kali');
            $t->date('mulai');
            $t->unsignedInteger('diubah_oleh')->nullable();
            $t->timestamps();
            $t->unique(['jenis', 'id_sumber']);
            $t->foreign('diubah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_penundaan_potongan', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan')->index();
            $t->string('kunci', 40);                                // jenis-idSumber, sama dengan kunci di slip
            $t->string('nama');                                     // nama potongannya saat diajukan
            $t->date('periode');                                    // bulan gaji yang ditunda
            $t->string('alasan', 500);
            $t->string('status', 10)->default('diajukan');          // diajukan | disetujui | ditolak | batal
            $t->string('catatan_putusan', 500)->nullable();
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->unsignedInteger('diputus_oleh')->nullable();
            $t->timestamp('diputus_pada')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->foreign('diputus_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX hrd_penundaan_potongan_satu ON hrd_penundaan_potongan (kunci, periode) WHERE status IN ('diajukan','disetujui')");
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_penundaan_potongan');
        Schema::dropIfExists('hrd_cara_potong');
        DB::statement('ALTER TABLE pinjaman_karyawan DROP CONSTRAINT IF EXISTS pinjaman_karyawan_cara_bayar_check');
        Schema::table('pinjaman_karyawan', function (Blueprint $t) {
            $t->dropConstrainedForeignId('id_jenis_piutang');
            $t->dropColumn(['cara_bayar', 'kali_potong', 'mulai_potong', 'dasar_potong']);
        });
        Schema::dropIfExists('hrd_jenis_piutang');
    }
};
