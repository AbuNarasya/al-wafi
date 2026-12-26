<?php

namespace App\Models\Hrd;

use App\Models\CoaDetail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Akun tetap jurnal penggajian (HRD Fase 6b), satu baris per kunci. Diisi keuangan.
 */
class AkunPenggajian extends Model
{
    protected $table = 'hrd_akun_penggajian';

    protected $primaryKey = 'kunci';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['kunci', 'kode_coa', 'diubah_oleh'];

    /** kunci => [label, awalan kode akun yang sah] */
    public const KUNCI = [
        'utang_gaji' => ['Utang gaji (gaji bersih yang belum ditransfer)', '2'],
        'utang_pph21' => ['Utang PPh 21', '2'],
        'utang_bpjs' => ['Utang iuran BPJS (bagian pegawai + yayasan)', '2'],
        'beban_bpjs' => ['Beban BPJS bagian yayasan', '5'],
        'pendapatan_daycare' => ['Pendapatan daycare (potongan gaji karyawan)', '4'],
        'pendapatan_laundry' => ['Pendapatan kelebihan laundry karyawan', '4'],
    ];

    /** Hanya wajib bila memang ada potongannya di slip (diperiksa PotonganTerhubung::akun). */
    public const OPSIONAL = ['pendapatan_daycare', 'pendapatan_laundry'];

    public function coa(): BelongsTo
    {
        return $this->belongsTo(CoaDetail::class, 'kode_coa', 'kode_coa');
    }

    /** @return array<string,?string> kunci => kode_coa */
    public static function peta(): array
    {
        return array_merge(array_fill_keys(array_keys(self::KUNCI), null), self::pluck('kode_coa', 'kunci')->all());
    }
}
