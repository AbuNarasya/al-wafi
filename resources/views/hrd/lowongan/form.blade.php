@extends('layouts.app')

@section('title', $row->exists ? 'Ubah Lowongan' : 'Lowongan Baru')

@section('content')
    @php
        $terbuka = $row->status === 'dibuka';
        $dipilih = array_map('intval', old('penilai', $row->exists ? $row->penilai->pluck('id_pengguna')->all() : []));
    @endphp
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ $row->exists ? route('hrd.lowongan.show', $row->id) : route('hrd.lowongan.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
        <form method="POST" action="{{ $row->exists ? route('hrd.lowongan.update', $row->id) : route('hrd.lowongan.store') }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf @if ($row->exists) @method('PUT') @endif
            @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
            @if ($terbuka)
                <p class="rounded bg-blue-50 px-3 py-2 text-sm text-blue-800">Lowongan <b>{{ $row->posisi }}</b> sudah disetujui, jadi posisi, jumlah, dan penempatannya terkunci.</p>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="posisi" label="Posisi" :value="$row->posisi" required placeholder="mis. Guru Matematika SMP" />
                    <x-field name="kebutuhan" label="Jumlah Dibutuhkan" type="number" min="1" :value="$row->kebutuhan" required />
                    <x-field name="kode_bagian" label="Bagian" :value="$row->kode_bagian" :options="$bagianOptions" />
                    <x-field name="kode_unit" label="Unit" :value="$row->kode_unit" :options="$unitOptions" />
                    <x-field name="id_jabatan" label="Jabatan" :value="$row->id_jabatan" :options="$jabatanOptions" />
                    <x-field name="simpan_bulan" label="Lama Data Pelamar Disimpan (bulan)" type="number" min="1" max="36" :value="$row->simpan_bulan" required
                             hint="Sesudahnya data pelamar yang tidak menjadi karyawan terhapus otomatis. Lamanya tertulis di formulir lamaran." />
                </div>
            @endif
            <x-field name="uraian" label="Uraian Pekerjaan" :value="$row->uraian" textarea />
            <x-field name="syarat" label="Syarat" :value="$row->syarat" textarea />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="batas_lamaran" label="Batas Lamaran" type="date" :value="$row->batas_lamaran?->format('Y-m-d')" required />
                <label class="flex items-center gap-2 text-sm text-gray-700 sm:pt-7">
                    <input type="checkbox" name="formulir_publik" value="1" @checked($errors->any() ? old('formulir_publik') : $row->formulir_publik)> Terima lamaran lewat formulir di internet
                </label>
            </div>
            <fieldset>
                <legend class="mb-1 text-sm font-medium text-gray-700">Penilai</legend>
                @if ($penilaiOptions)
                    <div class="grid max-h-48 gap-1 overflow-y-auto rounded-lg border border-gray-200 p-3 text-sm sm:grid-cols-2">
                        @foreach ($penilaiOptions as $id => $nama)
                            <label class="flex items-center gap-2"><input type="checkbox" name="penilai[]" value="{{ $id }}" @checked(in_array($id, $dipilih, true))> {{ $nama }}</label>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-gray-500">Belum ada pengguna dengan hak Penilai Pelamar Kerja (HRD). Mintalah hak itu kepada admin.</p>
                @endif
                <p class="mt-1 text-xs text-gray-500">Penilai hanya melihat pelamar lowongan ini, tanpa kontak dan tanpa gaji.</p>
            </fieldset>
            <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
        </form>
    </div>
@endsection
