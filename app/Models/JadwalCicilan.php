<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu termin cicilan sebuah kewajiban (Register Kewajiban). Nominal = pokok + margin. */
class JadwalCicilan extends Model
{
    protected $table = 'jadwal_cicilan';

    protected $fillable = ['id_bank_loan', 'termin_ke', 'jatuh_tempo', 'pokok', 'margin'];

    protected function casts(): array
    {
        return [
            'termin_ke' => 'integer',
            'jatuh_tempo' => 'date',
            'pokok' => 'decimal:2',
            'margin' => 'decimal:2',
        ];
    }

    public function nominal(): string
    {
        return Money::add($this->pokok, $this->margin);
    }

    public function kewajiban(): BelongsTo
    {
        return $this->belongsTo(BankLoan::class, 'id_bank_loan', 'id');
    }
}
