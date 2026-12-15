<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Templat gaji per golongan / jabatan (HRD Fase 3). Nominal rinciannya terenkripsi brankas. */
class TemplatGaji extends Model
{
    protected $table = 'hrd_templat_gaji';

    protected $fillable = ['nama', 'golongan', 'jabatan', 'aktif', 'keterangan'];

    protected $casts = ['aktif' => 'boolean'];

    public function rinci(): HasMany
    {
        return $this->hasMany(TemplatGajiRinci::class, 'id_templat');
    }

    /** @return array<string,string> kode komponen => nominal (butuh brankas terbuka) */
    public function nominal(): array
    {
        return $this->rinci->filter(fn ($r) => $r->nominal !== null)->pluck('nominal', 'kode_komponen')->all();
    }
}
