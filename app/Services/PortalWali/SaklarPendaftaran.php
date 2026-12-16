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
