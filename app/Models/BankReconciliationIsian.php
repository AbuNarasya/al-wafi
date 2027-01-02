<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/** Isian draf rekonsiliasi yang belum dijurnal. `journal_entry_id` terisi = sudah diposting. */
class BankReconciliationIsian extends Model
{
    protected $table = 'bank_reconciliation_isian';

    protected $guarded = ['id'];

    public const KAS = 'kas_masuk';

    public const PENYESUAIAN = 'penyesuaian';

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'nominal' => 'decimal:2'];
    }

    /** Pengaruhnya ke saldo bank: masuk positif, keluar negatif. */
    public function pengaruh(): string
    {
        return $this->arah === 'tambah' ? Money::of($this->nominal) : Money::sub('0', $this->nominal);
    }
}
