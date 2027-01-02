@extends('layouts.app')

@section('title', 'Pratinjau Settlement VA BSI')

@section('content')
    @php
        $ket = ['cocok' => ['Cocok', 'text-emerald-700'], 'sudah' => ['Sudah dibukukan', 'text-gray-500'],
            'periksa' => ['Perlu diperiksa: tidak ada pembayaran lunas yang cocok di ERP', 'text-red-700'], 'asing' => ['Dilewati: nomor VA tidak dikenal ERP', 'text-gray-500']];
        $rupiah = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    @endphp
    <a href="{{ route('pencairan_bsi.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

    <div class="mb-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <p class="text-sm text-gray-600">Rekening koran <b>{{ $koran['rekening'] ?: '—' }}</b>, {{ $koran['periode'] }}.
            {{ count($koran['baris']) }} baris VA BSI; {{ $koran['lain'] }} mutasi lain diabaikan.</p>
        <div class="mt-4 grid gap-3 text-sm sm:grid-cols-4">
            <div><div class="text-xs text-gray-500">Siap dibukukan</div><div class="font-semibold">{{ $cek['jumlah']['cocok'] }} transaksi</div></div>
            <div><div class="text-xs text-gray-500">Total dibayar wali</div><div class="font-semibold tabular-nums">@rp($cek['total']['total'])</div></div>
            <div><div class="text-xs text-gray-500">Potongan Maja</div><div class="font-semibold tabular-nums">@rp($cek['total']['potongan'])</div></div>
            <div><div class="text-xs text-gray-500">Masuk ke bank</div><div class="font-semibold tabular-nums text-emerald-700">@rp($cek['total']['cair'])</div></div>
        </div>
    </div>

    @if ($kembar !== [])
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <b>Sebagian uang ini mungkin sudah tercatat</b> sebagai kas masuk belum teridentifikasi:
            <ul class="mt-1 list-disc pl-5">@foreach ($kembar as $k)<li>{{ $k }}</li>@endforeach</ul>
            Bila uangnya sama, void catatan itu dulu (atau hapus dari draf rekonsiliasinya), supaya tidak tercatat dua kali.
        </div>
    @endif
    @if ($bedaPengaturan)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <b>Rekening koran ini bukan dari Rekening pencairan di pengaturan.</b> Pastikan berkasnya benar. Bila Maja memang mencairkan
            ke rekening ini, perbarui di KEUANGAN › Pengaturan Payment Gateway › BSI.
        </div>
    @endif
    @if ($cek['beda'] > 0)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <b>Potongan Maja berubah?</b> {{ $cek['beda'] }} transaksi dipotong berbeda dari tarif di pengaturan. Yang dibukukan tetap uang yang
            benar-benar masuk. Bila tarifnya memang berubah, perbarui di KEUANGAN › Pengaturan Payment Gateway › BSI.
        </div>
    @endif
    @if ($cek['jumlah']['periksa'] > 0)
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            {{ $cek['jumlah']['periksa'] }} baris berasal dari VA keluarga yang dikenal, tetapi pembayarannya tidak ditemukan di ERP. Baris itu tidak ikut
            dibukukan. Cek pembayaran keluarga tersebut di dashboard Maja.
        </div>
    @endif

    <div class="mb-4 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Masuk bank</th><th class="px-4 py-3">FT</th><th class="px-4 py-3">Nomor VA</th><th class="px-4 py-3">Keluarga</th>
                    <th class="px-4 py-3 text-right">Dibayar wali</th><th class="px-4 py-3 text-right">Potongan</th><th class="px-4 py-3 text-right">Masuk</th><th class="px-4 py-3">Keterangan</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($cek['baris'] as $b)
                    <tr @class(['bg-red-50' => $b['status'] === 'periksa', 'bg-amber-50' => $b['beda_potongan']])>
                        <td class="whitespace-nowrap px-4 py-2">{{ \Illuminate\Support\Carbon::parse($b['waktu'])->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $b['ft'] }}</td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $b['va'] }}</td>
                        <td class="px-4 py-2">{{ $b['keluarga'] ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">{{ $b['total'] === null ? '—' : $rupiah($b['total']) }}</td>
                        <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">{{ $b['potongan'] === null ? '—' : $rupiah($b['potongan']) }}</td>
                        <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">{{ $rupiah($b['jumlah']) }}</td>
                        <td class="px-4 py-2 text-xs {{ $ket[$b['status']][1] }}">{{ $ket[$b['status']][0] }}{{ $b['beda_potongan'] ? ', potongan berbeda dari tarif' : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">Tidak ada baris VA BSI di rekening koran ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($cek['belum']->isNotEmpty())
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <b>{{ $cek['belum']->count() }} pembayaran lunas belum terlihat di rekening koran ini</b> ({{ $rupiah($cek['belum']->sum('total')) }}):
            <ul class="mt-1 list-disc pl-5">
                @foreach ($cek['belum']->take(20) as $t)
                    <li>{{ $t->dibayar_pada->format('d/m/Y H:i') }}, {{ $t->wali?->nama }}, {{ $rupiah($t->total) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($cek['jumlah']['cocok'] > 0)
        <form method="POST" action="{{ route('pencairan_bsi.impor') }}" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
              data-confirm="Bukukan {{ $cek['jumlah']['cocok'] }} pencairan, {{ $rupiah($cek['total']['cair']) }} masuk ke bank?">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-field name="kode_rekening_tujuan" label="Rekening bank penerima" :value="$bawaanTujuan" :options="['' => '— pilih —'] + $opsiRekening" required
                     :hint="$rekeningErp ? 'Dikenali dari nomor rekening di rekening koran.' : 'Nomor rekening koran ini belum tercatat di Rekening Bank ERP. Pastikan pilihannya benar.'" />
            <p class="mt-2 text-xs text-gray-500">Terbit satu jurnal untuk setiap tanggal masuk bank, dengan satu baris bank per transaksi supaya mudah dicocokkan di Rekonsiliasi Bank.</p>
            <div class="mt-4 flex justify-end">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Bukukan pencairan</button>
            </div>
        </form>
    @endif
@endsection
