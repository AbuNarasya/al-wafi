<?php

namespace App\Models\Hrd;

use App\Models\Bagian;
use App\Models\BusinessUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lowongan kerja (tahap F). Seleksi tetap berjalan sesudah batas lamaran lewat; `ditutup` = selesai seluruhnya. */
class Lowongan extends Model
{
    protected $table = 'hrd_lowongan';

    protected $guarded = [];

    protected $casts = ['batas_lamaran' => 'date:Y-m-d', 'formulir_publik' => 'boolean', 'kebutuhan' => 'integer',
        'simpan_bulan' => 'integer', 'diajukan_pada' => 'datetime', 'diputus_pada' => 'datetime'];

    public const STATUS = ['draf' => 'Draf', 'diajukan' => 'Menunggu persetujuan', 'dibuka' => 'Dibuka', 'ditutup' => 'Ditutup'];

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'id_jabatan');
    }

    public function bagian(): BelongsTo
    {
        return $this->belongsTo(Bagian::class, 'kode_bagian', 'kode_bagian');
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'kode_unit', 'kode_unit');
    }

    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh', 'id_pengguna');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh', 'id_pengguna');
    }

    public function penilai(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'hrd_lowongan_penilai', 'id_lowongan', 'id_pengguna', 'id', 'id_pengguna');
    }

    public function pelamar(): HasMany
    {
        return $this->hasMany(Pelamar::class, 'id_lowongan');
    }

    /** Formulir publiknya masih menerima lamaran hari ini. */
    public function scopeSedangMenerima(Builder $q): Builder
    {
        return $q->where('status', 'dibuka')->where('formulir_publik', true)->whereDate('batas_lamaran', '>=', today()->toDateString());
    }

    public function menerima(): bool
    {
        return $this->status === 'dibuka' && $this->formulir_publik && $this->batas_lamaran->format('Y-m-d') >= today()->toDateString();
    }
}
