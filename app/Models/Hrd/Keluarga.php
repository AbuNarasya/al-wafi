<?php

namespace App\Models\Hrd;

use App\Models\Santri;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Anggota keluarga karyawan. Anak yang bersekolah di sini ditautkan ke `santri` (dasar potongan daftar ulang, tahap C). */
class Keluarga extends Model
{
    protected $table = 'hrd_keluarga';

    protected $guarded = [];

    protected $casts = ['tanggal_lahir' => 'date:Y-m-d'];

    public const HUBUNGAN = ['pasangan' => 'Suami / Istri', 'anak' => 'Anak', 'orang_tua' => 'Orang Tua', 'lainnya' => 'Lainnya'];

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'id_santri');
    }
}
