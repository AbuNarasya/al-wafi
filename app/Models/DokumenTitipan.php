<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Penerimaan (`terima`) atau pengembalian (`kembali`) barang titipan — stok bergerak tanpa jurnal. Lihat KonsinyasiService. */
class DokumenTitipan extends Model
{
    public const SUMBER = 'DokumenTitipan';

    public const JENIS = ['terima' => 'Penerimaan titipan', 'kembali' => 'Pengembalian ke penitip'];

    protected $table = 'dokumen_titipan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    public function details(): HasMany
    {
        return $this->hasMany(DokumenTitipanDetail::class, 'id_dokumen')->orderBy('id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'kode_vendor', 'kode_vendor');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiPersediaan::class, 'kode_lokasi', 'kode');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }
}
