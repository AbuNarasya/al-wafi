@extends('layouts.portal')

@section('title', __('Riwayat klinik'))
@section('kembali', route('portal.beranda'))

@section('content')
    <div class="mb-4 flex items-center gap-3">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-red-600 text-white shadow-sm"><x-portal.ikon nama="klinik" /></span>
        <div class="min-w-0">
            <h1 class="truncate text-xl font-bold text-slate-900">{{ __('Riwayat klinik') }}</h1>
            <p class="truncate text-sm text-slate-500">{{ $pilih?->nama ?? __('Semua anak') }}</p>
        </div>
    </div>

    @if ($anak->count() > 1)
        <div class="mb-4 flex gap-2 overflow-x-auto text-sm">
            <a href="{{ route('portal.klinik') }}" @class(['shrink-0 rounded-full px-3 py-1.5', 'bg-brand text-white' => ! $pilih, 'bg-white text-slate-600 ring-1 ring-slate-200' => $pilih])>{{ __('Semua') }}</a>
            @foreach ($anak as $a)
                <a href="{{ route('portal.klinik', ['anak' => $a->id]) }}" @class(['shrink-0 rounded-full px-3 py-1.5', 'bg-brand text-white' => $pilih?->id === $a->id, 'bg-white text-slate-600 ring-1 ring-slate-200' => $pilih?->id !== $a->id])>{{ \Illuminate\Support\Str::of($a->nama)->before(' ')->title() }}</a>
            @endforeach
        </div>
    @endif

    {{-- Satu kartu per kunjungan, berkepala tanggal — dulu hanya dipisah garis tipis sehingga tampak menyatu. --}}
    <div class="space-y-4">
        @php $jam = fn ($t, $pola = 'j M Y, H:i') => $t?->timezone('Asia/Jakarta')->locale(app()->getLocale())->translatedFormat($pola); @endphp
        @forelse ($kunjungan as $k)
            @php
                $serius = in_array($k->tindak_lanjut, ['dirawat', 'dirujuk', 'dijemput'], true);
                $menit = $k->menitDiKlinik();
                $baris = array_filter([
                    __('Datang') => $jam($k->datang_pada, 'H:i'),
                    __('Keluhan') => $k->keluhan,
                    __('Tanda vital') => collect([
                        $k->suhu ? __('Suhu :suhu°C', ['suhu' => $k->suhu]) : null,
                        $k->tensi ? __('Tensi :tensi', ['tensi' => $k->tensi]) : null,
                        $k->nadi ? __('Nadi :nadi/mnt', ['nadi' => $k->nadi]) : null,
                        $k->berat ? __('Berat :berat kg', ['berat' => $k->berat]) : null,
                    ])->filter()->join(' · '),
                    __('Pemeriksaan') => $k->pemeriksaan,
                    __('Therapi') => $k->tindakan,
                    __('Obat') => $k->obat->map(fn ($o) => trim($o->nama.' '.($o->dosis ? "({$o->dosis})" : '').' '.($o->jumlah ? "× {$o->jumlah}" : '')))->join("\n"),
                ], fn ($v) => $v !== null && $v !== '');
                $sesudah = array_filter([
                    __('Selesai') => $k->selesai_pada ? $jam($k->selesai_pada) : null,
                    __('Catatan selesai') => $k->catatan_selesai,
                    __('Dicatat oleh') => $k->pencatat?->nama,
                ], fn ($v) => $v !== null && $v !== '');
            @endphp
            <article class="overflow-hidden rounded-2xl bg-white text-sm shadow-sm ring-1 ring-slate-200">
                <header class="border-b border-slate-200 bg-slate-200 px-4 py-2.5">
                    <h2 class="font-bold text-slate-900">{{ $jam($k->datang_pada, 'l, j F Y') }}</h2>
                    @if ($anak->count() > 1 && ! $pilih)<p class="text-slate-600">{{ $k->santri?->nama }}</p>@endif
                </header>
                <div class="px-4 py-3">
                @if ($k->status === 'dirawat')
                    <p class="mb-2 rounded-xl bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">
                        {{ __('Masih observasi di UKS — sudah :lama', ['lama' => \App\Models\KunjunganKlinik::teksDurasi($menit ?? 0)]) }}</p>
                @endif
                <dl class="grid grid-cols-[7.5rem_1fr] gap-x-2 gap-y-1">
                    @foreach ($baris as $label => $nilai)
                        <dt class="text-slate-500">{{ $label }}</dt><dd class="flex gap-1 text-slate-800"><span>:</span><span class="min-w-0 whitespace-pre-line">{{ $nilai }}</span></dd>
                    @endforeach
                    <dt class="text-slate-500">{{ __('Tindak lanjut') }}</dt>
                    <dd @class(['flex gap-1 font-semibold', 'text-amber-700' => $serius, 'text-slate-800' => ! $serius])><span>:</span><span class="min-w-0">{{ __($k->labelTindakLanjut()) }}{{ $k->rujukan_ke ? ' — '.$k->rujukan_ke : '' }}</span></dd>
                    @if ($menit !== null && $k->status !== 'dirawat')
                        <dt class="text-slate-500">{{ __('Lama observasi di UKS') }}</dt><dd class="flex gap-1 font-semibold text-slate-800"><span>:</span><span class="min-w-0">{{ \App\Models\KunjunganKlinik::teksDurasi($menit) }}</span></dd>
                    @endif
                    @foreach ($sesudah as $label => $nilai)
                        <dt class="text-slate-500">{{ $label }}</dt><dd class="flex gap-1 text-slate-800"><span>:</span><span class="min-w-0 whitespace-pre-line">{{ $nilai }}</span></dd>
                    @endforeach
                </dl>
                </div>
            </article>
        @empty
            <p class="rounded-2xl bg-white p-6 text-center text-sm text-slate-500 shadow-sm ring-1 ring-slate-200">{{ __('Belum ada kunjungan ke klinik.') }}</p>
        @endforelse
    </div>
    <div class="mt-3">{{ $kunjungan->links() }}</div>
@endsection
