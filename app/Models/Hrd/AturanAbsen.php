<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Satu tingkat potongan absensi. Untuk telat & pulang cepat berlaku tingkat TERTINGGI yang terlewati. */
class AturanAbsen extends Model
{
    protected $table = 'hrd_aturan_absen';

    protected $guarded = ['id'];

    protected $casts = ['lebih_dari' => 'integer'];

    public const JENIS = ['telat' => 'Terlambat', 'pulang_cepat' => 'Pulang lebih awal', 'tap_kurang' => 'Tap tidak lengkap', 'alpa' => 'Tanpa keterangan'];

    /** Jenis yang bertingkat menurut menit. */
    public const BERMENIT = ['telat', 'pulang_cepat'];

    public const CARA = ['nominal' => 'Rupiah per kejadian', 'persen' => '% tunjangan kehadiran sehari'];

    public function label(): string
    {
        return self::JENIS[$this->jenis].(in_array($this->jenis, self::BERMENIT, true) ? " lebih dari {$this->lebih_dari} menit" : '');
    }
}
