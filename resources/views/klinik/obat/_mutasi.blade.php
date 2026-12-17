<div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
            <tr><th class="px-4 py-3">Tanggal</th>@if ($denganObat)<th class="px-4 py-3">Obat</th>@endif<th class="px-4 py-3">Jenis</th>
                <th class="px-4 py-3">Untuk / keterangan</th><th class="px-4 py-3 text-right">Jumlah</th><th class="px-4 py-3 text-right">Saldo</th><th class="px-4 py-3">Dicatat</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($mutasi as $m)
                <tr>
                    <td class="whitespace-nowrap px-4 py-2">{{ $m->tanggal->format('d/m/Y') }}</td>
                    @if ($denganObat)<td class="px-4 py-2">{{ $m->obat?->nama }}</td>@endif
                    <td class="px-4 py-2">{{ \App\Models\MutasiObatKlinik::JENIS[$m->jenis] ?? $m->jenis }}</td>
                    <td class="px-4 py-2 text-gray-600">
                        @if ($m->jenis === 'keluar_santri' && $m->kunjungan)
                            <a href="{{ route('klinik.show', $m->id_kunjungan) }}" class="text-brand hover:underline">{{ $m->kunjungan->santri?->nama }} — {{ $m->kunjungan->nomor }}</a>
                        @elseif ($m->jenis === 'keluar_karyawan')
                            {{ $m->nama_karyawan }}{{ $m->keluhan ? ' — '.$m->keluhan : '' }}
                        @else
                            {{ $m->keterangan }}{{ $m->kedaluwarsa ? ' (kedaluwarsa '.$m->kedaluwarsa->format('d/m/Y').')' : '' }}
                        @endif
                    </td>
                    <td @class(['px-4 py-2 text-right font-semibold tabular-nums', 'text-emerald-700' => $m->jumlah > 0, 'text-red-700' => $m->jumlah < 0])>{{ $m->jumlah > 0 ? '+' : '' }}{{ $m->jumlah }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $m->saldo_sesudah }}</td>
                    <td class="px-4 py-2 text-xs text-gray-500">{{ $m->pencatat?->nama }}<br>{{ $m->created_at?->timezone('Asia/Jakarta')->format('d/m H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $denganObat ? 7 : 6 }}" class="px-4 py-6 text-center text-gray-500">Belum ada mutasi.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
