<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use Illuminate\Database\Eloquent\Model;

/** Nominal satu komponen di templat gaji — terenkripsi (daftar di BrankasHrd::KOLOM_RAHASIA). */
class TemplatGajiRinci extends Model
{
    protected $table = 'hrd_templat_gaji_rinci';

    protected $fillable = ['id_templat', 'kode_komponen', 'nominal'];

    protected $casts = ['nominal' => RahasiaHrd::class];
}
