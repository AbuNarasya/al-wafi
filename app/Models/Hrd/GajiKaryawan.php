<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nominal komponen TETAP per karyawan, berlaku mulai tanggal tertentu (HRD Fase 3). Nominal terenkripsi;
 * NULL = komponen dihentikan sejak tanggal itu. Diatur lewat App\Services\Hrd\GajiService.
 */
class GajiKaryawan extends Model
{
    protected $table = 'hrd_gaji_karyawan';

    protected $fillable = ['kode_karyawan', 'kode_komponen', 'berlaku_mulai', 'nominal', 'keterangan', 'dibuat_oleh'];

    protected $casts = ['nominal' => RahasiaHrd::class, 'berlaku_mulai' => 'date:Y-m-d'];

    public function komponen(): BelongsTo
    {
        return $this->belongsTo(KomponenGaji::class, 'kode_komponen', 'kode');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }
}
