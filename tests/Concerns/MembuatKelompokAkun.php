<?php

namespace Tests\Concerns;

use App\Models\KelompokAkunBarang;

/** Kelompok akun barang untuk mengisi formulir/impor barang. */
trait MembuatKelompokAkun
{
    /** @return string kode kelompok (dipakai ulang bila gabungan akunnya sama) */
    protected function kelompokAkun(string $persediaan, string $beban, string $selisih, bool $bawaan = false): string
    {
        $akun = ['kode_coa' => $persediaan, 'kode_coa_beban' => $beban, 'kode_coa_selisih' => $selisih];
        $n = KelompokAkunBarang::count() + 1;

        return KelompokAkunBarang::firstOrCreate($akun, ['kode' => 'UJI'.$n, 'nama' => "Kelompok Uji {$n}", 'bawaan' => $bawaan, 'status' => 'aktif'])->kode;
    }
}