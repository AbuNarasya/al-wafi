<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Lanjutan TAHAP E — absensi, izin/cuti, potongan telat (docs/rencana-hrd-lanjutan.md bagian 3.6).
 *
 * 1. Jam masuk/pulang per hari di pola kerja; karyawan yang tak wajib absen.
 * 2. Mesin absensi (susunan kolom berkasnya), nomor karyawan di tiap mesin, impor, dan tap-nya.
 * 3. Izin/sakit/cuti yang diputus atasan, serta koreksi per hari oleh petugas absensi.
 * 4. Aturan potongan bertingkat (nominal atau persen tunjangan kehadiran sehari).
 * 5. `hrd_absensi_bulan` ada barisnya = bulan terkunci; `hrd_rekap_absensi` = salinan rekap yang dibaca slip gaji.
 * 6. Komponen gaji: cara hitung 'absensi' (potongan) & `dari_absensi` (jumlah satuan = hari hadir).
 *
 * Tak ada angka gaji di sini, jadi tidak terenkripsi: petugas absensi & atasan bekerja tanpa brankas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrd_pola_kerja', fn (Blueprint $t) => $t->json('jam')->nullable()); // {"1":["07:00","15:00"],…}
        Schema::table('karyawan', fn (Blueprint $t) => $t->boolean('bebas_absen')->default(false));
        Schema::table('hrd_komponen_gaji', fn (Blueprint $t) => $t->boolean('dari_absensi')->default(false));

        Schema::create('hrd_mesin_absen', function (Blueprint $t) {
            $t->id();
            $t->string('nama')->unique();
            $t->json('peta')->nullable();            // susunan kolom berkasnya, lihat ImporAbsensi
            $t->timestamps();
        });
        Schema::create('hrd_nomor_absen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_mesin')->constrained('hrd_mesin_absen')->cascadeOnDelete();
            $t->string('nomor', 50);
            $t->string('kode_karyawan')->nullable(); // NULL = nomor ini sengaja diabaikan
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->unique(['id_mesin', 'nomor']);
        });
        Schema::create('hrd_impor_absen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_mesin')->constrained('hrd_mesin_absen')->restrictOnDelete();
            $t->string('nama_berkas');
            $t->date('dari');
            $t->date('sampai');
            $t->unsignedInteger('jumlah');
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->timestamps();
            $t->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        // Tap yang sama boleh ada di dua impor: menghapus satu impor tak ikut menghilangkan tap milik impor lain.
        Schema::create('hrd_tap_absen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_impor')->constrained('hrd_impor_absen')->cascadeOnDelete();
            $t->string('kode_karyawan');
            $t->timestamp('waktu');
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->unique(['kode_karyawan', 'waktu', 'id_impor']);
            $t->index('waktu');
        });

        Schema::create('hrd_izin', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan')->index();
            $t->string('jenis', 15);                 // Izin::JENIS
            $t->date('mulai');
            $t->date('selesai');
            $t->text('keterangan')->nullable();
            $t->string('berkas')->nullable();
            $t->string('nama_berkas')->nullable();
            $t->string('status', 10)->default('diajukan'); // diajukan | disetujui | ditolak | batal
            $t->text('catatan_putusan')->nullable();
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->unsignedInteger('diputus_oleh')->nullable();
            $t->timestamp('diputus_pada')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->foreign('diputus_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->index(['status', 'mulai', 'selesai']);
        });
        Schema::create('hrd_koreksi_absen', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan');
            $t->date('tanggal');
            $t->string('status', 10);                // Absensi::STATUS_KOREKSI
            $t->string('masuk', 5)->nullable();
            $t->string('pulang', 5)->nullable();
            $t->text('alasan');
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->unique(['kode_karyawan', 'tanggal']);
        });

        Schema::create('hrd_aturan_absen', function (Blueprint $t) {
            $t->id();
            $t->string('jenis', 15);                 // AturanAbsen::JENIS
            $t->unsignedSmallInteger('lebih_dari')->default(0); // menit; hanya telat & pulang cepat
            $t->string('cara', 10);                  // nominal | persen
            $t->decimal('nilai', 12, 2);
            $t->timestamps();
            $t->unique(['jenis', 'lebih_dari']);
        });

        Schema::create('hrd_absensi_bulan', function (Blueprint $t) {
            $t->date('periode')->primary();          // tanggal 1 bulan gajinya
            $t->date('mulai');
            $t->date('selesai');
            $t->boolean('batasi')->default(true);    // potongan paling banyak sebesar tunjangan kehadiran
            $t->unsignedInteger('dikunci_oleh')->nullable();
            $t->timestamp('dikunci_pada');
            $t->foreign('dikunci_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        Schema::create('hrd_rekap_absensi', function (Blueprint $t) {
            $t->id();
            $t->date('periode');
            $t->string('kode_karyawan');
            $t->json('jumlah');                      // hari_kerja, hadir, dinas, sakit, …
            $t->json('pelanggaran');                 // [{jenis,label,cara,nilai,kali}] menurut aturan saat dikunci
            $t->json('hari');
            $t->foreign('periode')->references('periode')->on('hrd_absensi_bulan')->cascadeOnDelete();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->unique(['periode', 'kode_karyawan']);
        });
    }

    public function down(): void
    {
        foreach (['hrd_rekap_absensi', 'hrd_absensi_bulan', 'hrd_aturan_absen', 'hrd_koreksi_absen', 'hrd_izin', 'hrd_tap_absen', 'hrd_impor_absen',
            'hrd_nomor_absen', 'hrd_mesin_absen'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('hrd_komponen_gaji')->where('cara_hitung', 'absensi')->update(['cara_hitung' => 'bulanan', 'kode_dasar' => null]);
        Schema::table('hrd_komponen_gaji', fn (Blueprint $t) => $t->dropColumn('dari_absensi'));
        Schema::table('karyawan', fn (Blueprint $t) => $t->dropColumn('bebas_absen'));
        Schema::table('hrd_pola_kerja', fn (Blueprint $t) => $t->dropColumn('jam'));
    }
};
