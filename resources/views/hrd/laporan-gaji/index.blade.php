@extends('layouts.app')

@section('title', $judul)

@section('content')
    @php
        $tab = ['rekap' => ['Rekap Gaji', 'hrd.laporan_gaji.rekap'], 'pph21' => ['PPh 21', 'hrd.laporan_gaji.pph21'], 'bpjs' => ['BPJS', 'hrd.laporan_gaji.bpjs']];
        $filter = request()->only(['paket', 'tahun', 'semua']);
        $sel = fn ($v) => is_int($v) ? number_format($v, 0, ',', '.') : $v;
        $jumlah = function (array $rows) {
            $t = [];
            foreach ($rows as $r) {
                foreach ($r as $k => $v) {
                    if (is_int($v) && $k !== 'Jumlah masa') {
                        $t[$k] = ($t[$k] ?? 0) + $v;
                    }
                }
            }
            return $t;
        };
    @endphp
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($tab as $k => [$label, $rute])
                <a href="{{ route($rute) }}" class="rounded-lg border px-3 py-1.5 text-sm {{ $jenis === $k ? 'border-brand bg-brand text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50' }}">{{ $label }}</a>
            @endforeach
            <span class="ml-auto text-xs text-gray-500">Data gaji per orang — setiap unduhan tercatat di log brankas.</span>
        </div>

        <form method="GET" class="flex flex-wrap items-end gap-3 text-sm" data-no-confirm>
            @if ($jenis === 'pph21')
                <label>Tahun <input type="number" name="tahun" value="{{ $tahun }}" min="2024" max="2100" class="w-24 rounded border-gray-300 text-sm"></label>
                <label class="flex items-center gap-1"><input type="checkbox" name="semua" value="1" @checked($semua) class="rounded border-gray-300"> ikutkan paket yang belum disetujui</label>
            @else
                <label>Paket gaji
                    <select name="paket" class="rounded border-gray-300 text-sm">
                        @foreach ($paketList as $p)
                            <option value="{{ $p->id }}" @selected($paket?->id === $p->id)>{{ $p->namaPeriode() }} — {{ \App\Models\Hrd\PaketGaji::STATUS[$p->status] }}</option>
                        @endforeach
                    </select></label>
            @endif
            <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Tampilkan</button>
        </form>
        @if ($jenis !== 'pph21' && $paket && ! in_array($paket->status, \App\Services\Hrd\LaporanGaji::FINAL, true))
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Paket ini belum disetujui keuangan — angkanya masih bisa berubah.</div>
        @endif

        @foreach ([['ringkas', $judulRingkas, $ringkas], ['rinci', 'Rincian', $baris]] as [$bagian, $sub, $rows])
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3">
                    <h3 class="font-semibold text-gray-900">{{ $sub }} <span class="text-sm font-normal text-gray-500">· {{ count($rows) }} baris</span></h3>
                    @if ($rows)
                        <div class="flex gap-2 text-xs">
                            @foreach (['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'] as $f => $l)
                                <a href="{{ request()->url().'?'.http_build_query($filter + ['format' => $f] + ($bagian === 'ringkas' ? ['bagian' => 'ringkas'] : [])) }}"
                                   class="rounded border border-gray-300 px-2 py-1 hover:bg-gray-50">{{ $l }}</a>
                            @endforeach
                        </div>
                    @endif
                </div>
                @if (! $rows)
                    <p class="px-4 py-6 text-center text-sm text-gray-400">Belum ada data.</p>
                @else
                    @php $t = $jumlah($rows); @endphp
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>@foreach (array_keys($rows[0]) as $k)<th class="whitespace-nowrap px-3 py-2 {{ is_int($rows[0][$k]) ? 'text-right' : '' }}">{{ $k }}</th>@endforeach</tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @foreach ($rows as $r)
                                <tr class="hover:bg-gray-50">@foreach ($r as $v)<td class="whitespace-nowrap px-3 py-1.5 {{ is_int($v) ? 'text-right tabular-nums' : '' }}">{{ $sel($v) }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-gray-50 font-semibold">
                            <tr>@foreach (array_keys($rows[0]) as $i => $k)<td class="whitespace-nowrap px-3 py-2 {{ isset($t[$k]) ? 'text-right tabular-nums' : '' }}">{{ isset($t[$k]) ? number_format($t[$k], 0, ',', '.') : ($i === 0 ? 'Total' : '') }}</td>@endforeach</tr>
                        </tfoot>
                    </table>
                @endif
            </div>
        @endforeach
    </div>
@endsection
