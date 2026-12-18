<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Program donasi (18 Des 2026). `umum` = satu baris tetap, selalu terbuka, tanpa target/laporan.
 * `spesifik` = punya dana terikat (`kode_dana`) — pencapaian & penggunaan dibaca dari buku besar
 * (ProgramDonasiService::angka), bukan diketik.
 */
class ProgramDonasi extends Model
{
    protected $table = 'program_donasi';

    protected $guarded = ['id'];

    public const STATUS = ['draf' => 'Draf', 'aktif' => 'Aktif', 'selesai' => 'Selesai'];

    protected function casts(): array
    {
        return [
            'target' => 'decimal:2', 'tanggal_mulai' => 'date', 'tanggal_selesai' => 'date',
            'diterbitkan_pada' => 'datetime', 'urutan' => 'integer',
        ];
    }

    public function dana(): BelongsTo
    {
        return $this->belongsTo(Dana::class, 'kode_dana', 'kode_dana');
    }

    public function kabar(): HasMany
    {
        return $this->hasMany(KabarPenggunaanDonasi::class, 'id_program')->orderByDesc('tanggal')->orderByDesc('id');
    }

    public function donasi(): HasMany
    {
        return $this->hasMany(Donasi::class, 'id_program');
    }

    public function umum(): bool
    {
        return $this->jenis === 'umum';
    }

    /** Masih menerima donasi: aktif, sudah mulai, belum lewat tanggal selesai. */
    public function terbuka(): bool
    {
        $hari = now()->toDateString();

        return $this->status === 'aktif'
            && (! $this->tanggal_mulai || $this->tanggal_mulai->toDateString() <= $hari)
            && (! $this->tanggal_selesai || $this->tanggal_selesai->toDateString() >= $hari);
    }

    /** Ditampilkan di portal: aktif (sudah mulai) atau selesai — draf tidak pernah. */
    public function scopeTampilPortal($q)
    {
        return $q->where(fn ($w) => $w->where('status', 'selesai')
            ->orWhere(fn ($a) => $a->where('status', 'aktif')
                ->where(fn ($m) => $m->whereNull('tanggal_mulai')->orWhere('tanggal_mulai', '<=', now()->toDateString()))));
    }
}
