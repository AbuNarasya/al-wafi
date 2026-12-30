@extends('layouts.app')

@section('title', 'Settlement DOKU')

@section('content')
    <p class="mb-4 text-sm text-gray-500">
        Saat VA lunas, akun penampung DOKU dicatat sebesar yang diterima DOKU dikurangi <b>potongan DOKU</b> (tarifnya di
        KEUANGAN › Pengaturan Payment Gateway › DOKU), sama seperti saldo di dashboard DOKU. Saat DOKU mencairkan dana ke bank,
        unggah <b>laporan settlement (XLSX)</b> dari DOKU Dashboard › Finance › Settlement: bila fee di laporan berbeda dari
        potongan yang sudah dijurnal, selisihnya dikoreksi otomatis, satu jurnal per batch.
    </p>

    <div class="mb-6 grid gap-4 md:grid-cols-2">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="text-sm font-semibold text-gray-800">Belum di-settle</div>
            <div class="mt-1 text-2xl font-bold tabular-nums text-gray-900">@rp($totalBelum)</div>
            <div class="text-xs text-gray-500">{{ $belum->count() }} pembayaran VA lunas yang dananya masih ditahan DOKU — mestinya sama dengan saldo di dashboard DOKU.</div>
            @if ($belum->isNotEmpty())
                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer text-brand">Lihat rinciannya</summary>
                    <table class="mt-2 w-full text-xs">
                        @foreach ($belum as $t)
                            <tr class="border-t border-gray-100">
                                <td class="py-1 font-mono">{{ $t->order_id }}</td>
                                <td class="py-1">{{ $t->dibayar_pada?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                                <td class="py-1">{{ \App\Models\TransaksiGateway::LABEL_BANK[$t->bank] ?? $t->bank }}</td>
                                <td class="py-1 text-right tabular-nums">@rp($t->potongan_lunas !== null ? bcsub((string) $t->total, (string) $t->potongan_lunas, 2) : $t->total)@if ($t->potongan_lunas === null) <span class="text-amber-700" title="Potongan DOKU belum dijurnal — dibukukan saat settlement">*</span>@endif</td>
                            </tr>
                        @endforeach
                    </table>
                    @if ($belum->contains(fn ($t) => $t->potongan_lunas === null))
                        <p class="mt-2 text-xs text-amber-700">* Dibukukan sebelum tarif potongan DOKU diisi: angkanya masih penuh, potongannya baru dijurnal saat settlement diimpor.</p>
                    @endif
                </details>
            @endif
        </div>

        @if (\App\Support\Akses::boleh('book-transfer', 'buat'))
            <form method="POST" action="{{ route('settlement_doku.pratinjau') }}" enctype="multipart/form-data" data-no-confirm
                  class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                @csrf
                <div class="text-sm font-semibold text-gray-800">Impor laporan settlement</div>
                <input type="file" name="berkas" accept=".xlsx" required class="mt-3 block w-full text-sm">
                @error('berkas')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                <p class="mt-2 text-xs text-gray-500">Berkas asli dari DOKU (mis. "Settlement BNK-…xlsx"). Sesudah diunggah, periksa pratinjaunya sebelum dibukukan.</p>
                <div class="mt-3 flex justify-end">
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Pratinjau</button>
                </div>
            </form>
        @endif
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Tanggal cair</th><th class="px-4 py-3">Batch</th><th class="px-4 py-3 text-right">Transaksi</th>
                    <th class="px-4 py-3 text-right">Total VA</th><th class="px-4 py-3 text-right">Fee DOKU</th><th class="px-4 py-3 text-right">Selisih</th>
                    <th class="px-4 py-3 text-right">Dana cair</th><th class="px-4 py-3">Rekening</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($batch as $b)
                    <tr class="hover:bg-gray-50">
                        <td class="whitespace-nowrap px-4 py-3">{{ $b->tanggal_cair->format('d/m/Y') }}</td>
                        <td class="max-w-[14rem] truncate px-4 py-3 font-mono text-xs" title="{{ $b->batch_id }}">{{ $b->batch_id }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $b->jumlah_transaksi }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">@rp($b->total_amount)</td>
                        <td class="px-4 py-3 text-right tabular-nums">@rp($b->total_fee)</td>
                        <td class="px-4 py-3 text-right tabular-nums">@rp($b->total_selisih)</td>
                        <td class="px-4 py-3 text-right font-semibold tabular-nums">@rp($b->total_cair)</td>
                        <td class="px-4 py-3 text-gray-600">{{ $b->rekeningTujuan?->nama_rekening ?? $b->kode_rekening_tujuan }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $b->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($b->status) }}</span></td>
                        <td class="px-4 py-3 text-right">
                            @if ($b->status === 'aktif' && \App\Support\Akses::boleh('book-transfer', 'hapus'))
                                <div x-data="{ open: false }" class="relative inline-block text-left">
                                    <button type="button" @click="open = !open" class="text-red-600 hover:underline">Void</button>
                                    <form x-show="open" x-cloak @click.outside="open = false" method="POST" action="{{ route('settlement_doku.void', $b->id) }}"
                                          class="absolute right-0 z-10 mt-1 w-64 space-y-2 rounded-lg border border-gray-200 bg-white p-3 text-left shadow-lg">
                                        @csrf @method('DELETE')
                                        <input name="alasan" required placeholder="Alasan void" class="w-full rounded-lg border-gray-300 text-sm">
                                        <button class="w-full rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white">Void settlement</button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-4 py-6 text-center text-gray-500">Belum ada settlement yang diimpor.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
