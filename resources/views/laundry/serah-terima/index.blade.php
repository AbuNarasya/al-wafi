@extends('layouts.app')

@section('title', 'Serah Terima Laundry')

@section('content')
    <p class="text-sm text-gray-600">Serah terima kantong antar-tim: kantong <b>Diterima</b> dari tim penerima cucian ke <b>tim pemeriksaan</b>, dan kantong
        <b>Selesai</b> ke <b>tim penyerahan</b> (yang menyerahkan ke santri) — keduanya dari <a href="{{ route('laundry.index') }}" class="text-brand hover:underline">Papan Laundry</a>.
        Penerima (orang lain) mencentang kantong yang benar-benar ia terima. Serah terima ke tim pemeriksaan hanya mencatat perpindahan tangan. Serah terima ke tim penyerahan: kantong yang dicentang penerima menjadi <b>Siap Diambil</b> — hanya kantong itu yang bisa diserahkan ke santri, dan wali baru dikabari saat itu.</p>

    @php
        $baris = function ($st) {
            return '<td class="px-3 py-2"><a href="'.e(route('laundry.serah_terima.show', $st->id)).'" class="font-mono font-semibold text-brand hover:underline">'.e($st->nomor).'</a></td>';
        };
    @endphp

    <h2 class="mt-4 text-sm font-semibold text-gray-900">Menunggu diterima <span class="ms-1 rounded-full bg-amber-100 px-2 text-xs text-amber-800">{{ $menunggu->count() }}</span></h2>
    <div class="mt-2 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-3 py-2">Nomor</th><th class="px-3 py-2">Arah</th><th class="px-3 py-2">Bagian</th><th class="px-3 py-2 text-right">Kantong</th><th class="px-3 py-2">Diserahkan</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($menunggu as $st)
                    <tr>{!! $baris($st) !!}
                        <td class="px-3 py-2">{{ $st->labelArah() }}</td>
                        <td class="px-3 py-2">{{ \App\Support\BagianLaundry::BAGIAN[$st->bagian]['label'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ $st->detail_count }}</td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $st->pembuat?->nama }} · {{ $st->dibuat_pada->timezone('Asia/Jakarta')->format('d/m H:i') }}</td></tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-6 text-center text-gray-400">Tidak ada serah terima yang menunggu.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="mt-6 text-sm font-semibold text-gray-900">Riwayat (50 terakhir)</h2>
    <div class="mt-2 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-3 py-2">Nomor</th><th class="px-3 py-2">Arah</th><th class="px-3 py-2">Status</th><th class="px-3 py-2 text-right">Kantong</th><th class="px-3 py-2">Diserahkan</th><th class="px-3 py-2">Diputus</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($riwayat as $st)
                    <tr>{!! $baris($st) !!}
                        <td class="px-3 py-2">{{ $st->labelArah() }} <span class="text-xs text-gray-400">· {{ \App\Support\BagianLaundry::BAGIAN[$st->bagian]['label'] }}</span></td>
                        <td class="px-3 py-2">{{ \App\Models\SerahTerimaLaundry::STATUS[$st->status] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ $st->detail_count }}</td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $st->pembuat?->nama }} · {{ $st->dibuat_pada->timezone('Asia/Jakarta')->format('d/m H:i') }}</td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $st->pemutus?->nama }} · {{ $st->diputus_pada?->timezone('Asia/Jakarta')->format('d/m H:i') }}</td></tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-6 text-center text-gray-400">Belum ada riwayat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
