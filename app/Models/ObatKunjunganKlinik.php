<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Obat yang diberikan pada satu kunjungan klinik. Ber-`id_obat` = dari persediaan (stok berkurang); tanpa = obat lain/bawaan santri. */
class ObatKunjunganKlinik extends Model
{
    public $timestamps = false;

    protected $table = 'obat_kunjungan_klinik';

    protected $fillable = ['id_kunjungan', 'id_obat', 'nama', 'dosis', 'jumlah'];
}
