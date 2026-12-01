@extends('layouts.app')

@section('title', 'Papan Laundry '.$labelBagian)

@section('content')
    @php $bagianBoleh = \App\Support\BagianLaundry::boleh('lihat'); @endphp
    @if (count($bagianBoleh) > 1)
        <div class="mb-3 flex gap-2 text-sm">
            @foreach ($bagianBoleh as $b)
                <a href="{{ route('laundry.papan', $b) }}" @class(['rounded-full px-4 py-1.5 font-semibold',
                    'bg-brand text-white' => $b === $bagian, 'bg-white text-gray-600 ring-1 ring-gray-300 hover:bg-gray-50' => $b !== $bagian])>{{ \App\Support\BagianLaundry::BAGIAN[$b]['label'] }}</a>
            @endforeach
        </div>
    @endif
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <input name="cari" value="{{ $cari }}" placeholder="Cari nama / NIS / nomor" class="w-64 rounded-lg border-gray-300 text-sm">
            <button class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm hover:bg-gray-50">Cari</button>
        </form>
        {{-- Tombol per tahap (1 Des 2026): hak bagian + hak tahap (App\Support\TahapLaundry). --}}
        @php
            $modulBagian = \App\Support\BagianLaundry::BAGIAN[$bagian]['modul'];
            $bolehTahap = fn (string $t) => \App\Support\TahapLaundry::boleh($t) && \App\Support\Akses::boleh($modulBagian, \App\Support\TahapLaundry::aksiBagian($t));
        @endphp
        <div class="flex flex-wrap gap-2">
            @if ($bolehTahap('penerimaan'))
                <a href="{{ route('laundry.terima') }}" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">+ Terima cucian</a>
            @endif
            @if ($bolehTahap('pemeriksaan'))
                <a href="{{ route('laundry.pemeriksaan') }}" class="rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white">Pemeriksaan</a>
            @endif
            <a href="{{ route('laundry.serah_terima.index') }}" class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-semibold text-white">Serah Terima
                @if (count($tertahan))<span class="ms-1 rounded-full bg-white/90 px-1.5 text-xs text-amber-800">{{ count(array_unique($tertahan)) }}</span>@endif</a>
            @if ($bolehTahap('penyerahan'))
                <a href="{{ route('laundry.serahkan') }}" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">Serahkan cucian</a>
            @endif
        </div>
    </div>
    <p class="mt-2 text-xs text-gray-500">Diserahkan hari ini: <b>{{ $diserahkanHariIni }}</b> kantong.
        Kantong yang Selesai diserahkan lewat <b>Serahkan cucian</b> (tap kartu santri &amp; cocokkan pakaian).</p>

    {{-- Empat kolom (paket 1): Diterima → (meja pemeriksaan) → Diperiksa → Diproses → Selesai. --}}
    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($kolom as $status => $daftar)
            @php
                // Kolom Diterima digerakkan tahap Penerimaan; Diperiksa, Diproses, Selesai oleh tahap Proses (1 Des 2026).
                $bolehUbah = $bolehTahap(\App\Support\TahapLaundry::KOLOM[$status] ?? 'proses');
                // Serah terima antar-tim (koreksi user 30 Nov 2026): Diterima → tim pemeriksaan, Selesai → tim penyerahan ke santri.
                // Hanya mencatat — tidak mengunci Periksa maupun penyerahan. Diperiksa → Diproses → Selesai tetap langsung.
                $arah = ['diterima' => 'ke_pemeriksaan', 'selesai' => 'ke_penyerahan'][$status] ?? null;
                $bisaMaju = $bolehUbah && ($arah !== null || isset(\App\Models\Laundry::MAJU[$status]));
                $bisaPilih = fn ($l) => ! isset($tertahan[$l->id]) && ! isset($sudahSampai[$l->id]);
                $dapatDipilih = $daftar->filter($bisaPilih);
            @endphp
            {{-- Tanpa dialog konfirmasi: dipakai puluhan kali sehari, dan langkahnya ringan (tak menyentuh uang). --}}
            <form method="POST" action="{{ $arah ? route('laundry.serah_terima.store') : route('laundry.majukan') }}" data-no-confirm class="flex flex-col rounded-xl border border-gray-200 bg-gray-50 shadow-sm"
                  x-data="{ pilih: [], semua: @js($dapatDipilih->pluck('id')->values()->all()) }">
                @csrf
                @if ($arah)<input type="hidden" name="arah" value="{{ $arah }}">@else<input type="hidden" name="dari" value="{{ $status }}">@endif
                <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
                    <p class="font-semibold text-gray-900">{{ \App\Models\Laundry::LABEL[$status] }} <span class="ms-1 rounded-full bg-white px-2 text-xs text-gray-600 ring-1 ring-gray-200">{{ $daftar->count() }}</span></p>
                    @if ($bisaMaju && $dapatDipilih->isNotEmpty())
                        <label class="flex items-center gap-1 text-xs text-gray-500">
                            <input type="checkbox" class="rounded border-gray-300" @change="pilih = $event.target.checked ? [...semua] : []"> semua</label>
                    @endif
                </div>
                <div class="max-h-[60vh] flex-1 space-y-2 overflow-y-auto p-3">
                    @forelse ($daftar as $l)
                        <div class="rounded-lg bg-white p-3 text-sm ring-1 ring-gray-200">
                            <div class="flex items-start gap-2">
                                @if ($bisaMaju)<input type="checkbox" name="id[]" value="{{ $l->id }}" x-model.number="pilih" @disabled(! $bisaPilih($l)) class="mt-0.5 rounded border-gray-300 disabled:opacity-30">@endif
                                <a href="{{ route('laundry.show', $l->id) }}" class="min-w-0 flex-1 hover:underline">
                                    <p class="truncate font-medium text-gray-900">{{ $l->santri?->nama }}</p>
                                    <p class="text-xs text-gray-500">{{ $l->santri?->kelas?->nama ?? $l->santri?->nis }} · {{ $l->nomor }}</p>
                                </a>
                                <span class="shrink-0 text-end text-xs text-gray-500">{{ $l->berat }} kg<br>{{ $l->jumlahPotong() }} pcs</span>
                            </div>
                            @if (isset($tertahan[$l->id]))
                                <p class="mt-1 text-[11px] font-medium text-amber-700">menunggu diterima · {{ $tertahan[$l->id] }}</p>
                            @elseif ($arah)
                                @php $sampai = isset($sudahSampai[$l->id]); @endphp
                                <p class="mt-1 text-[11px] font-medium {{ $sampai ? 'text-emerald-700' : 'text-gray-400' }}">
                                    {{ $sampai ? 'sudah di '.\App\Models\SerahTerimaLaundry::ARAH[$arah]['tujuan'] : ($status === 'diterima' ? 'masih di tim penerima' : 'masih di tim proses') }}</p>
                            @endif
                            <p class="mt-1 flex justify-between text-xs text-gray-400"><span>{{ \App\Models\Laundry::LABEL[$status] }} {{ $l->{"{$status}_pada"}?->timezone('Asia/Jakarta')->format('d/m H:i') }}</span>
                                @if ($status === 'diterima' && $bolehTahap('pemeriksaan'))<a href="{{ route('laundry.periksa', $l->id) }}" class="font-semibold text-sky-700 hover:underline">Periksa &rarr;</a>@endif</p>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-gray-400">Kosong</p>
                    @endforelse
                </div>
                @if ($bisaMaju && $dapatDipilih->isNotEmpty())
                    <div class="border-t border-gray-200 p-3">
                        <button :disabled="pilih.length === 0" class="w-full rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-white disabled:opacity-40">
                            <span x-text="pilih.length"></span> kantong &rarr; {{ $arah ? 'serahkan ke '.\App\Models\SerahTerimaLaundry::ARAH[$arah]['tujuan'] : \App\Models\Laundry::LABEL[\App\Models\Laundry::MAJU[$status]] }}</button>
                    </div>
                @endif
            </form>
        @endforeach
    </div>
@endsection
