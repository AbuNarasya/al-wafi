<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Token API (Bearer) untuk akun mitra yang masuk di FE Relax. Disimpan sebagai hash SHA-256. */
class RelaxToken extends Model
{
    protected $table = 'relax_token';

    protected $fillable = ['id_pengguna', 'nama_perangkat', 'token_hash', 'terakhir_dipakai'];

    protected function casts(): array
    {
        return ['terakhir_dipakai' => 'datetime'];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
