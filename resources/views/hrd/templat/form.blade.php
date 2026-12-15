@extends('layouts.app')

@section('title', $baru ? 'Tambah Templat Gaji' : 'Ubah Templat '.$row->nama)

@section('content')
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('hrd.templat.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

        <form method="POST" action="{{ $baru ? route('hrd.templat.store') : route('hrd.templat.update', $row->id) }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @unless ($baru) @method('PUT') @endunless
            @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="nama" label="Nama templat" :value="$row->nama" required placeholder="mis. Guru Golongan III/a" />
                <x-field name="golongan" label="Golongan" :value="$row->golongan" hint="Disarankan otomatis untuk karyawan bergolongan sama." />
                <x-field name="jabatan" label="Jabatan" :value="$row->jabatan" />
                <label class="flex items-center gap-2 pt-7 text-sm text-gray-700"><input type="checkbox" name="aktif" value="1" @checked(old('aktif', $row->aktif))> Aktif</label>
            </div>

            <div>
                <h3 class="mb-2 font-semibold text-gray-900">Nominal komponen tetap</h3>
                <div class="divide-y divide-gray-100 rounded-lg border border-gray-200">
                    @forelse ($komponen as $k)
                        <div class="flex items-center justify-between gap-3 px-3 py-2">
                            <div class="text-sm">
                                <span class="font-medium text-gray-900">{{ $k->nama }}</span>
                                <span class="ml-1 rounded-full px-2 py-0.5 text-xs {{ $k->jenis === 'pendapatan' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ \App\Models\Hrd\KomponenGaji::JENIS[$k->jenis] }}</span>
                                @unless ($k->aktif)<span class="ml-1 text-xs text-gray-400">(nonaktif)</span>@endunless
                            </div>
                            <x-input-rupiah name="gaji[{{ $k->kode }}]" :value="$nilai[$k->kode] ?? null" lebar="w-44" placeholder="kosong = tidak ada" />
                        </div>
                    @empty
                        <p class="px-3 py-4 text-sm text-gray-400">Belum ada komponen tetap yang aktif — isi dulu di Komponen Gaji.</p>
                    @endforelse
                </div>
            </div>

            <x-field name="keterangan" label="Keterangan" :value="$row->keterangan" textarea />

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('hrd.templat.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $baru ? 'Simpan' : 'Perbarui' }}</button>
            </div>
        </form>
    </div>
@endsection
