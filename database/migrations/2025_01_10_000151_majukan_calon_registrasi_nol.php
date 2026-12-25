<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sekali jalan (21 Des 2026): calon yang tertahan di "Calon" karena tagihan registrasinya dikoreksi ke nol
 * (`dihapus`) atau terbit Rp 0 — tak ada yang bisa dibayar, jadi gerbang "Registrasi Terbayar" tak pernah
 * terbuka. Sejak hari ini KoreksiTagihanService & SantriService::pilihRegistrasi menanganinya sendiri; migrasi
 * ini memajukan yang telanjur. Hanya calon yang SEMUA tagihan registrasinya bersisa nol & tak ada yang lunas
 * lewat bayar (yang lunas sudah dimajukan oleh pembayaran).
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('santri')->where('status', 'calon')
            ->whereExists(fn ($q) => $q->from('tagihan_santri')->whereColumn('tagihan_santri.id_santri', 'santri.id')
                ->where('perilaku', 'registrasi'))
            ->whereNotExists(fn ($q) => $q->from('tagihan_santri')->whereColumn('tagihan_santri.id_santri', 'santri.id')
                ->where('perilaku', 'registrasi')->where(fn ($w) => $w->where('sisa', '>', 0)->orWhere('status', 'batal')))
            ->pluck('nama', 'id');

        foreach ($ids as $id => $nama) {
            DB::table('santri')->where('id', $id)->update(['status' => 'terbayar', 'updated_at' => now()]);
            DB::table('activity_log')->insert([
                'id_pengguna' => null, 'aksi' => 'tahap_registrasi_dilewati', 'modul' => 'santri',
                'ref_jenis' => 'Santri', 'ref_id' => $id, 'created_at' => now(),
                'detail' => "Calon {$nama} dimajukan ke Registrasi Terbayar: tagihan registrasinya nol/dihapus, tak ada yang perlu dibayar.",
            ]);
        }
    }

    public function down(): void
    {
        // Sengaja tak dibalik: status calon sesudahnya bisa sudah maju lebih jauh.
    }
};
