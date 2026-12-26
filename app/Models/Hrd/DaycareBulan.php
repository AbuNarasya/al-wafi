<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bulan daycare yang sudah DIKUNCI petugas — adanya baris ini berarti terkunci. */
class DaycareBulan extends Model
{
    protected $table = 'hrd_daycare_bulan';

    protected $primaryKey = 'periode';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['dikunci_pada' => 'datetime'];

    public function pengunci(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikunci_oleh', 'id_pengguna');
    }
}
