<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tagihan bulanan belanja TEMPO satu pelanggan (mis. unit Al Wafi) — kumpulan struk tempo dari shift yang sudah
 * ditutup, dikurangi retur. Piutangnya sudah dijurnal saat shift ditutup; tagihan ini dokumen penagihan +
 * tempat pelunasan (boleh dicicil). Logika: [[TempoService]].
 */
class TagihanTempo extends Model
{
    protected $table = 'tagihan_tempo';

    public const STATUS = ['terbit' => 'Belum lunas', 'lunas' => 'Lunas', 'batal' => 'Batal'];

    protected $fillable = ['nomor', 'kode_customer', 'periode', 'tanggal', 'jatuh_tempo', 'total', 'terbayar', 'status', 'keterangan', 'id_pengguna'];

    protected function casts(): array
    {
        return ['periode' => 'date', 'tanggal' => 'date', 'jatuh_tempo' => 'date', 'total' => 'decimal:2', 'terbayar' => 'decimal:2'];
    }

    public function sisa(): float
    {
        return (float) $this->total - (float) $this->terbayar;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'kode_customer', 'kode_customer');
    }

    public function struk(): HasMany
    {
        return $this->hasMany(Penjualan::class, 'id_tagihan_tempo', 'id')->orderBy('waktu');
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(PembayaranTagihanTempo::class, 'id_tagihan', 'id')->orderBy('tanggal')->orderBy('id');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
