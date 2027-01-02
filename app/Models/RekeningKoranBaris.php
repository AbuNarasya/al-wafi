<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu mutasi bank dari rekening koran. Unik per rekening + FT + arah + jumlah + urutan. */
class RekeningKoranBaris extends Model
{
    protected $table = 'rekening_koran_baris';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'menunggu', 'entry_ids' => '[]'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'jumlah' => 'decimal:2', 'saldo' => 'decimal:2', 'entry_ids' => 'array', 'diproses_pada' => 'datetime'];
    }

    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh', 'id_pengguna');
    }

    public function tanggal(): string
    {
        return $this->waktu->toDateString();
    }

    public function masuk(): bool
    {
        return $this->arah === 'masuk';
    }

    /** Nama di belakang "TRF Dari -" / "TRF Ke -" terakhir; nama bank di depannya (BIFAST) dilepas. */
    public function lawan(): ?string
    {
        if (! preg_match('/.*\bTRF\s+(?:Dari|Ke)\s*-\s*(.+)$/is', $this->keterangan, $m)) {
            return null;
        }
        $nama = preg_replace('/^(?:BANK\b[^-]*|\d{3})\s+-\s+/i', '', trim($m[1]));

        return trim((string) $nama) ?: null;
    }
}
