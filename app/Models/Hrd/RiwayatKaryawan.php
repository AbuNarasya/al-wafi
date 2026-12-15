<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jejak perubahan data pegawai per kolom (Fase 2). Kolom rahasia dicatat tanpa nilai (`rahasia` = true). */
class RiwayatKaryawan extends Model
{
    protected $table = 'hrd_riwayat_karyawan';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['dibuat_pada' => 'datetime', 'rahasia' => 'boolean'];

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
