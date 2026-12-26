<?php

namespace App\Models\Hrd;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Izin, sakit, cuti, dinas luar karyawan — aturannya di Services\Hrd\IzinKaryawan. */
class Izin extends Model
{
    protected $table = 'hrd_izin';

    protected $guarded = ['id'];

    protected $casts = ['mulai' => 'date:Y-m-d', 'selesai' => 'date:Y-m-d', 'diputus_pada' => 'datetime'];

    public const JENIS = ['sakit' => 'Sakit', 'izin' => 'Izin tidak masuk', 'cuti' => 'Cuti', 'dinas' => 'Dinas luar',
        'datang_telat' => 'Izin datang terlambat', 'pulang_cepat' => 'Izin pulang lebih awal'];

    /** Jenis yang menggantikan kehadiran sehari penuh; dua lainnya hanya memaafkan telat / pulang cepat. */
    public const SEHARIAN = ['sakit', 'izin', 'cuti', 'dinas'];

    public const STATUS = ['diajukan' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'batal' => 'Dibatalkan'];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh', 'id_pengguna');
    }

    /** "12/12/2026" atau "12/12/2026 s.d. 14/12/2026" */
    public function rentang(): string
    {
        return $this->mulai->format('d/m/Y').($this->selesai->gt($this->mulai) ? ' s.d. '.$this->selesai->format('d/m/Y') : '');
    }
}
