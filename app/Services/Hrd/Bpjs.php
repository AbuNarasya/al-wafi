<?php

namespace App\Services\Hrd;

use App\Models\Hrd\AturanBpjs;
use App\Models\Hrd\KepesertaanBpjs;
use App\Models\Karyawan;
use Carbon\CarbonInterface;

/**
 * IURAN BPJS (HRD Fase 5). Per program: dasar = min(dasar upah, batas atas upah program) × tarif bagian
 * yayasan & bagian pegawai, dibulatkan ke bawah ke rupiah. Program yang tak diikuti / belum punya aturan
 * pada tanggal itu = nol (yang belum punya aturan dilaporkan di `tanpa_aturan`).
 *
 * Dasar upah = dasar upah pengganti di kepesertaan bila diisi, selain itu jumlah komponen gaji yang
 * bertanda "Dasar BPJS" yang berlaku pada tanggal itu, dihitung bulan penuh (tanpa prorata & isian satu bulan). Butuh brankas terbuka (angka gaji).
 */
final class Bpjs
{
    /** @return array<string,AturanBpjs> program => aturan yang berlaku pada tanggal itu */
    public static function aturan(CarbonInterface $tanggal): array
    {
        return AturanBpjs::whereDate('berlaku_mulai', '<=', $tanggal->toDateString())
            ->orderBy('program')->orderByDesc('berlaku_mulai')->get()
            ->unique('program')->keyBy('program')->all();
    }

    /** @return array<string,bool> */
    public static function ikut(?KepesertaanBpjs $kp): array
    {
        $semua = array_fill_keys(array_keys(AturanBpjs::PROGRAM), true);

        return $kp ? $kp->ikut() : $semua;
    }

    /** Dasar upah BPJS seorang karyawan pada tanggal itu. */
    public static function dasarUpah(string $kodeKaryawan, CarbonInterface $tanggal, ?KepesertaanBpjs $kp = null, ?HitungKomponen $h = null): int
    {
        if ($kp && $kp->dasar_upah !== null && $kp->dasar_upah !== '') {
            return (int) $kp->dasar_upah;
        }
        return ($h ?? new HitungKomponen)->dasarBpjs(Karyawan::findOrFail($kodeKaryawan), $tanggal);
    }

    /**
     * @param  array<string,bool>  $ikut
     * @param  array<string,AturanBpjs>  $aturan
     * @return array{program:array<string,array{dasar:int,yayasan:int,pegawai:int,tarif_yayasan:string,tarif_pegawai:string,batas:?int}>,
     *   tanpa_aturan:list<string>,premi_bruto:int,pengurang_neto:int,potongan_gaji:int,beban_yayasan:int}
     */
    public static function hitung(int $dasarUpah, array $ikut, array $aturan): array
    {
        $hasil = ['program' => [], 'tanpa_aturan' => [], 'premi_bruto' => 0, 'pengurang_neto' => 0, 'potongan_gaji' => 0, 'beban_yayasan' => 0];
        foreach (array_keys(AturanBpjs::PROGRAM) as $p) {
            if (! ($ikut[$p] ?? false)) {
                continue;
            }
            $a = $aturan[$p] ?? null;
            if (! $a) {
                $hasil['tanpa_aturan'][] = $p;

                continue;
            }
            $dasar = $a->batas_upah === null ? $dasarUpah : min($dasarUpah, $a->batas_upah);
            $r = [
                'dasar' => $dasar,
                'yayasan' => Pph21::persenDari($dasar, (string) $a->tarif_yayasan),
                'pegawai' => Pph21::persenDari($dasar, (string) $a->tarif_pegawai),
                'tarif_yayasan' => self::persen($a->tarif_yayasan),
                'tarif_pegawai' => self::persen($a->tarif_pegawai),
                'batas' => $a->batas_upah,
            ];
            $hasil['program'][$p] = $r;
            $hasil['potongan_gaji'] += $r['pegawai'];
            $hasil['beban_yayasan'] += $r['yayasan'];
            if (in_array($p, AturanBpjs::MENAMBAH_BRUTO, true)) {
                $hasil['premi_bruto'] += $r['yayasan'];
            }
            if (in_array($p, AturanBpjs::PENGURANG_NETO, true)) {
                $hasil['pengurang_neto'] += $r['pegawai'];
            }
        }

        return $hasil;
    }

    /** Hitung untuk seorang karyawan pada tanggal itu (memuat kepesertaan, dasar upah, aturan). */
    public static function untuk(string $kodeKaryawan, CarbonInterface $tanggal, ?HitungKomponen $h = null, ?CarbonInterface $tanggalDasar = null): array
    {
        $kp = KepesertaanBpjs::find($kodeKaryawan);
        $dasar = self::dasarUpah($kodeKaryawan, $tanggalDasar ?? $tanggal, $kp, $h);

        return ['dasar_upah' => $dasar, 'pengganti' => $kp?->dasar_upah !== null && $kp?->dasar_upah !== '']
            + self::hitung($dasar, self::ikut($kp), self::aturan($tanggal));
    }

    /**
     * Timpa hasil hitung dengan nominal ketikan HRD untuk satu bulan. Program yang tak disebut tetap otomatis;
     * program yang tak diikuti pun bisa diisi. Angka otomatisnya disimpan sebagai pembanding.
     *
     * @param  array<string,array{yayasan:int,pegawai:int}>  $manual
     */
    public static function timpa(array $hasil, array $manual): array
    {
        foreach (array_intersect_key($manual, AturanBpjs::PROGRAM) as $p => $m) {
            $r = $hasil['program'][$p] ?? ['dasar' => $hasil['dasar_upah'] ?? 0, 'yayasan' => 0, 'pegawai' => 0, 'tarif_yayasan' => '0', 'tarif_pegawai' => '0', 'batas' => null];
            $hasil['program'][$p] = ['yayasan' => (int) $m['yayasan'], 'pegawai' => (int) $m['pegawai'], 'manual' => true,
                'otomatis' => ['yayasan' => $r['yayasan'], 'pegawai' => $r['pegawai']]] + $r;
            $hasil['tanpa_aturan'] = array_values(array_diff($hasil['tanpa_aturan'], [$p]));
        }
        $jumlah = fn (string $sisi, ?array $hanya = null) => array_sum(array_column($hanya === null ? $hasil['program']
            : array_intersect_key($hasil['program'], array_flip($hanya)), $sisi));

        return ['potongan_gaji' => $jumlah('pegawai'), 'beban_yayasan' => $jumlah('yayasan'),
            'premi_bruto' => $jumlah('yayasan', AturanBpjs::MENAMBAH_BRUTO), 'pengurang_neto' => $jumlah('pegawai', AturanBpjs::PENGURANG_NETO)] + $hasil;
    }

    /** "4.00" → "4", "0.24" → "0.24", "3.70" → "3.7". */
    public static function persen(string|float $v): string
    {
        $s = rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        return $s === '' ? '0' : $s;
    }
}
