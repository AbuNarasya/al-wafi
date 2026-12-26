<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Mesin absensi beserta susunan kolom berkasnya (`peta`, lihat ImporAbsensi). */
class MesinAbsen extends Model
{
    protected $table = 'hrd_mesin_absen';

    protected $guarded = ['id'];

    protected $casts = ['peta' => 'array'];

    public function nomor(): HasMany
    {
        return $this->hasMany(NomorAbsen::class, 'id_mesin');
    }
}
