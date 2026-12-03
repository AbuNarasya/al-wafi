<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu pelunasan (bisa cicilan) atas tagihan tempo — jurnal D Kas/Bank / K Piutang. */
class PembayaranTagihanTempo extends Model
{
    protected $table = 'pembayaran_tagihan_tempo';

    protected $fillable = ['id_tagihan', 'tanggal', 'nominal', 'kode_coa_kas', 'journal_entry_id', 'keterangan', 'id_pengguna'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'nominal' => 'decimal:2'];
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(TagihanTempo::class, 'id_tagihan', 'id');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
