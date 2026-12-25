<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Selisih gaji bulan lalu yang dibayar di paket `id_paket`. Diolah lewat App\Services\Hrd\RapelGaji. */
class Rapel extends Model
{
    protected $table = 'hrd_rapel';

    protected $guarded = [];

    protected $casts = ['bulan' => 'date:Y-m-d', 'nominal' => RahasiaHrd::class];

    public const STATUS = ['usulan' => 'Menunggu putusan', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak'];

    public function paket(): BelongsTo
    {
        return $this->belongsTo(PaketGaji::class, 'id_paket');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function komponen(): BelongsTo
    {
        return $this->belongsTo(KomponenGaji::class, 'kode_komponen', 'kode');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh', 'id_pengguna');
    }
}
