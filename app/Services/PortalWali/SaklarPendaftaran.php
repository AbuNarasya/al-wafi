<?php

namespace App\Services\PortalWali;

use Illuminate\Support\Facades\DB;

/**
 * Saklar "Pendaftaran baru lewat portal" (PPSB → Setting Awal → Jalur Pendaftaran; hak `jalur-pendaftaran` ubah).
 * MATI = tak ada akun keluarga baru yang terbentuk dari portal (email tak terdaftar ditolak di semua pintu) dan
 * wali lama tak bisa "Daftarkan santri baru". Staf tetap mendaftarkan santri dari layar PPSB.
 */
class SaklarPendaftaran
{
    public const PESAN = 'Pendaftaran santri baru lewat portal belum dibuka. Silakan hubungi panitia pendaftaran.';

    public static function buka(): bool
    {
        return (bool) DB::table('pengaturan_pendaftaran_portal')->where('id', 1)->value('buka');
    }

    public static function atur(bool $buka, ?int $idPengguna): void
    {
        DB::table('pengaturan_pendaftaran_portal')->updateOrInsert(['id' => 1],
            ['buka' => $buka, 'diubah_oleh' => $idPengguna, 'updated_at' => now()]);
        try {
            \App\Support\Audit\Jejak::catat($buka ? 'pendaftaran_portal_dibuka' : 'pendaftaran_portal_ditutup', [
                'modul' => 'jalur-pendaftaran', 'id_pengguna' => $idPengguna,
                'detail' => 'Pendaftaran baru lewat portal '.($buka ? 'dibuka' : 'ditutup').'.',
            ]);
        } catch (\Throwable) {
            // Jejak tak boleh menggagalkan saklar.
        }
    }

    /**
     * Saklar "Hard copy surat pernyataan wajib sebelum Siap Aktivasi" (21 Des 2026, PPSB › Setting Awal › Surat
     * Pernyataan Wali; hak `surat-pernyataan` ubah). Surat dicetak, ditandatangani di atas materai, diserahkan ke PPSB.
     */
    public static function pernyataanCetakWajib(): bool
    {
        return (bool) DB::table('pengaturan_pendaftaran_portal')->where('id', 1)->value('pernyataan_cetak_wajib');
    }

    public static function aturPernyataanCetak(bool $wajib, ?int $idPengguna): void
    {
        DB::table('pengaturan_pendaftaran_portal')->updateOrInsert(['id' => 1], ['pernyataan_cetak_wajib' => $wajib, 'updated_at' => now()]);
        \App\Support\Audit\Jejak::catat($wajib ? 'pernyataan_cetak_diwajibkan' : 'pernyataan_cetak_tidak_wajib', [
            'modul' => 'surat-pernyataan', 'id_pengguna' => $idPengguna,
            'detail' => 'Hard copy surat pernyataan '.($wajib ? 'WAJIB' : 'tidak wajib').' sebelum Siap Aktivasi.',
        ]);
    }

    /**
     * Saklar "Wawancara wajib sebelum Selesai Seleksi" (22 Des 2026, PPSB › Setting Awal › Template Wawancara; hak
     * `template-wawancara` ubah). Menyala = calon butuh minimal satu sesi wawancara berstatus selesai.
     */
    public static function wawancaraWajib(): bool
    {
        return (bool) DB::table('pengaturan_pendaftaran_portal')->where('id', 1)->value('wawancara_wajib');
    }

    public static function aturWawancaraWajib(bool $wajib, ?int $idPengguna): void
    {
        DB::table('pengaturan_pendaftaran_portal')->updateOrInsert(['id' => 1], ['wawancara_wajib' => $wajib, 'updated_at' => now()]);
        \App\Support\Audit\Jejak::catat($wajib ? 'wawancara_diwajibkan' : 'wawancara_tidak_wajib', [
            'modul' => 'template-wawancara', 'id_pengguna' => $idPengguna,
            'detail' => 'Wawancara '.($wajib ? 'WAJIB' : 'tidak wajib').' sebelum Selesai Seleksi.',
        ]);
    }

    /** @return object{buka: bool, oleh: ?string, pada: mixed}|null */
    public static function status(): ?object
    {
        $b = DB::table('pengaturan_pendaftaran_portal')->where('id', 1)->first();

        return $b ? (object) [
            'buka' => (bool) $b->buka,
            'oleh' => $b->diubah_oleh ? DB::table('users')->where('id_pengguna', $b->diubah_oleh)->value('nama') : null,
            'pada' => $b->updated_at,
        ] : null;
    }
}
