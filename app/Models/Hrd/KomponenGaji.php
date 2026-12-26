<?php

namespace App\Models\Hrd;

use Illuminate\Database\Eloquent\Model;

/** Master komponen gaji — TERBUKA: hanya struktur & cara hitung, tanpa angka per orang. */
class KomponenGaji extends Model
{
    protected $table = 'hrd_komponen_gaji';

    protected $primaryKey = 'kode';

    public $incrementing = false;

    protected $keyType = 'string';

    public const JENIS = ['pendapatan' => 'Pendapatan', 'potongan' => 'Potongan'];

    /** Diturunkan dari cara hitung; jangan diisi langsung. */
    public const SIFAT = ['tetap' => 'Tetap (sama tiap bulan)', 'tidak_tetap' => 'Tidak tetap (diisi per periode)'];

    public const CARA = [
        'tetap' => 'Nominal tetap per orang',
        'pendidikan' => 'Tabel menurut pendidikan',
        'masa_kerja' => 'Tabel menurut masa kerja',
        'jabatan' => 'Tabel menurut jabatan',
        'satuan' => 'Jumlah satuan × tarif',
        'persen' => 'Persentase komponen lain',
        'bulanan' => 'Nominal diketik tiap bulan',
        'absensi' => 'Potongan dari rekap absensi',
    ];

    /** Cara yang punya tabel tarif (hrd_tarif_komponen). */
    public const BERTARIF = ['pendidikan', 'masa_kerja', 'jabatan', 'satuan'];

    /** Cara yang boleh menjadi dasar persentase (persen dari persen = berputar). */
    public const DASAR_PERSEN = ['tetap', 'pendidikan', 'masa_kerja', 'jabatan'];

    public const MODE = ['otomatis' => 'Otomatis menurut cara hitung', 'manual' => 'Manual, diketik per orang'];

    public const DASAR_PRORATA = ['kerja' => 'Hari kerja', 'kalender' => 'Hari kalender'];

    public const OBJEK_PPH = ['teratur' => 'Teratur', 'tidak_teratur' => 'Tidak teratur (THR, bonus)'];

    protected $fillable = ['kode', 'nama', 'jenis', 'sifat', 'kena_pph', 'objek_pph', 'dasar_bpjs', 'kode_coa', 'urutan', 'aktif', 'keterangan',
        'cara_hitung', 'mode_bawaan', 'satuan', 'kode_dasar', 'persen', 'prorata', 'dasar_prorata', 'dari_absensi'];

    protected $casts = ['kena_pph' => 'boolean', 'dasar_bpjs' => 'boolean', 'aktif' => 'boolean', 'urutan' => 'integer', 'prorata' => 'boolean', 'dari_absensi' => 'boolean'];

    protected $attributes = ['cara_hitung' => 'tetap', 'mode_bawaan' => 'otomatis'];

    public static function sifatDari(string $cara): string
    {
        return in_array($cara, ['satuan', 'bulanan', 'absensi'], true) ? 'tidak_tetap' : 'tetap';
    }

    public function bertarif(): bool
    {
        return in_array($this->cara_hitung, self::BERTARIF, true);
    }

    /** Komponen bernominal tetap per orang yang aktif, urut slip — isi templat gaji. */
    public static function tetapAktif()
    {
        return static::where('cara_hitung', 'tetap')->where('aktif', true)->orderBy('urutan')->orderBy('kode')->get();
    }

    /** Komponen yang bisa diatur per karyawan (semua selain isian bulanan & potongan absensi), urut slip. */
    public static function perOrangAktif()
    {
        return static::whereNotIn('cara_hitung', ['bulanan', 'absensi'])->where('aktif', true)->orderBy('jenis')->orderBy('urutan')->orderBy('kode')->get();
    }

    /** Sudah dipakai? Kode & jenis lalu terkunci. */
    public function terpakai(): bool
    {
        foreach ([GajiKaryawan::class, TemplatGajiRinci::class, TarifKomponen::class, Pengalihan::class, Rapel::class] as $m) {
            if ($m::where('kode_komponen', $this->kode)->exists()) {
                return true;
            }
        }

        return static::where('kode_dasar', $this->kode)->exists();
    }
}
