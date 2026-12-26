@extends('karir.kerangka')

@section('title', 'Lowongan Kerja')

@section('isi')
    @forelse ($rows as $l)
        <a href="{{ route('karir.show', $l->token) }}" class="block rounded-xl border border-gray-200 bg-white p-5 shadow-sm hover:border-brand">
            <span class="block font-semibold text-gray-900">{{ $l->posisi }}</span>
            <span class="mt-1 block text-sm text-gray-600">{{ $l->bagian ? $l->bagian->nama_bagian.' · ' : '' }}dibutuhkan {{ $l->kebutuhan }} orang</span>
            <span class="mt-1 block text-sm text-gray-500">Lamaran sampai {{ $l->batas_lamaran->locale('id')->translatedFormat('j F Y') }}</span>
        </a>
    @empty
        <p class="rounded-xl border border-gray-200 bg-white p-10 text-center text-sm text-gray-500 shadow-sm">Saat ini belum ada lowongan yang dibuka.</p>
    @endforelse
@endsection
