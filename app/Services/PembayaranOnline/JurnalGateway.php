<?php

namespace App\Services\PembayaranOnline;

use App\Support\Money;

/**
 * Jurnal penerimaan pembayaran lewat payment gateway (keputusan user 13 Okt 2026; diubah 17 Des 2026):
 *
 *     D Rekening DOKU         nominal + biaya   (dana yang kini ditahan DOKU — sama dengan saldo di dashboard DOKU)
 *     K akun tujuan           nominal           (Titipan Dompet Wali / Pendapatan / Piutang)
 *     K Titipan Biaya Admin   biaya             (dipungut dari wali)
 *
 * Potongan admin DOKU TIDAK dijurnal di sini: fee-nya baru pasti saat settlement. Ia dibukukan oleh
 * SettlementGateway dari laporan settlement DOKU (D Bank, D Titipan Biaya Admin, K Rekening DOKU, K/D Selisih).
 */
final class JurnalGateway
{
    /**
     * @param  array<string,mixed>  $dasar  referensi, tanggal, keterangan, sumber_modul, id_sumber, kode_unit?
     * @return list<array<string,mixed>>  masukan untuk PostingService::postJournals
     */
    public static function susun(array $dasar, string $rekening, string $akunTujuan, string $nominal, string $biaya, string $akunBiaya, ?string $kodeDana = null): array
    {
        $baris = [
            ['kode_coa' => $rekening, 'debet' => Money::add($nominal, $biaya), 'kredit' => '0'],
            ['kode_coa' => $akunTujuan, 'debet' => '0', 'kredit' => $nominal, 'kode_dana' => $kodeDana],
        ];
        if (Money::gtZero($biaya)) {
            $baris[] = ['kode_coa' => $akunBiaya, 'debet' => '0', 'kredit' => $biaya];
        }

        return [$dasar + ['id_pengguna' => null, 'lines' => $baris]];
    }
}
