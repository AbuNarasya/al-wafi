<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu berkas mesin absensi yang sudah diimpor; tap-nya ikut terhapus bersamanya. */
class ImporAbsen extends Model
{
    protected $table = 'hrd_impor_absen';

    protected $guarded = ['id'];

    protected $casts = ['dari' => 'date:Y-m-d', 'sampai' => 'date:Y-m-d'];

    public function mesin(): BelongsTo
    {
        return $this->belongsTo(MesinAbsen::class, 'id_mesin');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }
}
