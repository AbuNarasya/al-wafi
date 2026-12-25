<?php

namespace App\Services\PembayaranOnline;

use App\Support\Money;

/**
 * Jurnal penerimaan pembayaran lewat payment gateway (keputusan user 13 Okt 2026; diubah 17 & 21 Des 2026).
 *
 * POTONGAN DIKETAHUI (tarif potongan DOKU diisi — cara sejak 21 Des 2026; DOKU memotong fee SEKETIKA):
 *
 *     D Rekening DOKU         nominal + biaya − potongan   (= saldo di dashboard DOKU)
 *     K akun tujuan           nominal                      (Titipan Dompet Wali / Pendapatan / Piutang)
 *     K/D Pendapatan Selisih  biaya − potongan             (debet bila potongan lebih besar dari biaya)
 *
 * POTONGAN BELUM DIKETAHUI (tarif belum diisi / akun selisih belum dipilih — cara 17 Des 2026):
 *
 *     D Rekening DOKU         nominal + biaya
 *     K akun tujuan           nominal
 *     K Titipan Biaya Admin   biaya      → fee dibukukan saat Settlement DOKU diimpor
 *
 * Settlement mengoreksi bila fee di laporan berbeda dari potongan yang sudah dijurnal (SettlementGateway).
 */
final class JurnalGateway
{
    /**
     * @param  array<string,mixed>  $dasar  referensi, tanggal, keterangan, sumber_modul, id_sumber, kode_unit?
     * @return list<array<string,mixed>>  masukan untuk PostingService::postJournals
     */
    public static function susun(array $dasar, string $rekening, string $akunTujuan, string $nominal, string $biaya, string $akunBiaya,
        ?string $kodeDana = null, ?string $potongan = null, ?string $akunSelisih = null): array
    {
        $pakaiPotongan = $potongan !== null && $akunSelisih !== null;
        $baris = [
            ['kode_coa' => $rekening, 'debet' => Money::sub(Money::add($nominal, $biaya), $pakaiPotongan ? $potongan : '0'), 'kredit' => '0'],
            ['kode_coa' => $akunTujuan, 'debet' => '0', 'kredit' => $nominal, 'kode_dana' => $kodeDana],
        ];
        if ($pakaiPotongan) {
            $selisih = Money::sub($biaya, $potongan);
            if (Money::gtZero($selisih)) {
                $baris[] = ['kode_coa' => $akunSelisih, 'debet' => '0', 'kredit' => $selisih];
            } elseif (Money::isNegative($selisih)) {
                $baris[] = ['kode_coa' => $akunSelisih, 'debet' => Money::sub('0', $selisih), 'kredit' => '0'];
            }
        } elseif (Money::gtZero($biaya)) {
            $baris[] = ['kode_coa' => $akunBiaya, 'debet' => '0', 'kredit' => $biaya];
        }

        return [$dasar + ['id_pengguna' => null, 'lines' => $baris]];
    }
}
