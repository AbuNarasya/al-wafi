<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Daftar obat klinik — BERSAMA untuk Klinik Ikhwan & Akhwat; stoknya per klinik di `stok_obat_klinik` (migrasi 000143). */
class ObatKlinik extends Model
{
    protected $table = 'obat_klinik';

    protected $guarded = ['id'];

    public const SATUAN = ['tablet', 'kapsul', 'strip', 'botol', 'sachet', 'tube', 'ampul', 'pcs'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function stok(): HasMany
    {
        return $this->hasMany(StokObatKlinik::class, 'id_obat');
    }

    public function mutasi(): HasMany
    {
        return $this->hasMany(MutasiObatKlinik::class, 'id_obat');
    }
}
