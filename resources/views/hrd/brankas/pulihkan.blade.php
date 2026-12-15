@extends('layouts.app')

@section('title', 'Pulihkan Brankas Gaji')

@section('content')
<div class="mx-auto max-w-2xl space-y-4">
    <div>
        <h2 class="text-xl font-semibold text-gray-900">Pulihkan dengan kunci cadangan</h2>
        <p class="mt-1 text-sm text-gray-600">
            Dipakai bila semua sandi brankas anggota hilang. Ketik kode dari amplop cadangan dan setel sandi brankas
            baru untuk Anda. Pemulihan tercatat mencolok di log akses — amplop yang sudah dibuka sebaiknya diganti.
        </p>
    </div>

    @if ($errors->any())
        <div class="rounded border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800">
            @foreach ($errors->all() as $e)
                <div>{{ $e }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('hrd.brankas.pulihkan') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
        @csrf
        <label class="block text-sm font-medium text-gray-700">Kode cadangan
            <input type="text" name="kode_cadangan" required autocomplete="off" spellcheck="false" placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 font-mono text-sm uppercase">
        </label>
        <label class="block text-sm font-medium text-gray-700">Sandi brankas baru (min. {{ $sandiMin }} karakter)
            <input type="password" name="sandi" required minlength="{{ $sandiMin }}" autocomplete="new-password" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        </label>
        <label class="block text-sm font-medium text-gray-700">Ulangi sandi baru
            <input type="password" name="sandi_confirmation" required autocomplete="new-password" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        </label>
        <div class="flex gap-2">
            <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Pulihkan</button>
            <a href="{{ route('hrd.brankas.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700">Batal</a>
        </div>
    </form>
</div>
@endsection
