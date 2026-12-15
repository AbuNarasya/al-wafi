<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 6a — paket gaji bulanan & slip per karyawan.
 *
 *  - hrd_paket_gaji: satu per bulan (periode = tanggal 1). Status: draf → diajukan → disetujui → dibayar
 *    (6a hanya draf; kolom pengajuan/persetujuan/jurnal menyusul di 6b).
 *  - hrd_slip_gaji: satu per karyawan per paket. Snapshot TERBUKA: status PTKP, bagian, unit, masa terakhir
 *    (dibutuhkan untuk jurnal per bagian tanpa membuka angka). Seluruh angka ada di `rincian` (JSON
 *    TERENKRIPSI): komponen, isian tidak tetap, BPJS, PPh 21, cicilan pinjaman, gaji bersih.
 *  - hrd_pph21_awal: penghasilan & PPh yang sudah dipotong di luar aplikasi pada tahun berjalan (bila
 *    penggajian lewat aplikasi mulai di tengah tahun) — dipakai hitungan masa pajak terakhir. Terenkripsi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_paket_gaji', function (Blueprint $table) {
            $table->id();
            $table->date('periode')->unique();
            $table->string('status', 12)->default('draf');
            $table->text('catatan')->nullable();
            $table->unsignedInteger('dibuat_oleh')->nullable();
            $table->timestamp('dihitung_pada')->nullable();
            $table->timestamps();

            $table->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_slip_gaji', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_paket')->constrained('hrd_paket_gaji')->cascadeOnDelete();
            $table->string('kode_karyawan');
            $table->string('status_ptkp', 5)->nullable();
            $table->string('kode_bagian')->nullable();
            $table->string('kode_unit')->nullable();
            $table->boolean('masa_terakhir')->default(false);
            $table->text('isian')->nullable();    // terenkripsi: JSON isian HRD (komponen tidak tetap, cicilan)
            $table->text('rincian')->nullable();  // terenkripsi: JSON hasil hitung
            $table->unsignedSmallInteger('jumlah_peringatan')->default(0);
            $table->timestamps();

            $table->foreign('kode_karyawan')->references('kode')->on('karyawan')->restrictOnDelete();
            $table->unique(['id_paket', 'kode_karyawan']);
        });

        Schema::create('hrd_pph21_awal', function (Blueprint $table) {
            $table->id();
            $table->string('kode_karyawan');
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('jumlah_bulan')->default(0);
            $table->text('bruto')->nullable();          // terenkripsi
            $table->text('pph')->nullable();            // terenkripsi
            $table->text('iuran_pensiun')->nullable();  // terenkripsi (JHT + JP pegawai)
            $table->unsignedInteger('diubah_oleh')->nullable();
            $table->timestamps();

            $table->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $table->foreign('diubah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->unique(['kode_karyawan', 'tahun']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_pph21_awal');
        Schema::dropIfExists('hrd_slip_gaji');
        Schema::dropIfExists('hrd_paket_gaji');
    }
};
