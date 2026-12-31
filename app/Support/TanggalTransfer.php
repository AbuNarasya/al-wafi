<?php

namespace App\Support;

use App\Models\CompanySettings;
use Illuminate\Support\Carbon;

/**
 * Tanggal transfer yang diisi wali = tanggal jurnalnya kelak. Transfer dari SEBELUM pembukuan dimulai
 * (company_settings.periode_awal_pembukuan) dicatat pada hari pertama pembukuan, dan tanggal aslinya ditulis di catatan:
 * masa itu tak boleh punya jurnal (keputusan user 30 & 31 Des 2026), tetapi uangnya sungguh sudah masuk — jangan ditolak.
 */
final class TanggalTransfer
{
    /**
     * @param  array<string,mixed>  $data  berisi `tanggal`
     * @return array<string,mixed>  `tanggal` yang sudah disesuaikan + `catatan_tanggal` (null bila tak berubah)
     */
    public static function sesuaikan(array $data): array
    {
        $asli = Carbon::parse($data['tanggal'])->startOfDay();
        $awal = CompanySettings::query()->value('periode_awal_pembukuan');
        $awal = $awal ? Carbon::parse($awal)->startOfDay() : null;
        $ubah = $awal && now()->gte($awal) && $asli->lt($awal);

        return ['tanggal' => ($ubah ? $awal : $asli)->toDateString(),
            'catatan_tanggal' => $ubah ? 'Tanggal transfer sebenarnya '.$asli->format('d/m/Y').'.' : null] + $data;
    }
}
