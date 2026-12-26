@extends('layouts.app')

@section('title', $row->exists ? 'Ubah Data Pelamar' : 'Tambah Pelamar')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ $row->exists ? route('hrd.pelamar.show', $row->id) : route('hrd.lowongan.show', $l->id) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; {{ $row->exists ? $row->nama : $l->posisi }}</a>
        <form method="POST" action="{{ $row->exists ? route('hrd.pelamar.update', $row->id) : route('hrd.pelamar.store', $l->id) }}" enctype="multipart/form-data"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf @if ($row->exists) @method('PUT') @endif
            <p class="text-sm text-gray-600">Lowongan: <b>{{ $l->posisi }}</b></p>
            @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
            @include('hrd.pelamar._isian', ['publik' => false])
            @if (! $row->exists) @include('hrd.pelamar._berkas', ['cvWajib' => false]) @endif
            <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
        </form>
    </div>
@endsection
