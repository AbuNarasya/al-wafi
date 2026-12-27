@extends('layouts.app')

@section('title', 'Gaji '.$paket->namaPeriode())

@section('content')
    <div x-data="rowFilter" x-cloak class="space-y-4">
        <a href="{{ route('hrd.penggajian.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Proses Gaji</a>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-gray-900">Gaji {{ $paket->namaPeriode() }}
                    <span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-700">{{ \App\Models\Hrd\PaketGaji::STATUS[$paket->status] ?? $paket->status }}</span></h2>
                <p class="text-xs text-gray-500">{{ $slip->count() }} slip · dihitung {{ $paket->dihitung_pada?->format('d/m/Y H:i') ?? '—' }}</p>
            </div>
            @if ($paket->draf())
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('hrd.penggajian.ajukan', $paket->id) }}" data-confirm="Ajukan gaji {{ $paket->namaPeriode() }} ke keuangan? Semua slip dihitung ulang dulu, lalu terkunci sampai keuangan memutus.">
                        @csrf <button class="rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Ajukan ke keuangan</button>
                    </form>
                    <form method="POST" action="{{ route('hrd.penggajian.hitung', $paket->id) }}" data-confirm="Hitung ulang semua slip dari gaji, BPJS, PPh 21, dan pinjaman terkini? Isian per slip tetap dipakai.">
                        @csrf <button class="rounded-lg border border-gray-300 px-3 py-2 text-sm hover:bg-gray-50">Hitung ulang</button>
                    </form>
                    <form method="POST" action="{{ route('hrd.penggajian.destroy', $paket->id) }}" data-confirm="Hapus paket gaji {{ $paket->namaPeriode() }} beserta seluruh slip & isiannya?">
                        @csrf @method('DELETE') <button class="rounded-lg border border-red-300 px-3 py-2 text-sm text-red-700 hover:bg-red-50">Hapus paket</button>
                    </form>
                </div>
            @endif
        </div>

        @if ($paket->draf() && $paket->catatan_keuangan)
            <div class="rounded bg-red-50 px-3 py-2 text-sm text-red-800">Dikembalikan keuangan: {{ $paket->catatan_keuangan }}</div>
        @elseif ($paket->status === 'diajukan')
            <div class="rounded bg-blue-50 px-3 py-2 text-sm text-blue-800">Diajukan {{ $paket->diajukan_pada?->format('d/m/Y H:i') }} — menunggu persetujuan keuangan. Slip terkunci.</div>
        @elseif ($paket->final())
            @php $bayar = \App\Services\Hrd\BayarGaji::ringkasan($paket); $menunggu = $paket->pembayaran->where('status', 'siap')->count(); $diminta = $paket->pembayaran->where('status', 'diminta')->count(); @endphp
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-green-200 bg-white p-4 text-sm shadow-sm">
                <div class="space-y-1">
                    <p class="text-green-800">Disetujui keuangan {{ $paket->diputus_pada?->format('d/m/Y H:i') }}; jurnal gaji sudah diposting.</p>
                    <p class="text-gray-700">Lunas <b>{{ $bayar['orang']['lunas'] }}</b> orang · dibayar sebagian <b>{{ $bayar['orang']['sebagian'] }}</b> · belum <b>{{ $bayar['orang']['belum'] }}</b> · sisa @rp($bayar['sisa'])
                        @if ($menunggu)<span class="block text-xs text-amber-700">{{ $menunggu }} gelombang menunggu dicatat keuangan.</span>@endif
                        @if ($diminta)<span class="block text-xs text-amber-700">{{ $diminta }} gelombang pilihan keuangan menunggu berkas dari HRD.</span>@endif</p>
                </div>
                <a href="{{ route('hrd.penggajian.bayar', $paket->id) }}" class="rounded-lg bg-brand px-3 py-2 font-semibold text-white hover:bg-brand-dark">{{ $paket->status === 'dibayar' ? 'Lihat pembayaran' : 'Buka pembayaran' }}</a>
            </div>
        @endif
        @if ($usulanRapel)
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Ada {{ $usulanRapel }} usulan rapel yang belum diputus. <a href="{{ route('hrd.penggajian.rapel', $paket->id) }}" class="font-semibold underline">Buka Rapel</a> sebelum mengajukan paket.</div>
        @endif
        <nav class="flex flex-wrap gap-2 text-sm" aria-label="Langkah paket gaji">
            <a href="{{ route('hrd.penggajian.massal', $paket->id) }}" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-50">Isian massal</a>
            <a href="{{ route('hrd.pengalihan.index', ['bulan' => $paket->periode->format('Y-m')]) }}" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-50">Pengalihan tunjangan</a>
            <a href="{{ route('hrd.penggajian.rapel', $paket->id) }}" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-50">Rapel{{ $usulanRapel ? ' ('.$usulanRapel.')' : '' }}</a>
            <a href="{{ route('hrd.penggajian.periksa', $paket->id) }}" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-50">Periksa</a>
        </nav>
        @if ($total['peringatan'])
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ $total['peringatan'] }} peringatan pada slip — periksa baris bertanda ⚠. Paket berperingatan tidak bisa diajukan.</div>
        @endif
        @if ($paket->draf() && $total['lewat_batas'])
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Potongan {{ $total['lewat_batas'] }} karyawan melewati batas {{ \App\Services\Hrd\PotonganTerhubung::batas() }}% dari pendapatan. Buka slipnya untuk menunda sebagian, atau ajukan apa adanya.</div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-filter-bar placeholder="Cari nama / bagian…" />
            @if ($slip->isNotEmpty())
                <div class="flex flex-wrap gap-2 text-sm">
                    <a href="{{ route('hrd.penggajian.email', $paket->id) }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Kirim slip lewat email</a>
                    <a href="{{ route('hrd.penggajian.cetak', $paket->id) }}" target="_blank" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Cetak semua slip</a>
                    <a href="{{ route('hrd.penggajian.cetak', [$paket->id, 'pdf' => 1]) }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">PDF semua slip</a>
                    <a href="{{ route('hrd.laporan_gaji.rekap', ['paket' => $paket->id]) }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Laporan</a>
                </div>
            @endif
        </div>
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-3 py-3">Nama</th><th class="px-3 py-3">Bagian</th><th class="px-3 py-3 text-right">Pendapatan</th><th class="px-3 py-3 text-right">Potongan</th><th class="px-3 py-3 text-right">BPJS pegawai</th><th class="px-3 py-3 text-right">PPh 21</th><th class="px-3 py-3 text-right">Cicilan &amp; lainnya</th><th class="px-3 py-3 text-right">Bersih</th><th class="px-3 py-3"></th></tr>
                    <tr class="bg-white"><x-fcol :col="0" /><x-fcol :col="1" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($slip as $s)
                        @php $r = $s->dataRincian(); @endphp
                        <tr data-row class="hover:bg-gray-50">
                            <td class="px-3 py-2">{{ $s->karyawan?->nama }}
                                @if ($s->jumlah_peringatan)<span class="ml-1 text-amber-600" title="{{ implode(' · ', $r['peringatan'] ?? []) }}">⚠ {{ $s->jumlah_peringatan }}</span>@endif
                                @if (! empty($r['lewat_batas']))<span class="block text-xs text-amber-700">potongan melewati batas {{ \App\Services\Hrd\PotonganTerhubung::batas() }}%</span>@endif
                                @if ($s->masa_terakhir)<span class="block text-xs text-gray-500">masa pajak terakhir</span>@endif</td>
                            <td class="px-3 py-2 text-gray-600">{{ $s->bagian?->nama_bagian ?? '—' }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">@rp($r['pendapatan'] ?? 0)</td>
                            <td class="px-3 py-2 text-right tabular-nums">@rp($r['potongan'] ?? 0)</td>
                            <td class="px-3 py-2 text-right tabular-nums">@rp($r['bpjs']['potongan_gaji'] ?? 0)</td>
                            <td class="px-3 py-2 text-right tabular-nums {{ ($r['pph']['pph'] ?? 0) < 0 ? 'text-green-700' : '' }}">@rp($r['pph']['pph'] ?? 0)</td>
                            <td class="px-3 py-2 text-right tabular-nums">@rp(array_sum(array_column($r['cicilan'] ?? [], 'nominal')) + array_sum(array_column($r['terhubung'] ?? [], 'nominal')))</td>
                            <td class="px-3 py-2 text-right font-semibold tabular-nums {{ ($r['bersih'] ?? 0) < 0 ? 'text-red-700' : '' }}">@rp($r['bersih'] ?? 0)</td>
                            <td class="px-3 py-2 text-right"><a href="{{ route('hrd.penggajian.slip', [$paket->id, $s->id]) }}" class="text-brand hover:underline">{{ $paket->draf() ? 'Isi' : 'Lihat' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-6 text-center text-gray-400">Tidak ada karyawan yang digaji bulan ini.</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-gray-50 font-semibold">
                    <tr><td colspan="2" class="px-3 py-2">Total</td>
                        <td class="px-3 py-2 text-right tabular-nums">@rp($total['pendapatan'])</td>
                        <td class="px-3 py-2 text-right tabular-nums">@rp($total['potongan'])</td>
                        <td class="px-3 py-2 text-right tabular-nums">@rp($total['bpjs_pegawai'])</td>
                        <td class="px-3 py-2 text-right tabular-nums">@rp($total['pph'])</td>
                        <td class="px-3 py-2 text-right tabular-nums">@rp($total['cicilan'] + $total['terhubung'])</td>
                        <td class="px-3 py-2 text-right tabular-nums">@rp($total['bersih'])</td><td></td></tr>
                    <tr class="text-xs font-normal text-gray-600"><td colspan="9" class="px-3 py-2">Beban BPJS bagian yayasan (di luar gaji bersih): @rp($total['bpjs_yayasan'])</td></tr>
                </tfoot>
            </table>
        </div>
    </div>
@endsection
