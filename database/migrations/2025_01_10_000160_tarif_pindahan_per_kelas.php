<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tarif uang pangkal & perlengkapan jalur PINDAHAN dibedakan per kelas yang dimasuki (keputusan user 30 Des 2026).
 *
 * Angka tunggal yang sudah diisi DISEBAR ke setiap kelas jenjangnya, jadi tagihan yang terbit sesudah migrasi sama
 * persis dengan sebelumnya sampai petugas mengubahnya. Skema tak berubah — kolom `tingkat` sudah ada (daftar ulang).
 * Jenjang yang jumlah tingkatnya belum diisi dilewati: di sana satu angka tetap berlaku.
 */
return new class extends Migration
{
    private const PERILAKU = "('uang_pangkal', 'perlengkapan')";

    public function up(): void
    {
        DB::transaction(function () {
            $sasaran = 't.tingkat IS NULL AND t.perilaku IN '.self::PERILAKU.' AND p.kode = t.kode_jalur AND p.pindahan
                AND j.kode = t.kode_jenjang AND COALESCE(j.jumlah_tingkat, 0) > 0';

            DB::statement("INSERT INTO tarif_biaya (tahun_ajaran, kode_jenjang, kode_jalur, perilaku, tingkat, nominal, bebas, keterangan, created_at, updated_at)
                SELECT t.tahun_ajaran, t.kode_jenjang, t.kode_jalur, t.perilaku, k.kelas, t.nominal, t.bebas, t.keterangan, now(), now()
                FROM tarif_biaya t, jalur_pendaftaran p, jenjang j,
                     LATERAL generate_series(COALESCE(NULLIF(j.tingkat_mulai, 0), 1), COALESCE(NULLIF(j.tingkat_mulai, 0), 1) + j.jumlah_tingkat - 1) AS k(kelas)
                WHERE {$sasaran}");
            DB::statement("DELETE FROM tarif_biaya t USING jalur_pendaftaran p, jenjang j WHERE {$sasaran}");
        });
    }

    /** Kembali ke satu angka: dipakai angka kelas TERENDAH yang terisi — angka kelas lain hilang. */
    public function down(): void
    {
        DB::transaction(function () {
            DB::statement('INSERT INTO tarif_biaya (tahun_ajaran, kode_jenjang, kode_jalur, perilaku, tingkat, nominal, bebas, keterangan, created_at, updated_at)
                SELECT DISTINCT ON (tahun_ajaran, kode_jenjang, kode_jalur, perilaku)
                       tahun_ajaran, kode_jenjang, kode_jalur, perilaku, NULL::smallint, nominal, bebas, keterangan, now(), now()
                FROM tarif_biaya WHERE tingkat IS NOT NULL AND perilaku IN '.self::PERILAKU.'
                ORDER BY tahun_ajaran, kode_jenjang, kode_jalur, perilaku, tingkat');
            DB::statement('DELETE FROM tarif_biaya WHERE tingkat IS NOT NULL AND perilaku IN '.self::PERILAKU);
        });
    }
};
