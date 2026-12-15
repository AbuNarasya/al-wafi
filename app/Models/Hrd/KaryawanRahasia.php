<?php

namespace App\Models\Hrd;

use App\Casts\RahasiaHrd;
use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * NPWP & rekening gaji karyawan — terenkripsi kunci data brankas HRD (Fase 2).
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
        'npwp' => 'NPWP',
        'nama_bank' => 'Nama Bank',
        'no_rekening' => 'Nomor Rekening',
        'atas_nama_rekening' => 'Atas Nama Rekening',
    ];

    protected $fillable = ['kode_karyawan', 'npwp', 'nama_bank', 'no_rekening', 'atas_nama_rekening'];

    protected $casts = [
        'npwp' => RahasiaHrd::class,
        'nama_bank' => RahasiaHrd::class,
        'no_rekening' => RahasiaHrd::class,
        'atas_nama_rekening' => RahasiaHrd::class,
    ];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }
}
