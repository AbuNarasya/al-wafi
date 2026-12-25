@extends('layouts.app')

@section('title', 'Gaji Karyawan')

@section('content')
    <div x-data="rowFilter" x-cloak>
    <p class="mb-3 text-sm text-gray-500">
        Gaji bulanan per karyawan yang berlaku per <b>{{ $tanggal->format('d/m/Y') }}</b> — sebelum PPh 21 &amp; BPJS (dihitung saat penggajian).
        Isian bulanan dan per satuan (lembur, insentif, THR) diisi tiap bulan di Proses Gaji.
    </p>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <x-filter-bar placeholder="Cari kode / nama…" />
        <form method="GET" class="flex flex-wrap items-center gap-2 text-sm" data-no-confirm>
            <label class="flex items-center gap-1">Per tanggal <input type="date" name="per" value="{{ $tanggal->toDateString() }}" class="rounded border-gray-300 text-sm"></label>
            <label class="flex items-center gap-1"><input type="checkbox" name="semua" value="1" @checked($semua)> termasuk nonaktif</label>
            <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Tampilkan</button>
        </form>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Golongan</th><th class="px-4 py-3">Bagian</th><th class="px-4 py-3 text-right">Pendapatan tetap</th><th class="px-4 py-3 text-right">Potongan tetap</th><th class="px-4 py-3 text-right">Selisih</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                <tr class="bg-white"><x-fcol :col="0" /><x-fcol :col="1" /><x-fcol :col="2" type="select" /><x-fcol :col="3" type="select" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as [$k, $rekap])
                    <tr data-row class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $k->kode }}</td>
                        <td class="px-4 py-3">{{ $k->nama }} @if ($k->status !== 'aktif')<span class="text-xs text-gray-400">(nonaktif)</span>@endif</td>
                        <td class="px-4 py-3 text-gray-600">{{ $k->golongan ?: '—' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $k->bagian?->nama_bagian ?? '—' }}</td>
                        @if ($rekap)
                            <td class="px-4 py-3 text-right tabular-nums">@rp($rekap['pendapatan'])</td>
                            <td class="px-4 py-3 text-right tabular-nums">@rp($rekap['potongan'])</td>
                            <td class="px-4 py-3 text-right font-medium tabular-nums">@rp($rekap['bersih'])</td>
                        @else
                            <td colspan="3" class="px-4 py-3 text-right"><span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">Belum diatur</span></td>
                        @endif
                        <td class="px-4 py-3 text-right"><a href="{{ route('hrd.gaji.show', $k->kode) }}" class="text-brand hover:underline">Atur</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">Belum ada karyawan.</td></tr>
                @endforelse
                <tr data-empty style="display:none"><td colspan="8" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
            </tbody>
        </table>
    </div>
    </div>
@endsection
