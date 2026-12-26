<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Perjalanan tahap seorang pelamar. Pelaku kosong = pelamar sendiri lewat formulir. */
class PelamarRiwayat extends Model
{
    protected $table = 'hrd_pelamar_riwayat';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['dibuat_pada' => 'datetime'];

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
