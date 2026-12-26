@extends('layouts.app')

@section('title', 'Absensi Karyawan')

@section('content')
    @php
        $ubah = \App\Support\Akses::boleh('hrd-absensi', 'ubah');
        $selesaiLewat = $selesai->lt(\Illuminate\Support\Carbon::today());
        $tinjau = fn ($r) => $r['tanpa_nomor'] || $r['jumlah']['alpa'] || $r['jumlah']['tap_kurang'];
    @endphp
    <div x-data="rowFilter" x-cloak class="space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <div class="flex flex-wrap items-center justify-between gap-3">
            @include('hrd.absensi._tab')
            <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
                <input type="month" name="bulan" value="{{ $bulan }}" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm" aria-label="Bulan absensi">
                <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Tampilkan</button>
            </form>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
            <div>
                <h2 class="font-semibold text-gray-900">{{ $namaBulan }}</h2>
                <p class="text-gray-600">{{ $mulai->format('d/m/Y') }} s.d. {{ $selesai->format('d/m/Y') }}</p>
                @if ($kunci)<p class="mt-1 text-blue-800">Dikunci{{ $kunci->pengunci ? ' oleh '.$kunci->pengunci->nama : '' }}, {{ $kunci->dikunci_pada->format('d/m/Y H:i') }}.{{ $terpakai ? ' Sudah masuk paket gaji.' : '' }}</p>
                @elseif (! $adaTap)<p class="mt-1 text-amber-700">Belum ada data mesin untuk periode ini.</p>
                @elseif (! $selesaiLewat)<p class="mt-1 text-gray-600">Periodenya masih berjalan; bisa dikunci mulai {{ $selesai->copy()->addDay()->format('d/m/Y') }}.</p>@endif
                @if (! $kunci && $izinMenunggu)<p class="mt-1 text-amber-700">{{ $izinMenunggu }} izin belum diputus atasan. Selama belum disetujui, harinya tidak dihitung izin.</p>@endif
            </div>
            @if ($ubah && $kunci && ! $terpakai)
                <form method="POST" action="{{ route('hrd.absensi.buka') }}" data-confirm="Buka kunci absensi {{ $namaBulan }}? Paket gajinya tidak bisa diajukan sampai dikunci lagi.">@csrf <input type="hidden" name="bulan" value="{{ $bulan }}">
                    <button class="rounded-lg border border-gray-300 px-3 py-2 hover:bg-gray-50">Buka kunci</button></form>
            @elseif ($ubah && ! $kunci && $adaTap && $selesaiLewat)
                <form method="POST" action="{{ route('hrd.absensi.kunci') }}" data-confirm="Kunci absensi {{ $namaBulan }}? Tercatat {{ $total('telat_kali') }} kali telat dan {{ $total('alpa') }} hari tanpa keterangan{{ $izinMenunggu ? ', dan '.$izinMenunggu.' izin belum diputus' : '' }}. Potongannya masuk ke slip gaji.">@csrf <input type="hidden" name="bulan" value="{{ $bulan }}">
                    <button class="rounded-lg bg-brand px-3 py-2 font-semibold text-white hover:bg-brand-dark">Kunci absensi</button></form>
            @endif
        </div>

        <x-filter-bar placeholder="Cari nama / bagian…" />
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-3 py-3">Nama</th><th class="px-3 py-3">Bagian</th><th class="px-3 py-3">Tinjau</th><th class="px-3 py-3 text-right">Hari kerja</th><th class="px-3 py-3 text-right">Hadir</th><th class="px-3 py-3 text-right">Tanpa ket.</th><th class="px-3 py-3 text-right">Telat</th><th class="px-3 py-3 text-right">Pulang awal</th><th class="px-3 py-3">Izin</th></tr>
                    <tr class="bg-white"><x-fcol :col="0" /><x-fcol :col="1" /><x-fcol :col="2" type="select" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rekap as $kode => $r)
                        @php $j = $r['jumlah']; @endphp
                        <tr data-row>
                            <td class="px-3 py-2"><a href="{{ route('hrd.absensi.show', [$kode, 'bulan' => $bulan]) }}" class="font-medium text-brand hover:underline">{{ $r['karyawan']->nama }}</a></td>
                            <td class="px-3 py-2 text-gray-600">{{ $r['karyawan']->bagian?->nama_bagian ?? '—' }}</td>
                            <td class="px-3 py-2 text-xs">@if ($r['tanpa_nomor'])<span class="whitespace-nowrap text-red-700">Nomor mesin kosong</span>@elseif ($tinjau($r))<span class="text-amber-700">Perlu</span>@else<span class="text-gray-400">—</span>@endif</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $j['hari_kerja'] }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $j['hadir'] }}@if ($j['tap_kurang'])<span class="block whitespace-nowrap text-xs text-amber-700">{{ $j['tap_kurang'] }} tap kurang</span>@endif</td>
                            <td class="px-3 py-2 text-right tabular-nums {{ $j['alpa'] ? 'font-semibold text-red-700' : 'text-gray-400' }}">{{ $j['alpa'] }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">@if ($j['telat_kali']){{ $j['telat_kali'] }}×<span class="block whitespace-nowrap text-xs text-gray-500">{{ number_format($j['telat_menit'], 0, ',', '.') }} menit</span>@else<span class="text-gray-400">0</span>@endif</td>
                            <td class="px-3 py-2 text-right tabular-nums {{ $j['pulang_cepat_kali'] ? '' : 'text-gray-400' }}">{{ $j['pulang_cepat_kali'] ? $j['pulang_cepat_kali'].'×' : 0 }}</td>
                            <td class="px-3 py-2 text-gray-600">{{ collect(['sakit', 'izin', 'cuti', 'dinas'])->filter(fn ($s) => $j[$s])->map(fn ($s) => $j[$s].' '.$s)->implode(', ') ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-8 text-center text-gray-500">Tidak ada karyawan pada bulan ini.</td></tr>
                    @endforelse
                    <tr data-empty style="display:none"><td colspan="9" class="px-4 py-8 text-center text-gray-500">Tidak ada yang cocok.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection
