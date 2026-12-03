{{-- Tabel rekap per pelanggan — $rekap dari Penjualan::rekapPelanggan(), $judul opsional. --}}
@php $rpRekap = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.'); @endphp
<div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
    <div class="border-b border-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-800">{{ $judul ?? 'Rekap per pelanggan' }} ({{ count($rekap) }})</div>
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
            <tr><th class="px-4 py-2">Pelanggan</th><th class="px-4 py-2">Jenis</th><th class="px-4 py-2 text-right">Struk</th>
                <th class="px-4 py-2 text-right">Belanja</th><th class="px-4 py-2 text-right">Retur</th><th class="px-4 py-2 text-right">Bersih</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($rekap as $b)
                <tr>
                    <td class="px-4 py-2">{{ $b['nama'] }}</td>
                    <td class="px-4 py-2 text-xs text-gray-500">{{ $b['jenis'] }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $b['struk'] }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $rpRekap($b['total']) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums text-gray-500">{{ $b['retur'] > 0 ? '-'.$rpRekap($b['retur']) : '—' }}</td>
                    <td class="px-4 py-2 text-right font-semibold tabular-nums">{{ $rpRekap($b['bersih']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada belanja.</td></tr>
            @endforelse
        </tbody>
        @if (count($rekap) > 1)
            <tfoot class="border-t-2 border-gray-200 bg-gray-50 font-semibold">
                <tr>
                    <td class="px-4 py-2" colspan="2">Jumlah</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ array_sum(array_column($rekap, 'struk')) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $rpRekap(array_sum(array_column($rekap, 'total'))) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">-{{ $rpRekap(array_sum(array_column($rekap, 'retur'))) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $rpRekap(array_sum(array_column($rekap, 'bersih'))) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
