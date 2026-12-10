<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Keadaan kiriman nomor kartu santri ke ISE — satu baris per santri. Lihat [[App\Services\Ise\KirimKartuIse]]. */
class KirimanKartuIse extends Model
{
    protected $table = 'kiriman_kartu_ise';

    public const STATUS = [
        'menunggu' => 'Menunggu dikirim ke ISE',
        'terkirim' => 'Terkirim ke ISE',
        'pratinjau' => 'Pratinjau ISE (mode coba, tak ditulis)',
        'gagal' => 'Gagal dikirim ke ISE',
        'dilewati' => 'Tak dikirim ke ISE',
    ];

    protected $fillable = [
        'id_santri', 'uid', 'status', 'pesan', 'kode_http', 'percobaan', 'diantrekan_pada', 'coba_lagi_pada',
        'dikirim_pada', 'diantrekan_oleh',
    ];

    protected function casts(): array
    {
        return ['diantrekan_pada' => 'datetime', 'coba_lagi_pada' => 'datetime', 'dikirim_pada' => 'datetime'];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'id_santri', 'id');
    }
}
