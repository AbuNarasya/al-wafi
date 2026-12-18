@extends('layouts.portal')

@section('title', $p->judul)
@section('kembali', route('portal.donasi'))

@section('content')
    @php
        $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $terbuka = $p->terbuka();
        $caraAwal = $online ? 'online' : 'dompet';
    @endphp

    <div class="overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200">
        @if ($p->gambar_path)
            <img src="{{ route('portal.donasi.gambar', $p->id) }}" alt="" class="h-44 w-full object-cover">
        @endif
        <div class="p-4">
            <h1 class="text-lg font-bold text-slate-900">{{ $p->judul }}</h1>
            @if (! $p->umum() && ($p->tanggal_mulai || $p->tanggal_selesai))
                <p class="mt-0.5 text-xs text-slate-500">
                    {{ $p->tanggal_mulai?->locale(app()->getLocale())->translatedFormat('j M Y') ?? '…' }} — {{ $p->tanggal_selesai?->locale(app()->getLocale())->translatedFormat('j M Y') ?? '…' }}
                </p>
            @endif
            @if ($p->deskripsi)
                <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $p->deskripsi }}</p>
            @endif
        </div>
    </div>

    @if ($angka)
        <section class="mt-4 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <div class="h-2.5 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-[#db2777]" style="width: {{ $angka['persen'] ?? 0 }}%"></div>
            </div>
            <p class="mt-1 text-end text-xs text-slate-500">{{ __(':persen% dari target', ['persen' => $angka['persen'] ?? 0]) }}</p>
            <dl class="mt-2 grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-xs text-slate-500">{{ __('Target') }}</dt><dd class="font-bold tabular-nums text-slate-900">{{ $rp($p->target) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('Terkumpul') }}</dt><dd class="font-bold tabular-nums text-emerald-700">{{ $rp($angka['terkumpul']) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('Sudah digunakan') }}</dt><dd class="font-bold tabular-nums text-amber-700">{{ $rp($angka['terpakai']) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('Sisa dana') }}</dt><dd class="font-bold tabular-nums text-slate-900">{{ $rp($angka['sisa']) }}</dd></div>
            </dl>
        </section>

        <section class="mt-4">
            <h2 class="mb-2 flex items-center gap-2 text-sm font-bold text-slate-800"><span class="h-4 w-1 rounded-full bg-brand"></span> {{ __('Laporan penggunaan') }}</h2>
            <div class="divide-y divide-slate-100 rounded-3xl bg-white shadow-sm ring-1 ring-slate-200">
                @forelse ($p->kabar as $k)
                    <div class="flex items-start justify-between gap-3 p-4 text-sm">
                        <div class="min-w-0">
                            <p class="text-slate-900">{{ $k->uraian }}</p>
                            <p class="text-xs text-slate-500">{{ $k->tanggal->locale(app()->getLocale())->translatedFormat('j M Y') }}
                                @if ($k->foto_path) · <a href="{{ route('portal.donasi.foto', [$p->id, $k->id]) }}" target="_blank" class="font-semibold text-brand">{{ __('Lihat foto') }}</a>@endif
                            </p>
                        </div>
                        <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ $rp($k->nominal) }}</span>
                    </div>
                @empty
                    <p class="p-4 text-center text-sm text-slate-500">{{ __('Belum ada laporan penggunaan.') }}</p>
                @endforelse
            </div>
        </section>
    @endif

    <section class="mt-5">
        @if (! $terbuka)
            <p class="rounded-3xl bg-slate-50 p-4 text-center text-sm text-slate-600 ring-1 ring-slate-200">{{ __('Program donasi ini sudah ditutup. Jazakumullahu khairan atas dukungannya.') }}</p>
        @elseif (! $online && ! $dompet)
            <p class="rounded-3xl bg-slate-50 p-4 text-center text-sm text-slate-600 ring-1 ring-slate-200">{{ __('Donasi lewat portal belum tersedia. Silakan hubungi pesantren.') }}</p>
        @else
            <h2 class="mb-3 flex items-center gap-2 text-sm font-bold text-slate-800"><span class="h-4 w-1 rounded-full bg-brand"></span> {{ __('Berdonasi') }}</h2>

            @foreach ($pesanan as $t)
                <a href="{{ route('portal.online.lihat', $t->order_id) }}" class="mb-3 flex items-center justify-between gap-2 rounded-3xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
                    <span>{{ __('Menunggu pembayaran :nominal', ['nominal' => $rp($t->total)]) }}</span>
                    <span class="font-semibold">{{ __('Lanjutkan') }} <span class="inline-block rtl:-scale-x-100">&rarr;</span></span>
                </a>
            @endforeach

            <div x-data="{ cara: @js($caraAwal) }">
                @if ($online && $dompet)
                    <div class="mb-4 grid grid-cols-2 gap-1 rounded-2xl bg-slate-200 p-1 text-center text-sm">
                        <button type="button" @click="cara = 'online'" :class="cara === 'online' ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'" class="rounded-xl py-2">{{ __('Bayar online (VA)') }}</button>
                        <button type="button" @click="cara = 'dompet'" :class="cara === 'dompet' ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'" class="rounded-xl py-2">{{ __('Dompet Wali') }}</button>
                    </div>
                @endif

                @if ($online)
                    <div x-show="cara === 'online'" @if ($caraAwal !== 'online') x-cloak @endif>
                        @include('portal._online', ['aksi' => route('portal.donasi.online', $p->id), 'nominalAwal' => null,
                            'min' => \App\Services\PembayaranOnline\PembayaranOnline::MIN_ISI_DOMPET, 'maks' => null, 'biaya' => $biaya])
                    </div>
                @endif

                @if ($dompet)
                    <form method="POST" action="{{ route('portal.donasi.dompet', $p->id) }}" class="space-y-3" data-no-confirm
                          x-show="cara === 'dompet'" @if ($caraAwal !== 'dompet') x-cloak @endif
                          x-data="pinPad(@js(\App\Services\PortalWali\SesiWali::punyaPin()), @js(route('portal.pin')))" @submit.prevent="buka()">
                        @csrf
                        <div>
                            <label for="nominal_dompet" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Nominal') }}</label>
                            <input id="nominal_dompet" name="nominal" type="number" step="1" required
                                   min="{{ \App\Services\Modules\ProgramDonasiService::MIN_DOMPET }}" max="{{ (int) $saldo }}" value="{{ old('nominal') }}"
                                   class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 text-base focus:border-brand focus:ring-brand">
                            <p class="mt-1 text-xs text-slate-500">{{ __('Saldo Dompet Wali: :saldo', ['saldo' => $rp($saldo)]) }}</p>
                            @error('nominal')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <button class="w-full rounded-2xl bg-brand py-3 text-sm font-bold text-white">{{ __('Donasi dari Dompet Wali') }}</button>
                        @include('portal._pin', ['judul' => __('Donasi untuk :program', ['program' => $p->judul])])
                    </form>
                @endif
            </div>
        @endif
    </section>
@endsection
