<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris kartu stok obat klinik. Jumlah bertanda: + masuk, − keluar. */
class MutasiObatKlinik extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'mutasi_obat_klinik';

    protected $guarded = ['id'];

    public const JENIS = ['masuk' => 'Stok masuk', 'keluar_santri' => 'Diberikan ke santri', 'keluar_karyawan' => 'Diberikan ke karyawan',
        'penyesuaian' => 'Penyesuaian', 'pindah' => 'Pindah antar klinik'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'kedaluwarsa' => 'date', 'jumlah' => 'integer', 'saldo_sesudah' => 'integer'];
    }

    public function obat(): BelongsTo
    {
        return $this->belongsTo(ObatKlinik::class, 'id_obat');
    }

    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(KunjunganKlinik::class, 'id_kunjungan');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_pengguna');
    }
}
