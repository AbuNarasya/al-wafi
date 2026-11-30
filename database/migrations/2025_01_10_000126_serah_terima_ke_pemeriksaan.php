<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Koreksi user 30 Nov 2026: serah terima pertama = tim PENERIMA CUCIAN → tim PEMERIKSAAN (kantong `diterima`),
 * bukan Diperiksa → tim proses. Arah baru `ke_pemeriksaan`; `ke_proses` tetap sah untuk riwayat dokumen lama.
 * Serah terima tidak mengunci pemeriksaan / penyerahan (keputusan user: hanya dicatat & ditandai).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE laundry_serah_terima DROP CONSTRAINT IF EXISTS laundry_serah_terima_arah_check');
        DB::statement("ALTER TABLE laundry_serah_terima ADD CONSTRAINT laundry_serah_terima_arah_check CHECK (arah IN ('ke_pemeriksaan', 'ke_proses', 'ke_penyerahan'))");
        // Dokumen ke_proses yang masih menunggu tak bisa lagi diputus (arahnya tak dipakai) → dibatalkan.
        DB::table('laundry_serah_terima')->where('arah', 'ke_proses')->where('status', 'menunggu')
            ->update(['status' => 'dibatalkan', 'diputus_pada' => now(), 'catatan_terima' => 'Dibatalkan otomatis: arah serah terima dikoreksi (30 Nov 2026).']);
    }

    public function down(): void
    {
        DB::table('laundry_serah_terima')->where('arah', 'ke_pemeriksaan')->delete();
        DB::statement('ALTER TABLE laundry_serah_terima DROP CONSTRAINT IF EXISTS laundry_serah_terima_arah_check');
        DB::statement("ALTER TABLE laundry_serah_terima ADD CONSTRAINT laundry_serah_terima_arah_check CHECK (arah IN ('ke_proses', 'ke_penyerahan'))");
    }
};
