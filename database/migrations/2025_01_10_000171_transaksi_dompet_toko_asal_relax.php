<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RELAX — asal transaksi dompet santri `relax` (POS kursi pijat mitra penyedia jasa).
 * Mengganti CHECK asal di `transaksi_dompet_toko` (sebelumnya hanya mart & kantin) dan menambahkan
 * `relax` ke daftar bawaan yang diblokir saat kartu ditangguhkan (bila baris pengaturan sudah ada).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE transaksi_dompet_toko DROP CONSTRAINT IF EXISTS transaksi_dompet_toko_asal_check');
        DB::statement("ALTER TABLE transaksi_dompet_toko ADD CONSTRAINT transaksi_dompet_toko_asal_check CHECK (asal IN ('mart', 'kantin', 'relax'))");

        $baris = DB::table('pengaturan_penangguhan_kartu')->where('id', 1)->first();
        if ($baris) {
            $blokir = json_decode((string) $baris->blokir, true);
            if (is_array($blokir) && ! in_array('relax', $blokir, true)) {
                $blokir[] = 'relax';
                DB::table('pengaturan_penangguhan_kartu')->where('id', 1)->update(['blokir' => json_encode(array_values($blokir))]);
            }
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE transaksi_dompet_toko DROP CONSTRAINT IF EXISTS transaksi_dompet_toko_asal_check');
        DB::statement("ALTER TABLE transaksi_dompet_toko ADD CONSTRAINT transaksi_dompet_toko_asal_check CHECK (asal IN ('mart', 'kantin'))");
    }
};
