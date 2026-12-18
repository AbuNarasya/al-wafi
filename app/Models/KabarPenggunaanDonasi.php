<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Rincian penggunaan dana program donasi, ditulis staf untuk dibaca wali. */
class KabarPenggunaanDonasi extends Model
{
    protected $table = 'kabar_penggunaan_donasi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nominal' => 'decimal:2', 'tanggal' => 'date'];
    }
}
