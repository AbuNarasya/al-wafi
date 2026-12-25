@extends('layouts.app')

@section('title', 'Komponen Gaji')

@section('content')
    @php $ya = fn ($b) => $b ? 'Ya' : '—'; @endphp
    <div x-data="rowFilter" x-cloak>
    <p class="mb-3 text-sm text-gray-500">
        Daftar komponen pendapatan &amp; potongan. Hanya struktur — tanpa angka per orang. Cara hitung menentukan
        nilai otomatisnya; nilai seseorang bisa diketik manual di Gaji Karyawan. Isian bulanan dan per satuan diisi tiap bulan di Proses Gaji.
    </p>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <x-filter-bar placeholder="Cari kode / nama…" />
        @if (\App\Support\Akses::boleh('hrd-komponen-gaji', 'buat'))
            <a href="{{ route('hrd.komponen.create') }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Tambah Komponen</a>
        @endif
    </div>


    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Cara hitung</th><th class="px-4 py-3">Kena PPh 21</th><th class="px-4 py-3">Dasar BPJS</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                <tr class="bg-white"><x-fcol :col="0" /><x-fcol :col="1" /><x-fcol :col="2" type="select" /><x-fcol :col="3" type="select" /><x-fcol :col="4" type="select" /><x-fcol :col="5" type="select" /><x-fcol :col="6" type="select" /><x-fcol type="blank" /></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $r)
                    <tr data-row class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-mono font-medium text-gray-900">{{ $r->kode }}</td>
                        <td class="px-4 py-3">{{ $r->nama }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $r->jenis === 'pendapatan' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">{{ \App\Models\Hrd\KomponenGaji::JENIS[$r->jenis] }}</span></td>
                        <td class="px-4 py-3 text-gray-600">{{ \App\Models\Hrd\KomponenGaji::CARA[$r->cara_hitung] }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $r->kena_pph ? ($r->objek_pph === 'tidak_teratur' ? 'Ya (tidak teratur)' : 'Ya') : '—' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $ya($r->dasar_bpjs) }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $r->aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->aktif ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                @if ($pemegang && $r->bertarif())<a href="{{ route('hrd.komponen.tarif', $r->kode) }}" class="whitespace-nowrap text-brand hover:underline">Tabel tarif</a>@endif
                                @if (\App\Support\Akses::boleh('hrd-komponen-gaji', 'ubah'))<a href="{{ route('hrd.komponen.edit', $r->kode) }}" class="text-brand hover:underline">Ubah</a>@endif
                                @if (\App\Support\Akses::boleh('hrd-komponen-gaji', 'hapus'))
                                    <form method="POST" action="{{ route('hrd.komponen.destroy', $r->kode) }}" data-confirm="Hapus komponen {{ $r->kode }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">Belum ada komponen gaji.</td></tr>
                @endforelse
                <tr data-empty style="display:none"><td colspan="8" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
            </tbody>
        </table>
    </div>
    </div>
@endsection
