<?php

namespace App\Services\PembayaranOnline;

use App\Models\TransaksiGateway;
use App\Models\Wali;
use App\Support\Money;

/**
 * PENCAIRAN VA BSI DARI REKENING KORAN (30 Des 2026).
 *
 * Maja mencairkan otomatis tiap malam (±23.15), SATU baris kredit per pembayaran, sudah dipotong biayanya:
 *     FT26356XXXXX\N10 | MB - BPI 3513<nomor VA> Trf Dari - … | 4,200,000.00 | CR
 * Berkasnya dibaca dan dipilah di Rekonsiliasi Rekening Koran (RekeningKoranService); di sini hanya baris "BPI <angka>".
 * Tiap baris dicocokkan ke pembayaran VA lunas milik nomor VA itu: total − jumlah masuk = potongan. Nomor FT disimpan di
 * pembayarannya, jadi rekening koran yang sama atau yang tanggalnya bertumpuk aman diunggah ulang.
 */
final class RekeningKoranBsi
{
    /** Selisih total VA dengan dana masuk yang masih masuk akal sebagai potongan. */
    private const POTONGAN_MAKS = '25000';

    /**
     * Cocokkan dengan pembayaran VA BSI lunas yang belum cair.
     * status: cocok · sudah (pernah dibukukan) · periksa (VA milik keluarga di ERP tapi pembayarannya tak ketemu) · asing.
     *
     * @param  list<array{waktu:string,ft:string,va:string,jumlah:string}>  $koran
     * @return list<array<string,mixed>>
     */
    public static function periksa(array $koran): array
    {
        $va = array_values(array_unique(array_column($koran, 'va')));
        $semua = TransaksiGateway::with('wali')->where('penyedia', 'bsi')->where('status', 'lunas')->whereIn('nomor_va', $va)
            ->orderBy('dibayar_pada')->orderBy('id')->get();
        $cair = \App\Models\SettlementGateway::whereIn('id', $semua->pluck('id_settlement')->filter()->unique())->get()->keyBy('id');
        $keluarga = Wali::whereIn('nomor_va_bsi', $va)->pluck('nama', 'nomor_va_bsi');
        $sudahFt = $semua->pluck('ft_bank')->filter()->flip();
        $terpakai = [];
        $pasangan = [];
        $potongan = fn (TransaksiGateway $t, array $b) => Money::sub((string) $t->total, $b['jumlah']);

        // Putaran 1 = potongannya persis tarif; putaran 2 = potongan lain yang masih masuk akal. Yang persis didahulukan
        // supaya dua pembayaran keluarga yang sama tak saling tertukar.
        foreach ([true, false] as $persis) {
            foreach ($koran as $i => $b) {
                if (isset($pasangan[$i]) || isset($sudahFt[$b['ft']])) {
                    continue;
                }
                $calon = $semua->first(function ($t) use ($b, $persis, $terpakai, $potongan) {
                    // Batas bawah memakai waktu DIBUAT: waktu lunas di ERP bisa terlambat bila notifikasinya tak sampai.
                    if ($t->id_settlement !== null || isset($terpakai[$t->id]) || $t->nomor_va !== $b['va'] || $t->created_at->gt($b['waktu'])) {
                        return false;
                    }
                    $p = $potongan($t, $b);

                    return $persis ? Money::eq($p, self::tarif($t)) : ! Money::isNegative($p) && Money::lte($p, self::POTONGAN_MAKS);
                });
                if ($calon) {
                    $pasangan[$i] = $calon;
                    $terpakai[$calon->id] = true;
                }
            }
        }

        $hasil = [];
        foreach ($koran as $i => $b) {
            $t = $pasangan[$i] ?? null;
            $p = $t ? $potongan($t, $b) : null;
            $manual = ! $t && $semua->contains(fn ($s) => $s->ft_bank === null && $s->nomor_va === $b['va'] && ! Money::isNegative($potongan($s, $b))
                && Money::lte($potongan($s, $b), self::POTONGAN_MAKS) && ($cair[$s->id_settlement] ?? null)?->tanggal_cair->toDateString() === substr($b['waktu'], 0, 10));
            $status = match (true) {
                $t !== null => 'cocok',
                isset($sudahFt[$b['ft']]), $manual => 'sudah',
                isset($keluarga[$b['va']]) => 'periksa',
                default => 'asing',
            };
            $lain = $t !== null && self::tarif($t) !== null && ! Money::eq($p, self::tarif($t));
            $hasil[] = $b + ['status' => $status, 'id_transaksi' => $t?->id, 'order_id' => $t?->order_id, 'total' => $t ? (string) $t->total : null,
                'potongan' => $p, 'beda_potongan' => $lain, 'keluarga' => $keluarga[$b['va']] ?? $t?->wali?->nama];
        }

        return $hasil;
    }

    private static function tarif(TransaksiGateway $t): ?string
    {
        return TarifVaBsi::berlaku(TarifVaBsi::POTONGAN, $t->dibayar_pada);
    }
}
