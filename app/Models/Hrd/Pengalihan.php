<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tunjangan yang dialihkan ke karyawan lain, mis. guru pengganti. Diolah lewat App\Services\Hrd\PengalihanGaji. */
class Pengalihan extends Model
{
    protected $table = 'hrd_pengalihan';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date:Y-m-d', 'nominal' => RahasiaHrd::class];

    public function komponen(): BelongsTo
    {
        return $this->belongsTo(KomponenGaji::class, 'kode_komponen', 'kode');
    }

    public function asal(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'dari', 'kode');
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kepada', 'kode');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }

    public function scopeBulan(Builder $q, \Carbon\CarbonInterface $periode): Builder
    {
        return $q->whereBetween('tanggal', [$periode->copy()->startOfMonth()->toDateString(), $periode->copy()->endOfMonth()->toDateString()]);
    }
}
