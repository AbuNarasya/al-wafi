<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use Illuminate\Database\Eloquent\Model;

/**
 * Program BPJS yang diikuti karyawan + dasar upah pengganti (HRD Fase 5). Tanpa baris = ikut semua
 * program, dasar upah dari komponen ber-"Dasar BPJS". `dasar_upah` terenkripsi (angka gaji) — terdaftar
 * di BrankasHrd::KOLOM_RAHASIA.
 */
class KepesertaanBpjs extends Model
{
    protected $table = 'hrd_kepesertaan_bpjs';

    protected $primaryKey = 'kode_karyawan';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['kode_karyawan', 'kesehatan', 'jht', 'jp', 'jkk', 'jkm', 'dasar_upah', 'keterangan'];

    protected $casts = [
        'kesehatan' => 'boolean', 'jht' => 'boolean', 'jp' => 'boolean', 'jkk' => 'boolean', 'jkm' => 'boolean',
        'dasar_upah' => RahasiaHrd::class,
    ];

    /** @return array<string,bool> program => ikut */
    public function ikut(): array
    {
        return array_map(fn ($p) => (bool) $this->{$p}, array_combine(array_keys(AturanBpjs::PROGRAM), array_keys(AturanBpjs::PROGRAM)));
    }
}
