<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class VendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode_vendor' => $this->isMethod('post')
                ? ['required', 'string', 'max:255', Rule::unique('vendors', 'kode_vendor')]
                : ['prohibited'],
            'nama_vendor' => ['required', 'string', 'max:255'],
            'kode_jenis_vendor' => ['required', 'string', Rule::exists('vendor_types', 'kode_jenis_vendor')],
            'alamat' => ['nullable', 'string'],
            'telepon' => ['nullable', 'string', 'max:255'],
            'metode_pembayaran' => ['required', Rule::in(['tunai', 'termin'])],
            'termin_hari' => ['nullable', 'integer', 'min:0'],
            'no_rekening' => ['nullable', 'string', 'max:255'],
            'bank' => ['nullable', 'string', 'max:255'],
            'atas_nama' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            // Jadwal setoran konsinyasi (30 Nov 2026): kosong = tanpa draf otomatis.
            'konsinyasi_periode' => ['nullable', Rule::in(['mingguan', 'bulanan'])],
            'konsinyasi_hari' => ['nullable', 'required_with:konsinyasi_periode', 'integer', 'min:1',
                $this->input('konsinyasi_periode') === 'mingguan' ? 'max:7' : 'max:28'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $v) {
                if ($this->input('metode_pembayaran') === 'termin' && ! $this->input('termin_hari')) {
                    $v->errors()->add('termin_hari', 'Termin (hari) wajib diisi untuk metode pembayaran Termin.');
                }
            },
        ];
    }

    public function tersimpan(): array
    {
        $fields = ['nama_vendor', 'kode_jenis_vendor', 'alamat', 'telepon', 'metode_pembayaran', 'termin_hari', 'no_rekening', 'bank', 'atas_nama', 'status'];
        if (\App\Support\Instans::modulHidup('konsinyasi')) {
            $fields = [...$fields, 'konsinyasi_periode', 'konsinyasi_hari'];
        }
        $data = $this->safe()->only($fields);
        if (array_key_exists('konsinyasi_periode', $data) && ! $data['konsinyasi_periode']) {
            $data['konsinyasi_periode'] = null;
            $data['konsinyasi_hari'] = null;
        }
        // Tunai tak mengenal jumlah hari — sisa angka termin lama dibuang (30 Nov 2026).
        if (($data['metode_pembayaran'] ?? null) !== 'termin') {
            $data['termin_hari'] = null;
        }
        if ($this->isMethod('post')) {
            $data['kode_vendor'] = $this->input('kode_vendor');
        }

        return $data;
    }
}
