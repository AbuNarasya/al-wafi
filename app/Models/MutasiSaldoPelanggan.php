<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat saldo kartu pelanggan (karyawan) di Wafi Mart — top-up tunai di kasir, belanja, batal, retur.
 * `nominal` bertanda: + masuk, − keluar. Logika: [[SaldoPelangganService]].
 */
class MutasiSaldoPelanggan extends Model
{
    protected $table = 'mutasi_saldo_pelanggan';

    public const JENIS = ['topup' => 'Top-up tunai', 'belanja' => 'Belanja', 'batal' => 'Batal struk', 'retur' => 'Retur', 'koreksi' => 'Koreksi'];

    protected $fillable = [
        'kode_customer', 'nomor', 'waktu', 'jenis', 'nominal', 'saldo_setelah', 'id_shift', 'id_penjualan', 'id_retur',
        'journal_entry_id', 'keterangan', 'id_pengguna',
    ];

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'nominal' => 'decimal:2', 'saldo_setelah' => 'decimal:2'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'kode_customer', 'kode_customer');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(ShiftKasir::class, 'id_shift', 'id_shift');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
