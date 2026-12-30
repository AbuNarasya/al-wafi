<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu donasi wali dari portal (VA, Dompet Wali, atau transfer + bukti). Yang DIHITUNG hanya diterima(). */
class Donasi extends Model
{
    protected $table = 'donasi';

    protected $guarded = ['id'];

    public const METODE = ['va' => 'Virtual Account', 'dompet' => 'Dompet Wali', 'transfer' => 'Transfer bank'];

    protected $attributes = ['status' => 'terverifikasi'];

    protected function casts(): array
    {
        return ['nominal' => 'decimal:2', 'tanggal' => 'date', 'diverifikasi_pada' => 'datetime'];
    }

    /** Uangnya sudah diakui & berjurnal — transfer yang menunggu / ditolak tidak termasuk. */
    public function scopeDiterima($q)
    {
        return $q->where('status', 'terverifikasi');
    }

    public function rekening(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'kode_rekening', 'kode_coa');
    }

    /** Nama orang di keluarga itu yang berdonasi. */
    public function namaDonatur(): string
    {
        return (string) ($this->wali?->{'nama_'.$this->peran} ?: $this->wali?->nama);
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
