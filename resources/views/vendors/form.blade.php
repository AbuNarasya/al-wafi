@extends('layouts.app')

@php $baru = ! $vendor->exists; @endphp

@section('title', $baru ? 'Tambah Vendor' : 'Ubah Vendor ' . $vendor->kode_vendor)

@section('content')
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('vendors.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
        <form method="POST" action="{{ $baru ? route('vendors.store') : route('vendors.update', $vendor) }}"
              x-data="{ metode: '{{ old('metode_pembayaran', $vendor->metode_pembayaran ?? 'tunai') }}' }"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @unless ($baru) @method('PUT') @endunless

            <div class="grid gap-4 sm:grid-cols-2">
                @if ($baru)
                    <x-field name="kode_vendor" label="Kode Vendor" :value="$vendor->kode_vendor" required />
                @else
                    <div><label class="mb-1 block text-sm font-medium text-gray-700">Kode Vendor</label>
                    <div class="rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-600">{{ $vendor->kode_vendor }}</div></div>
                @endif
                <x-field name="nama_vendor" label="Nama Vendor" :value="$vendor->nama_vendor" required />
            </div>

            <x-field name="kode_jenis_vendor" label="Jenis Vendor" :value="$vendor->kode_jenis_vendor" :options="$jenisOptions" required />
            <x-field name="alamat" label="Alamat" :value="$vendor->alamat" textarea />
            <x-field name="telepon" label="Telepon" :value="$vendor->telepon" />

            {{-- Dropdown pencarian mengabarkan pilihannya lewat peristiwa `pilih` (x-model tak sampai ke komponennya). --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <div @pilih="metode = $event.detail">
                    <x-field name="metode_pembayaran" label="Metode Pembayaran" :value="$vendor->metode_pembayaran ?? 'tunai'"
                             :options="['tunai' => 'Tunai', 'termin' => 'Termin']" />
                </div>
                <div x-show="metode === 'termin'" x-cloak
                     x-effect="if (metode !== 'termin') { const i = $el.querySelector('input'); if (i) i.value = ''; }">
                    <x-field name="termin_hari" label="Termin (hari)" type="number" :value="$vendor->termin_hari" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-field name="bank" label="Bank" :value="$vendor->bank" />
                <x-field name="no_rekening" label="No. Rekening" :value="$vendor->no_rekening" />
                <x-field name="atas_nama" label="Atas Nama" :value="$vendor->atas_nama" />
            </div>

            {{-- Penitip konsinyasi (30 Nov 2026): jadwal draf setoran otomatis. Kosong = disusun manual saja. --}}
            @if (\App\Support\Instans::modulHidup('konsinyasi'))
                <div class="rounded-lg border border-violet-200 bg-violet-50/50 p-3" x-data="{ periode: @js(old('konsinyasi_periode', $vendor->konsinyasi_periode ?? '')) }">
                    <div class="text-sm font-medium text-gray-700">Jadwal setoran konsinyasi <span class="font-normal text-gray-400">(bila vendor ini menitipkan barang)</span></div>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2">
                        <select name="konsinyasi_periode" x-model="periode" class="rounded-lg border-gray-300 text-sm">
                            <option value="">— tanpa jadwal (manual) —</option>
                            <option value="mingguan">Mingguan</option>
                            <option value="bulanan">Bulanan</option>
                        </select>
                        <select name="konsinyasi_hari" x-show="periode === 'mingguan'" :disabled="periode !== 'mingguan'" class="rounded-lg border-gray-300 text-sm">
                            @foreach (\App\Services\Modules\KonsinyasiService::HARI as $n => $h)
                                <option value="{{ $n }}" @selected((int) old('konsinyasi_hari', $vendor->konsinyasi_hari) === $n)>setiap {{ $h }}</option>
                            @endforeach
                        </select>
                        <select name="konsinyasi_hari" x-show="periode === 'bulanan'" :disabled="periode !== 'bulanan'" class="rounded-lg border-gray-300 text-sm">
                            @for ($n = 1; $n <= 28; $n++)
                                <option value="{{ $n }}" @selected((int) old('konsinyasi_hari', $vendor->konsinyasi_hari) === $n)>setiap tanggal {{ $n }}</option>
                            @endfor
                        </select>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Pada hari itu sistem menyusun draf setoran atas barang titipan yang laku s.d. kemarin.</p>
                    @error('konsinyasi_hari')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            @endif

            <x-field name="status" label="Status" :value="$vendor->status ?? 'aktif'"
                     :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" />

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('vendors.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $baru ? 'Simpan' : 'Perbarui' }}</button>
            </div>
        </form>
    </div>
@endsection
