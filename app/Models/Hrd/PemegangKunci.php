<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemegang kunci brankas HRD: anggota HRD, atau izin pemeliharaan IT yang berwaktu.
 * `menunggu` = sudah menyetel sandi, menunggu disegelkan kunci data oleh anggota aktif.
 */
class PemegangKunci extends Model
{
    protected $table = 'hrd_pemegang_kunci';

    protected $guarded = [];

    protected $hidden = ['kunci_publik', 'rahasia_terbungkus', 'garam', 'kunci_data_tersegel'];

    protected $casts = [
        'berlaku_sampai' => 'datetime',
        'diputus_pada' => 'datetime',
    ];

    public const STATUS = [
        'menunggu' => 'Menunggu persetujuan',
        'aktif' => 'Aktif',
        'ditolak' => 'Ditolak',
        'dicabut' => 'Dicabut',
        'berakhir' => 'Berakhir',
    ];

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh', 'id_pengguna');
    }

    public function kedaluwarsa(): bool
    {
        return $this->jenis === 'pemeliharaan' && $this->berlaku_sampai !== null && $this->berlaku_sampai->isPast();
    }
}
