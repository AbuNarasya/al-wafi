<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Catatan karyawan berhenti: alasan & daftar periksa. Tanggalnya di `karyawan.tanggal_keluar` (dipakai penggajian). */
class KaryawanKeluar extends Model
{
    protected $table = 'hrd_karyawan_keluar';

    protected $primaryKey = 'kode_karyawan';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['periksa' => 'array'];

    public const ALASAN = ['mengundurkan_diri' => 'Mengundurkan diri', 'kontrak_habis' => 'Kontrak habis', 'pensiun' => 'Pensiun',
        'diberhentikan' => 'Diberhentikan', 'meninggal' => 'Meninggal dunia', 'lainnya' => 'Lainnya'];

    /** Yang dicentang petugas; pinjaman & akun login dihitung sendiri oleh aplikasi. */
    public const PERIKSA = ['barang' => 'Barang inventaris sudah dikembalikan', 'serah_terima' => 'Tugas sudah diserahterimakan',
        'berkas' => 'Surat keterangan kerja / SK pemberhentian sudah diterbitkan'];
}
