<?php

namespace App\Services\PortalWali;

use App\Models\Jenjang;
use App\Models\Santri;
use App\Models\Wali;
use App\Services\Modules\TagihanLaundryService;
use Illuminate\Support\Collection;

/**
 * MENU ASRAMA HANYA UNTUK ANAK BERASRAMA (keputusan user 17 Des 2026).
 *
 * Anak di jenjang yang tidak berasrama (master Jenjang, kolom `berasrama`; mis. SDTQ) tidak ditawari menu asrama
 * di portal wali. Menu tampil bila keluarga punya MINIMAL SATU anak aktif yang memenuhi; di dalam halamannya,
 * pilihan anak hanya memuat anak yang memenuhi — id anak lain dari alamat tak bisa memilih mereka.
 * Laundry juga mengikuti pengaturan "jenjang tanpa laundry" (TagihanLaundryService::jenjangTanpaLaundry).
 * Absensi tetap untuk semua anak; hanya tab Asrama-nya yang mengikuti aturan ini (PortalAkademikController).
 */
final class AnakBerasrama
{
    /** Kunci menu (MenuPortal::KATALOG) yang hanya untuk anak berasrama. */
    public const MENU = ['kehadiran', 'penilaian_asrama', 'perizinan', 'perizinan_rutin', 'kegiatan', 'laundry'];

    /** @return list<string> kode jenjang yang tidak boleh memakai menu ini */
    public static function jenjangDikecualikan(string $menu): array
    {
        return array_values(array_unique(array_merge(
            Jenjang::kodeTanpaAsrama(),
            $menu === 'laundry' ? (new TagihanLaundryService)->jenjangTanpaLaundry() : [],
        )));
    }

    /** Jenjang kosong dianggap berasrama (data lama tanpa jenjang tidak tiba-tiba kehilangan menu). */
    public static function boleh(Santri $s, string $menu, ?array $kecuali = null): bool
    {
        $kecuali ??= self::jenjangDikecualikan($menu);

        return $s->kode_jenjang === null || ! in_array($s->kode_jenjang, $kecuali, true);
    }

    /**
     * @template T of Collection
     *
     * @param  T  $anak  harus memuat kolom kode_jenjang
     * @return T
     */
    public static function saring(Collection $anak, string $menu): Collection
    {
        $kecuali = self::jenjangDikecualikan($menu);

        return $anak->filter(fn (Santri $s) => self::boleh($s, $menu, $kecuali))->values();
    }

    /** @return list<string> menu asrama yang punya minimal satu anak aktif yang memenuhi di keluarga ini */
    public static function menuUntuk(Wali $wali): array
    {
        $anak = Santri::where('id_wali', $wali->id)->where('status', 'aktif')->get(['id', 'kode_jenjang']);
        $tanpaAsrama = Jenjang::kodeTanpaAsrama();
        $tanpaLaundry = array_merge($tanpaAsrama, (new TagihanLaundryService)->jenjangTanpaLaundry());

        return array_values(array_filter(self::MENU, fn ($m) => $anak->contains(
            fn (Santri $s) => self::boleh($s, $m, $m === 'laundry' ? $tanpaLaundry : $tanpaAsrama))));
    }
}
