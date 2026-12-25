@extends('layouts.app')

@section('title', 'Rekap Klinik')

@section('content')
    <a href="{{ route('klinik.index') }}" class="text-sm text-brand hover:underline">&larr; Klinik</a>
    {{-- Saringan petugas / santri / tindak lanjut (22 Des 2026). Petugas = yang mencatat & menangani kunjungan. --}}
    <form method="GET" class="mb-4 mt-2 flex flex-wrap items-center gap-2 text-sm">
        <input type="date" name="dari" value="{{ $dari->toDateString() }}" class="rounded-lg border-gray-300 text-sm"> s/d
        <input type="date" name="sampai" value="{{ $sampai->toDateString() }}" class="rounded-lg border-gray-300 text-sm">
        <select name="petugas" class="rounded-lg border-gray-300 text-sm" aria-label="Petugas">
            <option value="">Semua petugas</option>
            @foreach ($opsiPetugas as $id => $nama)
                <option value="{{ $id }}" @selected($saring['petugas'] === (int) $id)>{{ $nama }}</option>
            @endforeach
        </select>
        <select name="santri" class="max-w-[16rem] rounded-lg border-gray-300 text-sm" aria-label="Santri">
            <option value="">Semua santri</option>
            @foreach ($opsiSantri as $s)
                <option value="{{ $s->id }}" @selected($saring['santri'] === $s->id)>{{ $s->nama }}{{ $s->nis ? ' ('.$s->nis.')' : '' }}</option>
            @endforeach
        </select>
        <select name="tindak_lanjut" class="rounded-lg border-gray-300 text-sm" aria-label="Tindak lanjut">
            <option value="">Semua tindak lanjut</option>
            @foreach (\App\Models\KunjunganKlinik::TINDAK_LANJUT as $k => $l)
                <option value="{{ $k }}" @selected($saring['tindak_lanjut'] === $k)>{{ $l }}</option>
            @endforeach
        </select>
        <button class="rounded-lg bg-brand px-3 py-1.5 font-semibold text-white">Tampilkan</button>
        @if (array_filter($saring))
            <a href="{{ route('klinik.rekap', ['dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString()]) }}" class="text-brand hover:underline">Hapus saringan</a>
        @endif
    </form>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><p class="text-xs text-gray-500">Kunjungan</p><p class="text-2xl font-bold">{{ $jumlah }}</p></div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><p class="text-xs text-gray-500">Santri berbeda</p><p class="text-2xl font-bold">{{ $santri }}</p></div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><p class="text-xs text-gray-500">Dirujuk ke RS</p><p class="text-2xl font-bold">{{ $tindakLanjut['dirujuk'] ?? 0 }}</p></div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
            <p class="mb-2 font-semibold">Penanganan per petugas</p>
            @forelse ($perPetugas as $p)
                <a href="{{ request()->fullUrlWithQuery(['petugas' => $p['id'], 'page' => null]) }}"
                   @class(['flex justify-between border-t border-gray-100 py-1 first:border-0 hover:text-brand', 'font-semibold text-brand' => $saring['petugas'] === (int) $p['id']])>
                    <span>{{ $p['nama'] }}</span><b class="tabular-nums">{{ $p['n'] }}</b>
                </a>
            @empty
                <p class="text-gray-400">Belum ada data.</p>
            @endforelse
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
            <p class="mb-2 font-semibold">Tindak lanjut</p>
            @foreach (\App\Models\KunjunganKlinik::TINDAK_LANJUT as $k => $l)
                <div class="flex justify-between border-t border-gray-100 py-1 first:border-0"><span>{{ $l }}</span><b class="tabular-nums">{{ $tindakLanjut[$k] ?? 0 }}</b></div>
            @endforeach
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
            <p class="mb-2 font-semibold">Keluhan terbanyak <span class="text-xs font-normal text-gray-500">(kata pertama keluhan)</span></p>
            @forelse ($keluhan as $kata => $n)
                <div class="flex justify-between border-t border-gray-100 py-1 first:border-0"><span>{{ $kata }}</span><b class="tabular-nums">{{ $n }}</b></div>
            @empty
                <p class="text-gray-400">Belum ada data.</p>
            @endforelse
        </div>
    </div>

    <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <p class="px-4 pt-4 text-sm font-semibold">Daftar kunjungan</p>
        <table class="mt-2 min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-2">Waktu</th>
                    <th class="px-4 py-2">Santri</th>
                    <th class="px-4 py-2">Keluhan</th>
                    <th class="px-4 py-2">Tindak lanjut</th>
                    <th class="px-4 py-2">Petugas</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($daftar as $k)
                    <tr class="align-top">
                        <td class="whitespace-nowrap px-4 py-2 tabular-nums"><a href="{{ route('klinik.show', $k->id) }}" class="text-brand hover:underline">{{ $k->datang_pada->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</a></td>
                        <td class="px-4 py-2">{{ $k->santri?->nama }}<span class="block text-xs text-gray-500">{{ $k->santri?->kelas?->nama }}</span></td>
                        <td class="max-w-xs px-4 py-2 text-gray-700">{{ \Illuminate\Support\Str::limit($k->keluhan, 80) }}</td>
                        <td class="whitespace-nowrap px-4 py-2">{{ \App\Models\KunjunganKlinik::TINDAK_LANJUT[$k->tindak_lanjut] ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-2">{{ $k->pencatat?->nama ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Tidak ada kunjungan untuk saringan ini.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 py-3">{{ $daftar->links() }}</div>
    </div>
@endsection
