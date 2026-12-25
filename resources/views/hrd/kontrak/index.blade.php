@extends('layouts.app')

@section('title', 'Kontrak Karyawan')

@section('content')
    <div x-data="rowFilter" x-cloak>
        <p class="mb-3 text-sm text-gray-500">
            Kontrak terbaru tiap karyawan aktif, yang paling dekat habisnya di atas. Pengingat muncul di Tugas Saya mulai 60 hari
            sebelum habis, sampai kontrak barunya dicatat, karyawannya diangkat tetap, atau dicatat keluar.
        </p>
        @if ($tanpaKontrak->isNotEmpty())
            <div class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                {{ $tanpaKontrak->count() }} karyawan berstatus kontrak atau percobaan belum punya data kontrak:
                @foreach ($tanpaKontrak->take(10) as $t)<a class="underline" href="{{ route('hrd.profil.show', [$t->kode, 'tab' => 'kontrak']) }}">{{ $t->nama }}</a>{{ $loop->last ? '' : ', ' }}@endforeach{{ $tanpaKontrak->count() > 10 ? ', dan lainnya' : '' }}.
            </div>
        @endif
        <div class="mb-4"><x-filter-bar placeholder="Cari nama / nomor…" /></div>
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3">Karyawan</th><th class="px-4 py-3">Bagian</th><th class="px-4 py-3">Nomor</th><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Mulai</th><th class="px-4 py-3">Selesai</th><th class="px-4 py-3">Sisa</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $r)
                        @php
                            $sisa = $r->sisaHari();
                            $warna = ! isset($perlu[$r->id]) ? 'bg-gray-100 text-gray-600' : ($sisa <= \App\Models\Hrd\Kontrak::MENDESAK_HARI ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800');
                        @endphp
                        <tr data-row class="hover:bg-gray-50">
                            <td class="px-4 py-3"><a href="{{ route('hrd.profil.show', [$r->kode_karyawan, 'tab' => 'kontrak']) }}" class="font-medium text-brand hover:underline">{{ $r->karyawan->nama }}</a></td>
                            <td class="px-4 py-3 text-gray-500">{{ $r->karyawan->bagian?->nama_bagian ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $r->nomor }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ \App\Models\Hrd\Kontrak::JENIS[$r->jenis] }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $r->mulai->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $r->selesai?->format('d/m/Y') ?? 'Tanpa batas' }}</td>
                            <td class="px-4 py-3"><span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {{ $warna }}">{{ $sisa === null ? '—' : ($sisa < 0 ? 'Lewat '.abs($sisa).' hari' : $sisa.' hari') }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada kontrak.</td></tr>
                    @endforelse
                    <tr data-empty style="display:none"><td colspan="7" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection
