<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 3 — STRUKTUR GAJI (disetujui user 15 Des 2026; daftar komponen menyusul dari HRD — K3).
 *
 * 1. `hrd_komponen_gaji` — master komponen (TERBUKA: hanya struktur, boleh dilihat IT). Diisi contoh
 *    yang boleh diubah/dihapus HRD.
 * 2. `hrd_templat_gaji` + `_rinci` — nominal bawaan per golongan/jabatan. Nominal TERENKRIPSI (keputusan:
 *    golongan pegawai terbuka, jadi templat terbuka sama dengan membocorkan gaji per orang).
 * 3. `hrd_gaji_karyawan` — nominal komponen TETAP per karyawan, BERLAKU MULAI tanggal tertentu. Kenaikan
 *    = baris baru (riwayat utuh; penggajian bulan lalu tetap memakai angka bulan lalu). Nominal NULL =
 *    komponen dihentikan sejak tanggal itu. Nominal terenkripsi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_komponen_gaji', function (Blueprint $table) {
            $table->string('kode', 20)->primary();
            $table->string('nama');
            $table->string('jenis', 12);            // pendapatan | potongan
            $table->string('sifat', 12);            // tetap | tidak_tetap
            $table->boolean('kena_pph')->default(true);
            $table->string('objek_pph', 14)->default('teratur'); // teratur | tidak_teratur (THR, bonus)
            $table->boolean('dasar_bpjs')->default(false);
            $table->unsignedSmallInteger('urutan')->default(100);
            $table->boolean('aktif')->default(true);
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('hrd_templat_gaji', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('golongan', 50)->nullable();  // dicocokkan dengan karyawan.golongan sebagai saran
            $table->string('jabatan')->nullable();
            $table->boolean('aktif')->default(true);
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('hrd_templat_gaji_rinci', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_templat')->constrained('hrd_templat_gaji')->cascadeOnDelete();
            $table->string('kode_komponen', 20);
            $table->text('nominal')->nullable();     // terenkripsi
            $table->timestamps();

            $table->foreign('kode_komponen')->references('kode')->on('hrd_komponen_gaji');
            $table->unique(['id_templat', 'kode_komponen']);
        });

        Schema::create('hrd_gaji_karyawan', function (Blueprint $table) {
            $table->id();
            $table->string('kode_karyawan');
            $table->string('kode_komponen', 20);
            $table->date('berlaku_mulai');
            $table->text('nominal')->nullable();     // terenkripsi; NULL = dihentikan
            $table->text('keterangan')->nullable();
            $table->unsignedInteger('dibuat_oleh')->nullable();
            $table->timestamps();

            $table->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $table->foreign('kode_komponen')->references('kode')->on('hrd_komponen_gaji');
            $table->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->unique(['kode_karyawan', 'kode_komponen', 'berlaku_mulai']);
        });

        $sekarang = now();
        $contoh = [
            ['GAPOK', 'Gaji Pokok', 'pendapatan', 'tetap', true, 'teratur', true, 10],
            ['TJAB', 'Tunjangan Jabatan', 'pendapatan', 'tetap', true, 'teratur', true, 20],
            ['TKEL', 'Tunjangan Keluarga', 'pendapatan', 'tetap', true, 'teratur', true, 30],
            ['TTRANS', 'Tunjangan Transport', 'pendapatan', 'tetap', true, 'teratur', false, 40],
            ['INSMGJ', 'Insentif Mengajar', 'pendapatan', 'tidak_tetap', true, 'teratur', false, 50],
            ['LEMBUR', 'Lembur', 'pendapatan', 'tidak_tetap', true, 'teratur', false, 60],
            ['THR', 'Tunjangan Hari Raya', 'pendapatan', 'tidak_tetap', true, 'tidak_teratur', false, 70],
            ['POTKOP', 'Potongan Koperasi', 'potongan', 'tetap', false, 'teratur', false, 110],
            ['POTLAIN', 'Potongan Lain-lain', 'potongan', 'tidak_tetap', false, 'teratur', false, 120],
        ];
        DB::table('hrd_komponen_gaji')->insert(array_map(fn ($c) => [
            'kode' => $c[0], 'nama' => $c[1], 'jenis' => $c[2], 'sifat' => $c[3], 'kena_pph' => $c[4],
            'objek_pph' => $c[5], 'dasar_bpjs' => $c[6], 'urutan' => $c[7], 'aktif' => true,
            'keterangan' => 'Contoh awal — sesuaikan dengan daftar komponen dari HRD.',
            'created_at' => $sekarang, 'updated_at' => $sekarang,
        ], $contoh));
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_gaji_karyawan');
        Schema::dropIfExists('hrd_templat_gaji_rinci');
        Schema::dropIfExists('hrd_templat_gaji');
        Schema::dropIfExists('hrd_komponen_gaji');
    }
};
