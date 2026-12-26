<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ada barisnya = absensi bulan itu terkunci dan dibaca slip gaji. */
class AbsensiBulan extends Model
{
    protected $table = 'hrd_absensi_bulan';

    protected $primaryKey = 'periode';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['periode' => 'date:Y-m-d', 'mulai' => 'date:Y-m-d', 'selesai' => 'date:Y-m-d', 'batasi' => 'boolean', 'dikunci_pada' => 'datetime'];

    public function pengunci(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikunci_oleh', 'id_pengguna');
    }
}
