@extends('layouts.app')

@section('title', 'Periksa Gaji '.$paket->namaPeriode())

@section('content')
    <div class="space-y-4">
        <a href="{{ route('hrd.penggajian.show', $paket->id) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Gaji {{ $paket->namaPeriode() }}</a>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Angka yang diketik manual ({{ count($manual) }})</h2>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Nama</th><th class="px-4 py-2">Komponen</th><th class="px-4 py-2 text-right">Dipakai</th><th class="px-4 py-2 text-right">Hitungan otomatis</th><th class="px-4 py-2">Sebab</th><th class="px-4 py-2"></th></tr></thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($manual as $m)
                        <tr><td class="px-4 py-2">{{ $m['slip']->karyawan?->nama }}</td><td class="px-4 py-2">{{ $m['nama'] }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($m['nominal'])</td><td class="px-4 py-2 text-right tabular-nums text-gray-500">@rp($m['otomatis'])</td>
                            <td class="px-4 py-2 text-gray-600">{{ $m['sebab'] }}</td>
                            <td class="px-4 py-2 text-right"><a href="{{ route('hrd.penggajian.slip', [$paket->id, $m['slip']->id]) }}" class="text-brand hover:underline">Buka</a></td></tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Tidak ada; semua angka mengikuti hitungan otomatis.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Dibanding {{ $lalu ? $lalu->namaPeriode() : 'bulan lalu' }}</h2>
            @if (! $lalu)
                <p class="px-4 py-6 text-sm text-gray-400">Belum ada paket gaji bulan sebelumnya untuk dibandingkan.</p>
            @else
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Nama</th><th class="px-4 py-2 text-right">Bersih bulan lalu</th><th class="px-4 py-2 text-right">Bersih bulan ini</th><th class="px-4 py-2 text-right">Selisih</th><th class="px-4 py-2">Yang berubah</th></tr></thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach ($baris as $b)
                            @php $beda = ($b['kini'] ?? 0) - ($b['lalu'] ?? 0); @endphp
                            <tr class="align-top">
                                <td class="px-4 py-2">@if ($b['slip'])<a href="{{ route('hrd.penggajian.slip', [$paket->id, $b['slip']->id]) }}" class="text-brand hover:underline">{{ $b['nama'] }}</a>@else{{ $b['nama'] }}@endif</td>
                                <td class="px-4 py-2 text-right tabular-nums">@if ($b['lalu'] === null)<span class="text-gray-400">belum ada</span>@else @rp($b['lalu']) @endif</td>
                                <td class="px-4 py-2 text-right tabular-nums">@if ($b['kini'] === null)<span class="text-gray-400">tidak ada</span>@else @rp($b['kini']) @endif</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums {{ $beda < 0 ? 'text-rose-700' : ($beda > 0 ? 'text-green-700' : 'text-gray-400') }}">{{ $beda < 0 ? '−' : ($beda > 0 ? '+' : '') }} @rp(abs($beda))</td>
                                <td class="px-4 py-2 text-xs text-gray-600">
                                    @forelse ($b['beda'] as $nama => $n)<div>{{ $nama }}: <span class="whitespace-nowrap">{{ $n < 0 ? '−' : '+' }} @rp(abs($n))</span></div>@empty<span class="text-gray-400">—</span>@endforelse
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
