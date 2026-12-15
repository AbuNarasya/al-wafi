<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Master komponen gaji (HRD Fase 3) — TERBUKA: hanya struktur, tanpa angka per orang. */
class KomponenGaji extends Model
{
    protected $table = 'hrd_komponen_gaji';

    protected $primaryKey = 'kode';

    public $incrementing = false;

    protected $keyType = 'string';

    public const JENIS = ['pendapatan' => 'Pendapatan', 'potongan' => 'Potongan'];

    public const SIFAT = ['tetap' => 'Tetap (sama tiap bulan)', 'tidak_tetap' => 'Tidak tetap (diisi per periode)'];

    public const OBJEK_PPH = ['teratur' => 'Teratur', 'tidak_teratur' => 'Tidak teratur (THR, bonus)'];

    protected $fillable = ['kode', 'nama', 'jenis', 'sifat', 'kena_pph', 'objek_pph', 'dasar_bpjs', 'kode_coa', 'urutan', 'aktif', 'keterangan'];

    protected $casts = ['kena_pph' => 'boolean', 'dasar_bpjs' => 'boolean', 'aktif' => 'boolean', 'urutan' => 'integer'];

    /** Komponen tetap yang aktif, urut slip — yang diatur per karyawan & di templat. */
    public static function tetapAktif()
    {
        return static::where('sifat', 'tetap')->where('aktif', true)->orderBy('urutan')->orderBy('kode')->get();
    }

    /** Sudah dipakai templat / gaji karyawan? Kode & jenis lalu terkunci. */
    public function terpakai(): bool
    {
        return GajiKaryawan::where('kode_komponen', $this->kode)->exists()
            || TemplatGajiRinci::where('kode_komponen', $this->kode)->exists();
    }
}
