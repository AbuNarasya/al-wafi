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

    /**
     * @param  bool  $perluKtpWali  false = keluarga tanpa wali tersendiri (lihat perluKtpWali) → KTP Wali tak diminta
     * @return list<string>
     */
    public static function wajib(string $statusSantri, bool $perluKtpWali = true): array
    {
        $daftar = in_array($statusSantri, self::SUDAH_LULUS, true)
            ? [...self::WAJIB_REGISTRASI, ...self::WAJIB_PASCA_LULUS] : self::WAJIB_REGISTRASI;

        return $perluKtpWali ? $daftar : array_values(array_diff($daftar, ['ktp_wali']));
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
        return self::wajib((string) $santri->status, self::perluKtpWali($santri->wali));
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
