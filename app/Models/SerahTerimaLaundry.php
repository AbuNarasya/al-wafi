<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dokumen serah terima kantong laundry antar-tim (30 Nov – 10 Des 2026). Fiturnya DIHAPUS 10 Des 2026 (dilakukan manual);
 * model ini tinggal untuk menampilkan dokumen lama di detail kantong. */
class SerahTerimaLaundry extends Model
{
    protected $table = 'laundry_serah_terima';

    protected $guarded = ['id'];

    /**
     * arah → [status kantong yang boleh diserahkan, label arah, label pendek tujuan]. Koreksi user 30 Nov 2026: titik
     * pertama = penerima cucian → tim pemeriksaan (kantong Diterima). `ke_proses` hanya untuk riwayat dokumen lama.
     */
    public const ARAH = [
        'ke_pemeriksaan' => ['status' => 'diterima', 'label' => 'Penerimaan → Tim Pemeriksaan', 'tujuan' => 'tim pemeriksaan'],
        'ke_penyerahan' => ['status' => 'selesai', 'label' => 'Tim Proses → Tim Penyerahan', 'tujuan' => 'tim penyerahan'],
    ];

    public const ARAH_LAMA = ['ke_proses' => 'Penerimaan → Tim Proses (lama)'];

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
        return self::ARAH[$this->arah]['label'] ?? self::ARAH_LAMA[$this->arah] ?? $this->arah;
    }
}
