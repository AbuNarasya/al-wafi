<?php

namespace App\Services\Hrd;

use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Karyawan;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Penyimpanan data pegawai (HRD Fase 2) — satu pintu untuk form & impor, supaya RIWAYAT perubahan
 * selalu tercatat per kolom. Kolom rahasia (NPWP & rekening) dicatat "diubah" TANPA nilainya.
 */
final class DataKaryawan
{
    /**
     * @param  array<string,mixed>  $data  kolom terbuka karyawan (kode wajib bila $k null)
     * @param  array<string,?string>|null  $rahasia  null = rahasia tak disentuh; butuh brankas terbuka
     */
    public static function simpan(?Karyawan $k, array $data, ?array $rahasia, ?User $oleh, string $sumber = 'form'): Karyawan
    {
        return DB::transaction(function () use ($k, $data, $rahasia, $oleh, $sumber) {
            $baru = $k === null;
            $label = Karyawan::KOLOM_DASAR + Karyawan::KOLOM_HRD;
            $catat = [];

            if ($baru) {
                $k = Karyawan::create($data);
                $catat[] = ['kolom' => '*', 'nilai_lama' => null, 'nilai_baru' => null, 'rahasia' => false];
            } else {
                $sebelum = self::potret($k, array_keys($label));
                $k->fill(array_intersect_key($data, $label))->save();
                foreach (self::potret($k, array_keys($label)) as $kolom => $nilai) {
                    if ($nilai !== $sebelum[$kolom]) {
                        $catat[] = ['kolom' => $kolom, 'nilai_lama' => $sebelum[$kolom], 'nilai_baru' => $nilai, 'rahasia' => false];
                    }
                }
            }

            if ($rahasia !== null) {
                $r = $k->rahasia()->first() ?? new KaryawanRahasia(['kode_karyawan' => $k->kode]);
                $ada = $r->exists;
                foreach (KaryawanRahasia::KOLOM as $kolom => $_) {
                    if (! array_key_exists($kolom, $rahasia)) {
                        continue;
                    }
                    $nilai = self::normal($rahasia[$kolom]);
                    $lama = $ada ? self::normal($r->{$kolom}) : null;
                    if ($nilai !== $lama) {
                        $r->{$kolom} = $nilai;
                        $catat[] = ['kolom' => $kolom, 'nilai_lama' => null, 'nilai_baru' => null, 'rahasia' => true];
                    }
                }
                if ($r->isDirty()) {
                    $r->save();
                }
            }

            foreach ($catat as $c) {
                RiwayatKaryawan::create($c + [
                    'kode_karyawan' => $k->kode,
                    'id_pengguna' => $oleh?->id_pengguna,
                    'sumber' => $sumber,
                    'dibuat_pada' => now(),
                ]);
            }

            return $k;
        });
    }

    /** Label kolom untuk tampilan riwayat. */
    public static function label(string $kolom): string
    {
        return match (true) {
            $kolom === '*' => 'Data dibuat',
            $kolom === 'bpjs_program' => 'Program BPJS',
            $kolom === 'bpjs_dasar_upah' => 'Dasar upah BPJS',
            str_starts_with($kolom, 'profil:') => 'Profil: '.(['biodata' => 'Biodata'] + array_map(fn ($b) => $b[1], ProfilKaryawan::BAGIAN))[substr($kolom, 7)],
            str_starts_with($kolom, 'gaji:') => 'Gaji: '.(once(fn () => \App\Models\Hrd\KomponenGaji::pluck('nama', 'kode')->all())[substr($kolom, 5)] ?? substr($kolom, 5)),
            default => (Karyawan::KOLOM_DASAR + Karyawan::KOLOM_HRD + KaryawanRahasia::KOLOM)[$kolom] ?? $kolom,
        };
    }

    /** Nilai riwayat untuk dibaca manusia: kode bagian/unit/akun → nama, kunci pilihan → labelnya. */
    public static function tampil(string $kolom, ?string $nilai): string
    {
        if ($nilai === null) {
            return '—';
        }

        return match ($kolom) {
            'kode_bagian' => once(fn () => \App\Models\Bagian::pluck('nama_bagian', 'kode_bagian')->all())[$nilai] ?? $nilai,
            'kode_unit' => once(fn () => \App\Models\BusinessUnit::pluck('nama_unit', 'kode_unit')->all())[$nilai] ?? $nilai,
            'id_pengguna' => once(fn () => User::pluck('nama', 'id_pengguna')->all())[$nilai] ?? $nilai,
            'status_kepegawaian' => Karyawan::STATUS_KEPEGAWAIAN[$nilai] ?? $nilai,
            'jenis_kelamin' => Karyawan::JENIS_KELAMIN[$nilai] ?? $nilai,
            'status' => ucfirst($nilai),
            'tanggal_masuk', 'tanggal_keluar' => \Carbon\Carbon::parse($nilai)->format('d/m/Y'),
            default => $nilai,
        };
    }

    /** @return array<string,?string> */
    private static function potret(Karyawan $k, array $kolom): array
    {
        $hasil = [];
        foreach ($kolom as $c) {
            $hasil[$c] = self::normal($k->getAttribute($c));
        }

        return $hasil;
    }

    public static function normal(mixed $v): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if ($v === null) {
            return null;
        }
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
