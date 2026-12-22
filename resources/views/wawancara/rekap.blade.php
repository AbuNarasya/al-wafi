@extends('layouts.app')

@section('title', 'Rekap Hasil Wawancara')

@section('content')
    {{-- Rekap hasil wawancara per calon (22 Des 2026). Hanya status & rekomendasi — jawaban dibuka per sesi. Rahasia. --}}
    <div class="mx-auto max-w-6xl space-y-4">
        @include('wawancara._tab', ['aktif' => 'rekap'])

        <p class="max-w-4xl text-sm text-gray-500">
            Satu baris per calon santri pada tahun ajaran terpilih. Kolom per jenis menampilkan sesi terakhir yang tidak dibatalkan
            beserta rekomendasinya. Hasil wawancara <b>rahasia</b>: pembukaan rekap ini tercatat di Log Aktivitas.
        </p>

        <form method="GET" class="flex flex-wrap items-center gap-2 text-sm">
            <select name="ta" class="rounded-lg border-gray-300 text-sm" aria-label="Tahun ajaran">
                @foreach ($daftarTa as $k)
                    <option value="{{ $k }}" @selected($ta === $k)>T.A {{ $k }}</option>
                @endforeach
            </select>
            <select name="jenjang" class="rounded-lg border-gray-300 text-sm" aria-label="Jenjang">
                <option value="">Semua jenjang</option>
                @foreach ($jenjang as $j)
                    <option value="{{ $j->kode }}" @selected($saring['jenjang'] === $j->kode)>{{ $j->nama }}</option>
                @endforeach
            </select>
            <select name="gelombang" class="rounded-lg border-gray-300 text-sm" aria-label="Gelombang">
                <option value="">Semua gelombang</option>
                @foreach ($gelombang as $k => $n)
                    <option value="{{ $k }}" @selected($saring['gelombang'] === (string) $k)>{{ $n }}</option>
                @endforeach
            </select>
            <select name="rekomendasi" class="rounded-lg border-gray-300 text-sm" aria-label="Rekomendasi">
                <option value="">Semua hasil</option>
                <option value="ya" @selected($saring['rekomendasi'] === 'ya')>Direkomendasikan</option>
                <option value="tidak" @selected($saring['rekomendasi'] === 'tidak')>Ada yang tidak direkomendasikan</option>
                <option value="belum" @selected($saring['rekomendasi'] === 'belum')>Belum diwawancara</option>
            </select>
            <input type="search" name="cari" value="{{ $saring['cari'] }}" placeholder="Cari nama calon" class="rounded-lg border-gray-300 text-sm">
            <button class="rounded-lg bg-brand px-3 py-1.5 font-semibold text-white">Tampilkan</button>
        </form>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Calon santri</th>
                        @foreach (\App\Models\TemplateWawancara::JENIS as $label)
                            <th class="px-4 py-2">{{ $label }}</th>
                        @endforeach
                        <th class="px-4 py-2">Kesimpulan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($baris as $s)
                        @php
                            $selesai = $s->sesiWawancara->where('status', 'selesai');
                            $kesimpulan = $selesai->isEmpty() ? null
                                : ($selesai->contains('rekomendasi', 'tidak_direkomendasikan') ? 'tidak' : 'ya');
                        @endphp
                        <tr class="align-top">
                            <td class="px-4 py-2">
                                <a href="{{ route('santri.show', $s->id) }}" class="font-medium text-brand hover:underline">{{ $s->nama }}</a>
                                <span class="block text-xs text-gray-500">{{ $s->jenjang?->nama }}{{ $s->gelombang ? ' · '.($gelombang[$s->gelombang] ?? $s->gelombang) : '' }} · {{ \App\Services\Ppsb\Tahap::labelStatus((string) $s->status) }}</span>
                            </td>
                            @foreach (array_keys(\App\Models\TemplateWawancara::JENIS) as $jenis)
                                @php $sesi = $s->sesiWawancara->first(fn ($x) => $x->template?->jenis === $jenis); @endphp
                                <td class="px-4 py-2">
                                    @if (! $sesi)
                                        <span class="text-gray-400">—</span>
                                    @else
                                        <a href="{{ route('wawancara.show', $sesi) }}" class="hover:underline">
                                            @if ($sesi->status === 'selesai')
                                                <span @class(['font-semibold', 'text-emerald-700' => $sesi->rekomendasi === 'direkomendasikan', 'text-rose-700' => $sesi->rekomendasi === 'tidak_direkomendasikan'])>{{ $sesi->labelRekomendasi() ?? 'Selesai' }}</span>
                                            @else
                                                <span class="text-amber-700">Belum selesai</span>
                                            @endif
                                        </a>
                                        <span class="block text-xs text-gray-500">{{ $sesi->pewawancara_nama }}</span>
                                    @endif
                                </td>
                            @endforeach
                            <td class="whitespace-nowrap px-4 py-2">
                                @if ($kesimpulan === 'ya')
                                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">Direkomendasikan</span>
                                @elseif ($kesimpulan === 'tidak')
                                    <span class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700">Ada yang tidak direkomendasikan</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500">Belum diwawancara</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count(\App\Models\TemplateWawancara::JENIS) + 2 }}" class="px-4 py-6 text-center text-gray-400">Tidak ada calon untuk saringan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-4 py-3">{{ $baris->links() }}</div>
        </div>
    </div>
@endsection
