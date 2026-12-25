@extends('layouts.portal')

@section('title', __('Donasi'))
@section('kembali', route('portal.beranda'))

@section('content')
    @php $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.'); @endphp
    <div class="mb-4 flex items-center gap-3">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#db2777] text-white shadow-sm"><x-portal.ikon nama="donasi" /></span>
        <div class="min-w-0 flex-1">
            <h1 class="truncate text-xl font-bold text-slate-900">{{ __('Donasi') }}</h1>
            <p class="truncate text-sm text-slate-500">{{ __('Program donasi pesantren') }}</p>
        </div>
        <a href="{{ route('portal.donasi.riwayat') }}" class="shrink-0 rounded-full bg-white px-3 py-1.5 text-xs font-semibold text-brand ring-1 ring-slate-200">{{ __('Riwayat donasi saya') }}</a>
    </div>

    <div class="space-y-3">
        @forelse ($program as $p)
            @php
                $a = $angka[$p->id] ?? null;
                $baru = ! $p->umum() && $p->status === 'aktif' && $p->diterbitkan_pada && (! $lihatSebelum || $p->diterbitkan_pada->gt($lihatSebelum));
            @endphp
            <a href="{{ route('portal.donasi.lihat', $p->id) }}" class="block overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200">
                @if ($p->gambar_path)
                    <img src="{{ route('portal.donasi.gambar', $p->id) }}" alt="" class="h-36 w-full object-cover">
                @endif
                <div class="p-4">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold text-slate-900">{{ $p->judul }}</p>
                        @if ($baru)
                            <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">{{ __('Baru') }}</span>
                        @elseif ($p->status === 'selesai')
                            <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">{{ __('Selesai') }}</span>
                        @elseif ($p->umum())
                            <span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">{{ __('Selalu terbuka') }}</span>
                        @endif
                    </div>
                    @if ($p->deskripsi)
                        <p class="mt-1 line-clamp-2 text-sm text-slate-500">{{ $p->deskripsi }}</p>
                    @endif
                    @if ($a)
                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-[#db2777]" style="width: {{ $a['persen'] ?? 0 }}%"></div>
                        </div>
                        <div class="mt-1.5 flex justify-between text-xs text-slate-600">
                            <span>{{ __('Terkumpul') }} <b class="tabular-nums text-slate-900">{{ $rp($a['terkumpul']) }}</b></span>
                            <span>{{ __('Target') }} <span class="tabular-nums">{{ $rp($p->target) }}</span></span>
                        </div>
                    @endif
                </div>
            </a>
        @empty
            <p class="rounded-3xl bg-white p-6 text-center text-sm text-slate-500 ring-1 ring-slate-200">{{ __('Belum ada program donasi.') }}</p>
        @endforelse
    </div>
@endsection
