<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tautan Kas Keluar (dibuat dari Pengingat Cicilan) → termin yang dituju. */
class PembayaranCicilan extends Model
{
    protected $table = 'pembayaran_cicilan';

    protected $fillable = ['id_bank_loan', 'id_cash_out', 'termin_ke'];

    protected function casts(): array
    {
        return ['termin_ke' => 'integer'];
    }

    public function cashOut(): BelongsTo
    {
        return $this->belongsTo(CashOut::class, 'id_cash_out', 'kode_transaksi');
    }
}
