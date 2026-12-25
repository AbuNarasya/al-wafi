<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Master jabatan struktural & fungsional. Nominal tunjangannya (tahap B) TIDAK disimpan di sini — itu data brankas. */
class Jabatan extends Model
{
    protected $table = 'hrd_jabatan';

    protected $guarded = [];

    protected $casts = ['aktif' => 'boolean', 'urutan' => 'integer'];

    public const JENIS = ['struktural' => 'Struktural', 'fungsional' => 'Fungsional'];

    public function pemangku(): HasMany
    {
        return $this->hasMany(JabatanKaryawan::class, 'id_jabatan');
    }
}
