@extends('layouts.app')

@section('title', 'QR Wawancara')

@section('content')
    <div class="mx-auto max-w-xl text-center">
        <a href="{{ route('wawancara.show', $sesi) }}" class="text-sm text-brand hover:underline">&larr; Kembali ke sesi</a>
        <div class="mt-3 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <p class="text-sm text-gray-500">Pewawancara</p>
            <p class="text-xl font-bold text-gray-900">{{ $sesi->pewawancara_nama }}</p>
            <p class="mt-1 text-sm text-gray-600">untuk {{ $sesi->santri?->nama }}</p>
            <img src="{{ $qr }}" alt="QR wawancara" class="mx-auto my-4 w-72 max-w-full" style="image-rendering: pixelated">
            <ol class="mx-auto max-w-sm list-decimal space-y-1 pl-5 text-left text-sm text-gray-700">
                <li>Pastikan orang di depan Anda memang <b>{{ $sesi->pewawancara_nama }}</b>.</li>
                <li>Minta ia memindai QR ini dengan kamera HP-nya sendiri.</li>
                <li>Link langsung terikat ke perangkat itu — perangkat lain tak bisa membukanya.</li>
            </ol>
            @if ($kodeMasuk)
                {{-- Laptop tanpa kamera (22 Des 2026): kode 6 digit, 10 menit, sekali pakai. --}}
                <div class="mx-auto mt-4 max-w-sm rounded-lg border border-blue-200 bg-blue-50 p-3 text-left text-sm text-blue-900">
                    <p class="font-semibold">Memakai laptop?</p>
                    <p class="mt-1">Minta pewawancara membuka <b class="break-all">{{ route('wawancara_link.masuk') }}</b> di laptopnya, lalu mengetik kode:</p>
                    <p class="my-2 text-center font-mono text-3xl font-bold tracking-[0.3em] text-gray-900">{{ substr($kodeMasuk, 0, 3) }} {{ substr($kodeMasuk, 3) }}</p>
                    <p class="text-xs text-blue-800">Berlaku {{ \App\Services\Ppsb\Wawancara::MENIT_KODE_MASUK }} menit (s.d. {{ $sesi->kode_masuk_sampai?->format('H:i') }}), sekali pakai. Buka ulang halaman ini untuk kode baru.</p>
                </div>
            @endif
            @if ($sesi->terikat_pada)
                <p class="mt-4 rounded-lg bg-amber-50 p-2 text-sm text-amber-900">Link ini sudah terikat ke sebuah perangkat sejak {{ $sesi->terikat_pada->translatedFormat('d M H:i') }}. Bila pewawancara berganti perangkat, tekan <b>Ikat ulang HP</b> di halaman sesi.</p>
            @endif
            <p class="mt-3 text-xs text-gray-400">Berlaku s.d. {{ $sesi->berlaku_sampai?->translatedFormat('d M Y') }}. Jangan memotret atau mengirim QR maupun kodenya lewat WhatsApp.</p>
        </div>
    </div>
@endsection
