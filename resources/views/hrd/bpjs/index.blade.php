@extends('layouts.app')

@section('title', 'BPJS Karyawan')

@section('content')
    @php
        $total = ['pegawai' => 0, 'yayasan' => 0];
        foreach ($rows as [$k, $h]) { $total['pegawai'] += $h['potongan_gaji']; $total['yayasan'] += $h['beban_yayasan']; }
    @endphp
    <div x-data="rowFilter" x-cloak>
        <p class="mb-3 text-sm text-gray-500">
            Iuran BPJS per karyawan aktif per <b>{{ $tanggal->format('d/m/Y') }}</b>. Dasar upah = komponen gaji bertanda
            "Dasar BPJS" (atau dasar upah pengganti). Bagian pegawai dipotong dari gaji; bagian yayasan menjadi beban.
        </p>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <x-filter-bar placeholder="Cari kode / nama…" />
            <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
                <label>Per tanggal <input type="date" name="per" value="{{ $tanggal->toDateString() }}" class="rounded border-gray-300 text-sm"></label>
                <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Tampilkan</button>
            </form>
        </div>
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Program</th><th class="px-4 py-3 text-right">Dasar upah</th><th class="px-4 py-3 text-right">Dipotong dari gaji</th><th class="px-4 py-3 text-right">Beban yayasan</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                    <tr class="bg-white"><x-fcol :col="0" /><x-fcol :col="1" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as [$k, $h])
                        <tr data-row class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono">{{ $k->kode }}</td>
                            <td class="px-4 py-3">{{ $k->nama }}</td>
                            <td class="px-4 py-3 text-xs text-gray-600">{{ $h['program'] ? implode(', ', array_map('strtoupper', array_keys($h['program']))) : '—' }}
                                @if ($h['tanpa_aturan'])<span class="text-amber-700">· tanpa aturan: {{ implode(', ', $h['tanpa_aturan']) }}</span>@endif</td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                @if ($h['dasar_upah'] > 0)@rp($h['dasar_upah'])@else<span class="text-amber-700">belum ada</span>@endif
                                @if ($h['pengganti'])<span class="block text-xs text-gray-500">pengganti</span>@endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-rose-700">@rp($h['potongan_gaji'])</td>
                            <td class="px-4 py-3 text-right tabular-nums">@rp($h['beban_yayasan'])</td>
                            <td class="px-4 py-3 text-right"><a href="{{ route('hrd.bpjs.show', $k->kode) }}" class="text-brand hover:underline">Atur</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Belum ada karyawan aktif.</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-gray-50 text-sm font-semibold">
                    <tr><td colspan="4" class="px-4 py-2">Total</td><td class="px-4 py-2 text-right tabular-nums text-rose-700">@rp($total['pegawai'])</td><td class="px-4 py-2 text-right tabular-nums">@rp($total['yayasan'])</td><td></td></tr>
                </tfoot>
            </table>
        </div>
    </div>
@endsection
