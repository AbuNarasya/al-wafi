@extends('layouts.app')

@section('title', $row->exists ? 'Ubah Kelompok Akun Barang' : 'Tambah Kelompok Akun Barang')

@section('content')
    <div class="mx-auto max-w-lg">
        <a href="{{ route('kelompok_akun_barang.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
        <form method="POST" action="{{ $row->exists ? route('kelompok_akun_barang.update', $row->kode) : route('kelompok_akun_barang.store') }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @if ($row->exists) @method('PUT') @endif

            <x-field name="nama" label="Nama Kelompok" :value="old('nama', $row->nama)" required placeholder="mis. Barang Dagang" />
            <x-field name="kode_coa" label="Akun Persediaan" :value="old('kode_coa', $row->kode_coa)" :options="$asetOptions" required
                     hint="Aset — nilai barang di gudang dan toko." />
            <x-field name="kode_coa_beban" label="Akun Beban Pemakaian" :value="old('kode_coa_beban', $row->kode_coa_beban)" :options="$labaRugiOptions" required
                     hint="Dipakai bila barang dipakai sendiri, bukan dijual." />
            <x-field name="kode_coa_selisih" label="Akun Selisih Persediaan" :value="old('kode_coa_selisih', $row->kode_coa_selisih)" :options="$labaRugiOptions" required
                     hint="Dipakai saat opname menemukan selisih." />

            <div>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="bawaan" value="0">
                    <input type="checkbox" name="bawaan" value="1" @checked(old('bawaan', $row->bawaan)) class="rounded border-gray-300">
                    Kelompok bawaan (terpilih sendiri di barang baru)
                </label>
                @error('bawaan')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <x-field name="status" label="Status" :value="old('status', $row->status ?? 'aktif')" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" required />

            @if ($row->exists && $row->barang_count > 0)
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                    Perubahan akun di sini langsung berlaku untuk {{ number_format($row->barang_count, 0, ',', '.') }} barang di kelompok ini. Jurnal yang sudah terbit tidak berubah.
                    Akun Persediaan tidak bisa diganti bila ada barangnya yang sudah punya riwayat stok.
                </p>
            @endif

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('kelompok_akun_barang.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
            </div>
        </form>
    </div>
@endsection