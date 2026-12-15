<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\AturanPph21;
use Carbon\CarbonInterface;

/**
 * MESIN HITUNG PPh 21 PEGAWAI TETAP (HRD Fase 4) — murni hitungan, tanpa menyentuh database selain
 * membaca aturan. Patokan uji: contoh Tuan A & Tuan B di Lampiran PMK 168/2023 (lihat Pph21Test).
 *
 *  - Masa pajak selain masa terakhir: PPh = penghasilan bruto sebulan × tarif efektif bulanan (TER)
 *    kategori A/B/C menurut status PTKP awal tahun (PP 58/2023 Pasal 2).
 *  - Masa pajak terakhir (Desember, atau bulan berhenti bekerja): hitung setahun —
 *    bruto setahun − biaya jabatan (5%, maks Rp500 rb × jumlah bulan bekerja) − iuran pensiun/JHT yang
 *    dibayar pegawai − zakat lewat pemberi kerja = neto; − PTKP = PKP (dibulatkan ke bawah ribuan);
 *    × lapisan Pasal 17 = PPh setahun; − PPh masa-masa sebelumnya = PPh masa terakhir. Hasil negatif =
 *    LEBIH DIPOTONG, dikembalikan ke pegawai.
 *
 * Semua angka rupiah utuh (int). Persen disimpan sebagai teks ("0.25") dan dihitung dalam satuan
 * seperseratus persen supaya tak ada pembulatan float.
 */
final class Pph21
{
    /** PP 58/2023 Pasal 2 ayat (4). */
    public const KATEGORI = [
        'TK/0' => 'A', 'TK/1' => 'A', 'K/0' => 'A',
        'TK/2' => 'B', 'TK/3' => 'B', 'K/1' => 'B', 'K/2' => 'B',
        'K/3' => 'C',
    ];

    public static function aturan(CarbonInterface $tanggal): AturanPph21
    {
        return AturanPph21::pada($tanggal)
            ?? throw new AppException(422, 'Belum ada aturan PPh 21 yang berlaku pada '.$tanggal->format('d/m/Y').'. Isi dulu di Aturan Pajak.');
    }

    public static function kategori(string $statusPtkp): string
    {
        return self::KATEGORI[$statusPtkp] ?? throw new AppException(422, "Status PTKP \"{$statusPtkp}\" tidak dikenal.");
    }

    public static function ptkp(string $statusPtkp, AturanPph21 $a): int
    {
        self::kategori($statusPtkp); // validasi
        [$kawin, $tanggungan] = explode('/', $statusPtkp);

        return $a->ptkp_dasar
            + ($kawin === 'K' ? $a->ptkp_kawin : 0)
            + min((int) $tanggungan, $a->maks_tanggungan) * $a->ptkp_tanggungan;
    }

    /** Tarif dari tabel bertingkat "sampai dengan": baris pertama dengan nilai <= batas_atas (null = tanpa batas). */
    public static function cariTarif(int $nilai, array $tabel): string
    {
        foreach ($tabel as [$batas, $tarif]) {
            if ($batas === null || $nilai <= $batas) {
                return (string) $tarif;
            }
        }

        throw new AppException(422, 'Tabel tarif tidak berujung "tanpa batas".');
    }

    /** @return array{kategori:string,tarif:string,pph:int} */
    public static function bulanan(int $bruto, string $statusPtkp, AturanPph21 $a): array
    {
        $kategori = self::kategori($statusPtkp);
        $tarif = self::cariTarif($bruto, $a->ter[$kategori] ?? []);

        return ['kategori' => $kategori, 'tarif' => $tarif, 'pph' => self::persenDari($bruto, $tarif)];
    }

    /** @return array{lapisan:list<array{dasar:int,tarif:string,pajak:int}>,total:int} */
    public static function pasal17(int $pkp, AturanPph21 $a): array
    {
        $lapisan = [];
        $bawah = 0;
        foreach ($a->lapisan_pasal17 as [$batas, $tarif]) {
            if ($pkp <= $bawah) {
                break;
            }
            $dasar = ($batas === null ? $pkp : min($pkp, $batas)) - $bawah;
            $lapisan[] = ['dasar' => $dasar, 'tarif' => (string) $tarif, 'pajak' => self::persenDari($dasar, (string) $tarif)];
            if ($batas === null) {
                break;
            }
            $bawah = $batas;
        }

        return ['lapisan' => $lapisan, 'total' => array_sum(array_column($lapisan, 'pajak'))];
    }

