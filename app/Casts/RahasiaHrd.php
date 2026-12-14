<?php

namespace App\Casts;

use App\Services\Hrd\BrankasHrd;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Kolom RAHASIA HRD (gaji per orang, rekening, NPWP): dienkripsi kunci data brankas saat disimpan,
 * dibuka saat dibaca. Brankas terkunci → membaca/menulis melempar BrankasTerkunci (sengaja keras: lebih
 * baik halaman gagal daripada angka gaji diam-diam tampil kosong atau tersimpan tak terenkripsi).
 * Kolom database-nya bertipe TEXT; nilai dibaca kembali sebagai string.
 *
 *     protected $casts = ['gaji_pokok' => RahasiaHrd::class];
 */
class RahasiaHrd implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return BrankasHrd::dekripsi($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return BrankasHrd::enkripsi($value === null ? null : (string) $value);
    }
}
