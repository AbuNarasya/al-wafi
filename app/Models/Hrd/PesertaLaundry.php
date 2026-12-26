<?php

namespace App\Models\Hrd;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Karyawan (mis. ustadz yang tinggal di asrama) yang memakai fasilitas laundry. */
class PesertaLaundry extends Model
{
    protected $table = 'hrd_peserta_laundry';

    protected $primaryKey = 'kode_karyawan';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['aktif' => 'boolean', 'tanpa_batas' => 'boolean', 'kuota_kg' => 'decimal:2'];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh', 'id_pengguna');
    }
}
