<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Paket gaji satu bulan (HRD Fase 6). Diolah lewat App\Services\Hrd\Penggajian.
 */
class PaketGaji extends Model
{
    protected $table = 'hrd_paket_gaji';

    public const STATUS = ['draf' => 'Draf', 'diajukan' => 'Diajukan', 'disetujui' => 'Disetujui', 'dibayar' => 'Dibayar'];

    protected $fillable = ['periode', 'status', 'catatan', 'dibuat_oleh', 'dihitung_pada'];

    protected $casts = ['periode' => 'date:Y-m-d', 'dihitung_pada' => 'datetime'];

    public function slip(): HasMany
    {
        return $this->hasMany(SlipGaji::class, 'id_paket');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }

    public function namaPeriode(): string
    {
        return \App\Http\Controllers\Hrd\SimulasiPph21Controller::BULAN[$this->periode->month].' '.$this->periode->year;
    }

    public function draf(): bool
    {
        return $this->status === 'draf';
    }
}
