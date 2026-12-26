<?php

namespace App\Models\Concerns;

use App\Models\Karyawan;
use App\Models\Santri;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemilik cucian = SANTRI atau KARYAWAN peserta laundry (HRD Lanjutan tahap C) — tepat satu, dijaga CHECK di database.
 * Kelebihan santri jadi tagihan wali; kelebihan karyawan dipotong dari gajinya.
 */
trait BerpemilikLaundry
{
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'id_santri', 'id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    public function pemilik(): Santri|Karyawan|null
    {
        return $this->kode_karyawan ? $this->karyawan : $this->santri;
    }

    public function milikKaryawan(): bool
    {
        return $this->kode_karyawan !== null;
    }

    public function namaPemilik(): string
    {
        return (string) $this->pemilik()?->nama;
    }

    /** Keterangan pendek di belakang nama: kelas (atau NIS) santri, atau "Karyawan". */
    public function ketPemilik(): string
    {
        return $this->milikKaryawan() ? 'Karyawan' : (string) ($this->santri?->kelas?->nama ?? $this->santri?->nis);
    }

    /** Keterangan lengkap: NIS · kelas (atau jenjang), atau "Karyawan". */
    public static function sebutPemilik(Santri|Karyawan|null $p): string
    {
        if ($p instanceof Karyawan) {
            return 'Karyawan';
        }

        return implode(' · ', array_filter([$p?->nis, $p?->kelas?->nama ?? $p?->jenjang?->nama]));
    }

    public function scopeMilik(Builder $q, Santri|Karyawan $p): Builder
    {
        return $p instanceof Karyawan ? $q->where('kode_karyawan', $p->kode) : $q->where('id_santri', $p->id);
    }

    /** @param  string|list<string>  $jk  jenis kelamin pemilik (pembagi laundry ikhwan / akhwat) */
    public function scopeBagianJk(Builder $q, string|array $jk): Builder
    {
        return $q->where(fn ($w) => $w->whereHas('santri', fn ($s) => $s->whereIn('jenis_kelamin', (array) $jk))
            ->orWhereHas('karyawan', fn ($k) => $k->whereIn('jenis_kelamin', (array) $jk)));
    }

    /** Pencarian bebas: nomor kantong, nama pemilik, atau NIS. */
    public function scopeCariKantong(Builder $q, string $cari): Builder
    {
        return $q->where(fn ($x) => $x->where('nomor', 'ilike', "%{$cari}%")
            ->orWhereHas('santri', fn ($s) => $s->where('nama', 'ilike', "%{$cari}%")->orWhere('nis', 'ilike', "%{$cari}%"))
            ->orWhereHas('karyawan', fn ($k) => $k->where('nama', 'ilike', "%{$cari}%")));
    }
}
