@extends('layouts.app')

@section('title', 'Dashboard Klinik')

@section('content')
    @include('klinik._tab', ['rute' => 'klinik.dashboard'])
    @php
        $kartu = 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm';
        $maks = max(1, $tren->max());
        $label = \App\Models\KunjunganKlinik::TINDAK_LANJUT;
    @endphp

    <div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-5">
        @foreach ([['Kunjungan hari ini', $ringkas['kunjungan'], 'text-gray-900'], ['Sedang observasi di UKS', $ringkas['observasi'], 'text-amber-700'],
            ['Dirujuk hari ini', $ringkas['dirujuk'], 'text-red-700'], ['Dijemput hari ini', $ringkas['dijemput'], 'text-red-700'],
            ['Kunjungan bulan ini', $ringkas['bulan'], 'text-gray-900']] as [$judul, $nilai, $warna])
            <div class="{{ $kartu }}">
                <div class="text-xs text-gray-500">{{ $judul }}</div>
                <div class="mt-1 text-2xl font-bold tabular-nums {{ $warna }}">{{ $nilai }}</div>
            </div>
        @endforeach
    </div>

    <div class="{{ $kartu }} mb-4">
        <div class="mb-2 flex items-baseline justify-between">
            <p class="text-sm font-semibold text-gray-800">Kunjungan 30 hari terakhir</p>
            <p class="text-xs text-gray-500">total {{ $tren->sum() }}</p>
        </div>
        <div class="flex h-32 items-end gap-[3px]" role="img" aria-label="Grafik kunjungan harian 30 hari terakhir">
            @foreach ($tren as $tgl => $n)
                <div class="group relative flex h-full flex-1 flex-col justify-end">
                    <div class="w-full rounded-t-sm {{ $n > 0 ? 'bg-brand' : 'bg-gray-100' }}" style="height: {{ $n > 0 ? max(4, round($n / $maks * 100)) : 2 }}%"></div>
                    <span class="pointer-events-none absolute -top-6 left-1/2 hidden -translate-x-1/2 whitespace-nowrap rounded bg-gray-800 px-1.5 py-0.5 text-[10px] text-white group-hover:block">
                        {{ \Illuminate\Support\Carbon::parse($tgl)->format('d/m') }}: {{ $n }}</span>
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-[10px] text-gray-400">
            <span>{{ \Illuminate\Support\Carbon::parse($tren->keys()->first())->format('d/m') }}</span>
            <span>{{ \Illuminate\Support\Carbon::parse($tren->keys()->last())->format('d/m') }}</span>
        </div>
    </div>

    <div class="mb-4 grid gap-4 md:grid-cols-3">
        <div class="{{ $kartu }}">
            <p class="mb-2 text-sm font-semibold text-gray-800">Keluhan terbanyak bulan ini</p>
            @forelse ($keluhan as $kata => $n)
                <div class="flex justify-between border-t border-gray-100 py-1 text-sm first:border-0"><span class="capitalize">{{ $kata }}</span><span class="tabular-nums">{{ $n }}</span></div>
            @empty
                <p class="text-sm text-gray-500">Belum ada kunjungan bulan ini.</p>
            @endforelse
        </div>
        <div class="{{ $kartu }}">
            <p class="mb-2 text-sm font-semibold text-gray-800">Tindak lanjut bulan ini</p>
            @forelse ($tindakLanjut as $k => $n)
                <div class="flex justify-between border-t border-gray-100 py-1 text-sm first:border-0"><span>{{ $label[$k] ?? $k }}</span><span class="tabular-nums">{{ $n }}</span></div>
            @empty
                <p class="text-sm text-gray-500">—</p>
            @endforelse
        </div>
        <div class="{{ $kartu }}">
            <p class="mb-2 text-sm font-semibold text-gray-800">Sering berkunjung (30 hari, ≥ 2 kali)</p>
            @forelse ($sering as $s)
                <div class="flex justify-between border-t border-gray-100 py-1 text-sm first:border-0">
                    <a href="{{ route('klinik.riwayat', $s['id']) }}" class="text-brand hover:underline">{{ $s['nama'] }}</a><span class="tabular-nums">{{ $s['jumlah'] }}×</span></div>
            @empty
                <p class="text-sm text-gray-500">Tidak ada.</p>
            @endforelse
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div class="{{ $kartu }}">
            <div class="mb-2 flex items-baseline justify-between">
                <p class="text-sm font-semibold text-gray-800">Stok obat</p>
                <a href="{{ route('klinik.obat.index', ['klinik' => $bagian]) }}" class="text-xs text-brand hover:underline">Persediaan Obat</a>
            </div>
            @if ($menipis->isEmpty() && $kedaluwarsa->isEmpty())
                <p class="text-sm text-gray-500">Tidak ada stok menipis atau segera kedaluwarsa.</p>
            @endif
            @foreach ($menipis as $s)
                <p class="text-sm text-amber-800">Menipis: {{ $s->obat->nama }} — sisa {{ $s->stok }} {{ $s->obat->satuan }} (minimal {{ $s->stok_minimal }})</p>
            @endforeach
            @foreach ($kedaluwarsa as $m)
                <p class="text-sm text-red-700">Kedaluwarsa {{ $m->kedaluwarsa->format('d/m/Y') }}: {{ $m->obat->nama }} (masuk {{ $m->tanggal->format('d/m/Y') }})</p>
            @endforeach
            <p class="mb-1 mt-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Paling banyak dipakai bulan ini</p>
            @forelse ($obatTerbanyak as $o)
                <div class="flex justify-between border-t border-gray-100 py-1 text-sm first:border-0"><span>{{ $o['nama'] }}</span><span class="tabular-nums">{{ $o['jumlah'] }} {{ $o['satuan'] }}</span></div>
            @empty
                <p class="text-sm text-gray-500">Belum ada pemakaian.</p>
            @endforelse
        </div>
        <div class="{{ $kartu }}">
            <p class="mb-2 text-sm font-semibold text-gray-800">Pemakaian obat karyawan bulan ini</p>
            @forelse ($karyawan as $k)
                <div class="flex justify-between border-t border-gray-100 py-1 text-sm first:border-0"><span>{{ $k['nama'] }}</span>
                    <span class="tabular-nums text-gray-600">{{ $k['kali'] }} kali · {{ $k['jumlah'] }} unit</span></div>
            @empty
                <p class="text-sm text-gray-500">Belum ada.</p>
            @endforelse
        </div>
    </div>
@endsection
