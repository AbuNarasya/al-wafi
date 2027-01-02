<?php

namespace App\Services\Modules;

/** Mencocokkan keterangan bank dengan nama orang di ERP. Hanya dipakai untuk REKOMENDASI; staf yang memutuskan. */
final class Pencocok
{
    /** Kata yang ada di banyak nama / keterangan, jadi bukan petunjuk. */
    private const UMUM = ['MUHAMMAD', 'MUHAMAD', 'MOHAMMAD', 'MOHAMAD', 'MOCHAMAD', 'MOCHAMMAD', 'BIN', 'BINTI', 'SPP', 'TRF', 'DARI', 'BIFAST', 'BANK', 'BCA',
        'MANDIRI', 'BRI', 'BNI', 'CIMB', 'NIAGA', 'JAGO', 'UUS', 'SEABANK', 'FLIP', 'JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES',
        'JANUARI', 'KELAS', 'KLS', 'IPA', 'IPS', 'SMP', 'SMA', 'BAPAK', 'IBU', 'WALI', 'AYAH', 'ANAK', 'AND', 'DAN', 'THE'];

    public static function normal(?string $s): string
    {
        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', mb_strtoupper((string) $s)));
    }

    /** @return list<string> */
    private static function kata(?string $s): array
    {
        return array_values(array_unique(array_filter(explode(' ', self::normal($s)),
            fn ($k) => strlen($k) >= 3 && ! ctype_digit($k) && ! in_array($k, self::UMUM, true))));
    }

    /** Jumlah kata khas yang sama; 0 = tak ada petunjuk nama. */
    public static function skor(?string $keterangan, ?string $nama): int
    {
        return count(array_intersect(self::kata($keterangan), self::kata($nama)));
    }
}
