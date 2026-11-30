<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DokumenTitipanDetail extends Model
{
    protected $table = 'dokumen_titipan_detail';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kuantiti' => 'decimal:4', 'harga_titip' => 'decimal:2', 'nilai' => 'decimal:2'];
    }

    public function persediaan(): BelongsTo
    {
        return $this->belongsTo(Inventory::class, 'kode_persediaan', 'kode_persediaan');
    }
}
