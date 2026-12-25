<?php

namespace App\Models\Hrd;

use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jabatan yang dipangku karyawan, bermasa berlaku; boleh rangkap jabatan yang BERBEDA. */
class JabatanKaryawan extends Model
{
    protected $table = 'hrd_jabatan_karyawan';

    protected $guarded = [];

    protected $casts = ['mulai' => 'date:Y-m-d', 'selesai' => 'date:Y-m-d'];

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'id_jabatan');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function scopeBerlaku(Builder $q, string $tanggal): Builder
    {
        return $q->whereDate('mulai', '<=', $tanggal)
            ->where(fn ($w) => $w->whereNull('selesai')->orWhereDate('selesai', '>=', $tanggal));
    }
}
