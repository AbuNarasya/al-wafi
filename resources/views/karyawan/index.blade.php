@extends('layouts.app')

@section('title', $hrd ? 'Karyawan Aktif' : 'Data Karyawan')

@section('content')
    @php $kolom = $hrd ? 8 : 6; @endphp
    <div x-data="rowFilter" x-cloak>
    <p class="mb-3 text-sm text-gray-500">
        @if ($hrd)
            {{ $rows->count() }} karyawan aktif. Yang sudah berhenti ada di
            <a href="{{ route('karyawan.nonaktif') }}" class="text-brand hover:underline">Karyawan Nonaktif</a>. NIK KTP, NPWP &amp; rekening gaji tersimpan terenkripsi di brankas HRD dan hanya tampil di layar ubah saat brankas terbuka.
        @else
            Master karyawan ringkas — dipakai modul Pinjaman Karyawan. Bagian di sini menentukan
            bagian mana yang memikul beban gajinya saat cicilan dipotong dari gaji.
        @endif
    </p>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <x-filter-bar placeholder="Cari kode / nama…" />
        <div class="flex flex-wrap gap-2">
            @if ($hrd && \App\Support\Akses::boleh('karyawan', 'buat') && \App\Support\Akses::boleh('karyawan', 'ubah'))
                <a href="{{ route('karyawan.impor') }}" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Impor dari Excel</a>
            @endif
            @if (\App\Support\Akses::boleh('karyawan', 'buat'))
                <a href="{{ route('karyawan.create') }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Tambah Karyawan</a>
            @endif
        </div>
    </div>

    @if (session('status'))<div class="mb-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</div>@endif

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Jabatan</th><th class="px-4 py-3">Bagian</th>
                    @if ($hrd)<th class="px-4 py-3">Kepegawaian</th><th class="px-4 py-3">Unit</th>@endif
                    <th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th>
                </tr>
                <tr class="bg-white">
                    <x-fcol :col="0" /><x-fcol :col="1" /><x-fcol :col="2" /><x-fcol :col="3" type="select" />
                    @if ($hrd)<x-fcol :col="4" type="select" /><x-fcol :col="5" type="select" /><x-fcol :col="6" type="select" />
                    @else<x-fcol :col="4" type="select" />@endif
                    <x-fcol type="blank" />
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $r)
                    <tr data-row class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $r->kode }}</td>
                        <td class="px-4 py-3">{{ $r->nama }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $r->jabatan ?: '—' }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $r->bagian?->nama_bagian ?? '—' }}</td>
                        @if ($hrd)
                            <td class="px-4 py-3 text-gray-500">{{ \App\Models\Karyawan::STATUS_KEPEGAWAIAN[$r->status_kepegawaian] ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-500">{{ $r->unitBisnis?->nama_unit ?? '—' }}</td>
                        @endif
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $r->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($r->status) }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                @if ($hrd && \App\Support\Akses::boleh('hrd-kepegawaian', 'lihat'))<a href="{{ route('hrd.profil.show', $r->kode) }}" class="text-brand hover:underline">Profil</a>@endif
                                @if (\App\Support\Akses::boleh('karyawan', 'ubah'))<a href="{{ route('karyawan.edit', $r->kode) }}" class="text-brand hover:underline">Ubah</a>@endif
                                @if (\App\Support\Akses::boleh('karyawan', 'hapus'))
                                    <form method="POST" action="{{ route('karyawan.destroy', $r->kode) }}" onsubmit="return confirm('Hapus karyawan {{ $r->kode }}?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $kolom }}" class="px-4 py-10 text-center text-gray-400">Belum ada karyawan.</td></tr>
                @endforelse
                <tr data-empty style="display:none"><td colspan="{{ $kolom }}" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
            </tbody>
        </table>
    </div>
    </div>
@endsection
