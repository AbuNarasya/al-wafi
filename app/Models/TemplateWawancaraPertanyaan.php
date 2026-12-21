<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TemplateWawancaraPertanyaan extends Model
{
    protected $table = 'template_wawancara_pertanyaan';

    protected $guarded = ['id'];

    public $timestamps = false;

    public const TIPE = ['teks' => 'Isian bebas', 'skala' => 'Skala', 'pilihan' => 'Pilihan'];

    protected function casts(): array
    {
        return ['opsi' => 'array', 'wajib' => 'boolean'];
    }

    /** Label yang bisa dipilih (kolom kosong di cetakan tidak ikut). */
    public function pilihan(): array
    {
        return array_values(array_filter((array) $this->opsi, fn ($o) => trim((string) $o) !== ''));
    }
}
