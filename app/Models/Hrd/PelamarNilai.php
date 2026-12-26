<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nilai seorang penilai pada satu tahap. Penilai hanya melihat nilainya sendiri; HRD melihat semuanya. */
class PelamarNilai extends Model
{
    protected $table = 'hrd_pelamar_nilai';

    protected $guarded = [];

    protected $casts = ['nilai' => 'integer'];

    public const SARAN = ['lanjut' => 'Lanjutkan', 'ragu' => 'Ragu-ragu', 'tidak' => 'Tidak disarankan'];

    public function penilai(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
