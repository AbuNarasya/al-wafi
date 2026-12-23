<?php

namespace App\Models;

use App\Support\Audit\MencatatJejak;
use Illuminate\Database\Eloquent\Model;

/** Pengaturan VA BSI (Maja) — satu baris. Layar: KEUANGAN › Pengaturan Payment Gateway › BSI. */
class PengaturanVaBsi extends Model
{
    use MencatatJejak;

    protected $jejakModul = 'pg-bsi';

    protected $table = 'pengaturan_va_bsi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['biaya' => 'decimal:2'];
    }

    /** Baris yang berlaku — belum pernah disimpan = objek kosong. Dibaca ulang tiap dipakai. */
    public static function kini(): self
    {
        return self::query()->orderBy('id')->first() ?? new self;
    }
}
