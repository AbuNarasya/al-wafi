<?php

namespace App\Services\Hrd;

use App\Models\Hrd\GajiKaryawan;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Karyawan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * GAJI TETAP PER KARYAWAN, BERLAKU-MULAI (HRD Fase 3). Semua nominal terenkripsi → setiap method di sini
 * butuh brankas terbuka (dipanggil dari rute ber-middleware brankas.hrd).
 *
 * Aturan:
 *  - Nilai yang berlaku pada tanggal T = baris terakhir per komponen dengan berlaku_mulai <= T.
 *  - Menetapkan gaji TIDAK menimpa riwayat: hanya komponen yang nilainya berbeda dari yang berlaku pada
 *    tanggal itu yang mendapat baris baru. Tanggal yang sama ditimpa (membetulkan salah ketik).
 *  - Nominal kosong pada komponen yang sebelumnya terisi = komponen DIHENTIKAN sejak tanggal itu.
 */
final class GajiService
{
    /**
     * @return array<string,array{nominal:string,sejak:CarbonInterface}> kode komponen => nilai berlaku (yang dihentikan tak ikut)
     */
    public static function berlaku(string $kodeKaryawan, ?CarbonInterface $tanggal = null): array
    {
        return self::berlakuBanyak([$kodeKaryawan], $tanggal)[$kodeKaryawan] ?? [];
    }

    /**
     * @param  list<string>  $kodeKaryawan
     * @return array<string,array<string,array{nominal:string,sejak:CarbonInterface}>>
     */
    public static function berlakuBanyak(array $kodeKaryawan, ?CarbonInterface $tanggal = null): array
    {
        $tanggal ??= now();
        $hasil = [];
        GajiKaryawan::whereIn('kode_karyawan', $kodeKaryawan)
            ->whereDate('berlaku_mulai', '<=', $tanggal->toDateString())
            ->orderBy('kode_karyawan')->orderBy('kode_komponen')->orderByDesc('berlaku_mulai')
            ->get()
            ->unique(fn ($r) => $r->kode_karyawan.'|'.$r->kode_komponen)
            ->each(function (GajiKaryawan $r) use (&$hasil) {
                if ($r->nominal !== null) {
                    $hasil[$r->kode_karyawan][$r->kode_komponen] = ['nominal' => $r->nominal, 'sejak' => $r->berlaku_mulai];
                }
            });

        return $hasil;
    }

    /**
     * Ketetapan per komponen yang berlaku pada tanggal itu, termasuk yang dihentikan & yang dikembalikan ke
     * otomatis. Komponen tanpa ketetapan (= ikut bawaan komponennya) tak ada di hasil.
     *
     * @return array<string,array{mode:string,nominal:?string,sejak:CarbonInterface}>
     */
    public static function ketetapan(string $kodeKaryawan, CarbonInterface $tanggal): array
    {
        return GajiKaryawan::where('kode_karyawan', $kodeKaryawan)->whereDate('berlaku_mulai', '<=', $tanggal->toDateString())
            ->orderBy('kode_komponen')->orderByDesc('berlaku_mulai')->get()->unique('kode_komponen')
            ->mapWithKeys(fn ($r) => [$r->kode_komponen => ['mode' => $r->mode, 'nominal' => $r->nominal, 'sejak' => $r->berlaku_mulai]])->all();
    }

    /**
     * Ringkasan nominal tetap: jumlah pendapatan, potongan, dan selisihnya (sebelum PPh 21 & BPJS).
     *
     * @param  array<string,array{nominal:string}|string>  $nilai
     * @param  Collection<string,KomponenGaji>  $komponen  dikunci kode
     * @return array{pendapatan:int,potongan:int,bersih:int}
     */
    public static function rekap(array $nilai, Collection $komponen): array
    {
        $r = ['pendapatan' => 0, 'potongan' => 0];
        foreach ($nilai as $kode => $v) {
            $jenis = $komponen[$kode]->jenis ?? null;
            if ($jenis) {
                $r[$jenis] += (int) (is_array($v) ? $v['nominal'] : $v);
            }
        }

        return $r + ['bersih' => $r['pendapatan'] - $r['potongan']];
    }

    /**
     * Tetapkan gaji karyawan mulai $tanggal. $nominal: kode komponen => angka rupiah utuh, atau null/''
     * (= tak diberikan). Komponen yang tak disebut di $nominal tak disentuh.
     *
     * $mode: kode => 'otomatis' | 'manual' (hanya komponen bercara hitung otomatis). Nominal kosong ber-mode manual
     * = komponen tak diberikan ke orang ini.
     *
     * @param  array<string,int|string|null>  $nominal
     * @param  array<string,string>  $mode
     * @return int jumlah komponen yang berubah
     */
    public static function tetapkan(Karyawan $k, string $tanggal, array $nominal, ?string $keterangan, ?User $oleh, array $mode = []): int
    {
        $tgl = Carbon::parse($tanggal)->startOfDay();
        $komponen = KomponenGaji::whereIn('kode', array_keys($nominal + $mode))->whereNotIn('cara_hitung', ['bulanan', 'absensi'])->get();

        return DB::transaction(function () use ($k, $tgl, $nominal, $keterangan, $oleh, $komponen, $mode) {
            $berlaku = self::ketetapan($k->kode, $tgl);
            $berubah = 0;
            foreach ($komponen as $c) {
                $kode = $c->kode;
                $modeBaru = $c->cara_hitung !== 'tetap' && ($mode[$kode] ?? 'manual') === 'otomatis' ? 'otomatis' : 'manual';
                $baru = $modeBaru === 'otomatis' ? null : self::normal($nominal[$kode] ?? null);
                $lama = $berlaku[$kode]['nominal'] ?? null;
                $modeLama = $berlaku[$kode]['mode'] ?? ($c->cara_hitung === 'tetap' ? 'manual' : $c->mode_bawaan);
                if ($baru === $lama && $modeBaru === $modeLama) {
                    continue;
                }
                $row = GajiKaryawan::firstOrNew(['kode_karyawan' => $k->kode, 'kode_komponen' => $kode, 'berlaku_mulai' => $tgl->toDateString()]);
                $row->fill(['mode' => $modeBaru, 'nominal' => $baru, 'keterangan' => $keterangan, 'dibuat_oleh' => $oleh?->id_pengguna])->save();
                RiwayatKaryawan::create([
                    'kode_karyawan' => $k->kode, 'id_pengguna' => $oleh?->id_pengguna, 'sumber' => 'gaji',
                    'kolom' => 'gaji:'.$kode, 'nilai_baru' => ($modeBaru === 'otomatis' ? 'otomatis, ' : '').'berlaku mulai '.$tgl->format('d/m/Y'),
                    'rahasia' => true, 'dibuat_pada' => now(),
                ]);
                $berubah++;
            }

            return $berubah;
        });
    }

    /** Angka rupiah utuh sebagai teks ("3500000"), atau null bila kosong. */
    public static function normal(int|string|null $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = preg_replace('/\D/', '', (string) $v);

        return $v === '' ? null : (string) (int) $v;
    }
}
