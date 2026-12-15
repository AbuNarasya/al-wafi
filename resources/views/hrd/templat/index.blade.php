@extends('layouts.app')

@section('title', 'Templat Gaji')

@section('content')
    <div x-data="rowFilter" x-cloak>
    <p class="mb-3 text-sm text-gray-500">
        Nominal bawaan per golongan / jabatan — dipakai sebagai <b>pengisi awal</b> saat menetapkan gaji karyawan.
        Mengubah templat tidak mengubah gaji yang sudah ditetapkan. Nominal tersimpan terenkripsi brankas.
    </p>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <x-filter-bar placeholder="Cari nama / golongan…" />
        <a href="{{ route('hrd.templat.create') }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Tambah Templat</a>
    </div>


    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Golongan</th><th class="px-4 py-3">Jabatan</th><th class="px-4 py-3 text-right">Pendapatan tetap</th><th class="px-4 py-3 text-right">Potongan tetap</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                <tr class="bg-white"><x-fcol :col="0" /><x-fcol :col="1" type="select" /><x-fcol :col="2" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol :col="5" type="select" /><x-fcol type="blank" /></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as [$t, $rekap])
                    <tr data-row class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $t->nama }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $t->golongan ?: '—' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $t->jabatan ?: '—' }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">@rp($rekap['pendapatan'])</td>
                        <td class="px-4 py-3 text-right tabular-nums">@rp($rekap['potongan'])</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $t->aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ $t->aktif ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('hrd.templat.edit', $t->id) }}" class="text-brand hover:underline">Ubah</a>
                                <form method="POST" action="{{ route('hrd.templat.destroy', $t->id) }}" data-confirm="Hapus templat {{ $t->nama }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada templat gaji.</td></tr>
                @endforelse
                <tr data-empty style="display:none"><td colspan="7" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
            </tbody>
        </table>
    </div>
    </div>
@endsection
