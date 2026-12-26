<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Berkas pelamar di disk privat; hanya lewat rute yang memeriksa hak. */
class PelamarBerkas extends Model
{
    protected $table = 'hrd_pelamar_berkas';

    protected $guarded = [];

    public const FOLDER = 'hrd-pelamar';

    public const JENIS = ['cv' => 'CV / Daftar Riwayat Hidup', 'ijazah' => 'Ijazah / Transkrip', 'sertifikat' => 'Sertifikat', 'lainnya' => 'Berkas Lainnya'];

    public function pelamar(): BelongsTo
    {
        return $this->belongsTo(Pelamar::class, 'id_pelamar');
    }
}
