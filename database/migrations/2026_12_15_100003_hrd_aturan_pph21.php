<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Fase 4 — ATURAN PPh 21 (disetujui user 15 Des 2026).
 *
 * Satu baris = satu rezim aturan, BERLAKU MULAI tanggal tertentu, supaya perubahan peraturan cukup
 * ditambah lewat layar Aturan Pajak tanpa mengubah program. TERBUKA (peraturan publik, bukan data gaji).
 *
 * Isi awal (berlaku 1 Jan 2024) dibaca langsung dari sumber resmi di JDIH BPK, 15 Des 2026:
 *  - PP 58/2023 Pasal 2 ayat (4) — pembagian kategori TER per status PTKP; Lampiran — tabel TER bulanan
 *    A, B, C dan TER harian (dibaca halaman per halaman).
 *  - PMK 168/2023 Lampiran contoh Tuan A & Tuan B — PTKP Rp54 jt + Rp4,5 jt kawin, biaya jabatan 5%
 *    maks Rp500 rb/bulan (Rp6 jt setahun), lapisan Pasal 17 5%/15%/25%.
 *  - Lapisan 30% (s.d. Rp5 M) & 35% serta tambahan PTKP Rp4,5 jt per tanggungan (maks 3) dari UU HPP —
 *    WAJIB dicocokkan bagian keuangan di layar Aturan Pajak.
 *
 * Format kolom JSON:
 *  - `ter`: {"A":[[batas_atas,"tarif%"],…],"B":…,"C":…,"harian":…}; batas_atas null = tanpa batas.
 *    Baris dibaca berurutan: tarif = baris pertama dengan bruto <= batas_atas ("sampai dengan").
 *  - `lapisan_pasal17`: [[batas_atas_pkp,"tarif%"],…] dengan pola yang sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_aturan_pph21', function (Blueprint $table) {
            $table->id();
            $table->date('berlaku_mulai')->unique();
            $table->unsignedBigInteger('ptkp_dasar');
            $table->unsignedBigInteger('ptkp_kawin');
            $table->unsignedBigInteger('ptkp_tanggungan');
            $table->unsignedSmallInteger('maks_tanggungan');
            $table->decimal('biaya_jabatan_persen', 5, 2);
            $table->unsignedBigInteger('biaya_jabatan_maks_bulan');
            $table->json('lapisan_pasal17');
            $table->json('ter');
            $table->text('dasar_hukum')->nullable();
            $table->text('keterangan')->nullable();
            $table->unsignedInteger('diubah_oleh')->nullable();
            $table->timestamps();

            $table->foreign('diubah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        $tarifAwal = ['0', '0.25', '0.5', '0.75', '1', '1.25', '1.5', '1.75', '2', '2.25', '2.5', '3', '3.5', '4'];
        $sampai34 = fn (int $dari) => array_map('strval', range($dari, 34));
        $susun = fn (array $batas, array $tarif) => array_map(null, $batas, $tarif);

        $ter = [
            'A' => $susun([
                5400000, 5650000, 5950000, 6300000, 6750000, 7500000, 8550000, 9650000, 10050000, 10350000,
                10700000, 11050000, 11600000, 12500000, 13750000, 15100000, 16950000, 19750000, 24150000, 26450000,
                28000000, 30050000, 32400000, 35400000, 39100000, 43850000, 47800000, 51400000, 56300000, 62200000,
                68600000, 77500000, 89000000, 103000000, 125000000, 157000000, 206000000, 337000000, 454000000, 550000000,
                695000000, 910000000, 1400000000, null,
            ], [...$tarifAwal, ...$sampai34(5)]),
            'B' => $susun([
                6200000, 6500000, 6850000, 7300000, 9200000, 10750000, 11250000, 11600000, 12600000, 13600000,
                14950000, 16400000, 18450000, 21850000, 26000000, 27700000, 29350000, 31450000, 33950000, 37100000,
                41100000, 45800000, 49500000, 53800000, 58500000, 64000000, 71000000, 80000000, 93000000, 109000000,
                129000000, 163000000, 211000000, 374000000, 459000000, 555000000, 704000000, 957000000, 1405000000, null,
            ], ['0', '0.25', '0.5', '0.75', '1', '1.5', '2', '2.5', '3', ...$sampai34(4)]),
            'C' => $susun([
                6600000, 6950000, 7350000, 7800000, 8850000, 9800000, 10950000, 11200000, 12050000, 12950000,
                14150000, 15550000, 17050000, 19500000, 22700000, 26600000, 28100000, 30100000, 32600000, 35400000,
                38900000, 43000000, 47400000, 51200000, 55800000, 60400000, 66700000, 74500000, 83200000, 95600000,
                110000000, 134000000, 169000000, 221000000, 390000000, 463000000, 561000000, 709000000, 965000000, 1419000000,
                null,
            ], ['0', '0.25', '0.5', '0.75', '1', '1.25', '1.5', '1.75', '2', ...$sampai34(3)]),
            'harian' => [[450000, '0'], [2500000, '0.5']],
        ];

        DB::table('hrd_aturan_pph21')->insert([
            'berlaku_mulai' => '2024-01-01',
            'ptkp_dasar' => 54000000,
            'ptkp_kawin' => 4500000,
            'ptkp_tanggungan' => 4500000,
            'maks_tanggungan' => 3,
            'biaya_jabatan_persen' => 5,
            'biaya_jabatan_maks_bulan' => 500000,
            'lapisan_pasal17' => json_encode([[60000000, '5'], [250000000, '15'], [500000000, '25'], [5000000000, '30'], [null, '35']]),
            'ter' => json_encode($ter),
            'dasar_hukum' => 'PP 58/2023 (TER), PMK 168/2023 (tata cara), UU HPP (Pasal 17 & PTKP)',
            'keterangan' => 'Isian awal sistem — dibaca dari JDIH BPK 15 Des 2026. Cocokkan dengan bagian keuangan.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_aturan_pph21');
    }
};
