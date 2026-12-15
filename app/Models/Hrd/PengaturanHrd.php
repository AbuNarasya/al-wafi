<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Setelan HRD (kunci → nilai). Diubah HRD di balik brankas; perubahan dicatat di log akses brankas. */
class PengaturanHrd extends Model
{
    protected $table = 'hrd_pengaturan';

    protected $primaryKey = 'kunci';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['kunci', 'nilai', 'diubah_oleh'];

    public static function nilai(string $kunci): ?string
    {
        return self::whereKey($kunci)->value('nilai');
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh', 'id_pengguna');
    }
}
