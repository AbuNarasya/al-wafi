<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Setoran ke penitip atas barang titipan yang laku — draf → terbit (jadi invoice vendor) | batal. Lihat KonsinyasiService. */
class SetoranKonsinyasi extends Model
{
    public const STATUS = ['draf' => 'Draf', 'terbit' => 'Terbit (invoice)', 'batal' => 'Batal'];

    protected $table = 'setoran_konsinyasi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sampai_tanggal' => 'date', 'total' => 'decimal:2', 'otomatis' => 'boolean', 'diterbitkan_pada' => 'datetime'];
    }

    public function details(): HasMany
    {
        return $this->hasMany(SetoranKonsinyasiDetail::class, 'id_setoran')->orderBy('id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'kode_vendor', 'kode_vendor');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'id_invoice', 'id_invoice');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }
}
