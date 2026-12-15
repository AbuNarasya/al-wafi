<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tautan verifikasi email slip gaji (HRD Fase 8b). `token` TERENKRIPSI kunci brankas (terdaftar di
 * BrankasHrd::KOLOM_RAHASIA); `sandi_tersegel` = sandi PDF buatan karyawan, disegel kunci turunan token.
 * Lihat App\Services\Hrd\EmailSlip.
 */
class VerifikasiEmail extends Model
{
    protected $table = 'hrd_verifikasi_email';

    public $timestamps = false;

    protected $fillable = ['kode_karyawan', 'email_hash', 'token_hash', 'token', 'sandi_tersegel', 'kedaluwarsa_pada',
        'dipakai_pada', 'dikirim_oleh', 'dibuat_pada'];

    protected $casts = ['token' => RahasiaHrd::class, 'kedaluwarsa_pada' => 'datetime', 'dipakai_pada' => 'datetime',
        'dibuat_pada' => 'datetime'];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }
}
