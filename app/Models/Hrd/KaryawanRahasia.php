<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * NIK KTP, NPWP & rekening gaji karyawan — terenkripsi kunci data brankas HRD (Fase 2).
 * Membaca/menulis kolomnya saat brankas terkunci melempar BrankasTerkunci; karena itu dipisah dari
 * tabel `karyawan` yang dibaca bebas oleh modul ERP lain.
 * Menambah kolom rahasia baru → daftarkan juga di BrankasHrd::KOLOM_RAHASIA (untuk rotasi kunci).
 */
class KaryawanRahasia extends Model
{
    protected $table = 'hrd_karyawan_rahasia';

    protected $primaryKey = 'kode_karyawan';

    public $incrementing = false;

    protected $keyType = 'string';

    public const KOLOM = [
        'nik_ktp' => 'NIK KTP',
        'npwp' => 'NPWP',
        'nama_bank' => 'Nama Bank',
        'no_rekening' => 'Nomor Rekening',
        'atas_nama_rekening' => 'Atas Nama Rekening',
        'email' => 'Email (slip gaji)',
    ];

    protected $fillable = ['kode_karyawan', 'nik_ktp', 'npwp', 'nama_bank', 'no_rekening', 'atas_nama_rekening', 'email',
        'sandi_slip', 'email_terverifikasi_hash', 'email_terverifikasi_pada'];

    protected $casts = [
        'nik_ktp' => RahasiaHrd::class,
        'npwp' => RahasiaHrd::class,
        'nama_bank' => RahasiaHrd::class,
        'no_rekening' => RahasiaHrd::class,
        'atas_nama_rekening' => RahasiaHrd::class,
        'email' => RahasiaHrd::class,
        'sandi_slip' => RahasiaHrd::class,
        'email_terverifikasi_pada' => 'datetime',
    ];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }
}
