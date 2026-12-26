<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Hari kerja dalam sepekan. Karyawan tanpa pola memakai pola bertanda bawaan. */
class PolaKerja extends Model
{
    protected $table = 'hrd_pola_kerja';

    protected $guarded = [];

    protected $casts = ['hari' => 'array', 'jam' => 'array', 'bawaan' => 'boolean'];

    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Ahad'];
}
