<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stok satu obat di satu klinik (ikhwan/akhwat) — hanya diubah lewat PersediaanObatService. */
class StokObatKlinik extends Model
{
    protected $table = 'stok_obat_klinik';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stok' => 'integer', 'stok_minimal' => 'integer'];
    }

    public function obat(): BelongsTo
    {
        return $this->belongsTo(ObatKlinik::class, 'id_obat');
    }

    public function menipis(): bool
    {
        return $this->stok_minimal > 0 && $this->stok <= $this->stok_minimal;
    }
}
