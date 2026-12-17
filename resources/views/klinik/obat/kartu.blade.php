@extends('layouts.app')

@section('title', 'Kartu Stok — '.$o->nama)

@section('content')
    <a href="{{ route('klinik.obat.index', ['klinik' => $bagian]) }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Persediaan Obat</a>
    @include('klinik._tab', ['rute' => 'klinik.obat.kartu', 'param' => ['obat' => $o->id]])
    <div class="mb-4">
        <h2 class="text-lg font-semibold text-gray-900">{{ $o->nama }}</h2>
        <p class="text-sm text-gray-500">Stok {{ \App\Support\BagianKlinik::label($bagian) }} <b @class(['text-amber-700' => $stok?->menipis()])>{{ $stok?->stok ?? 0 }} {{ $o->satuan }}</b>
            · minimal {{ $stok?->stok_minimal ?: '—' }} · {{ $o->aktif ? 'Aktif' : 'Nonaktif' }}</p>
    </div>

    @if ($bolehUbah)
        <form method="POST" action="{{ route('klinik.obat.minimal') }}" class="mb-4 flex flex-wrap items-end gap-2 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            @csrf
            <input type="hidden" name="id_obat" value="{{ $o->id }}"><input type="hidden" name="klinik" value="{{ $bagian }}">
            <label><span class="text-xs text-gray-500">Stok minimal {{ \App\Support\BagianKlinik::label($bagian) }} (peringatan)</span>
                <input type="number" name="stok_minimal" min="0" required value="{{ $stok?->stok_minimal ?? 0 }}" class="w-40 rounded-lg border-gray-300 text-sm"></label>
            <button class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Simpan minimal</button>
        </form>
        <details class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <summary class="cursor-pointer text-sm font-semibold text-gray-800">Ubah data obat (berlaku untuk kedua klinik)</summary>
            <form method="POST" action="{{ route('klinik.obat.ubah', $o->id) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                @csrf @method('PUT')
                <label class="sm:col-span-2"><span class="text-xs text-gray-500">Nama obat *</span>
                    <input name="nama" required maxlength="150" value="{{ old('nama', $o->nama) }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
                <label><span class="text-xs text-gray-500">Satuan *</span>
                    <input name="satuan" required maxlength="30" value="{{ old('satuan', $o->satuan) }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
                <label><span class="text-xs text-gray-500">Keterangan</span>
                    <input name="keterangan" maxlength="500" value="{{ old('keterangan', $o->keterangan) }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="aktif" value="0">
                    <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $o->aktif))> Aktif (nonaktif = tidak bisa dipilih di kunjungan)</label>
                <div class="flex justify-end sm:col-span-2"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
            </form>
        </details>
    @endif

    @include('klinik.obat._mutasi', ['mutasi' => $mutasi, 'denganObat' => false])
    <div class="mt-3">{{ $mutasi->links() }}</div>
@endsection
