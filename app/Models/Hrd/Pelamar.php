<?php

namespace App\Models\Hrd;

use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Pelamar sebuah lowongan. Penilai TIDAK melihat alamat, HP, email, maupun penawarannya. */
class Pelamar extends Model
{
    protected $table = 'hrd_pelamar';

    protected $guarded = [];

    protected $casts = ['tanggal_lahir' => 'date:Y-m-d', 'setuju_data_pada' => 'datetime', 'tahap_pada' => 'datetime',
        'tahun_lulus' => 'integer', 'simpan_bulan' => 'integer'];

    public const TAHAP = ['lamaran' => 'Lamaran', 'berkas' => 'Seleksi Berkas', 'tes' => 'Tes / Microteaching', 'wawancara' => 'Wawancara',
        'penawaran' => 'Penawaran', 'diterima' => 'Diterima', 'cadangan' => 'Cadangan', 'ditolak' => 'Ditolak'];

    /** Tahap yang dinilai penilai — sekaligus satu-satunya tahap pelamar tampak bagi mereka. */
    public const TAHAP_DINILAI = ['berkas', 'tes', 'wawancara'];

    public function lowongan(): BelongsTo
    {
        return $this->belongsTo(Lowongan::class, 'id_lowongan');
    }

    public function berkas(): HasMany
    {
        return $this->hasMany(PelamarBerkas::class, 'id_pelamar')->orderBy('id');
    }

    public function nilai(): HasMany
    {
        return $this->hasMany(PelamarNilai::class, 'id_pelamar');
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(PelamarRiwayat::class, 'id_pelamar')->orderByDesc('id');
    }

    public function penawaran(): HasOne
    {
        return $this->hasOne(Penawaran::class, 'id_pelamar');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'kode_karyawan', 'kode');
    }

    /** Yang boleh dilihat & dinilai pengguna itu: lowongannya sendiri, masih dibuka, sedang pada tahap yang dinilai. */
    public function scopeUntukPenilai(Builder $q, int $idPengguna): Builder
    {
        return $q->whereIn('tahap', self::TAHAP_DINILAI)
            ->whereHas('lowongan', fn ($l) => $l->where('status', 'dibuka')
                ->whereHas('penilai', fn ($p) => $p->where('users.id_pengguna', $idPengguna)));
    }

    /** Untuk penilai itu, tahap yang sekarang belum dinilainya. */
    public function scopeBelumDinilai(Builder $q, int $idPengguna): Builder
    {
        return $q->whereDoesntHave('nilai', fn ($n) => $n->where('id_pengguna', $idPengguna)->whereColumn('hrd_pelamar_nilai.tahap', 'hrd_pelamar.tahap'));
    }

    /** Tanggal data ini terhapus otomatis (null = sudah menjadi karyawan). */
    public function hapusPada(): ?\Illuminate\Support\Carbon
    {
        return $this->kode_karyawan ? null : $this->tahap_pada->copy()->addMonthsNoOverflow($this->simpan_bulan);
    }
}
