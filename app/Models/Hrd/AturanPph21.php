<?php

namespace App\Models\Hrd;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aturan PPh 21 berlaku-mulai (HRD Fase 4) — TERBUKA: isinya peraturan publik. Lihat migrasi 100003
 * untuk sumber isian awal & format kolom JSON.
 */
class AturanPph21 extends Model
{
    protected $table = 'hrd_aturan_pph21';

    public const KATEGORI_TER = ['A', 'B', 'C'];

    protected $fillable = ['berlaku_mulai', 'ptkp_dasar', 'ptkp_kawin', 'ptkp_tanggungan', 'maks_tanggungan',
        'biaya_jabatan_persen', 'biaya_jabatan_maks_bulan', 'lapisan_pasal17', 'ter', 'dasar_hukum', 'keterangan', 'diubah_oleh'];

    protected $casts = [
        'berlaku_mulai' => 'date',
        'ptkp_dasar' => 'integer',
        'ptkp_kawin' => 'integer',
        'ptkp_tanggungan' => 'integer',
        'maks_tanggungan' => 'integer',
        'biaya_jabatan_maks_bulan' => 'integer',
        'lapisan_pasal17' => 'array',
        'ter' => 'array',
    ];

    /** Aturan yang berlaku pada tanggal itu (baris terakhir dengan berlaku_mulai <= tanggal). */
    public static function pada(CarbonInterface $tanggal): ?self
    {
        return static::whereDate('berlaku_mulai', '<=', $tanggal->toDateString())->orderByDesc('berlaku_mulai')->first();
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh', 'id_pengguna');
    }
}
