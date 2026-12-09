<?php

namespace App\Support;

use App\Models\User;

/**
 * HAK PER TAHAP LAUNDRY (keputusan user 1 Des 2026): tiap tahap dikerjakan tim berbeda.
 *
 * Hak tahap MENYERTAI hak bagian (`laundry-ikhwan` / `laundry-akhwat`, lihat BagianLaundry) — petugas harus punya
 * keduanya. Contoh: pemeriksa akhwat = Laundry Akhwat + Laundry · Pemeriksaan. Cukup centang **Lihat** pada modul tahap.
 *
 *   penerimaan  → Terima cucian; menyerahkan kantong Diterima ke tim pemeriksaan
 *   pemeriksaan → meja Pemeriksaan; mengonfirmasi serah terima dari penerimaan
 *   proses      → Diperiksa → Diproses → Selesai; menyerahkan kantong Selesai ke tim penyerahan
 *   penyerahan  → Serahkan cucian ke santri; mengonfirmasi serah terima dari tim proses (kantong → Siap Diambil);
 *                 memajukan Selesai → Siap Diambil untuk kantong yang sampai tanpa dokumen (9 Des 2026)
 *
 * Ubah data & batalkan kantong TIDAK ikut tahap — tetap hak bagian (Ubah / Hapus), lazimnya koordinator.
 * Migrasi 000127 memberi pemegang hak laundry lama tahap yang setara dengan hak mereka sebelumnya.
 */
final class TahapLaundry
{
    public const TAHAP = [
        'penerimaan' => ['modul' => 'laundry-tahap-penerimaan', 'label' => 'Penerimaan'],
        'pemeriksaan' => ['modul' => 'laundry-tahap-pemeriksaan', 'label' => 'Pemeriksaan'],
        'proses' => ['modul' => 'laundry-tahap-proses', 'label' => 'Proses'],
        'penyerahan' => ['modul' => 'laundry-tahap-penyerahan', 'label' => 'Penyerahan'],
    ];

    /** Serah terima antar-tim: arah → [tahap penyerah, tahap penerima]. */
    public const ARAH = [
        'ke_pemeriksaan' => ['penyerah' => 'penerimaan', 'penerima' => 'pemeriksaan'],
        'ke_penyerahan' => ['penyerah' => 'proses', 'penerima' => 'penyerahan'],
    ];

    /** Kolom papan → tahap yang boleh memajukan / menyerahkan kantong dari kolom itu. */
    public const KOLOM = ['diterima' => 'penerimaan', 'diperiksa' => 'proses', 'diproses' => 'proses', 'selesai' => 'proses', 'siap' => 'penyerahan'];

    /** Hak BAGIAN yang menyertai tiap tahap (seperti sebelum ada hak tahap): penerimaan = Buat, lainnya = Ubah. */
    public static function aksiBagian(string $tahap): string
    {
        return $tahap === 'penerimaan' ? 'buat' : 'ubah';
    }

    public static function modul(string $tahap): string
    {
        return self::TAHAP[$tahap]['modul'];
    }

    /** Untuk middleware rute: `hakakses:laundry-tahap-…,lihat`. */
    public static function middleware(string $tahap): string
    {
        return 'hakakses:'.self::modul($tahap).',lihat';
    }

    public static function boleh(string $tahap, ?User $user = null): bool
    {
        return $user ? Akses::bolehUntuk($user, self::modul($tahap), 'lihat') : Akses::boleh(self::modul($tahap), 'lihat');
    }

    public static function pesanTolak(string $tahap): string
    {
        return 'Tahap '.self::TAHAP[$tahap]['label'].' bukan tugas Anda — butuh hak "Laundry · Tahap '.self::TAHAP[$tahap]['label'].'".';
    }

    /** @return list<string> arah serah terima yang boleh DIKONFIRMASI pengguna ini */
    public static function arahBolehTerima(?User $user = null): array
    {
        return array_keys(array_filter(self::ARAH, fn ($a) => self::boleh($a['penerima'], $user)));
    }
}
