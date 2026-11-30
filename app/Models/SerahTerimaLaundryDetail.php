<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerahTerimaLaundryDetail extends Model
{
    protected $table = 'laundry_serah_terima_detail';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['diterima' => 'boolean'];
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class, 'id_laundry');
    }

    public function serahTerima(): BelongsTo
    {
        return $this->belongsTo(SerahTerimaLaundry::class, 'id_serah_terima');
    }
}
