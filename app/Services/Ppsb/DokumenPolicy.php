<?php

namespace App\Services\Ppsb;

/**
 * Kebijakan dokumen santri. Jenis MENENTUKAN tahapnya (bukan dikirim klien).
 * Dokumen pasca_lulus hanya boleh diunggah setelah calon dinyatakan lulus.
 */
final class DokumenPolicy
{
    public const TAHAP_DOKUMEN = [
        'ktp_ayah' => 'registrasi', 'ktp_ibu' => 'registrasi', 'ktp_wali' => 'registrasi',
        'akta_kelahiran' => 'registrasi', 'kartu_keluarga' => 'registrasi', 'foto' => 'registrasi',
        // Berkas pindahan dibawa saat mendaftar → tahap registrasi (opsional, hanya untuk calon pindahan).
        'surat_keterangan_aktif' => 'registrasi', 'surat_keterangan_kelakuan_baik' => 'registrasi',
        'rapot_terakhir' => 'registrasi',
        'surat_keterangan_sekolah' => 'pasca_lulus', 'hasil_medcheck' => 'pasca_lulus', 'lainnya' => 'pasca_lulus',
    ];

    public const LABEL_DOKUMEN = [
        'ktp_ayah' => 'KTP Ayah', 'ktp_ibu' => 'KTP Ibu', 'ktp_wali' => 'KTP Wali',
        'akta_kelahiran' => 'Akta Kelahiran', 'kartu_keluarga' => 'Kartu Keluarga', 'foto' => 'Foto',
        'surat_keterangan_aktif' => 'Surat Keterangan Aktif',
        'surat_keterangan_kelakuan_baik' => 'Surat Keterangan Kelakuan Baik',
        'rapot_terakhir' => 'Rapot Terakhir',
        'surat_keterangan_sekolah' => 'Surat Keterangan Siswa Sekolah Sebelumnya',
        'hasil_medcheck' => 'Hasil Med Check', 'lainnya' => 'Dokumen Lainnya',
    ];

    /**
     * KELOMPOK tampilan checklist — beda dari TAHAP (yang menggerbangi kapan
     * boleh diunggah). Berkas pindahan bertahap "registrasi" tapi tampil di
     * kelompoknya sendiri karena hanya berlaku bagi calon pindahan.
     */
    public const KELOMPOK_DOKUMEN = [
        'ktp_ayah' => 'registrasi', 'ktp_ibu' => 'registrasi', 'ktp_wali' => 'registrasi',
        'akta_kelahiran' => 'registrasi', 'kartu_keluarga' => 'registrasi', 'foto' => 'registrasi',
        'surat_keterangan_aktif' => 'pindahan', 'surat_keterangan_kelakuan_baik' => 'pindahan',
        'rapot_terakhir' => 'pindahan',
        'surat_keterangan_sekolah' => 'pasca_lulus', 'hasil_medcheck' => 'pasca_lulus', 'lainnya' => 'pasca_lulus',
    ];

    public const LABEL_KELOMPOK = [
        'registrasi' => 'Berkas Registrasi',
        'pindahan' => 'Berkas Pindahan Dari Sekolah Asal',
        'pasca_lulus' => 'Berkas Setelah Lulus',
    ];

    private const SUDAH_LULUS = ['diterima', 'lolos_kesehatan', 'siap_aktivasi', 'aktif', 'alumni'];

    /**
     * Berkas yang DIHITUNG untuk penanda kelengkapan di daftar santri (12 Nov 2026) — keenam berkas
     * registrasi, sama dengan hitungan "x dari 6 berkas registrasi" di portal wali. Tak dihitung: berkas
     * pindahan (opsional) dan "Dokumen Lainnya". Berkas pasca-lulus baru dihitung setelah calon lulus.
     */
    public const WAJIB_REGISTRASI = ['ktp_ayah', 'ktp_ibu', 'ktp_wali', 'akta_kelahiran', 'kartu_keluarga', 'foto'];

    public const WAJIB_PASCA_LULUS = ['surat_keterangan_sekolah', 'hasil_medcheck'];

    public const ATURAN = ['wajib' => 'Wajib', 'opsional' => 'Opsional', 'tidak' => 'Tidak diminta'];

    public const KELOMPOK_SANTRI = ['baru' => 'Santri baru', 'pindahan' => 'Santri pindahan'];

    /** Jenis yang bisa diatur di PPSB › Setting Awal › Berkas Pendaftaran ("Dokumen Lainnya" selalu opsional). */
    public static function jenisDiatur(): array
    {
        return array_values(array_diff(array_keys(self::TAHAP_DOKUMEN), ['lainnya']));
    }

