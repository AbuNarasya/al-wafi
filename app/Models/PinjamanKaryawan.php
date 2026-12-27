<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pinjaman kepada karyawan, atau piutang karyawan jenis lain bila `id_jenis_piutang` terisi. status: aktif | lunas | void.
 * `cara_bayar` potong_gaji = dibagi `kali_potong` paket gaji mulai `mulai_potong`, tanpa jadwal; termin hanya untuk yang tunai.
 */
class PinjamanKaryawan extends Model
{
    protected $table = 'pinjaman_karyawan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'pokok' => 'decimal:2', 'terbayar' => 'decimal:2', 'saldo_awal' => 'boolean',
            'mulai_potong' => 'date:Y-m-d', 'dasar_potong' => 'decimal:2'];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function piutang(): BelongsTo
    {
        return $this->belongsTo(CoaDetail::class, 'kode_coa_piutang', 'kode_coa');
    }

    public function jenisPiutang(): BelongsTo
    {
        return $this->belongsTo(Hrd\JenisPiutang::class, 'id_jenis_piutang');
    }

    public function termin(): HasMany
    {
        return $this->hasMany(TerminPinjamanKaryawan::class, 'id_pinjaman', 'id');
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(PembayaranPinjamanKaryawan::class, 'id_pinjaman', 'id');
    }

    /** Sisa hutang = pokok − terbayar. Dihitung, bukan disimpan, agar tak bisa menyimpang. */
    public function getSisaAttribute(): string
    {
        return Money::sub($this->pokok, $this->terbayar);
    }
}
