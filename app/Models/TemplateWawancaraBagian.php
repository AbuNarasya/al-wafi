<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplateWawancaraBagian extends Model
{
    protected $table = 'template_wawancara_bagian';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function pertanyaan(): HasMany
    {
        return $this->hasMany(TemplateWawancaraPertanyaan::class, 'id_bagian')->orderBy('urutan');
    }
}
