<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Riwayat pendidikan. `diakui_mulai` terisi = dipakai sebagai dasar tunjangan pendidikan sejak tanggal itu. */
class Pendidikan extends Model
{
    protected $table = 'hrd_pendidikan';

    protected $guarded = [];

    protected $casts = ['diakui_mulai' => 'date:Y-m-d', 'tahun_lulus' => 'integer'];

    /** Urutan = rendah → tinggi; dipakai mencari jenjang tertinggi yang diakui. */
    public const JENJANG = ['sd' => 'SD / MI', 'smp' => 'SMP / MTs', 'sma' => 'SMA / MA / SMK', 'pesantren' => "Pesantren / Ma'had",
        'd1' => 'D1', 'd2' => 'D2', 'd3' => 'D3', 's1' => 'S1 / D4', 'profesi' => 'Profesi', 's2' => 'S2', 's3' => 'S3'];
}
