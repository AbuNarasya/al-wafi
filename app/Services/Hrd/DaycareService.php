<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\Daycare;
use App\Models\Hrd\DaycareBulan;
use App\Models\Hrd\PaketGaji;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Isian daycare per bulan oleh petugas (tanpa brankas; petugas tak pernah melihat gaji). Bulan dikunci → masuk potongan gaji. */
final class DaycareService
{
    public static function terkunci(CarbonInterface $periode): bool
    {
        return DaycareBulan::whereKey($periode->toDateString())->exists();
    }

    /** @param array{kode_karyawan:string,nama_anak:string,hari:?string,nominal:int,catatan:?string} $d */
    public static function tambah(CarbonInterface $periode, array $d, User $oleh): Daycare
    {
        return self::dalamBulan($periode, function () use ($periode, $d, $oleh) {
            $kembar = Daycare::whereDate('periode', $periode->toDateString())->where('kode_karyawan', $d['kode_karyawan'])
                ->whereRaw('lower(nama_anak) = lower(?)', [$d['nama_anak']])->exists();
            if ($kembar) {
                throw new AppException(422, $d['nama_anak'].' sudah dicatat bulan ini. Hapus dulu bila ingin menggantinya.');
            }

            return Daycare::create(['periode' => $periode->toDateString(), 'dibuat_oleh' => $oleh->id_pengguna] + $d);
        });
    }

    public static function hapus(Daycare $d): void
    {
        self::dalamBulan($d->periode, fn () => $d->delete());
    }

    public static function kunci(CarbonInterface $periode, User $oleh): void
    {
        self::dalamBulan($periode, function () use ($periode, $oleh) {
            if (! Daycare::whereDate('periode', $periode->toDateString())->exists()) {
                throw new AppException(422, 'Belum ada isian daycare bulan ini.');
            }
            DaycareBulan::create(['periode' => $periode->toDateString(), 'dikunci_oleh' => $oleh->id_pengguna, 'dikunci_pada' => now()]);
        });
    }

    /** Buka kunci hanya selama belum ada yang masuk paket gaji yang diajukan atau disetujui. */
    public static function buka(CarbonInterface $periode): void
    {
        DB::transaction(function () use ($periode) {
            self::gembok($periode);
            if (PotonganTerhubung::terpakai('daycare', Daycare::whereDate('periode', $periode->toDateString())->pluck('id')->all())) {
                throw new AppException(422, 'Daycare '.PaketGaji::namaBulan($periode).' sudah masuk paket gaji yang diajukan atau disetujui, jadi tidak bisa dibuka lagi.');
            }
            DaycareBulan::whereKey($periode->toDateString())->delete();
        });
    }

    private static function dalamBulan(CarbonInterface $periode, callable $f): mixed
    {
        return DB::transaction(function () use ($periode, $f) {
            self::gembok($periode);
            if (self::terkunci($periode)) {
                throw new AppException(422, 'Daycare '.PaketGaji::namaBulan($periode).' sudah dikunci.');
            }

            return $f();
        });
    }

    private static function gembok(CarbonInterface $periode): void
    {
        DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('daycare:'.$periode->format('Y-m'))]);
    }
}
