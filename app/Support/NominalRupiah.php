<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nominal dari formulir wali: rupiah bulat, paling banyak 12 angka. Aturan `numeric` saja meloloskan "1e3" (bcadd menolaknya
 * dengan galat 500) dan pecahan rupiah. "50000.00" tetap diterima — sebagian isian tersembunyi berbentuk begitu.
 */
final class NominalRupiah implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_scalar($value) || ! preg_match('/^\d{1,12}(\.0{1,2})?$/D', (string) $value)) {
            $fail(__('Nominal harus berupa rupiah bulat.'));
        }
    }
}
