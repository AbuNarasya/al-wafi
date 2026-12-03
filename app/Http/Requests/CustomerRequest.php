<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode_customer' => $this->isMethod('post')
                ? ['required', 'string', 'max:255', Rule::unique('customers', 'kode_customer')]
                : ['prohibited'],
            'nama_customer' => ['required', 'string', 'max:255'],
            'kode_jenis_customer' => ['required', 'string', Rule::exists('customer_types', 'kode_jenis_customer')],
            'kode_coa_pendapatan' => ['nullable', 'string', Rule::exists('coa_detail', 'kode_coa')],
            'kode_coa_piutang' => ['nullable', 'string', Rule::exists('coa_detail', 'kode_coa')],
            'alamat' => ['nullable', 'string'],
            'telepon' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            // Kasir Wafi Mart (3 Des 2026): belanja tempo & kartu saldo (karyawan).
            'boleh_tempo' => ['nullable', 'boolean'],
            'batas_tempo' => ['nullable', 'numeric', 'min:0'],
            'uid_kartu' => ['nullable', 'string', 'regex:/^[0-9A-Z]{4,64}$/',
                Rule::unique('customers', 'uid_kartu')->ignore($this->route('customer')?->kode_customer, 'kode_customer')],
            'kartu_diblokir' => ['nullable', 'boolean'],
            'batas_harian' => ['nullable', 'numeric', 'min:0'],
            'pin' => ['nullable', 'digits:6'],
            'hapus_pin' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'uid_kartu.unique' => 'Kartu ini sudah terdaftar atas nama pelanggan lain.',
            'uid_kartu.regex' => 'Nomor kartu tidak terbaca — tempelkan ulang kartunya.',
            'pin.digits' => 'PIN harus 6 digit angka.',
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['kode_coa_pendapatan', 'kode_coa_piutang', 'batas_tempo', 'batas_harian', 'pin'] as $f) {
            if ($this->input($f) === '') {
                $this->merge([$f => null]);
            }
        }
        if ($this->has('uid_kartu')) {
            $uid = trim((string) $this->input('uid_kartu'));
            $this->merge(['uid_kartu' => $uid === '' ? null : (\App\Services\Modules\KartuSantriService::bersihkanUid($uid) ?? $uid)]);
        }
    }

    public function tersimpan(): array
    {
        $fields = ['nama_customer', 'kode_jenis_customer', 'kode_coa_pendapatan', 'kode_coa_piutang', 'alamat', 'telepon', 'email', 'status'];
        // Isian kasir hanya terkirim bila modul kasir hidup (formulirnya ditampilkan) — tak terkirim = biarkan.
        if ($this->has('isian_kasir')) {
            $fields = [...$fields, 'batas_tempo', 'uid_kartu', 'batas_harian'];
        }
        $data = $this->safe()->only($fields);
        if ($this->has('isian_kasir')) {
            $data['boleh_tempo'] = $this->boolean('boleh_tempo');
            $data['kartu_diblokir'] = $this->boolean('kartu_diblokir');
        }
        if ($this->isMethod('post')) {
            $data['kode_customer'] = $this->input('kode_customer');
        }

        return $data;
    }
}
