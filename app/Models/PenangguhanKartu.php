<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penangguhan kartu santri (hukuman spam tap) — melekat pada SANTRI, bukan kartu.
 * Berlaku selama mulai ≤ sekarang < sampai dan belum dicabut. Lihat [[App\Services\Modules\PenangguhanKartuService]].
 */
class PenangguhanKartu extends Model
{
    protected $table = 'penangguhan_kartu';

    protected $fillable = [
        'id_santri', 'mulai', 'sampai', 'alasan', 'sumber', 'ref_ise', 'dicatat_oleh',
        'dicabut_pada', 'dicabut_oleh', 'alasan_cabut',
    ];

    protected function casts(): array
    {
        return ['mulai' => 'datetime', 'sampai' => 'datetime', 'dicabut_pada' => 'datetime'];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'id_santri', 'id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_pengguna');
    }

    public function pencabut(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicabut_oleh', 'id_pengguna');
    }

    /** Yang sedang berlaku saat ini. */
    public function scopeBerlaku(Builder $q): Builder
    {
        return $q->whereNull('dicabut_pada')->where('mulai', '<=', now())->where('sampai', '>', now());
    }

    /** Nama sengaja beda dengan scope `berlaku` — method instans senama membuat `PenangguhanKartu::berlaku()` galat. */
    public function sedangBerlaku(): bool
    {
        return $this->dicabut_pada === null && $this->mulai->lte(now()) && $this->sampai->gt(now());
    }

    /** berlaku | selesai | dicabut */
    public function keadaan(): string
    {
        return $this->dicabut_pada ? 'dicabut' : ($this->sedangBerlaku() ? 'berlaku' : 'selesai');
    }
}
