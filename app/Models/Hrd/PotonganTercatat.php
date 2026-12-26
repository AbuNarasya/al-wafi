<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Potongan terhubung yang sudah masuk jurnal gaji (paket disetujui). Dihapus lagi bila persetujuannya dibatalkan. */
class PotonganTercatat extends Model
{
    protected $table = 'hrd_potongan_tercatat';

    protected $guarded = ['id'];

    protected $casts = ['nominal' => 'decimal:2'];

    /**
     * Rupiah yang sudah dipotong per sumber.
     *
     * @param  iterable<int>  $id
     * @return array<int,int> id sumber => rupiah
     */
    public static function terpotong(string $jenis, iterable $id): array
    {
        return self::where('jenis', $jenis)->whereIn('id_sumber', collect($id)->all())
            ->selectRaw('id_sumber, sum(nominal) as n')->groupBy('id_sumber')->pluck('n', 'id_sumber')->map(fn ($n) => (int) round((float) $n))->all();
    }
}
