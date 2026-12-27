<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu karyawan dalam satu gelombang bayar gaji (tahap D). `nominal` TERENKRIPSI (BrankasHrd::KOLOM_RAHASIA); kosong =
 * sebesar gaji bersih slipnya (pembayaran sebelum ada gelombang). Cara A memakai `nominal_terbuka` (disusun keuangan tanpa
 * brankas), cara B menyimpan `persen` yang dipilih keuangan dan `nominal`-nya diisi HRD. `pelunas` terbuka — lihat BayarGaji::statusOrang().
 */
class PembayaranGajiOrang extends Model
{
    protected $table = 'hrd_pembayaran_gaji_orang';

    protected $fillable = ['id_pembayaran', 'id_slip', 'nominal', 'nominal_terbuka', 'persen', 'pelunas'];

    protected $casts = ['nominal' => RahasiaHrd::class, 'nominal_terbuka' => 'integer', 'persen' => 'integer', 'pelunas' => 'boolean'];

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(PembayaranGaji::class, 'id_pembayaran');
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(SlipGaji::class, 'id_slip');
    }

    /** Rupiah yang dibayarkan (butuh brankas, kecuali nominalnya terbuka). */
    public function rupiah(int $bersih): int
    {
        if ($this->nominal_terbuka !== null) {
            return $this->nominal_terbuka;
        }

        return $this->nominal === null ? max(0, $bersih) : (int) $this->nominal;
    }
}
