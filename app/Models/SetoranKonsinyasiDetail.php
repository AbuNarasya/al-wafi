<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SetoranKonsinyasiDetail extends Model
{
    protected $table = 'setoran_konsinyasi_detail';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kuantiti' => 'decimal:4', 'nilai' => 'decimal:2'];
    }

    public function persediaan(): BelongsTo
    {
        return $this->belongsTo(Inventory::class, 'kode_persediaan', 'kode_persediaan');
    }
}
