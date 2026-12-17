<?php

namespace App\Services\PembayaranOnline;

use App\Support\Money;

/**
 * Dua jurnal pembayaran lewat payment gateway (keputusan user 13 Okt 2026; potongan aktual 17 Des 2026):
 *
 *  1. Penerimaan:  D Rekening penampung  (nominal + biaya)
 *                  K akun tujuan        nominal    (Titipan Dompet Wali / Pendapatan / Piutang)
 *                  K Titipan Biaya Admin biaya     (dipungut dari wali)
 *  2. Potongan admin penyedia (hanya bila biaya > 0 atau potongan > 0):
 *                  D Titipan Biaya Admin biaya
 *                  K Rekening penampung  potongan  (yang benar-benar dipotong penyedia, mis. 4.440)
 *                  K Pendapatan Selisih  biaya − potongan   (mis. 560; DEBET bila potongan > biaya)
 *
 * Saldo rekening penampung sesudahnya = dana yang akan ditransfer penyedia saat settlement (Pindah Buku ke
 * bank). Titipan Biaya Admin selalu kembali nol. Tanpa potongan aktual, potongan = biaya (tanpa baris selisih).
 */
final class JurnalGateway
{
    /**
     * @param  array<string,mixed>  $dasar  referensi, tanggal, keterangan, sumber_modul, id_sumber, kode_unit?
     * @param  string|null  $potongan  potongan aktual penyedia; null = sama dengan biaya
     * @param  string|null  $akunSelisih  wajib bila potongan ≠ biaya
     * @return list<array<string,mixed>>  masukan untuk PostingService::postJournals
     */
    public static function susun(array $dasar, string $rekening, string $akunTujuan, string $nominal, string $biaya, string $akunBiaya,
        ?string $potongan = null, ?string $akunSelisih = null): array
    {
        $potongan = Money::of($potongan ?? $biaya);
        $selisih = Money::sub($biaya, $potongan);
        if (! Money::isZero($selisih) && $akunSelisih === null) {
            throw new \LogicException('Potongan aktual gateway berbeda dari biaya tetapi akun selisih kosong.');
        }

        $baris = [
            ['kode_coa' => $rekening, 'debet' => Money::add($nominal, $biaya), 'kredit' => '0'],
            ['kode_coa' => $akunTujuan, 'debet' => '0', 'kredit' => $nominal],
        ];
        if (Money::gtZero($biaya)) {
            $baris[] = ['kode_coa' => $akunBiaya, 'debet' => '0', 'kredit' => $biaya];
        }
        $jurnal = [$dasar + ['id_pengguna' => null, 'lines' => $baris]];

        if (Money::gtZero($biaya) || Money::gtZero($potongan)) {
            $potong = [];
            if (Money::gtZero($biaya)) {
                $potong[] = ['kode_coa' => $akunBiaya, 'debet' => $biaya, 'kredit' => '0'];
            }
            if (Money::gtZero($potongan)) {
                $potong[] = ['kode_coa' => $rekening, 'debet' => '0', 'kredit' => $potongan];
            }
            if (Money::gtZero($selisih)) {
                $potong[] = ['kode_coa' => $akunSelisih, 'debet' => '0', 'kredit' => $selisih, 'keterangan' => 'Selisih biaya layanan — '.$dasar['referensi']];
            } elseif (Money::isNegative($selisih)) {
                $potong[] = ['kode_coa' => $akunSelisih, 'debet' => Money::sub('0', $selisih), 'kredit' => '0', 'keterangan' => 'Kekurangan biaya layanan — '.$dasar['referensi']];
            }
            $jurnal[] = array_merge($dasar, [
                'id_pengguna' => null,
                'keterangan' => 'Potongan biaya admin DOKU — '.$dasar['referensi'],
                'lines' => $potong,
            ]);
        }

        return $jurnal;
    }
}
