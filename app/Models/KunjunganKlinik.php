<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kunjungan santri ke klinik — lihat migrasi 000092 & KlinikService. */
class KunjunganKlinik extends Model
{
    protected $table = 'kunjungan_klinik';

    protected $guarded = ['id'];

    public const TINDAK_LANJUT = [
        'kembali_kelas' => 'Kembali ke kelas', 'istirahat_asrama' => 'Istirahat di asrama', 'dirawat' => 'Observasi di UKS',
        'dirujuk' => 'Dirujuk ke rumah sakit', 'dijemput' => 'Dijemput wali',
    ];

    protected function casts(): array
    {
        return ['datang_pada' => 'datetime', 'selesai_pada' => 'datetime', 'suhu' => 'decimal:1', 'berat' => 'decimal:1'];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'id_santri');
    }

    public function obat(): HasMany
    {
        return $this->hasMany(ObatKunjunganKlinik::class, 'id_kunjungan')->orderBy('id');
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(TagihanSantri::class, 'id_tagihan');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_pengguna');
    }

    /**
     * Lama santri istirahat di klinik (menit) — hanya untuk tindak lanjut `dirawat`: dari datang sampai selesai,
     * atau sampai sekarang bila masih dirawat. Kunjungan biasa (konsultasi) → null.
     */
    public function menitDiKlinik(): ?int
    {
        if ($this->tindak_lanjut !== 'dirawat') {
            return null;
        }

        return max(0, (int) $this->datang_pada->diffInMinutes($this->selesai_pada ?? now(), true));
    }

    /** "2 jam 10 menit" / "45 menit" / "1 hari 3 jam" (ikut bahasa portal). */
    public static function teksDurasi(int $menit): string
    {
        $hari = intdiv($menit, 1440);
        $jam = intdiv($menit % 1440, 60);
        $mnt = $menit % 60;
        $bagian = array_filter([
            $hari ? __(':n hari', ['n' => $hari]) : null,
            $jam ? __(':n jam', ['n' => $jam]) : null,
            ! $hari && ($mnt || ! $jam) ? __(':n menit', ['n' => $mnt]) : null,
        ]);

        return implode(' ', $bagian);
    }

    public function labelTindakLanjut(): string
    {
        return self::TINDAK_LANJUT[$this->tindak_lanjut] ?? $this->tindak_lanjut;
    }
}
