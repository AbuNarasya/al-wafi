@extends('layouts.app')

@section('title', 'Lowongan & Pelamar')

@section('content')
    @php use App\Models\Hrd\Lowongan; @endphp
    <div class="space-y-4" x-data="rowFilter" x-cloak>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-2xl text-sm text-gray-600">
                Lowongan diajukan lalu disetujui sebelum dibuka. Pelamar masuk lewat formulir di internet atau diketik di sini.
                @if ($adaPublik)<a href="{{ route('karir.index') }}" target="_blank" rel="noopener" class="text-brand hover:underline">Lihat halaman lowongan untuk umum</a>@endif
            </p>
            @if (\App\Support\Akses::boleh('hrd-rekrutmen', 'buat'))
                <a href="{{ route('hrd.lowongan.create') }}" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">+ Lowongan</a>
            @endif
        </div>
        <x-filter-bar placeholder="Cari lowongan…" />
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3">Posisi</th><th class="px-4 py-3">Bagian</th><th class="px-4 py-3">Batas lamaran</th><th class="px-4 py-3">Pelamar</th><th class="px-4 py-3">Diterima</th><th class="px-4 py-3">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $r)
                        <tr data-row class="hover:bg-gray-50">
                            <td class="px-4 py-3"><a href="{{ route('hrd.lowongan.show', $r->id) }}" class="font-medium text-brand hover:underline">{{ $r->posisi }}</a></td>
                            <td class="px-4 py-3 text-gray-600">{{ $r->bagian?->nama_bagian ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $r->batas_lamaran->format('d/m/Y') }}@if ($r->status === 'dibuka' && $r->batas_lamaran->lt(today())) <span class="text-xs text-amber-700">(sudah lewat)</span>@endif</td>
                            <td class="px-4 py-3 text-gray-600">{{ $r->pelamar_count }}@if ($r->baru_count) <span class="ml-1 whitespace-nowrap rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-700">{{ $r->baru_count }} baru</span>@endif</td>
                            <td class="px-4 py-3 text-gray-600">{{ $r->diterima_count }} dari {{ $r->kebutuhan }}</td>
                            <td class="px-4 py-3">@include('hrd.lowongan._status', ['status' => $r->status])</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada lowongan.</td></tr>
                    @endforelse
                    <tr data-empty style="display:none"><td colspan="6" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection
