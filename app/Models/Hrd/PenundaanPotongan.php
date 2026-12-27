<?php

namespace App\Models\Hrd;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengajuan menunda satu potongan pada satu bulan gaji. Aturannya di Services\Hrd\TundaPotongan. */
class PenundaanPotongan extends Model
{
    protected $table = 'hrd_penundaan_potongan';

    protected $guarded = ['id'];

    protected $casts = ['periode' => 'date:Y-m-d', 'diputus_pada' => 'datetime'];

    public const STATUS = ['diajukan' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'batal' => 'Dibatalkan'];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh', 'id_pengguna');
    }

    public function namaBulan(): string
    {
        return PaketGaji::namaBulan($this->periode);
    }
}
