<?php

namespace App\Support;

/**
 * Kewajiban isian data keluarga berdasarkan PENANGGUNG JAWAB (kolom `wali.kontak_utama`) —
 * satu sumber untuk portal wali (pendaftaran, Data Wali, verifikasi) dan formulir staf ERP
 * (keputusan user 23 Des 2026):
 *
 *  - Nama ayah & nama ibu SELALU wajib (orang tua yang sudah meninggal tetap ditulis namanya).
 *  - Penanggung jawab wajib LENGKAP: nama, nomor HP, email.
 *  - Ayah/ibu yang bukan penanggung jawab cukup namanya; HP & email tidak wajib.
 *  - Data "Wali" hanya wajib bila wali yang menjadi penanggung jawab.
 *
 * Hanya memberi aturan `required` untuk kunci yang wajib — aturan bentuk isian (email, panjang,
 * format HP) tetap milik pemanggil, lalu digabung dengan gabung().
 */
final class AturanPenanggungJawab
{
    public const PERAN = ['ayah', 'ibu', 'wali'];

    /**
     * @param  string  $awalan  awalan nama isian, mis. "wali_" di form calon santri ERP
     * @param  bool  $denganEmail  false bila email tak diisi di formulir itu (diperiksa terpisah)
     * @return array<string,list<string>> kunci isian => ['required']
     */
    public static function wajib(string $penanggungJawab, string $awalan = '', bool $denganEmail = true): array
    {
        $wajib = [$awalan.'nama_ayah' => ['required'], $awalan.'nama_ibu' => ['required']];
        if (in_array($penanggungJawab, self::PERAN, true)) {
            $wajib[$awalan."nama_{$penanggungJawab}"] = ['required'];
            $wajib[$awalan."telepon_{$penanggungJawab}"] = ['required'];
            if ($denganEmail) {
                $wajib[$awalan."email_{$penanggungJawab}"] = ['required'];
            }
        }

        return $wajib;
    }

    /**
     * Ganti 'nullable' menjadi 'required' pada kunci yang wajib.
     *
     * @param  array<string,mixed>  $aturan
     * @param  array<string,list<string>>  $wajib
     * @return array<string,mixed>
     */
    public static function gabung(array $aturan, array $wajib): array
    {
        foreach ($wajib as $kunci => $tambah) {
            $lama = array_values(array_filter((array) ($aturan[$kunci] ?? []), fn ($a) => ! in_array($a, ['nullable', 'required'], true)));
            $aturan[$kunci] = [...$tambah, ...$lama];
        }

        return $aturan;
    }
}
