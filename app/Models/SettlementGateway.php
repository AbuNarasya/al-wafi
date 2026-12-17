<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu batch settlement payment gateway (laporan DOKU) — lihat App\Services\PembayaranOnline\SettlementGateway. */
class SettlementGateway extends Model
{
    protected $table = 'settlement_gateway';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal_cair' => 'date', 'total_amount' => 'decimal:2', 'total_fee' => 'decimal:2', 'total_cair' => 'decimal:2',
            'total_biaya' => 'decimal:2', 'total_selisih' => 'decimal:2'];
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(TransaksiGateway::class, 'id_settlement');
    }

    public function rekeningTujuan(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'kode_rekening_tujuan', 'kode_coa');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_pengguna');
    }
}
