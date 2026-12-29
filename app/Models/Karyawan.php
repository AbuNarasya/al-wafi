<?php

namespace App\Models;

use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\RiwayatKaryawan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Master karyawan. Sejak HRD Fase 2 membawa data kepegawaian TERBUKA (tanggal masuk, status, PTKP,
 * BPJS, …); NPWP & rekening gaji ada di relasi `rahasia` (terenkripsi brankas HRD).
 *
 * CATATAN: jangan menambah method yang namanya sama dengan nama kolom
 * (kode/nama/status/…): Eloquent akan menyangkanya relasi pada objek baru.
 */
class Karyawan extends Model
{
    protected $table = 'karyawan';

    protected $primaryKey = 'kode';

    public $incrementing = false;

    protected $keyType = 'string';

    public const STATUS_KEPEGAWAIAN = [
        'tetap' => 'Pegawai Tetap',
        'kontrak' => 'Kontrak (PKWT)',
        'honorer' => 'Honorer / Tidak Tetap',
        'percobaan' => 'Masa Percobaan',
    ];

    /** Status PTKP untuk PPh 21: TK = tidak kawin, K = kawin; angka = jumlah tanggungan (maks 3). */
    public const STATUS_PTKP = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    public const JENIS_KELAMIN = ['L' => 'Laki-laki', 'P' => 'Perempuan'];

    /** Kolom kepegawaian terbuka (HRD Fase 2) beserta labelnya — dipakai form, impor, dan riwayat. */
    public const KOLOM_HRD = [
        'tanggal_masuk' => 'Tanggal Masuk',
        'tanggal_keluar' => 'Tanggal Keluar',
        'status_kepegawaian' => 'Status Kepegawaian',
        'golongan' => 'Golongan',
        'kode_unit' => 'Unit Bisnis',
        'jenis_kelamin' => 'Jenis Kelamin',
        'status_ptkp' => 'Status PTKP',
        'no_bpjs_kesehatan' => 'No. BPJS Kesehatan',
        'no_bpjs_ketenagakerjaan' => 'No. BPJS Ketenagakerjaan',
    ];

    /** Kolom dasar (sudah ada sebelum HRD) beserta labelnya. */
    public const KOLOM_DASAR = [
        'nama' => 'Nama',
        'jabatan' => 'Jabatan',
        'kode_bagian' => 'Bagian',
        'id_pengguna' => 'Akun Login',
        'status' => 'Status',
        'keterangan' => 'Keterangan',
    ];

    protected $fillable = [
        'kode', 'nama', 'jabatan', 'kode_bagian', 'id_pengguna', 'status', 'keterangan',
        'tanggal_masuk', 'tanggal_keluar', 'status_kepegawaian', 'golongan', 'kode_unit',
        'jenis_kelamin', 'status_ptkp', 'no_bpjs_kesehatan', 'no_bpjs_ketenagakerjaan',
    ];

    protected $casts = [
        'tanggal_masuk' => 'date:Y-m-d',
        'tanggal_keluar' => 'date:Y-m-d',
        'bebas_absen' => 'boolean',
    ];

    public function bagian(): BelongsTo
    {
        return $this->belongsTo(Bagian::class, 'kode_bagian', 'kode_bagian');
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'kode_unit', 'kode_unit');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }

    public function pinjaman(): HasMany
    {
        return $this->hasMany(PinjamanKaryawan::class, 'kode_karyawan', 'kode');
    }

    /** NPWP & rekening — kolomnya hanya terbaca saat brankas HRD terbuka. */
    public function rahasia(): HasOne
    {
        return $this->hasOne(KaryawanRahasia::class, 'kode_karyawan', 'kode');
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(RiwayatKaryawan::class, 'kode_karyawan', 'kode');
    }

    /** Alasan & daftar periksa saat berhenti (kosong bila dinonaktifkan tanpa lewat tab Karyawan Keluar). */
    public function catatanKeluar(): HasOne
    {
        return $this->hasOne(Hrd\KaryawanKeluar::class, 'kode_karyawan', 'kode');
    }

    /** Nama rute daftar tempat karyawan ini berada: aktif atau nonaktif (dipisah hanya saat HRD aktif). */
    public function ruteDaftar(): string
    {
        return config('hrd.aktif') && ($this->status ?? 'aktif') !== 'aktif' ? 'karyawan.nonaktif' : 'karyawan.index';
    }
}
