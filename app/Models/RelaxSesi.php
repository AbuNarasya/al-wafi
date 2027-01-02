<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu sesi pemakaian kursi pijat Relax. Penjualannya (uang, status bayar, pembatalan) ada di
 * [[PenjualanMitra]] — `relax_sesi` hanya menyimpan detak waktu & kursi/layanannya.
 */
class RelaxSesi extends Model
{
    protected $table = 'relax_sesi';

    protected $fillable = [
        'id_penjualan_mitra', 'id_layanan', 'id_kursi', 'nama_layanan', 'durasi_menit',
        'mulai', 'selesai_rencana', 'dihentikan_pada',
    ];

    protected function casts(): array
    {
        return ['durasi_menit' => 'integer', 'mulai' => 'datetime', 'selesai_rencana' => 'datetime', 'dihentikan_pada' => 'datetime'];
    }

    public function penjualan(): BelongsTo
    {
        return $this->belongsTo(PenjualanMitra::class, 'id_penjualan_mitra');
    }

    public function layanan(): BelongsTo
    {
        return $this->belongsTo(RelaxLayanan::class, 'id_layanan');
    }

    public function kursi(): BelongsTo
    {
        return $this->belongsTo(RelaxKursi::class, 'id_kursi');
    }

    /** Sesi masih berjalan: sudah dibayar (berhasil), belum lewat waktu, belum dihentikan. */
    public function sedangBerjalan(): bool
    {
        return $this->penjualan?->status === 'berhasil'
            && $this->dihentikan_pada === null
            && $this->selesai_rencana !== null
            && $this->selesai_rencana->isFuture();
    }
}
