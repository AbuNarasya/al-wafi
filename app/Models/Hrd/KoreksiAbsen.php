<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Koreksi satu hari oleh petugas absensi — menang atas tap mesin & izin. */
class KoreksiAbsen extends Model
{
    protected $table = 'hrd_koreksi_absen';

    protected $guarded = ['id'];

    protected $casts = ['tanggal' => 'date:Y-m-d'];

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }
}
