<?php

namespace App\Services\Ppsb;

use App\Exceptions\AppException;
use App\Support\Audit\Jejak;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

/**
 * PPSB › Setting Awal › Berkas Pendaftaran (21 Des 2026): tiap jenis berkas Wajib / Opsional / Tidak diminta, terpisah
 * untuk santri baru dan santri pindahan (jalur bertanda `pindahan`). Yang WAJIB menghalangi "Siap Aktivasi" sampai
 * diterima staf; berkas pasca-lulus tetap baru dituntut setelah calon lulus. Dibaca lewat DokumenPolicy::aturan().
 */
class AturanBerkas
{
    /**
     * @param  array<string, array<string,string>>  $isian  [kelompok][jenis] => wajib|opsional|tidak
     * @return int jumlah sel yang berubah
     */
    public static function simpan(array $isian, int $idPengguna): int
    {
        $lama = DokumenPolicy::aturan();
        $berubah = [];
        foreach (array_keys(DokumenPolicy::KELOMPOK_SANTRI) as $k) {
            foreach (DokumenPolicy::jenisDiatur() as $jenis) {
                $baru = $isian[$k][$jenis] ?? $lama[$k][$jenis];
                if (! isset(DokumenPolicy::ATURAN[$baru])) {
                    throw new AppException(422, 'Pilihan aturan berkas tidak dikenal.');
                }
                if ($baru !== $lama[$k][$jenis]) {
                    $berubah[] = [$k, $jenis, $lama[$k][$jenis], $baru];
                }
            }
        }
        if ($berubah === []) {
            return 0;
        }

        DB::transaction(function () use ($berubah, $idPengguna) {
            foreach ($berubah as [$k, $jenis, , $baru]) {
                DB::table('aturan_berkas_pendaftaran')->updateOrInsert(['jenis' => $jenis, 'kelompok_santri' => $k],
                    ['aturan' => $baru, 'diubah_oleh' => $idPengguna, 'updated_at' => now()]);
            }
            Jejak::catat('ubah_aturan_berkas_pendaftaran', [
                'modul' => 'berkas-pendaftaran', 'id_pengguna' => $idPengguna,
                'detail' => collect($berubah)->map(fn ($b) => DokumenPolicy::LABEL_DOKUMEN[$b[1]].' ('.DokumenPolicy::KELOMPOK_SANTRI[$b[0]].'): '
                    .DokumenPolicy::ATURAN[$b[2]].' → '.DokumenPolicy::ATURAN[$b[3]])->implode('; '),
            ]);
        });
        Once::flush();

        return count($berubah);
    }
}
