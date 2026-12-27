@extends('layouts.app')

@section('title', 'Isian Massal '.$paket->namaPeriode())

@section('content')
    <div x-data="rowFilter" x-cloak class="space-y-4">
        <a href="{{ route('hrd.penggajian.show', $paket->id) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Gaji {{ $paket->namaPeriode() }}</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if (! $c)
            <p class="rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-500">Belum ada komponen isian bulanan atau per satuan. Tambahkan di HRD › Pengaturan › Komponen Gaji.</p>
        @else
            @php $satuan = $c->cara_hitung === 'satuan'; @endphp
            <div class="flex flex-wrap items-center justify-between gap-3">
                <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
                    <label>Komponen <select name="komponen" class="ml-1 rounded border-gray-300 text-sm" onchange="this.form.submit()">
                        @foreach ($komponen as $k)<option value="{{ $k->kode }}" @selected($k->kode === $c->kode)>{{ $k->nama }}</option>@endforeach
                    </select></label>
                    <noscript><button>Tampilkan</button></noscript>
                </form>
                <x-filter-bar placeholder="Cari nama / bagian…" />
            </div>
            <p class="text-sm text-gray-600">{{ $satuan ? 'Isi jumlah '.$c->satuan.' tiap karyawan; tarifnya dihitung otomatis.' : 'Isi nominal bulan ini tiap karyawan.' }} {{ $c->dari_absensi ? 'Kosong berarti mengikuti rekap absensi.' : 'Kosong berarti tidak ada.' }}</p>
            <form method="POST" action="{{ route('hrd.penggajian.massal.simpan', $paket->id) }}" class="rounded-xl border border-gray-200 bg-white shadow-sm" data-no-confirm>
                @csrf <input type="hidden" name="komponen" value="{{ $c->kode }}">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Nama</th><th class="px-4 py-2">Bagian</th><th class="px-4 py-2">{{ $satuan ? 'Jumlah '.$c->satuan : 'Nominal' }}</th>@if ($satuan)<th class="px-4 py-2 text-right">Hasil</th>@endif</tr></thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse ($slip as $s)
                                @php
                                    $isi = $s->dataIsian()[$satuan ? 'satuan' : 'tambahan'][$c->kode] ?? null;
                                    $hasil = collect($s->dataRincian()['komponen'] ?? [])->first(fn ($b) => $b['kode'] === $c->kode && ($b['asal'] ?? 'komponen') === 'komponen');
                                @endphp
                                <tr data-row>
                                    <td class="px-4 py-2">{{ $s->karyawan?->nama }}</td>
                                    <td class="px-4 py-2 text-gray-600">{{ $s->bagian?->nama_bagian ?? '—' }}</td>
                                    <td class="px-4 py-2">
                                        @if (! $paket->draf()){{ $isi === null ? '—' : ($satuan ? str_replace('.', ',', $isi) : 'Rp '.number_format((float) $isi, 0, ',', '.')) }}
                                        @elseif ($satuan)<input name="gaji[{{ $s->id }}]" inputmode="decimal" value="{{ str_replace('.', ',', (string) $isi) }}" class="w-28 rounded border-gray-300 text-sm tabular-nums" aria-label="Jumlah {{ $c->satuan }} {{ $s->karyawan?->nama }}">
                                        @else <x-input-rupiah name="gaji[{{ $s->id }}]" :value="$isi" lebar="w-40" placeholder="0" /> @endif
                                    </td>
                                    @if ($satuan)<td class="px-4 py-2 text-right tabular-nums">@if ($hasil) @rp($hasil['nominal']) @else — @endif</td>@endif
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">Tidak ada slip.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($paket->draf() && $slip->isNotEmpty())
                    <div class="flex justify-end border-t border-gray-100 px-4 py-3"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan &amp; hitung ulang</button></div>
                @endif
            </form>
        @endif
    </div>
@endsection
