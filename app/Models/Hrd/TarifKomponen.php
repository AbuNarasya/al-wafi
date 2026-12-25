<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nominal tabel komponen (per pendidikan / masa kerja / jabatan / tarif satuan), berlaku-mulai. Terenkripsi. */
class TarifKomponen extends Model
{
    protected $table = 'hrd_tarif_komponen';

    protected $guarded = [];

    protected $casts = ['nominal' => RahasiaHrd::class, 'berlaku_mulai' => 'date:Y-m-d'];

    public const UMUM = 'umum';

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }
}
