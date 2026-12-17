<?php

namespace App\Support\Import;

use App\Exceptions\AppException;

/**
 * Pembaca XLSX ringan (tanpa pustaka): lembar PERTAMA saja, nilai sel sebagai teks apa adanya.
 * Dipakai untuk laporan settlement DOKU; cukup untuk berkas ekspor sistem yang berisi teks & angka.
 */
final class BacaXlsx
{
    /** @return list<array<string,string>> baris berisi => [huruf kolom => nilai] */
    public static function baris(string $path): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new AppException(422, 'Berkas bukan XLSX yang sah.');
        }
        try {
            $teks = [];
            if (($x = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                foreach (self::xml($x)->si as $si) {
                    $t = isset($si->t) ? (string) $si->t : '';
                    foreach ($si->r ?? [] as $r) {
                        $t .= (string) $r->t;
                    }
                    $teks[] = $t;
                }
            }
            $lembar = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($lembar === false) {
                throw new AppException(422, 'Lembar pertama berkas XLSX tidak ditemukan.');
            }
            $hasil = [];
            foreach (self::xml($lembar)->sheetData->row as $row) {
                $sel = [];
                foreach ($row->c as $c) {
                    $nilai = match ((string) $c['t']) {
                        's' => $teks[(int) $c->v] ?? '',
                        'inlineStr' => (string) $c->is->t,
                        default => (string) $c->v,
                    };
                    $sel[preg_replace('/\d+/', '', (string) $c['r'])] = trim($nilai);
                }
                if (array_filter($sel, fn ($v) => $v !== '') !== []) {
                    $hasil[] = $sel;
                }
            }

            return $hasil;
        } finally {
            $zip->close();
        }
    }

    private static function xml(string $isi): \SimpleXMLElement
    {
        $d = simplexml_load_string($isi, \SimpleXMLElement::class, LIBXML_NONET);
        if ($d === false) {
            throw new AppException(422, 'Isi berkas XLSX rusak.');
        }

        return $d;
    }
}
