@extends('layouts.app')

@section('title', 'Setoran '.$s->nomor)

@section('content')
    <a href="{{ route('konsinyasi.index', ['tab' => 'setoran']) }}" class="text-sm text-brand hover:underline">&larr; Setoran konsinyasi</a>
    <div class="mt-3 max-w-3xl space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-base font-semibold text-gray-900"><span class="font-mono">{{ $s->nomor }}</span> · {{ $s->vendor?->nama_vendor }}</p>
            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-amber-100 text-amber-800' => $s->status === 'draf',
                'bg-emerald-100 text-emerald-800' => $s->status === 'terbit', 'bg-gray-100 text-gray-600' => $s->status === 'batal'])>{{ \App\Models\SetoranKonsinyasi::STATUS[$s->status] }}</span>
        </div>
        <p class="text-xs text-gray-500">Barang titipan laku s.d. <b>{{ $s->sampai_tanggal->format('d/m/Y') }}</b> yang belum pernah disetor ·
            {{ $s->otomatis ? 'disusun otomatis (jadwal penitip)' : 'disusun '.($s->pembuat?->nama ?? '') }}</p>
        @if ($s->alasan_batal)<p class="rounded bg-gray-50 px-3 py-2 text-xs text-gray-600">Batal: {{ $s->alasan_batal }}</p>@endif

        <table class="min-w-full text-sm">
            <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr><th class="py-1.5">Barang</th><th class="py-1.5 text-right">Jumlah bersih</th><th class="py-1.5 text-right">Nilai (harga titip)</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($s->details as $d)
                    <tr><td class="py-1.5">{{ $d->persediaan?->nama_persediaan }}</td>
                        <td class="py-1.5 text-right tabular-nums">{{ rtrim(rtrim(number_format((float) $d->kuantiti, 4, ',', '.'), '0'), ',') }} {{ $d->persediaan?->satuan }}</td>
                        <td class="py-1.5 text-right tabular-nums">Rp {{ number_format((float) $d->nilai, 0, ',', '.') }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr class="border-t border-gray-200 font-semibold"><td class="py-1.5" colspan="2">Total disetor</td><td class="py-1.5 text-right tabular-nums">Rp {{ number_format((float) $s->total, 0, ',', '.') }}</td></tr></tfoot>
        </table>
        <p class="text-xs text-gray-500">Jumlah bersih = terjual + hilang/rusak (opname) − retur pembeli. Hanya penjualan dari shift yang sudah ditutup.</p>

        @if ($s->invoice)
            <p class="rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-800">Invoice <a href="{{ route('invoices.show', $s->invoice->id_invoice) }}" class="font-semibold underline">{{ $s->invoice->nomor_ref_internal }}</a>
                · jatuh tempo {{ \Illuminate\Support\Carbon::parse($s->invoice->tanggal_jatuh_tempo)->format('d/m/Y') }}
                · sisa Rp {{ number_format((float) $s->invoice->sisa_hutang, 0, ',', '.') }} — bayar lewat Kas Keluar → Pembayaran Invoice.</p>
        @endif

        @if ($s->status === 'draf')
            <div class="grid gap-3 border-t border-gray-100 pt-3 sm:grid-cols-2">
                @if (\App\Support\Akses::boleh('konsinyasi', 'ubah'))
                    <form method="POST" action="{{ route('konsinyasi.terbitkan', $s->id) }}" class="space-y-2 rounded-lg border border-emerald-200 p-3"
                          data-confirm="Terbitkan setoran {{ $s->nomor }} sebagai invoice vendor?">
                        @csrf
                        <div class="font-semibold text-emerald-900">Terbitkan jadi invoice</div>
                        <label class="block"><span class="text-xs text-gray-500">Tanggal invoice</span>
                            <input type="date" name="tanggal" value="{{ now()->toDateString() }}" required class="w-full rounded-lg border-gray-300 text-sm"></label>
                        <label class="block"><span class="text-xs text-gray-500">Akun hutang usaha</span>
                            <select name="kode_coa_hutang" required class="w-full rounded-lg border-gray-300 text-sm">
                                @foreach ($akunHutang as $k => $l)<option value="{{ $k }}" @selected($k === $bawaan)>{{ $l }}</option>@endforeach
                            </select></label>
                        <button class="w-full rounded-lg bg-emerald-600 py-2 font-semibold text-white hover:bg-emerald-700">Terbitkan</button>
                    </form>
                @endif
                @if (\App\Support\Akses::boleh('konsinyasi', 'hapus'))
                    <form method="POST" action="{{ route('konsinyasi.setoran.batal', $s->id) }}" class="space-y-2 rounded-lg border border-red-200 p-3">
                        @csrf
                        <div class="font-semibold text-red-700">Batalkan draf</div>
                        <input name="alasan" required maxlength="500" placeholder="Alasan" class="w-full rounded-lg border-gray-300 text-sm">
                        <button class="w-full rounded-lg border border-red-300 py-2 text-red-600 hover:bg-red-50">Batalkan draf</button>
                    </form>
                @endif
            </div>
        @endif
    </div>
@endsection
