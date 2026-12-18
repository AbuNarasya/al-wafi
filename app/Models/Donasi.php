<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu donasi wali dari portal (VA DOKU atau Dompet Wali). */
class Donasi extends Model
{
    protected $table = 'donasi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nominal' => 'decimal:2', 'tanggal' => 'date'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(ProgramDonasi::class, 'id_program');
    }

    public function wali(): BelongsTo
    {
        return $this->belongsTo(Wali::class, 'id_wali');
    }
}
