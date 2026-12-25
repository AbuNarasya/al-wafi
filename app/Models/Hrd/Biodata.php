<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Biodata pribadi karyawan (tahap A). NIK KTP TIDAK di sini — ada di KaryawanRahasia (brankas). */
class Biodata extends Model
{
    protected $table = 'hrd_biodata';

    protected $primaryKey = 'kode_karyawan';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['tanggal_lahir' => 'date:Y-m-d'];

    public const KOLOM = [
        'tempat_lahir' => 'Tempat lahir', 'tanggal_lahir' => 'Tanggal lahir', 'alamat' => 'Alamat', 'no_hp' => 'Nomor HP',
        'darurat_nama' => 'Kontak darurat', 'darurat_hubungan' => 'Hubungan kontak darurat', 'darurat_hp' => 'HP kontak darurat',
    ];
}
