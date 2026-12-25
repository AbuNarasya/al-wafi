<?php

namespace App\Support;

use App\Exceptions\AppException;
use App\Models\Santri;

/**
 * KLINIK IKHWAN / AKHWAT (keputusan user 17 Des 2026) — pola BagianLaundry.
 *
 * Hak `klinik` dipecah `klinik-ikhwan` (santri L) & `klinik-akhwat` (santri P). Petugas hanya melihat & menyentuh
 * kunjungan, catatan kesehatan, dan STOK OBAT klinik bagiannya. Pembagi kunjungan = jenis kelamin santri (tanpa kolom
 * baru); stok obat ber-kolom `klinik`. Daftar obat (nama, satuan) dipakai bersama — boleh diubah pemegang hak Ubah
 * salah satu klinik.
 */
final class BagianKlinik
{
    public const BAGIAN = [
        'ikhwan' => ['jk' => 'L', 'modul' => 'klinik-ikhwan', 'label' => 'Ikhwan'],
        'akhwat' => ['jk' => 'P', 'modul' => 'klinik-akhwat', 'label' => 'Akhwat'],
    ];

    /** Untuk middleware: lolos bila berhak atas SALAH SATU klinik. */
    public const MODUL_SALAH_SATU = 'klinik-ikhwan|klinik-akhwat';

    public const MODUL = ['klinik-ikhwan', 'klinik-akhwat'];

    public static function dariJk(?string $jk): ?string
    {
        foreach (self::BAGIAN as $kunci => $b) {
            if ($b['jk'] === $jk) {
                return $kunci;
            }
        }

        return null;
    }

    public static function label(string $bagian): string
    {
        return 'Klinik '.(self::BAGIAN[$bagian]['label'] ?? $bagian);
    }

    /** @return list<string> klinik yang boleh di-$aksi oleh pengguna yang sedang masuk */
    public static function boleh(string $aksi = 'lihat'): array
    {
        return array_keys(array_filter(self::BAGIAN, fn ($b) => Akses::boleh($b['modul'], $aksi)));
    }

    public static function bolehSalahSatu(string $aksi = 'lihat'): bool
    {
        return self::boleh($aksi) !== [];
    }

    public static function bolehBagian(string $bagian, string $aksi = 'lihat'): bool
    {
        return isset(self::BAGIAN[$bagian]) && Akses::boleh(self::BAGIAN[$bagian]['modul'], $aksi);
    }

    /** @return list<string> jenis kelamin santri yang boleh di-$aksi */
    public static function jkBoleh(string $aksi = 'lihat'): array
    {
        return array_map(fn ($k) => self::BAGIAN[$k]['jk'], self::boleh($aksi));
    }

    /**
     * Klinik santri ini, setelah memastikan petugas berhak.
     *
     * @throws AppException
     */
    public static function pastikan(?Santri $santri, string $aksi): string
    {
        $bagian = self::dariJk($santri?->jenis_kelamin);
        if ($bagian === null) {
            throw new AppException(422, 'Jenis kelamin '.($santri?->nama ?? 'santri').' belum diisi, jadi belum masuk klinik ikhwan maupun akhwat. Lengkapi datanya dulu.');
        }
        if (! Akses::boleh(self::BAGIAN[$bagian]['modul'], $aksi)) {
            throw new AppException(403, "{$santri->nama} dilayani ".strtolower(self::label($bagian)).' — di luar hak Anda.');
        }

        return $bagian;
    }

    /** @throws AppException bila petugas tak berhak atas klinik ini */
    public static function pastikanBagian(string $bagian, string $aksi): void
    {
        if (! isset(self::BAGIAN[$bagian])) {
            throw new AppException(422, 'Klinik tidak dikenal.');
        }
        if (! self::bolehBagian($bagian, $aksi)) {
            throw new AppException(403, self::label($bagian).' di luar hak Anda.');
        }
    }
}
