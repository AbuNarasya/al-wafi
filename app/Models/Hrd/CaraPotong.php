<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Cicilan potong gaji untuk satu isian daycare / kelebihan laundry. Tak ada barisnya = dipotong sekaligus. */
class CaraPotong extends Model
{
    protected $table = 'hrd_cara_potong';

    protected $guarded = ['id'];

    protected $casts = ['mulai' => 'date:Y-m-d'];
}
