<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Salinan rekap seorang karyawan saat bulannya dikunci (jumlah, pelanggaran, rincian harian). */
class RekapAbsensi extends Model
{
    protected $table = 'hrd_rekap_absensi';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['periode' => 'date:Y-m-d', 'jumlah' => 'array', 'pelanggaran' => 'array', 'hari' => 'array'];
}