    /**
     * Hitung PPh 21 setahun (atau sebagian tahun) seorang pegawai tetap.
     *
     * @param  array<int,int>  $brutoPerBulan  nomor bulan (1–12) => penghasilan bruto bulan itu, hanya bulan bekerja, berurutan
     * @param  bool  $masaTerakhir  bulan terakhir di $brutoPerBulan adalah masa pajak terakhir (Desember / berhenti)
     * @param  int  $iuranPensiun  iuran pensiun / JHT / JP yang dibayar PEGAWAI, jumlah setahun
     * @param  int  $zakat  zakat / sumbangan keagamaan wajib lewat pemberi kerja, jumlah setahun
     * @return array{bulanan:array<int,array{bruto:int,kategori:string,tarif:string,pph:int}>,akhir:?array<string,mixed>,total_pph:int}
     */
    public static function setahun(array $brutoPerBulan, string $statusPtkp, AturanPph21 $a, bool $masaTerakhir = true,
        int $iuranPensiun = 0, int $zakat = 0): array
    {
        ksort($brutoPerBulan);
        $bulanAkhir = $masaTerakhir ? array_key_last($brutoPerBulan) : null;
        $bulanan = [];
        foreach ($brutoPerBulan as $bulan => $bruto) {
            if ($bulan !== $bulanAkhir) {
                $bulanan[$bulan] = ['bruto' => $bruto] + self::bulanan($bruto, $statusPtkp, $a);
            }
        }
        $sebelumnya = array_sum(array_column($bulanan, 'pph'));
        if ($bulanAkhir === null) {
            return ['bulanan' => $bulanan, 'akhir' => null, 'total_pph' => $sebelumnya];
        }

        $akhir = ['bulan' => $bulanAkhir, 'bruto' => $brutoPerBulan[$bulanAkhir]]
            + self::masaTerakhir(array_sum($brutoPerBulan), count($brutoPerBulan), $statusPtkp, $a, $iuranPensiun, $zakat, $sebelumnya);

        return ['bulanan' => $bulanan, 'akhir' => $akhir, 'total_pph' => $akhir['pph_setahun']];
    }

    /**
     * Hitungan masa pajak terakhir dari angka setahun yang sudah dijumlah — dipakai penggajian, di mana
     * PPh masa-masa sebelumnya adalah yang BENAR-BENAR dipotong (slip lama / saldo awal), bukan hitung ulang.
     *
     * @return array<string,mixed>
     */
    public static function masaTerakhir(int $brutoSetahun, int $jumlahBulan, string $statusPtkp, AturanPph21 $a,
        int $iuranPensiun, int $zakat, int $sebelumnya): array
    {
        $biayaJabatan = min(self::persenDari($brutoSetahun, (string) $a->biaya_jabatan_persen), $a->biaya_jabatan_maks_bulan * $jumlahBulan);
        $neto = $brutoSetahun - $biayaJabatan - $iuranPensiun - $zakat;
        $ptkp = self::ptkp($statusPtkp, $a);
        $pkp = intdiv(max(0, $neto - $ptkp), 1000) * 1000;
        $p17 = self::pasal17($pkp, $a);

        return [
            'jumlah_bulan' => $jumlahBulan,
            'bruto_setahun' => $brutoSetahun,
            'biaya_jabatan' => $biayaJabatan,
            'biaya_jabatan_maks' => $a->biaya_jabatan_maks_bulan * $jumlahBulan,
            'iuran_pensiun' => $iuranPensiun,
            'zakat' => $zakat,
            'neto' => $neto,
            'ptkp' => $ptkp,
            'pkp' => $pkp,
            'lapisan' => $p17['lapisan'],
            'pph_setahun' => $p17['total'],
            'pph_sebelumnya' => $sebelumnya,
            'pph_akhir' => $p17['total'] - $sebelumnya,
        ];
    }

    /** $nilai × $persen% dibulatkan ke bawah ke rupiah utuh, tanpa float. */
    public static function persenDari(int $nilai, string $persen): int
    {
        return intdiv($nilai * self::seperseratus($persen), 10000);
    }

    /** "0.25" → 25, "5" → 500, "12,5" → 1250. Maksimal dua angka di belakang koma. */
    public static function seperseratus(string $persen): int
    {
        $persen = str_replace(',', '.', trim($persen));
        if (! preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $persen, $m)) {
            throw new AppException(422, "Tarif \"{$persen}\" bukan persen yang sah (maks. dua angka desimal).");
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
