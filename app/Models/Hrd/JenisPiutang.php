<?php

namespace App\Models\Hrd;

use App\Models\CoaDetail;
use App\Models\PinjamanKaryawan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Jenis piutang karyawan selain pinjaman (seragam, ganti rugi, …) beserta akunnya. Diisi keuangan. */
class JenisPiutang extends Model
{
    protected $table = 'hrd_jenis_piutang';

    protected $guarded = ['id'];

    protected $casts = ['aktif' => 'boolean'];

    public function piutang(): BelongsTo
    {
        return $this->belongsTo(CoaDetail::class, 'kode_coa_piutang', 'kode_coa');
    }

    public function lawan(): BelongsTo
    {
        return $this->belongsTo(CoaDetail::class, 'kode_coa_lawan', 'kode_coa');
    }

    public function dokumen(): HasMany
    {
        return $this->hasMany(PinjamanKaryawan::class, 'id_jenis_piutang');
    }
}
