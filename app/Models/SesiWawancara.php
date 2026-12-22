<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu sesi wawancara / observasi seorang calon — lihat App\Services\Ppsb\Wawancara.
 * Kode link tak pernah disimpan polos: `token_hash` untuk mencocokkan, `token_enkripsi` supaya QR yang sama
 * bisa ditampilkan ulang di layar staf. `perangkat_hash` = HP pewawancara yang pertama memindai.
 */
class SesiWawancara extends Model
{
    protected $table = 'sesi_wawancara';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'token_enkripsi', 'perangkat_hash', 'kode_masuk_hash'];

    public const STATUS = ['belum' => 'Belum selesai', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan'];

    public const REKOMENDASI = ['direkomendasikan' => 'Direkomendasikan', 'tidak_direkomendasikan' => 'Tidak direkomendasikan'];

    protected function casts(): array
    {
        return [
            'jadwal' => 'datetime', 'terikat_pada' => 'datetime', 'dibuka_terakhir' => 'datetime',
            'berlaku_sampai' => 'datetime', 'selesai_pada' => 'datetime', 'kode_masuk_sampai' => 'datetime',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'id_santri');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(TemplateWawancara::class, 'id_template');
    }

    public function jawaban(): HasMany
    {
        return $this->hasMany(JawabanWawancara::class, 'id_sesi');
    }

    public function labelStatus(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    public function labelRekomendasi(): ?string
    {
        return $this->rekomendasi ? (self::REKOMENDASI[$this->rekomendasi] ?? $this->rekomendasi) : null;
    }
}
