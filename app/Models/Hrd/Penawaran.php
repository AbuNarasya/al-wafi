<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use Illuminate\Database\Eloquent\Model;

/** Penawaran kerja. Tanggal & jawabannya terbuka bagi `hrd-rekrutmen`; angka gajinya hanya lewat brankas. */
class Penawaran extends Model
{
    protected $table = 'hrd_penawaran';

    protected $primaryKey = 'id_pelamar';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['mulai_kerja' => 'date:Y-m-d', 'berlaku_sampai' => 'date:Y-m-d', 'dijawab_pada' => 'datetime',
        'gaji_pokok' => RahasiaHrd::class, 'tunjangan' => RahasiaHrd::class, 'catatan_gaji' => RahasiaHrd::class];

    public const JAWABAN = ['menunggu' => 'Menunggu jawaban', 'diterima' => 'Diterima pelamar', 'ditolak' => 'Ditolak pelamar'];
}
