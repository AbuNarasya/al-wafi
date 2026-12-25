<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Lanjutan TAHAP B — cara hitung komponen gaji (docs/rencana-hrd-lanjutan.md bagian 3.1–3.4).
 *
 * 1. `hrd_komponen_gaji`: cara hitung, mode bawaan (otomatis/manual), satuan, dasar persentase, prorata. `sifat`
 *    kini diturunkan dari cara hitung (satuan & bulanan = tidak tetap).
 * 2. `hrd_tarif_komponen`: tabel nominal per pendidikan / masa kerja / jabatan / tarif umum per satuan, berlaku-mulai.
 *    Nominal TERENKRIPSI.
 * 3. `hrd_gaji_karyawan.mode`: baris 'manual' (nominal ketikan HRD) atau 'otomatis' (kembali ke cara hitung).
 * 4. Pola kerja & hari libur karyawan = dasar prorata hari kerja (dipakai juga absensi, tahap E). Sengaja terpisah
 *    dari kalender_libur (kalender santri): hari libur santri belum tentu hari libur karyawan.
 * 5. `hrd_pengalihan` (guru pengganti) & `hrd_rapel` — nominal TERENKRIPSI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrd_komponen_gaji', function (Blueprint $t) {
            $t->string('cara_hitung', 12)->default('tetap');       // KomponenGaji::CARA
            $t->string('mode_bawaan', 10)->default('otomatis');    // otomatis | manual
            $t->string('satuan', 20)->nullable();                  // jam, hari, kali
            $t->string('kode_dasar', 20)->nullable();              // cara 'persen': komponen yang dipersenkan
            $t->decimal('persen', 5, 2)->nullable();
            $t->boolean('prorata')->default(false);
            $t->string('dasar_prorata', 10)->nullable();           // kerja | kalender; NULL = ikut setelan bawaan
            $t->foreign('kode_dasar')->references('kode')->on('hrd_komponen_gaji')->restrictOnDelete();
        });
        DB::table('hrd_komponen_gaji')->where('sifat', 'tidak_tetap')->update(['cara_hitung' => 'bulanan']);
        DB::table('hrd_komponen_gaji')->where('sifat', 'tetap')->where('jenis', 'pendapatan')->update(['prorata' => true]);

        Schema::create('hrd_tarif_komponen', function (Blueprint $t) {
            $t->id();
            $t->string('kode_komponen', 20);
            $t->string('kunci', 20);                 // jenjang | batas bawah masa kerja (tahun) | id jabatan | 'umum'
            $t->date('berlaku_mulai');
            $t->text('nominal')->nullable();         // terenkripsi; NULL = tak berlaku lagi sejak tanggal itu
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_komponen')->references('kode')->on('hrd_komponen_gaji');
            $t->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->unique(['kode_komponen', 'kunci', 'berlaku_mulai']);
        });

        Schema::table('hrd_gaji_karyawan', fn (Blueprint $t) => $t->string('mode', 10)->default('manual'));

        Schema::create('hrd_pola_kerja', function (Blueprint $t) {
            $t->id();
            $t->string('nama')->unique();
            $t->json('hari');                        // nomor hari ISO: 1 Senin … 7 Ahad
            $t->boolean('bawaan')->default(false);   // dipakai karyawan yang polanya tak diisi
            $t->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX hrd_pola_kerja_satu_bawaan ON hrd_pola_kerja (bawaan) WHERE bawaan');
        $kini = now();
        DB::table('hrd_pola_kerja')->insert([
            ['nama' => 'Lima hari (Senin–Jumat)', 'hari' => '[1,2,3,4,5]', 'bawaan' => true, 'created_at' => $kini, 'updated_at' => $kini],
            ['nama' => 'Enam hari (Senin–Sabtu)', 'hari' => '[1,2,3,4,5,6]', 'bawaan' => false, 'created_at' => $kini, 'updated_at' => $kini],
        ]);
        Schema::table('karyawan', fn (Blueprint $t) => $t->foreignId('id_pola_kerja')->nullable()->constrained('hrd_pola_kerja')->nullOnDelete());

        Schema::create('hrd_hari_libur', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->date('mulai');
            $t->date('selesai');
            $t->timestamps();
        });

        Schema::create('hrd_pengalihan', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal')->index();
            $t->string('kode_komponen', 20);
            $t->string('dari');
            $t->string('kepada');
            $t->decimal('jumlah', 7, 2)->nullable(); // komponen per satuan
            $t->text('nominal')->nullable();         // terenkripsi; komponen selain per satuan
            $t->text('alasan');
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_komponen')->references('kode')->on('hrd_komponen_gaji');
            $t->foreign('dari')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->foreign('kepada')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_rapel', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_paket')->constrained('hrd_paket_gaji')->cascadeOnDelete(); // paket yang MEMBAYAR
            $t->string('kode_karyawan');
            $t->string('kode_komponen', 20);
            $t->date('bulan');                       // bulan yang dirapel (tanggal 1)
            $t->string('jenis', 10);                 // otomatis | manual
            $t->string('status', 10);                // usulan | diterima | ditolak
            $t->text('nominal')->nullable();         // terenkripsi, bertanda (minus = kelebihan bayar)
            $t->text('alasan')->nullable();
            $t->unsignedInteger('diputus_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
            $t->foreign('kode_komponen')->references('kode')->on('hrd_komponen_gaji');
            $t->foreign('diputus_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->index(['kode_karyawan', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_rapel');
        Schema::dropIfExists('hrd_pengalihan');
        Schema::dropIfExists('hrd_hari_libur');
        Schema::table('karyawan', fn (Blueprint $t) => $t->dropConstrainedForeignId('id_pola_kerja'));
        Schema::dropIfExists('hrd_pola_kerja');
        Schema::table('hrd_gaji_karyawan', fn (Blueprint $t) => $t->dropColumn('mode'));
        Schema::dropIfExists('hrd_tarif_komponen');
        Schema::table('hrd_komponen_gaji', function (Blueprint $t) {
            $t->dropForeign(['kode_dasar']);
            $t->dropColumn(['cara_hitung', 'mode_bawaan', 'satuan', 'kode_dasar', 'persen', 'prorata', 'dasar_prorata']);
        });
    }
};
