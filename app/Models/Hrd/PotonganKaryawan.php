<?php

namespace App\Models\Hrd;

use App\Models\Karyawan;
use App\Models\TagihanSantri;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rencana potong gaji untuk satu tagihan daftar ulang anak karyawan — hitungannya di Services\Hrd\PotonganTerhubung. */
class PotonganKaryawan extends Model
{
    protected $table = 'hrd_potongan_karyawan';

    protected $guarded = ['id'];

    protected $casts = ['mulai' => 'date:Y-m-d', 'total' => 'decimal:2'];

    public const STATUS = ['aktif' => 'Aktif', 'berhenti' => 'Dihentikan'];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(TagihanSantri::class, 'id_tagihan');
    }

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(Dokumen::class, 'id_dokumen');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'dibuat_oleh', 'id_pengguna');
    }
}
