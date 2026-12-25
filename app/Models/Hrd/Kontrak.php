<?php

namespace App\Models\Hrd;

use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Kontrak kerja. Pengingatnya (60 & 30 hari sebelum habis) tampil di Tugas Saya sampai diperpanjang / karyawan keluar. */
class Kontrak extends Model
{
    protected $table = 'hrd_kontrak';

    protected $guarded = [];

    protected $casts = ['mulai' => 'date:Y-m-d', 'selesai' => 'date:Y-m-d'];

    public const JENIS = ['pkwt' => 'Kontrak (PKWT)', 'percobaan' => 'Masa Percobaan', 'honorer' => 'Honorer', 'tetap' => 'Pegawai Tetap (PKWTT)'];

    public const AWAS_HARI = 60;

    public const MENDESAK_HARI = 30;

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(Dokumen::class, 'id_dokumen');
    }

    /** Kontrak TERBARU milik karyawan yang masih bekerja (kontrak lama yang sudah disambung tak ikut). */
    public function scopeTerkini(Builder $q): Builder
    {
        return $q->whereHas('karyawan', fn ($k) => $k->where('status', 'aktif')->whereNull('tanggal_keluar'))
            ->whereNotExists(fn ($n) => $n->from('hrd_kontrak as baru')->whereColumn('baru.kode_karyawan', 'hrd_kontrak.kode_karyawan')
                ->where(fn ($w) => $w->whereColumn('baru.mulai', '>', 'hrd_kontrak.mulai')
                    ->orWhere(fn ($s) => $s->whereColumn('baru.mulai', 'hrd_kontrak.mulai')->whereColumn('baru.id', '>', 'hrd_kontrak.id'))));
    }

    /** Terkini, berbatas waktu, habis dalam $hari hari ke depan atau SUDAH lewat; yang sudah diangkat tetap tak ikut. */
    public function scopePerluDitindak(Builder $q, int $hari = self::AWAS_HARI): Builder
    {
        return $q->terkini()->whereNotNull('selesai')->whereDate('selesai', '<=', today()->addDays($hari)->toDateString())
            ->whereHas('karyawan', fn ($k) => $k->where(fn ($w) => $w->whereNull('status_kepegawaian')->orWhere('status_kepegawaian', '!=', 'tetap')));
    }

    /** Sisa hari sampai kontrak habis (negatif = sudah lewat; null = tanpa batas). */
    public function sisaHari(): ?int
    {
        return $this->selesai ? (int) today()->diffInDays(Carbon::parse($this->selesai->format('Y-m-d')), false) : null;
    }
}
