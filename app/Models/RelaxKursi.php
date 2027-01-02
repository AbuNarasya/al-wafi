<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kursi pijat milik mitra penyedia jasa Relax. */
class RelaxKursi extends Model
{
    protected $table = 'relax_kursi';

    protected $fillable = ['id_mitra', 'nama', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_mitra');
    }
}
