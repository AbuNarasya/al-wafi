@extends('layouts.app')

@section('title', 'Tagihan '.$t->nomor)

@section('content')
    @php
        $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $angka = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <div class="flex items-center justify-between">
            <a href="{{ route('tagihan_tempo.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Tagihan Tempo</a>
            <div class="flex gap-2">
                <a href="{{ route('tagihan_tempo.cetak', $t->id) }}" target="_blank" rel="noopener" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm hover:bg-gray-50">Cetak tagihan</a>
                @if ($t->status === 'terbit' && $t->pembayaran->isEmpty() && \App\Support\Akses::boleh('tagihan-tempo', 'hapus'))
                    <form method="POST" action="{{ route('tagihan_tempo.batal', $t->id) }}" onsubmit="return confirm('Batalkan tagihan ini? Struknya kembali bisa ditagih ulang.')">
                        @csrf
                        <button class="rounded-lg border border-red-300 px-3 py-1.5 text-sm text-red-600 hover:bg-red-50">Batalkan</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="grid gap-4 rounded-xl border border-gray-200 bg-white p-5 text-sm shadow-sm sm:grid-cols-4">
            <div><div class="text-xs text-gray-400">Nomor</div><div class="font-mono font-semibold">{{ $t->nomor }}</div></div>
            <div><div class="text-xs text-gray-400">Pelanggan</div><div>{{ $t->customer?->nama_customer }}</div></div>
            <div><div class="text-xs text-gray-400">Bulan</div><div>{{ $t->periode->translatedFormat('F Y') }}</div></div>
            <div><div class="text-xs text-gray-400">Status</div><div class="font-medium">{{ \App\Models\TagihanTempo::STATUS[$t->status] }}</div></div>
            <div><div class="text-xs text-gray-400">Total</div><div class="tabular-nums">{{ $rp($t->total) }}</div></div>
            <div><div class="text-xs text-gray-400">Terbayar</div><div class="tabular-nums">{{ $rp($t->terbayar) }}</div></div>
            <div><div class="text-xs text-gray-400">Sisa</div><div class="font-semibold tabular-nums">{{ $rp($t->sisa()) }}</div></div>
            <div><div class="text-xs text-gray-400">Jatuh tempo</div><div>{{ $t->jatuh_tempo?->format('d/m/Y') ?? '—' }}</div></div>
        </div>

        @if ($t->status === 'terbit' && \App\Support\Akses::boleh('tagihan-tempo', 'ubah'))
            <form method="POST" action="{{ route('tagihan_tempo.bayar', $t->id) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm"
                  onsubmit="return confirm('Catat pembayaran ini? Jurnalnya langsung terbit.')">
                @csrf
                <div class="w-full font-semibold text-emerald-900">Catat pembayaran (boleh dicicil)</div>
                <div><label class="mb-1 block text-xs text-gray-600">Tanggal</label><input type="date" name="tanggal" value="{{ old('tanggal', today()->toDateString()) }}" required class="rounded border-gray-300 text-sm"></div>
                <div><label class="mb-1 block text-xs text-gray-600">Nominal</label><x-input-rupiah name="nominal" :value="old('nominal', $t->sisa())" /></div>
                <div class="min-w-[16rem] flex-1"><x-field name="kode_coa_kas" label="Masuk ke kas/bank" :options="['' => '— pilih —'] + $kasOptions" required /></div>
                <div class="min-w-[12rem] flex-1"><x-field name="keterangan" label="Keterangan" :value="old('keterangan')" /></div>
                <button class="rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700">Simpan</button>
            </form>
        @endif

        @if ($t->pembayaran->isNotEmpty())
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-800">Pembayaran</div>
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($t->pembayaran as $p)
                            <tr>
                                <td class="px-4 py-2">{{ $p->tanggal->format('d/m/Y') }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $p->kode_coa_kas }}</td>
                                <td class="px-4 py-2 text-xs text-gray-500">{{ $p->keterangan }} · {{ $p->pengguna?->nama }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ $rp($p->nominal) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-800">Struk ({{ $t->struk->count() }})</div>
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Nomor</th><th class="px-4 py-2">Waktu</th><th class="px-4 py-2">Diambil</th><th class="px-4 py-2">Barang</th><th class="px-4 py-2 text-right">Total</th><th class="px-4 py-2 text-right">Retur</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($t->struk as $j)
                        <tr>
                            <td class="px-4 py-2 font-mono">{{ $j->nomor }}
                                <a href="{{ route('pos.struk', ['penjualan' => $j->id_penjualan, 'cetak' => 1, 'ulang' => 1]) }}" target="_blank" rel="noopener" class="block font-sans text-xs text-brand hover:underline">Cetak ulang</a></td>
                            <td class="px-4 py-2">{{ $j->waktu->format('d/m H:i') }}</td>
                            <td class="px-4 py-2">{{ $j->nama_pengambil }}</td>
                            <td class="px-4 py-2 text-xs">@foreach ($j->details as $d)<div>{{ $angka($d->kuantiti_input) }} {{ $d->satuan }} {{ $d->persediaan?->nama_persediaan }}</div>@endforeach</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $rp($j->total) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-gray-500">{{ $j->retur->sum('total') > 0 ? '-'.$rp($j->retur->sum('total')) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
