@extends('layouts.app')

@php
    // toArray() menyerialkan kolom tanggal sebagai ISO UTC (mis. 2026-10-31T17:00Z untuk 1 Nov WIB) —
    // kembalikan ke zona aplikasi dulu supaya tanggalnya tidak mundur sehari.
    $fmtTgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->setTimezone(config('app.timezone'))->format('d M Y') : '—';
@endphp

@section('title', 'Kewajiban — ' . $loan['nama_bank'])

@section('content')
    <div class="mx-auto max-w-4xl">
        <div class="mb-4 flex items-center justify-between">
            <a href="{{ route('bank_loans.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
            @if ($loan['status'] === 'aktif' && \App\Support\Akses::boleh('bank-loans', 'hapus'))
                <div x-data="{ open: false }" class="relative">
                    <button @click="open = !open" class="rounded-lg border border-red-300 bg-red-50 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-100">Void</button>
                    <form x-show="open" x-cloak @click.outside="open = false" method="POST" action="{{ route('bank_loans.void', $loan['id']) }}"
                          onsubmit="return confirm('Void pembiayaan ini? Hanya bila belum ada angsuran.')"
                          class="absolute right-0 z-10 mt-2 w-72 space-y-2 rounded-lg border border-gray-200 bg-white p-3 shadow-lg">
                        @csrf @method('DELETE')
                        <label class="block text-xs font-medium text-gray-600">Alasan void</label>
                        <input type="text" name="alasan" required maxlength="255" placeholder="mis. salah input" class="w-full rounded border-gray-300 text-sm">
                        <button class="w-full rounded bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700">Konfirmasi Void</button>
                    </form>
                </div>
            @endif
        </div>

        <div class="mb-4 grid gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:grid-cols-4">
            <div><div class="text-xs text-gray-400">Kreditur</div><div class="font-semibold text-gray-900">{{ $loan['nama_bank'] }}</div></div>
            <div><div class="text-xs text-gray-400">Nomor Kontrak</div><div>{{ $loan['nomor_kontrak'] ?? '—' }}</div></div>
            <div><div class="text-xs text-gray-400">Akad</div><div>{{ str_replace('_', ' ', ucfirst($loan['jenis_akad'])) }}</div></div>
            <div><div class="text-xs text-gray-400">Status</div>
                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $loan['status'] === 'aktif' ? 'bg-emerald-100 text-emerald-700' : ($loan['status'] === 'lunas' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500') }}">{{ ucfirst($loan['status']) }}</span></div>
            <div><div class="text-xs text-gray-400">Pokok Awal</div><div class="tabular-nums">@rp($loan['pokok_awal'])</div></div>
            <div><div class="text-xs text-gray-400">Terbayar</div><div class="tabular-nums">@rp($loan['pokok_terbayar'])</div></div>
            <div><div class="text-xs text-gray-400">Sisa Pokok</div><div class="font-semibold tabular-nums">@rp($loan['sisa_pokok'])</div></div>
            <div><div class="text-xs text-gray-400">Tenor</div><div>{{ $loan['tenor_bulan'] ? $loan['tenor_bulan'] . ' bulan' : '—' }}</div></div>
            <div><div class="text-xs text-gray-400">Tanggal Mulai</div><div>{{ $fmtTgl($loan['tanggal_mulai']) }}</div></div>
            <div><div class="text-xs text-gray-400">Jatuh Tempo</div><div>{{ $fmtTgl($loan['tanggal_jatuh_tempo']) }}</div></div>
            @if ($loan['keterangan'])<div class="sm:col-span-2"><div class="text-xs text-gray-400">Keterangan</div><div class="text-gray-700">{{ $loan['keterangan'] }}</div></div>@endif
        </div>

        <div class="mb-2 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-700">Jadwal Cicilan</h3>
            @if ($loan['status'] !== 'void' && \App\Support\Akses::boleh('bank-loans', 'ubah'))
                <a href="{{ route('bank_loans.jadwal', $loan['id']) }}" class="rounded-lg border border-brand px-3 py-1.5 text-sm font-medium text-brand hover:bg-brand/5">
                    {{ $cicilan ? 'Ubah jadwal cicilan' : 'Atur jadwal cicilan' }}</a>
            @endif
        </div>
        @if ($cicilan)
            <div class="mb-3 grid gap-4 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm sm:grid-cols-4">
                <div><div class="text-xs text-gray-400">Cicilan / bulan</div><div class="font-semibold tabular-nums">@rp($loan['cicilan_per_bulan'])</div></div>
                <div><div class="text-xs text-gray-400">Jatuh tempo</div><div>tiap tanggal {{ $loan['hari_jatuh_tempo'] }} · {{ $cicilan['tenor'] }} termin</div></div>
                <div><div class="text-xs text-gray-400">Total dibayar</div><div class="tabular-nums">@rp($cicilan['dibayar']) <span class="text-gray-400">dari @rp($cicilan['total'])</span></div></div>
                <div><div class="text-xs text-gray-400">Sisa kewajiban</div><div class="font-semibold tabular-nums">@rp($cicilan['sisa'])</div></div>
            </div>
            <div class="mb-5 max-h-[26rem] overflow-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="sticky top-0 bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-2">Termin</th><th class="px-4 py-2">Jatuh Tempo</th><th class="px-4 py-2 text-right">Pokok</th><th class="px-4 py-2 text-right">Margin</th><th class="px-4 py-2 text-right">Nominal</th><th class="px-4 py-2 text-right">Dibayar</th><th class="px-4 py-2 text-right" title="Yang masih harus dibayar pada termin ini">Sisa termin</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($cicilan['rincian'] as $r)
                            <tr class="{{ $r['berjalan'] ? 'bg-amber-50' : '' }} {{ $r['lampau'] ? 'text-gray-400' : '' }}">
                                <td class="px-4 py-1.5">{{ $r['termin_ke'] }}@if ($r['berjalan']) <span class="ml-1 rounded bg-amber-200 px-1.5 text-[10px] font-semibold text-amber-800">bulan ini</span>@endif</td>
                                <td class="px-4 py-1.5 whitespace-nowrap">{{ $fmtTgl($r['jatuh_tempo']) }}</td>
                                <td class="px-4 py-1.5 text-right tabular-nums">@rp($r['pokok'])</td>
                                <td class="px-4 py-1.5 text-right tabular-nums">@rp($r['margin'])</td>
                                <td class="px-4 py-1.5 text-right tabular-nums">@rp($r['nominal'])</td>
                                <td class="px-4 py-1.5 text-right tabular-nums">@rp($r['dibayar'])</td>
                                <td class="px-4 py-1.5 text-right tabular-nums font-medium">@rp($r['harus'])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="-mt-3 mb-5 text-xs text-gray-500">Kekurangan sebuah bulan ditumpuk ke termin terakhir; kelebihan bayar memangkas termin dari belakang. Tagihan tiap bulan tetap sebesar nominal terminnya.</p>
        @else
            <p class="mb-5 rounded-xl border border-dashed border-gray-300 bg-white px-4 py-4 text-sm text-gray-500">Belum ada jadwal cicilan. Atur termin, nominal bulanan, dan tanggal jatuh tempo supaya cicilannya muncul di Pengingat Cicilan Bulanan.</p>
        @endif

        <h3 class="mb-2 text-sm font-semibold text-gray-700">Riwayat Angsuran</h3>
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3">Voucher</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Rekening</th><th class="px-4 py-3 text-right">Pokok</th><th class="px-4 py-3 text-right">Margin</th><th class="px-4 py-3 text-right">Total</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($loan['angsuran'] as $a)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2 font-medium text-gray-900">{{ $a['nomor_transaksi'] }}</td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ $fmtTgl($a['tanggal']) }}</td>
                            <td class="px-4 py-2 text-gray-500">{{ $a['rekening'] }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($a['pokok'])</td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($a['margin'])</td>
                            <td class="px-4 py-2 text-right tabular-nums font-medium">@rp($a['total'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada angsuran. Bayar lewat Pengingat Cicilan Bulanan atau Kas Keluar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
