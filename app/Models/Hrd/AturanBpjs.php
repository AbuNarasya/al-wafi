<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tarif & batas upah satu program BPJS, berlaku-mulai (HRD Fase 5) — TERBUKA. */
class AturanBpjs extends Model
{
    protected $table = 'hrd_aturan_bpjs';

    /**
     * Program & perlakuan PPh 21-nya (PMK 168/2023): premi Kesehatan/JKK/JKM bagian yayasan MENAMBAH bruto;
     * iuran JHT & JP bagian pegawai MENGURANGI neto di masa terakhir; JHT/JP bagian yayasan bukan objek.
     */
    public const PROGRAM = [
        'kesehatan' => 'BPJS Kesehatan',
        'jht' => 'JHT (Jaminan Hari Tua)',
        'jp' => 'JP (Jaminan Pensiun)',
        'jkk' => 'JKK (Jaminan Kecelakaan Kerja)',
        'jkm' => 'JKM (Jaminan Kematian)',
    ];

    public const MENAMBAH_BRUTO = ['kesehatan', 'jkk', 'jkm'];

    public const PENGURANG_NETO = ['jht', 'jp'];

    protected $fillable = ['program', 'berlaku_mulai', 'tarif_yayasan', 'tarif_pegawai', 'batas_upah', 'keterangan', 'diubah_oleh'];

    protected $casts = ['berlaku_mulai' => 'date', 'batas_upah' => 'integer'];

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh', 'id_pengguna');
    }
}
