<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Lanjutan TAHAP F — rekrutmen (docs/rencana-hrd-lanjutan.md bagian 6).
 *
 * Data pelamar TERBUKA bagi hak `hrd-rekrutmen`; angka gaji yang ditawarkan terenkripsi brankas (hrd_penawaran).
 * Pelamar yang tak menjadi karyawan dihapus otomatis `simpan_bulan` bulan sesudah perpindahan tahap terakhirnya
 * (`tahap_pada`) — lamanya disalin dari lowongan saat melamar, sesuai kalimat persetujuan yang dibaca pelamar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_lowongan', function (Blueprint $t) {
            $t->id();
            $t->string('token', 32)->unique();           // alamat formulir publik
            $t->string('posisi');
            $t->foreignId('id_jabatan')->nullable()->constrained('hrd_jabatan')->nullOnDelete();
            $t->string('kode_bagian')->nullable();
            $t->string('kode_unit')->nullable();
            $t->unsignedSmallInteger('kebutuhan');
            $t->text('uraian')->nullable();
            $t->text('syarat')->nullable();
            $t->date('batas_lamaran');
            $t->boolean('formulir_publik')->default(true);
            $t->unsignedSmallInteger('simpan_bulan')->default(12);
            $t->string('status', 12)->default('draf');   // draf | diajukan | dibuka | ditutup
            $t->unsignedInteger('diajukan_oleh')->nullable();
            $t->timestamp('diajukan_pada')->nullable();
            $t->unsignedInteger('diputus_oleh')->nullable();
            $t->timestamp('diputus_pada')->nullable();
            $t->text('catatan_putusan')->nullable();
            $t->timestamps();
            $t->foreign('kode_bagian')->references('kode_bagian')->on('bagian')->nullOnDelete();
            $t->foreign('kode_unit')->references('kode_unit')->on('business_units')->nullOnDelete();
            $t->foreign('diajukan_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->foreign('diputus_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->index('status');
        });

        Schema::create('hrd_lowongan_penilai', function (Blueprint $t) {
            $t->foreignId('id_lowongan')->constrained('hrd_lowongan')->cascadeOnDelete();
            $t->unsignedInteger('id_pengguna');
            $t->primary(['id_lowongan', 'id_pengguna']);
            $t->foreign('id_pengguna')->references('id_pengguna')->on('users')->cascadeOnDelete();
        });

        Schema::create('hrd_pelamar', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_lowongan')->constrained('hrd_lowongan')->restrictOnDelete();
            $t->string('nomor', 12)->unique();           // diberikan ke pelamar; acak, bukan urutan
            $t->string('nama');
            $t->string('jenis_kelamin', 1);
            $t->string('tempat_lahir', 100)->nullable();
            $t->date('tanggal_lahir')->nullable();
            $t->text('alamat')->nullable();
            $t->string('no_hp', 30);
            $t->string('email')->nullable();
            $t->string('jenjang', 10)->nullable();
            $t->string('institusi')->nullable();
            $t->string('jurusan')->nullable();
            $t->unsignedSmallInteger('tahun_lulus')->nullable();
            $t->text('pengalaman')->nullable();
            $t->string('sumber', 10);                    // formulir | hrd
            $t->timestamp('setuju_data_pada')->nullable();
            $t->unsignedSmallInteger('simpan_bulan');
            $t->string('tahap', 12)->default('lamaran');
            $t->timestamp('tahap_pada');
            $t->string('kode_karyawan')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->nullOnDelete();
            $t->index(['id_lowongan', 'tahap']);
        });

        Schema::create('hrd_pelamar_berkas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_pelamar')->constrained('hrd_pelamar')->cascadeOnDelete();
            $t->string('jenis', 12);
            $t->string('path');
            $t->string('nama_asli');
            $t->string('mime', 100);
            $t->unsignedInteger('ukuran');
            $t->timestamps();
        });

        Schema::create('hrd_pelamar_nilai', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_pelamar')->constrained('hrd_pelamar')->cascadeOnDelete();
            $t->unsignedInteger('id_pengguna');
            $t->string('tahap', 12);                     // berkas | tes | wawancara
            $t->unsignedSmallInteger('nilai');           // 0–100
            $t->string('saran', 10);                     // lanjut | ragu | tidak
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->foreign('id_pengguna')->references('id_pengguna')->on('users')->cascadeOnDelete();
            $t->unique(['id_pelamar', 'id_pengguna', 'tahap']);
        });

        Schema::create('hrd_pelamar_riwayat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_pelamar')->constrained('hrd_pelamar')->cascadeOnDelete();
            $t->unsignedInteger('id_pengguna')->nullable();
            $t->string('tahap', 12);
            $t->text('catatan')->nullable();
            $t->timestamp('dibuat_pada');
            $t->foreign('id_pengguna')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_penawaran', function (Blueprint $t) {
            $t->foreignId('id_pelamar')->primary()->constrained('hrd_pelamar')->cascadeOnDelete();
            $t->date('mulai_kerja')->nullable();
            $t->date('berlaku_sampai')->nullable();
            $t->string('jawaban', 10)->default('menunggu'); // menunggu | diterima | ditolak
            $t->timestamp('dijawab_pada')->nullable();
            $t->text('gaji_pokok')->nullable();          // terenkripsi
            $t->text('tunjangan')->nullable();           // terenkripsi
            $t->text('catatan_gaji')->nullable();        // terenkripsi
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['hrd_penawaran', 'hrd_pelamar_riwayat', 'hrd_pelamar_nilai', 'hrd_pelamar_berkas', 'hrd_pelamar', 'hrd_lowongan_penilai', 'hrd_lowongan'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
