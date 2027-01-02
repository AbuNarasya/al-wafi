<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paket layanan Relax milik satu mitra penyedia jasa (kursi pijat). */
class RelaxLayanan extends Model
{
    protected $table = 'relax_layanan';

    protected $fillable = ['id_mitra', 'nama', 'durasi_menit', 'harga', 'aktif'];

    protected function casts(): array
    {
        return ['durasi_menit' => 'integer', 'harga' => 'decimal:2', 'aktif' => 'boolean'];
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_mitra');
    }
}
