<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Berkas karyawan di disk PRIVAT. Hanya dibuka lewat ProfilKaryawanController::berkas, yang mencatat pembukanya. */
class Dokumen extends Model
{
    protected $table = 'hrd_dokumen';

    protected $guarded = [];

    public const FOLDER = 'hrd-dokumen';

    public const JENIS = ['ktp' => 'KTP', 'kk' => 'Kartu Keluarga', 'ijazah' => 'Ijazah', 'sk' => 'SK', 'sertifikat' => 'Sertifikat',
        'kontrak' => 'Kontrak Kerja', 'persetujuan' => 'Persetujuan Potong Gaji', 'lainnya' => 'Lainnya'];
}