    /** Aturan bawaan (= aturan sebelum 21 Des 2026) — dipakai bila barisnya belum ada. */
    public static function aturanBawaan(string $jenis, string $kelompok): string
    {
        if (in_array($jenis, [...self::WAJIB_REGISTRASI, ...self::WAJIB_PASCA_LULUS], true)) {
            return 'wajib';
        }
        if (self::KELOMPOK_DOKUMEN[$jenis] === 'pindahan') {
            return $kelompok === 'pindahan' ? 'opsional' : 'tidak';
        }

        return 'opsional';
    }

    /**
     * Aturan berkas per kelompok santri dari tabel `aturan_berkas_pendaftaran` (21 Des 2026), dihafal per
     * permintaan lewat once() (dibersihkan saat aturan disimpan).
     *
     * @return array<string, array<string,string>>  [kelompok][jenis] => wajib|opsional|tidak
     */
    public static function aturan(): array
    {
        return once(function () {
            $tersimpan = \Illuminate\Support\Facades\DB::table('aturan_berkas_pendaftaran')->get(['jenis', 'kelompok_santri', 'aturan'])
                ->groupBy('kelompok_santri')->map(fn ($g) => $g->pluck('aturan', 'jenis'));
            $hasil = [];
            foreach (array_keys(self::KELOMPOK_SANTRI) as $k) {
                foreach (array_keys(self::TAHAP_DOKUMEN) as $jenis) {
                    $hasil[$k][$jenis] = $jenis === 'lainnya' ? 'opsional' : ($tersimpan[$k][$jenis] ?? self::aturanBawaan($jenis, $k));
                }
            }

            return $hasil;
        });
    }

    /** Kode jalur bertanda "jalur santri pindahan". @return list<string> */
    public static function jalurPindahan(): array
    {
        return once(fn () => \App\Models\JalurPendaftaran::where('pindahan', true)->pluck('kode')->all());
    }

    public static function kelompokSantri(\App\Models\Santri $santri): string
    {
        return in_array((string) $santri->jalur, self::jalurPindahan(), true) ? 'pindahan' : 'baru';
    }

    /** Aturan satu jenis berkas untuk santri ini (KTP Wali tak diminta dari keluarga tanpa wali tersendiri). */
    public static function aturanUntuk(\App\Models\Santri $santri, string $jenis): string
    {
        if ($jenis === 'ktp_wali' && ! self::perluKtpWali($santri->wali)) {
            return 'tidak';
        }

        return self::aturan()[self::kelompokSantri($santri)][$jenis] ?? 'opsional';
    }

    /**
     * @param  bool  $perluKtpWali  false = keluarga tanpa wali tersendiri (lihat perluKtpWali) → KTP Wali tak diminta
     * @param  string  $kelompok  baru|pindahan — aturan wajibnya diatur petugas (aturan())
     * @return list<string>
     */
    public static function wajib(string $statusSantri, bool $perluKtpWali = true, string $kelompok = 'baru'): array
    {
        $lulus = in_array($statusSantri, self::SUDAH_LULUS, true);
        $daftar = [];
        foreach (self::aturan()[$kelompok] ?? [] as $jenis => $aturan) {
            if ($aturan !== 'wajib' || ($jenis === 'ktp_wali' && ! $perluKtpWali)) {
                continue;
            }
            // Berkas pasca-lulus baru dituntut setelah calon lulus.
            if (self::TAHAP_DOKUMEN[$jenis] === 'pasca_lulus' && ! $lulus) {
                continue;
            }
            $daftar[] = $jenis;
        }

        return $daftar;
    }

    /**
     * KTP Wali hanya diminta bila keluarga punya WALI TERSENDIRI (keputusan user 7 Des 2026): kontak utamanya "wali"
     * atau nama wali diisi. Wali = ayah/ibu sendiri → KTP ayah/ibu sudah mencukupi.
     */
    public static function perluKtpWali(?\App\Models\Wali $wali): bool
    {
        return $wali !== null && ($wali->kontak_utama === 'wali' || trim((string) $wali->nama_wali) !== '');
    }

    /** Daftar berkas wajib untuk SATU santri — status & keluarganya ikut menentukan. @return list<string> */
    public static function wajibUntuk(\App\Models\Santri $santri): array
    {
        return self::wajib((string) $santri->status, self::perluKtpWali($santri->wali), self::kelompokSantri($santri));
    }

    /** @return array{boleh:bool,alasan?:string} */
    public static function bolehUnggah(string $jenis, string $statusSantri): array
    {
        if ((self::TAHAP_DOKUMEN[$jenis] ?? null) === 'pasca_lulus' && ! in_array($statusSantri, self::SUDAH_LULUS, true)) {
            return ['boleh' => false, 'alasan' => "\"".(self::LABEL_DOKUMEN[$jenis] ?? $jenis)."\" baru diminta setelah calon dinyatakan lulus. Selesaikan dulu tahap pengumuman."];
        }

        return ['boleh' => true];
    }
}
