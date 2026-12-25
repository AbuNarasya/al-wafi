<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Hari libur KARYAWAN — terpisah dari kalender libur santri. */
class HariLibur extends Model
{
    protected $table = 'hrd_hari_libur';

    protected $guarded = [];

    protected $casts = ['mulai' => 'date:Y-m-d', 'selesai' => 'date:Y-m-d'];
}
