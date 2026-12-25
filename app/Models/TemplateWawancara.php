<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Template wawancara / observasi PPSB — lihat App\Services\Ppsb\Wawancara. */
class TemplateWawancara extends Model
{
    protected $table = 'template_wawancara';

    protected $guarded = ['id'];

    public const JENIS = ['orang_tua' => 'Wawancara Orang Tua', 'calon' => 'Wawancara Calon Santri', 'observasi' => 'Observasi'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function bagian(): HasMany
    {
        return $this->hasMany(TemplateWawancaraBagian::class, 'id_template')->orderBy('urutan');
    }

    public function jenjang(): BelongsToMany
    {
        return $this->belongsToMany(Jenjang::class, 'template_wawancara_jenjang', 'id_template', 'kode_jenjang', 'id', 'kode');
    }

    public function sesi(): HasMany
    {
        return $this->hasMany(SesiWawancara::class, 'id_template');
    }

    public function labelJenis(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }

    /** Sudah dipakai sesi = isinya dikunci (hasil lama harus tetap cocok dengan pertanyaan yang ditanyakan). */
    public function dipakai(): bool
    {
        return $this->sesi()->exists();
    }

    public function jumlahPertanyaan(): int
    {
        return TemplateWawancaraPertanyaan::whereIn('id_bagian', $this->bagian()->pluck('id'))->count();
    }
}
