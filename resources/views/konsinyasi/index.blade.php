@extends('layouts.app')

@section('title', 'Konsinyasi (Barang Titipan)')

@php
    $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, ',', '.'), '0'), ',');
    $lokasi = \App\Models\LokasiPersediaan::semuaNama();
@endphp

@section('content')
    <p class="text-sm text-gray-600">Barang titipan milik penitip: stok masuk lewat <b>Penerimaan Titipan</b> (tanpa jurnal), hutang ke penitip timbul saat barang laku
        (harga titip), lalu disetor berkala. Tandai barang sebagai titipan di <a href="{{ route('inventory.index') }}" class="text-brand hover:underline">Data Barang</a>,
        dan atur jadwal setoran di data <a href="{{ route('vendors.index') }}" class="text-brand hover:underline">Vendor</a>.</p>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex gap-1 text-sm">
            @foreach (['barang' => 'Barang & penitip', 'dokumen' => 'Terima / kembali titipan', 'setoran' => 'Setoran'] as $k => $l)
                <a href="{{ route('konsinyasi.index', ['tab' => $k]) }}" @class(['rounded-full px-4 py-1.5 font-semibold',
                    'bg-brand text-white' => $tab === $k, 'bg-white text-gray-600 ring-1 ring-gray-300 hover:bg-gray-50' => $tab !== $k])>{{ $l }}</a>
            @endforeach
        </div>
        @if (\App\Support\Akses::boleh('konsinyasi', 'buat'))
            <div class="flex gap-2">
                <a href="{{ route('konsinyasi.dokumen.create', ['jenis' => 'terima']) }}" class="rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-white">+ Terima titipan</a>
                <a href="{{ route('konsinyasi.dokumen.create', ['jenis' => 'kembali']) }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm hover:bg-gray-50">Kembalikan ke penitip</a>
            </div>
        @endif
    </div>

    @if ($tab === 'barang')
        <h2 class="mt-5 text-sm font-semibold text-gray-900">Penitip & yang belum disetor (s.d. hari ini)</h2>
        <div class="mt-2 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-3 py-2">Penitip</th><th class="px-3 py-2">Jadwal setoran</th><th class="px-3 py-2 text-right">Belum disetor</th><th class="px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($penitip as $p)
                        <tr>
                            <td class="px-3 py-2 font-medium">{{ $p['vendor']->nama_vendor }}</td>
                            <td class="px-3 py-2 text-xs text-gray-600">
                                @if ($p['vendor']->konsinyasi_periode === 'mingguan') setiap {{ \App\Services\Modules\KonsinyasiService::HARI[$p['vendor']->konsinyasi_hari] ?? '?' }}
                                @elseif ($p['vendor']->konsinyasi_periode === 'bulanan') setiap tanggal {{ $p['vendor']->konsinyasi_hari }}
                                @else <span class="text-gray-400">manual</span> @endif</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $rp($p['belum']) }}</td>
                            <td class="px-3 py-2 text-right">
                                @if ($p['draf'])
                                    <a href="{{ route('konsinyasi.setoran', $p['draf']->id) }}" class="text-xs font-semibold text-amber-700 hover:underline">draf {{ $p['draf']->nomor }} &rarr;</a>
                                @elseif (\App\Support\Akses::boleh('konsinyasi', 'buat'))
                                    <form method="POST" action="{{ route('konsinyasi.susun') }}" class="inline-flex items-center gap-1" data-no-confirm>
                                        @csrf <input type="hidden" name="kode_vendor" value="{{ $p['vendor']->kode_vendor }}">
                                        <input type="date" name="sampai" value="{{ $sampai }}" max="{{ $sampai }}" class="rounded border-gray-300 py-1 text-xs">
                                        <button class="rounded bg-violet-600 px-2 py-1 text-xs font-semibold text-white hover:bg-violet-700">Susun setoran</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-6 text-center text-gray-400">Belum ada barang titipan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h2 class="mt-5 text-sm font-semibold text-gray-900">Barang titipan</h2>
        <div class="mt-2 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-3 py-2">Barang</th><th class="px-3 py-2">Penitip</th><th class="px-3 py-2 text-right">Harga titip</th><th class="px-3 py-2 text-right">Harga jual</th><th class="px-3 py-2">Stok</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($barang as $b)
                        <tr>
                            <td class="px-3 py-2"><a href="{{ route('inventory.edit', $b->kode_persediaan) }}" class="font-medium hover:underline">{{ $b->nama_persediaan }}</a>
                                <span class="text-xs text-gray-400">{{ $b->kode_persediaan }}</span></td>
                            <td class="px-3 py-2">{{ $b->penitip?->nama_vendor }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $rp($b->harga_titip) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $b->harga_jual !== null ? $rp($b->harga_jual) : '—' }}</td>
                            <td class="px-3 py-2 text-xs">
                                @forelse ($stok[$b->kode_persediaan] ?? [] as $lok => $n)
                                    @if ((float) $n > 0)<span class="me-2">{{ $lokasi[$lok] ?? $lok }}: <b>{{ $qty($n) }}</b> {{ $b->satuan }}</span>@endif
                                @empty <span class="text-gray-400">0</span> @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif ($tab === 'dokumen')
        <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-3 py-2">Nomor</th><th class="px-3 py-2">Tanggal</th><th class="px-3 py-2">Jenis</th><th class="px-3 py-2">Penitip</th><th class="px-3 py-2">Lokasi</th><th class="px-3 py-2 text-right">Baris</th><th class="px-3 py-2">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($dokumen as $d)
                        <tr @class(['text-gray-400' => $d->status === 'batal'])>
                            <td class="px-3 py-2"><a href="{{ route('konsinyasi.dokumen', $d->id) }}" class="font-mono font-semibold text-brand hover:underline">{{ $d->nomor }}</a></td>
                            <td class="px-3 py-2">{{ $d->tanggal->format('d/m/Y') }}</td>
                            <td class="px-3 py-2">{{ \App\Models\DokumenTitipan::JENIS[$d->jenis] }}</td>
                            <td class="px-3 py-2">{{ $d->vendor?->nama_vendor }}</td>
                            <td class="px-3 py-2">{{ $d->lokasi?->nama }}</td>
                            <td class="px-3 py-2 text-right">{{ $d->details_count }}</td>
                            <td class="px-3 py-2">{{ $d->status === 'batal' ? 'Batal' : 'Aktif' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-gray-400">Belum ada dokumen titipan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $dokumen->links() }}</div>
    @else
        <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-3 py-2">Nomor</th><th class="px-3 py-2">Penitip</th><th class="px-3 py-2">S.d. tanggal</th><th class="px-3 py-2 text-right">Total</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Invoice</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($setoran as $s)
                        <tr @class(['text-gray-400' => $s->status === 'batal'])>
                            <td class="px-3 py-2"><a href="{{ route('konsinyasi.setoran', $s->id) }}" class="font-mono font-semibold text-brand hover:underline">{{ $s->nomor }}</a>
                                @if ($s->otomatis)<span class="ms-1 rounded bg-gray-100 px-1 text-[10px] text-gray-500">otomatis</span>@endif</td>
                            <td class="px-3 py-2">{{ $s->vendor?->nama_vendor }}</td>
                            <td class="px-3 py-2">{{ $s->sampai_tanggal->format('d/m/Y') }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $rp($s->total) }}</td>
                            <td class="px-3 py-2">{{ \App\Models\SetoranKonsinyasi::STATUS[$s->status] }}</td>
                            <td class="px-3 py-2 text-xs">@if ($s->invoice){{ $s->invoice->nomor_ref_internal }} · {{ (float) $s->invoice->sisa_hutang > 0 ? 'belum lunas' : 'lunas' }}@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-gray-400">Belum ada setoran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $setoran->links() }}</div>
    @endif
@endsection
