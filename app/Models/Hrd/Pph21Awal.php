<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use Illuminate\Database\Eloquent\Model;

/**
 * Penghasilan & PPh 21 tahun berjalan yang diproses DI LUAR aplikasi (HRD Fase 6) — dipakai hitungan
 * masa pajak terakhir bila penggajian lewat aplikasi dimulai di tengah tahun. Angka terenkripsi.
 */
class Pph21Awal extends Model
{
    protected $table = 'hrd_pph21_awal';

    protected $fillable = ['kode_karyawan', 'tahun', 'jumlah_bulan', 'bruto', 'pph', 'iuran_pensiun', 'diubah_oleh'];

    protected $casts = ['bruto' => RahasiaHrd::class, 'pph' => RahasiaHrd::class, 'iuran_pensiun' => RahasiaHrd::class];
}
