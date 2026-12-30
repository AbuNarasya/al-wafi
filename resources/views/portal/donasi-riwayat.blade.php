@extends('layouts.portal')

@section('title', __('Riwayat donasi saya'))
@section('kembali', route('portal.donasi'))

@section('content')
    @php $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.'); @endphp
    <div class="mb-4 flex items-center gap-3">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#db2777] text-white shadow-sm"><x-portal.ikon nama="donasi" /></span>
        <div class="min-w-0">
            <h1 class="truncate text-xl font-bold text-slate-900">{{ __('Riwayat donasi saya') }}</h1>
            <p class="truncate text-sm text-slate-500">{{ __('Total :nominal', ['nominal' => $rp($donasi->where('status', 'terverifikasi')->sum('nominal'))]) }}</p>
        </div>
    </div>

    <div class="divide-y divide-slate-100 rounded-3xl bg-white shadow-sm ring-1 ring-slate-200">
        @forelse ($donasi as $d)
            <div class="flex items-start justify-between gap-3 p-4 text-sm">
                <div class="min-w-0">
                    <a href="{{ route('portal.donasi.lihat', $d->id_program) }}" class="font-semibold text-slate-900">{{ $d->program?->judul }}</a>
                    <p class="text-xs text-slate-500">
                        {{ $d->tanggal->locale(app()->getLocale())->translatedFormat('j M Y') }} ·
                        {{ __(\App\Models\Donasi::METODE[$d->metode] ?? $d->metode) }} · {{ $d->nomor }}
                    </p>
                    @if ($d->status === 'menunggu_verifikasi')
                        <p class="text-xs font-medium text-amber-700">{{ __('Menunggu verifikasi') }}</p>
                    @elseif ($d->status === 'ditolak')
                        <p class="text-xs font-medium text-red-700">{{ __('Ditolak: :alasan', ['alasan' => $d->alasan_tolak]) }}</p>
                    @endif
                </div>
                <span class="shrink-0 font-semibold tabular-nums {{ $d->status === 'terverifikasi' ? 'text-slate-900' : 'text-slate-400' }}">{{ $rp($d->nominal) }}</span>
            </div>
        @empty
            <p class="p-6 text-center text-sm text-slate-500">{{ __('Belum ada donasi.') }}</p>
        @endforelse
    </div>
@endsection
