@extends('layouts.app')

@section('title', 'Tagihan Tempo Pelanggan')

@section('content')
    @php $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.'); @endphp
    <div class="space-y-4">
        <p class="text-sm text-gray-600">
            Belanja <b>Tempo</b> di kasir (mis. unit Al Wafi mengambil barang) dikumpulkan jadi satu tagihan per pelanggan per bulan.
            Piutangnya sudah dijurnal saat shift kasir ditutup; di sini tagihan diterbitkan, dicetak, dan pelunasannya dicatat.
        </p>
        @unless ($akunSiap)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                Akun piutang tempo belum diatur. Isi <b>Akun Piutang Tempo</b> di Pengaturan Perusahaan (atau akun piutang di master pelanggan)
                sebelum kasir menerima belanja tempo.
            </div>
        @endunless

        <div class="grid gap-4 lg:grid-cols-2">
            @if (\App\Support\Akses::boleh('tagihan-tempo', 'buat'))
                <form method="POST" action="{{ route('tagihan_tempo.store') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm"
                      onsubmit="return confirm('Terbitkan tagihan untuk semua pelanggan yang punya struk tempo s.d. akhir bulan ini?')">
                    @csrf
                    <div class="text-sm font-semibold text-gray-800">Terbitkan tagihan bulanan</div>
                    <div class="flex flex-wrap items-end gap-2 text-sm">
                        <div><label class="mb-1 block text-xs text-gray-500">Bulan (struk s.d. akhir bulan ini)</label>
                            <input type="month" name="periode" value="{{ $filter['periode'] }}" required class="rounded-lg border-gray-300 text-sm"
                                   onchange="location.href='{{ route('tagihan_tempo.index') }}?periode=' + this.value"></div>
                        <div><label class="mb-1 block text-xs text-gray-500">Jatuh tempo (opsional)</label>
                            <input type="date" name="jatuh_tempo" class="rounded-lg border-gray-300 text-sm"></div>
                        <button class="rounded-lg bg-brand px-3 py-2 font-semibold text-white hover:bg-brand-dark" @disabled($siap->isEmpty())>Terbitkan</button>
                    </div>
                    <table class="min-w-full text-sm">
                        <thead class="text-left text-xs uppercase text-gray-500"><tr><th class="py-1">Siap ditagih</th><th class="py-1 text-right">Struk</th><th class="py-1 text-right">Nilai</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($siap as $s)
                                <tr><td class="py-1">{{ $s['nama'] }}</td><td class="py-1 text-right tabular-nums">{{ $s['struk'] }}</td><td class="py-1 text-right tabular-nums">{{ $rp($s['total']) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="py-3 text-center text-xs text-gray-400">Tidak ada struk tempo yang siap ditagih s.d. bulan ini. Struk dari shift yang masih buka menunggu shift ditutup.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <p class="text-xs text-gray-500">Nilai sebelum dikurangi retur — tagihan menghitung retur otomatis.</p>
                </form>
            @endif

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="mb-2 text-sm font-semibold text-gray-800">Piutang berjalan per pelanggan</div>
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs uppercase text-gray-500"><tr><th class="py-1">Pelanggan</th><th class="py-1 text-right">Piutang</th><th class="py-1 text-right">Batas</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($piutang as $p)
                            <tr>
                                <td class="py-1">{{ $p['nama'] }}</td>
                                <td class="py-1 text-right font-semibold tabular-nums">{{ $rp($p['piutang']) }}</td>
                                <td class="py-1 text-right tabular-nums text-gray-500">{{ $p['batas'] !== null ? $rp($p['batas']) : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-3 text-center text-xs text-gray-400">Belum ada piutang tempo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <p class="mt-2 text-xs text-gray-500">Pelanggan tempo diatur di master <b>Customer</b> (centang "Boleh belanja tempo").</p>
            </div>
        </div>

        <form method="GET" class="flex items-end gap-2 text-sm">
            <input type="hidden" name="periode" value="{{ $filter['periode'] }}">
            <div><label class="mb-1 block text-xs text-gray-500">Status</label>
                <select name="status" class="rounded-lg border-gray-300 text-sm" onchange="this.form.submit()">
                    <option value="">Semua</option>
                    @foreach (\App\Models\TagihanTempo::STATUS as $k => $l)<option value="{{ $k }}" @selected($filter['status'] === $k)>{{ $l }}</option>@endforeach
                </select></div>
        </form>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Nomor</th><th class="px-4 py-2">Bulan</th><th class="px-4 py-2">Pelanggan</th><th class="px-4 py-2 text-right">Total</th>
                        <th class="px-4 py-2 text-right">Terbayar</th><th class="px-4 py-2 text-right">Sisa</th><th class="px-4 py-2">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $t)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2 font-mono"><a href="{{ route('tagihan_tempo.show', $t->id) }}" class="text-brand hover:underline">{{ $t->nomor }}</a></td>
                            <td class="px-4 py-2">{{ $t->periode->translatedFormat('F Y') }}</td>
                            <td class="px-4 py-2">{{ $t->customer?->nama_customer }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $rp($t->total) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $rp($t->terbayar) }}</td>
                            <td class="px-4 py-2 text-right font-semibold tabular-nums">{{ $rp($t->sisa()) }}</td>
                            <td class="px-4 py-2 text-xs">{{ \App\Models\TagihanTempo::STATUS[$t->status] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada tagihan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links() }}
    </div>
@endsection
