<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dokumen serah terima kantong laundry antar-tim — lihat App\Services\Modules\SerahTerimaLaundryService. */
class SerahTerimaLaundry extends Model
{
    protected $table = 'laundry_serah_terima';

    protected $guarded = ['id'];

    /** arah → [status kantong yang boleh diserahkan, label arah, label pendek tujuan] */
    public const ARAH = [
        'ke_proses' => ['status' => 'diperiksa', 'label' => 'Penerimaan → Tim Proses', 'tujuan' => 'tim proses'],
        'ke_penyerahan' => ['status' => 'selesai', 'label' => 'Tim Proses → Penyerahan', 'tujuan' => 'tim penyerahan'],
    ];

    public const STATUS = ['menunggu' => 'Menunggu diterima', 'diterima' => 'Diterima', 'dibatalkan' => 'Dibatalkan'];

    protected function casts(): array
    {
        return ['dibuat_pada' => 'datetime', 'diputus_pada' => 'datetime'];
    }

    public function detail(): HasMany
    {
        return $this->hasMany(SerahTerimaLaundryDetail::class, 'id_serah_terima')->orderBy('id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh', 'id_pengguna');
    }

    public function labelArah(): string
    {
        return self::ARAH[$this->arah]['label'] ?? $this->arah;
    }
}
