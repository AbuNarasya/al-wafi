<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Log akses brankas HRD — siapa membuka, mengunci, salah sandi, menyetujui, mencabut, memulihkan. */
class LogAkses extends Model
{
    protected $table = 'hrd_log_akses';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['dibuat_pada' => 'datetime'];

    public const KEJADIAN = [
        'siapkan' => 'Brankas disiapkan',
        'daftar' => 'Mendaftar sebagai anggota',
        'ajukan_pemeliharaan' => 'Mengajukan izin pemeliharaan',
        'setujui' => 'Menyetujui pemegang',
        'tolak' => 'Menolak permintaan',
        'cabut' => 'Mencabut pemegang',
        'buka' => 'Membuka brankas',
        'kunci' => 'Mengunci brankas',
        'sandi_salah' => 'Sandi brankas salah',
        'ganti_sandi' => 'Mengganti sandi brankas',
        'pulih_cadangan' => 'Memulihkan dengan kunci cadangan',
        'cadangan_salah' => 'Kode cadangan salah',
        'berakhir' => 'Izin pemeliharaan berakhir',
        'ganti_cadangan' => 'Mengganti kode cadangan',
        'rotasi' => 'Mengganti kunci data (rotasi)',
        'unduh' => 'Mencetak / mengunduh data gaji',
        'pengaturan' => 'Mengubah pengaturan HRD',
    ];

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
