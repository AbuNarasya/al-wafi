<?php

namespace App\Support\Import;

use App\Exceptions\AppException;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Account Statement BSI (.xlsx) → mutasi bank yang seragam. Bank lain kelak punya pembacanya sendiri dengan bentuk
 * keluaran yang sama. Saldo awal + masuk − keluar wajib sama dengan saldo akhir: berkas yang terpotong ditolak.
 */
final class KoranBsi
{
    private const KOLOM = ['waktu' => 'Date', 'ft' => 'FT Number', 'keterangan' => 'Description', 'jumlah' => 'Amount',
        'db' => 'DB', 'cr' => 'CR', 'saldo' => 'Balance'];

    /**
     * @return array{rekening:string, pemilik:string, dari:string, sampai:string, saldo_awal:?string, saldo_akhir:?string,
     *               baris:list<array{waktu:string,ft:string,arah:string,jumlah:string,ke:int,saldo:?string,keterangan:string}>}
     */
    public static function baca(string $path): array
    {
        $kepala = null;
        $info = [];
        $pemilik = '';
        $baris = [];
        $urutan = [];
        foreach (BacaXlsx::baris($path) as $sel) {
            if ($kepala === null) {
                if (in_array(self::KOLOM['ft'], $sel, true)) {
                    foreach (self::KOLOM as $kunci => $judul) {
                        $kepala[$kunci] = array_search($judul, $sel, true);
                        if ($kepala[$kunci] === false) {
                            throw new AppException(422, "Kolom \"{$judul}\" tidak ada. Unggah Account Statement asli dari BSI (.xlsx).");
                        }
                    }
                } elseif (isset($sel['A'], $sel['B'])) {
                    $info[$sel['A']] = $sel['B'];
                } elseif ($pemilik === '' && isset($sel['A'])) {
                    $pemilik = $sel['A'];
                }

                continue;
            }
            $ambil = fn (string $k) => $sel[$kepala[$k]] ?? '';
            if ($ambil('ft') === '') {
                continue;
            }
            $arah = match (true) {
                strcasecmp($ambil('cr'), 'CR') === 0 => 'masuk',
                strcasecmp($ambil('db'), 'DB') === 0 => 'keluar',
                default => throw new AppException(422, "Baris {$ambil('ft')} tidak bertanda DB maupun CR."),
            };
            $ft = explode('\\', $ambil('ft'))[0];
            $jumlah = self::angka($ambil('jumlah'));
            $ke = $urutan["{$ft}|{$arah}|{$jumlah}"] = ($urutan["{$ft}|{$arah}|{$jumlah}"] ?? 0) + 1;
            $baris[] = ['waktu' => self::waktu($ambil('waktu')), 'ft' => $ft, 'arah' => $arah, 'jumlah' => $jumlah, 'ke' => $ke,
                'saldo' => $ambil('saldo') === '' ? null : self::angka($ambil('saldo')), 'keterangan' => $ambil('keterangan')];
        }
        if ($kepala === null) {
            throw new AppException(422, 'Format rekening koran ini belum dikenal. Saat ini yang bisa dibaca baru Account Statement BSI (.xlsx).');
        }
        if (! preg_match('/^(.+?)\s+-\s+(.+)$/', $info['Date Period'] ?? '', $p)) {
            throw new AppException(422, 'Periode rekening koran (Date Period) tidak terbaca.');
        }
        $awal = isset($info['Opening Balance']) ? self::angka($info['Opening Balance']) : null;
        $akhir = isset($info['Closing Balance']) ? self::angka($info['Closing Balance']) : null;
        if ($awal !== null && $akhir !== null) {
            $hitung = array_reduce($baris, fn ($s, $b) => $b['arah'] === 'masuk' ? Money::add($s, $b['jumlah']) : Money::sub($s, $b['jumlah']), $awal);
            if (! Money::eq($hitung, $akhir)) {
                throw new AppException(422, 'Isi berkas tidak lengkap: saldo awal ditambah mutasinya tidak sama dengan saldo akhir. Unduh ulang dari BSI.');
            }
        }

        return ['rekening' => preg_replace('/\D/', '', $info['Account'] ?? ''), 'pemilik' => trim((string) preg_replace('#\s*/\s*[A-Z]{3}$#', '', $pemilik)),
            'dari' => self::tanggal($p[1]), 'sampai' => self::tanggal($p[2]), 'saldo_awal' => $awal, 'saldo_akhir' => $akhir, 'baris' => $baris];
    }

    private static function angka(string $v): string
    {
        $v = trim(str_replace([',', ' ', 'IDR'], '', $v));
        if (! is_numeric($v)) {
            throw new AppException(422, "Nominal \"{$v}\" di rekening koran tidak terbaca (hanya rekening Rupiah).");
        }

        return Money::of($v);
    }

    private static function waktu(string $v): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', $v)->toDateTimeString();
        } catch (\Throwable) {
            throw new AppException(422, "Tanggal \"{$v}\" di rekening koran tidak terbaca.");
        }
    }

    private static function tanggal(string $v): string
    {
        try {
            return Carbon::createFromFormat('!d M Y', trim($v))->toDateString();
        } catch (\Throwable) {
            throw new AppException(422, "Periode \"{$v}\" di rekening koran tidak terbaca.");
        }
    }
}
