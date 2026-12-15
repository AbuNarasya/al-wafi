<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 5 — BPJS (disetujui user 15 Des 2026).
 *
 * 1. `hrd_aturan_bpjs` — tarif & batas atas upah PER PROGRAM, berlaku-mulai (TERBUKA, peraturan publik).
 *    Tiap program punya riwayatnya sendiri: batas upah JP naik tiap Maret tanpa menyentuh program lain.
 *    Isian awal (dicek 15 Des 2026; sumber sekunder kecuali disebut — cocokkan dengan keuangan/HRD):
 *     - Kesehatan 4% yayasan + 1% pegawai, batas upah Rp12 jt (Perpres 64/2020 Pasal 30).
 *     - JHT 3,7% + 2%, tanpa batas (PP 46/2015).
 *     - JP 2% + 1%; batas upah Rp10.547.400 (Mar 2025) → Rp11.086.300 (iuran Mar 2026, surat BPJS TK
 *       B/1226/022026).
 *     - JKK 0,24% = kelas risiko SANGAT RENDAH (anggapan sementara — tarif 0,24–1,74% menunggu HRD).
 *     - JKM 0,30% (PP 44/2015).
 * 2. `hrd_kepesertaan_bpjs` — program yang diikuti tiap karyawan (tanpa baris = ikut semua, anggapan
 *    sementara) dan dasar upah pengganti (TERENKRIPSI; kosong = jumlah komponen ber-"Dasar BPJS").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_aturan_bpjs', function (Blueprint $table) {
            $table->id();
            $table->string('program', 12);              // kesehatan | jht | jp | jkk | jkm
            $table->date('berlaku_mulai');
            $table->decimal('tarif_yayasan', 5, 2);
            $table->decimal('tarif_pegawai', 5, 2)->default(0);
            $table->unsignedBigInteger('batas_upah')->nullable(); // NULL = tanpa batas atas
            $table->text('keterangan')->nullable();
            $table->unsignedInteger('diubah_oleh')->nullable();
            $table->timestamps();

            $table->unique(['program', 'berlaku_mulai']);
            $table->foreign('diubah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_kepesertaan_bpjs', function (Blueprint $table) {
            $table->string('kode_karyawan')->primary();
            $table->boolean('kesehatan')->default(true);
            $table->boolean('jht')->default(true);
            $table->boolean('jp')->default(true);
            $table->boolean('jkk')->default(true);
            $table->boolean('jkm')->default(true);
            $table->text('dasar_upah')->nullable();      // terenkripsi; NULL = dari komponen ber-"Dasar BPJS"
            $table->text('keterangan')->nullable();
            $table->timestamps();

            $table->foreign('kode_karyawan')->references('kode')->on('karyawan')->cascadeOnDelete();
        });

        $t = now();
        $baris = fn ($program, $mulai, $yayasan, $pegawai, $batas, $ket) => [
            'program' => $program, 'berlaku_mulai' => $mulai, 'tarif_yayasan' => $yayasan, 'tarif_pegawai' => $pegawai,
            'batas_upah' => $batas, 'keterangan' => $ket, 'created_at' => $t, 'updated_at' => $t,
        ];
        DB::table('hrd_aturan_bpjs')->insert([
            $baris('kesehatan', '2020-01-01', 4, 1, 12000000, 'Perpres 64/2020 Pasal 30 — batas atas upah Rp12 jt.'),
            $baris('jht', '2015-07-01', 3.7, 2, null, 'PP 46/2015.'),
            $baris('jp', '2025-03-01', 2, 1, 10547400, 'Batas upah JP iuran Maret 2025.'),
            $baris('jp', '2026-03-01', 2, 1, 11086300, 'Batas upah JP iuran Maret 2026 (surat BPJS TK B/1226/022026).'),
            $baris('jkk', '2015-07-01', 0.24, 0, null, 'Kelas risiko sangat rendah — ANGGAPAN SEMENTARA, menunggu HRD.'),
            $baris('jkm', '2015-07-01', 0.3, 0, null, 'PP 44/2015.'),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_kepesertaan_bpjs');
        Schema::dropIfExists('hrd_aturan_bpjs');
    }
};
