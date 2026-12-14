<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu-satunya baris brankas HRD: bukti kunci data (`pemeriksa`) + kunci data terbungkus kode cadangan.
 * Isi kolomnya tak berguna tanpa kode cadangan / sandi pemegang. Diatur lewat App\Services\Hrd\BrankasHrd.
 */
class Brankas extends Model
{
    protected $table = 'hrd_brankas';

    protected $guarded = [];

    protected $hidden = ['pemeriksa', 'cadangan_terbungkus', 'cadangan_garam'];
}
