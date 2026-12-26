<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\Bagian;
use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Slip gaji satu karyawan dalam satu paket (HRD Fase 6). `isian` & `rincian` = JSON TERENKRIPSI
 * (terdaftar di BrankasHrd::KOLOM_RAHASIA); baca lewat dataIsian() / dataRincian().
 */
class SlipGaji extends Model
{
    protected $table = 'hrd_slip_gaji';

    protected $fillable = ['id_paket', 'kode_karyawan', 'status_ptkp', 'kode_bagian', 'kode_unit', 'masa_terakhir',
        'isian', 'rincian', 'jumlah_peringatan', 'nihil'];

    protected $casts = ['masa_terakhir' => 'boolean', 'nihil' => 'boolean', 'isian' => RahasiaHrd::class, 'rincian' => RahasiaHrd::class];

    public function paket(): BelongsTo
    {
        return $this->belongsTo(PaketGaji::class, 'id_paket');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function bagian(): BelongsTo
    {
        return $this->belongsTo(Bagian::class, 'kode_bagian', 'kode_bagian');
    }

    /** @return array{tambahan?:array<string,int>,cicilan?:array<int|string,int>} */
    public function dataIsian(): array
    {
        return $this->isian ? json_decode($this->isian, true) : [];
    }

    /** @return array<string,mixed> */
    public function dataRincian(): array
    {
        return $this->rincian ? json_decode($this->rincian, true) : [];
    }
}
