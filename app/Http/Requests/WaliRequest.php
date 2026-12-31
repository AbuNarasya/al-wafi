<?php

namespace App\Http\Requests;

use App\Support\AturanPenanggungJawab;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi Wali (satu wali = satu keluarga). nama & telepon SALINAN kontak utama
 * (diisi service), jadi tidak divalidasi di sini. Kewajiban isian mengikuti kontak
 * utama / penanggung jawab lewat AturanPenanggungJawab (sama dengan portal, 23 Des 2026):
 * nama ayah & ibu selalu, penanggung jawab lengkap (nama, HP, email).
 */
class WaliRequest extends FormRequest
{
    public const PENDAPATAN = ['di_bawah_5', 'juta_5_10', 'juta_10_15', 'juta_15_25', 'di_atas_25'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Checkbox → boolean sungguhan agar validated() & cast model konsisten.
        // Saklar umum mati: centangnya tak tampil di form, jadi izin yang tersimpan dibiarkan apa adanya.
        // Staf hanya bisa MEMATIKAN: mengaktifkan wajib memilih prioritas, dan itu dilakukan wali di SANAD.
        \App\Services\Modules\AutoDebetService::nyala() && \App\Models\Wali::whereKey($this->route('id'))->value('auto_debet')
            ? $this->merge(['auto_debet' => $this->boolean('auto_debet')])
            : $this->offsetUnset('auto_debet');
    }

    public function rules(): array
    {
        $rules = [
            'kontak_utama' => ['required', Rule::in(['ayah', 'ibu', 'wali'])],
            'auto_debet' => ['boolean'],
            'nik' => ['nullable', 'string', 'max:255'],
            'alamat' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
        ];
        foreach (['ayah', 'ibu', 'wali'] as $p) {
            $rules["nama_{$p}"] = ['nullable', 'string', 'max:255'];
            $rules["telepon_{$p}"] = ['nullable', 'string', 'max:255'];
            $rules["email_{$p}"] = ['nullable', 'email', 'max:255'];
            $rules["pekerjaan_{$p}"] = ['nullable', 'string', 'max:255'];
            $rules["pendapatan_{$p}"] = ['nullable', Rule::in(self::PENDAPATAN)];
        }

        return AturanPenanggungJawab::gabung($rules, AturanPenanggungJawab::wajib((string) $this->input('kontak_utama')));
    }

    public function attributes(): array
    {
        $label = ['kontak_utama' => 'kontak utama (penanggung jawab)'];
        foreach (['ayah' => 'ayah', 'ibu' => 'ibu', 'wali' => 'wali'] as $p => $nama) {
            $label["nama_{$p}"] = "nama {$nama}";
            $label["telepon_{$p}"] = "no. HP {$nama}";
            $label["email_{$p}"] = "email {$nama}";
        }

        return $label;
    }
}
