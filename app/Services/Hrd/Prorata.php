<?php

namespace App\Services\Hrd;

use App\Models\Hrd\HariLibur;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\PolaKerja;
use App\Models\Karyawan;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * PRORATA karyawan masuk / keluar di tengah bulan: hari aktif ÷ jumlah hari bulan itu. Dasarnya hari kerja
 * (pola kerja karyawan − hari libur karyawan) atau hari kalender — setelan bawaan, bisa berbeda per komponen.
 */
final class Prorata
{
    public const KUNCI = 'prorata_dasar';

    public static function dasarBawaan(): string
    {
        return PengaturanHrd::nilai(self::KUNCI) === 'kalender' ? 'kalender' : 'kerja';
    }

    /** @return array{dasar:string,aktif:int,total:int}|null null = bekerja sebulan penuh */
    public static function untuk(Karyawan $k, CarbonInterface $periode, ?string $dasar = null): ?array
    {
        $awal = $periode->copy()->startOfMonth()->startOfDay();
        $akhir = $periode->copy()->endOfMonth()->startOfDay();
        $dari = $k->tanggal_masuk ? Carbon::parse($k->tanggal_masuk)->startOfDay()->max($awal) : $awal;
        $sampai = $k->tanggal_keluar ? Carbon::parse($k->tanggal_keluar)->startOfDay()->min($akhir) : $akhir;
        if ($dari->equalTo($awal) && $sampai->equalTo($akhir)) {
            return null;
        }
        $dasar = $dasar ?: self::dasarBawaan();
        if ($dasar === 'kerja') {
            $total = self::hariKerja($k, $awal, $akhir);
            if ($total > 0) {
                return ['dasar' => 'kerja', 'aktif' => self::hariKerja($k, $dari, $sampai), 'total' => $total];
            }
            // Seluruh bulan libur: hari kerja tak bisa jadi pembagi → pakai hari kalender.
        }

        return ['dasar' => 'kalender', 'aktif' => $dari->gt($sampai) ? 0 : (int) $dari->diffInDays($sampai) + 1, 'total' => $akhir->day];
    }

    /** @param array{aktif:int,total:int} $p */
    public static function terapkan(int $nominal, array $p): int
    {
        return intdiv($nominal * $p['aktif'] * 2 + $p['total'], $p['total'] * 2);
    }

    public static function hariKerja(Karyawan $k, CarbonInterface $dari, CarbonInterface $sampai): int
    {
        $pola = ($k->id_pola_kerja ? PolaKerja::find($k->id_pola_kerja) : null) ?? PolaKerja::where('bawaan', true)->first();
        $hari = $pola?->hari ?? [1, 2, 3, 4, 5];
        $libur = HariLibur::whereDate('mulai', '<=', $sampai->toDateString())->whereDate('selesai', '>=', $dari->toDateString())->get();
        $n = 0;
        for ($t = $dari->copy(); $t->lte($sampai); $t->addDay()) {
            if (in_array($t->isoWeekday(), $hari, true) && ! $libur->contains(fn ($l) => $l->mulai->lte($t) && $l->selesai->gte($t))) {
                $n++;
            }
        }

        return $n;
    }
}
