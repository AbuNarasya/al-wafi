<?php

namespace App\Models\Hrd;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Biaya daycare satu anak karyawan pada satu bulan, diisi petugas daycare. Baru dipotong sesudah bulannya dikunci. */
class Daycare extends Model
{
    protected $table = 'hrd_daycare';

    protected $guarded = ['id'];

    protected $casts = ['periode' => 'date:Y-m-d', 'nominal' => 'decimal:2', 'hari' => 'decimal:1'];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }
}
