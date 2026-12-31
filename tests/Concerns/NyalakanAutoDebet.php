<?php

namespace Tests\Concerns;

use App\Models\CompanySettings;

/** Saklar umum auto-debet bawaannya MATI (31 Des 2026) — test yang menguji pemotongannya menyalakannya dulu. */
trait NyalakanAutoDebet
{
    protected function nyalakanAutoDebet(bool $aktif = true): void
    {
        $s = CompanySettings::find(1) ?? new CompanySettings(['id' => 1, 'nama_perusahaan' => 'Uji', 'periode_awal_pembukuan' => '2026-01-01']);
        $s->fill(['auto_debet_aktif' => $aktif])->save();
    }
}
