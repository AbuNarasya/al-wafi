@extends('layouts.app')

@section('title', $dok->nomor)

@section('content')
    <a href="{{ route('konsinyasi.index', ['tab' => 'dokumen']) }}" class="text-sm text-brand hover:underline">&larr; Konsinyasi</a>
    <div class="mt-3 max-w-3xl space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-base font-semibold text-gray-900"><span class="font-mono">{{ $dok->nomor }}</span> · {{ \App\Models\DokumenTitipan::JENIS[$dok->jenis] }}</p>
            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-emerald-100 text-emerald-800' => $dok->status === 'aktif', 'bg-gray-100 text-gray-600' => $dok->status === 'batal'])>{{ $dok->status === 'aktif' ? 'Aktif' : 'Batal' }}</span>
        </div>
        <p class="text-xs text-gray-500">{{ $dok->vendor?->nama_vendor }} · {{ $dok->lokasi?->nama }} · {{ $dok->tanggal->format('d/m/Y') }} · dicatat {{ $dok->pembuat?->nama }}</p>
        @if ($dok->keterangan)<p class="text-xs text-gray-600">{{ $dok->keterangan }}</p>@endif
        @if ($dok->alasan_batal)<p class="rounded bg-gray-50 px-3 py-2 text-xs text-gray-600">Dibatalkan: {{ $dok->alasan_batal }}</p>@endif
        <table class="min-w-full text-sm">
            <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr><th class="py-1.5">Barang</th><th class="py-1.5 text-right">Jumlah</th><th class="py-1.5 text-right">Harga titip</th><th class="py-1.5 text-right">Nilai</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($dok->details as $d)
                    <tr><td class="py-1.5">{{ $d->persediaan?->nama_persediaan }}</td>
                        <td class="py-1.5 text-right tabular-nums">{{ rtrim(rtrim(number_format((float) $d->kuantiti, 4, ',', '.'), '0'), ',') }} {{ $d->persediaan?->satuan }}</td>
                        <td class="py-1.5 text-right tabular-nums">Rp {{ number_format((float) $d->harga_titip, 0, ',', '.') }}</td>
                        <td class="py-1.5 text-right tabular-nums">Rp {{ number_format((float) $d->nilai, 0, ',', '.') }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="text-xs text-gray-500">Dokumen titipan tidak menjurnal apa pun — barangnya milik penitip.</p>
        @if ($dok->status === 'aktif' && \App\Support\Akses::boleh('konsinyasi', 'hapus'))
            <form method="POST" action="{{ route('konsinyasi.dokumen.batal', $dok->id) }}" class="flex gap-2 border-t border-gray-100 pt-3">
                @csrf
                <input name="alasan" required maxlength="500" placeholder="Alasan pembatalan" class="flex-1 rounded-lg border-gray-300 text-sm">
                <button class="rounded-lg border border-red-300 px-3 py-1.5 text-sm text-red-600 hover:bg-red-50">Batalkan</button>
            </form>
        @endif
    </div>
@endsection
