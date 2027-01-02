<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Perangkat kiosk Relax yang dipasangkan ke satu mitra penyedia jasa. */
class RelaxPerangkat extends Model
{
    protected $table = 'relax_perangkat';

    protected $fillable = ['id_mitra', 'nama', 'kode_pasang', 'kode_kedaluwarsa', 'token_hash', 'terakhir_dipakai', 'dibuat_oleh'];

    protected $hidden = ['token_hash', 'kode_pasang'];

    protected function casts(): array
    {
        return ['kode_kedaluwarsa' => 'datetime', 'terakhir_dipakai' => 'datetime'];
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_mitra');
    }

    public function terpasang(): bool
    {
        return $this->token_hash !== null;
    }
}
