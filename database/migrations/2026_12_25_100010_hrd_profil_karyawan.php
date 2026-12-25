<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Lanjutan TAHAP A — profil karyawan lengkap (docs/rencana-hrd-lanjutan.md bagian 2).
 *
 * Seluruhnya data TERBUKA (hak `hrd-kepegawaian`), kecuali NIK KTP yang ikut data rahasia brankas.
 * Jabatan & pendidikan menyimpan tanggal berlaku karena kelak menjadi dasar tunjangan (tahap B).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrd_karyawan_rahasia', fn (Blueprint $t) => $t->text('nik_ktp')->nullable()); // terenkripsi

        Schema::create('hrd_biodata', function (Blueprint $t) {
            $t->string('kode_karyawan')->primary();
            $t->string('tempat_lahir', 100)->nullable();
            $t->date('tanggal_lahir')->nullable();
            $t->text('alamat')->nullable();
            $t->string('no_hp', 30)->nullable();
            $t->string('darurat_nama')->nullable();
            $t->string('darurat_hubungan', 50)->nullable();
            $t->string('darurat_hp', 30)->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
        });

        Schema::create('hrd_keluarga', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan')->index();
            $t->string('hubungan', 20);             // pasangan | anak | orang_tua | lainnya
            $t->string('nama');
            $t->string('jenis_kelamin', 1)->nullable();
            $t->date('tanggal_lahir')->nullable();
            // Anak yang bersekolah di sini → dasar potongan daftar ulang (tahap C). Ayah & ibu bisa
            // sama-sama karyawan, jadi unik per karyawan saja.
            $t->foreignId('id_santri')->nullable()->constrained('santri')->nullOnDelete();
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->unique(['kode_karyawan', 'id_santri']);
        });

        Schema::create('hrd_pendidikan', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan')->index();
            $t->string('jenjang', 10);
            $t->string('institusi');
            $t->string('jurusan')->nullable();
            $t->unsignedSmallInteger('tahun_lulus')->nullable();
            $t->date('diakui_mulai')->nullable();   // null = tidak diakui untuk tunjangan pendidikan
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
        });

        Schema::create('hrd_jabatan', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->string('jenis', 12);                // struktural | fungsional
            $t->unsignedSmallInteger('urutan')->default(100);
            $t->boolean('aktif')->default(true);
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->unique(['nama', 'jenis']);
        });

        Schema::create('hrd_jabatan_karyawan', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan')->index();
            $t->foreignId('id_jabatan')->constrained('hrd_jabatan')->restrictOnDelete();
            $t->date('mulai');
            $t->date('selesai')->nullable();
            $t->string('no_sk', 100)->nullable();
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
        });

        Schema::create('hrd_dokumen', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan')->index();
            $t->string('jenis', 20);
            $t->string('keterangan')->nullable();
            $t->string('path');
            $t->string('nama_asli');
            $t->string('mime', 100);
            $t->unsignedInteger('ukuran');
            $t->unsignedInteger('diunggah_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->foreign('diunggah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_kontrak', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan')->index();
            $t->string('nomor', 100);
            $t->string('jenis', 20);
            $t->date('mulai');
            $t->date('selesai')->nullable();        // null = tanpa batas waktu
            $t->foreignId('id_dokumen')->nullable()->constrained('hrd_dokumen')->nullOnDelete();
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->index('selesai');
        });

        Schema::create('hrd_karyawan_keluar', function (Blueprint $t) {
            $t->string('kode_karyawan')->primary();
            $t->string('alasan', 20);
            $t->text('catatan')->nullable();
            $t->jsonb('periksa')->nullable();       // daftar periksa: kunci → true
            $t->unsignedInteger('dicatat_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->foreign('dicatat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['hrd_karyawan_keluar', 'hrd_kontrak', 'hrd_dokumen', 'hrd_jabatan_karyawan', 'hrd_jabatan', 'hrd_pendidikan', 'hrd_keluarga', 'hrd_biodata'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('hrd_karyawan_rahasia', fn (Blueprint $t) => $t->dropColumn('nik_ktp'));
    }
};
