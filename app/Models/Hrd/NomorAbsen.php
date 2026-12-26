<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Nomor seorang karyawan di sebuah mesin. `kode_karyawan` kosong = nomor yang sengaja diabaikan. */
class NomorAbsen extends Model
{
    protected $table = 'hrd_nomor_absen';

    protected $guarded = ['id'];
}
