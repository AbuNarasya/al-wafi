<?php

namespace App\Models\Hrd;

use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Paket gaji satu bulan (HRD Fase 6). Diolah lewat App\Services\Hrd\Penggajian (hitung, rahasia) dan
 * App\Services\Hrd\JurnalGaji (ajukan / setujui / tolak / batalkan — ringkasan jurnalnya TERBUKA).
 */
class PaketGaji extends Model
{
    protected $table = 'hrd_paket_gaji';

    public const STATUS = ['draf' => 'Draf', 'diajukan' => 'Diajukan', 'disetujui' => 'Disetujui',
        'sebagian' => 'Dibayar sebagian', 'dibayar' => 'Dibayar'];

    /** Sudah disetujui keuangan (jurnalnya terposting, angkanya final), apa pun keadaan pembayarannya. */
    public const FINAL = ['disetujui', 'sebagian', 'dibayar'];

    protected $fillable = ['periode', 'status', 'catatan', 'dibuat_oleh', 'dihitung_pada', 'ringkasan_jurnal',
        'diajukan_oleh', 'diajukan_pada', 'diputus_oleh', 'diputus_pada', 'catatan_keuangan', 'journal_entry_id', 'riwayat',
        'daftar_bayar', 'diserahkan_oleh', 'diserahkan_pada'];

    protected $casts = [
        'periode' => 'date:Y-m-d', 'dihitung_pada' => 'datetime', 'diajukan_pada' => 'datetime', 'diputus_pada' => 'datetime',
        'ringkasan_jurnal' => 'array', 'riwayat' => 'array',
        'daftar_bayar' => 'array', 'diserahkan_pada' => 'datetime',
    ];

    public function slip(): HasMany
    {
        return $this->hasMany(SlipGaji::class, 'id_paket');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh', 'id_pengguna');
    }

    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh', 'id_pengguna');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh', 'id_pengguna');
    }

    /** Orang HRD yang menyerahkan daftar gaji bersih ke keuangan (cara A). */
    public function penyerah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diserahkan_oleh', 'id_pengguna');
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** Gelombang pembayaran yang masih berlaku (diminta / siap / dibayar). */
    public function pembayaran(): HasMany
    {
        return $this->hasMany(PembayaranGaji::class, 'id_paket')->where('status', '!=', 'batal')->orderBy('gelombang');
    }

    public function final(): bool
    {
        return in_array($this->status, self::FINAL, true);
    }

    public function namaPeriode(): string
    {
        return self::namaBulan($this->periode);
    }

    public static function namaBulan(\Carbon\CarbonInterface $t): string
    {
        return \App\Http\Controllers\Hrd\SimulasiPph21Controller::BULAN[$t->month].' '.$t->year;
    }

    public function draf(): bool
    {
        return $this->status === 'draf';
    }

    /** Tambah satu peristiwa ke riwayat (tanpa menyimpan). */
    public function catat(string $aksi, ?User $oleh, ?string $catatan = null): void
    {
        $r = $this->riwayat ?? [];
        $r[] = ['waktu' => now()->toDateTimeString(), 'aksi' => $aksi, 'oleh' => $oleh?->nama, 'catatan' => $catatan];
        $this->riwayat = $r;
    }
}
