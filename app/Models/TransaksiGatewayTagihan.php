<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rincian satu VA pembayaran online yang membayar beberapa tagihan sekaligus (jenis `bayar_kelompok`). */
class TransaksiGatewayTagihan extends Model
{
    protected $table = 'transaksi_gateway_tagihan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nominal' => 'decimal:2'];
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(TransaksiGateway::class, 'id_transaksi');
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(TagihanSantri::class, 'id_tagihan');
    }
}
