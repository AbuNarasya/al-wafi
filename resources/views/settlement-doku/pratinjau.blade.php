@extends('layouts.app')

@section('title', 'Pratinjau Settlement DOKU')

@section('content')
    <a href="{{ route('settlement_doku.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

    <div class="mb-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="text-xs text-gray-500">Batch</div>
        <div class="font-mono text-sm break-all">{{ $laporan['batch_id'] }}</div>
        <div class="mt-4 grid gap-3 text-sm sm:grid-cols-5">
            <div><div class="text-xs text-gray-500">Transaksi</div><div class="font-semibold">{{ count($cek['baris']) }}</div></div>
            <div><div class="text-xs text-gray-500">Total VA</div><div class="font-semibold tabular-nums">@rp($cek['total']['amount'])</div></div>
            <div><div class="text-xs text-gray-500">Fee DOKU</div><div class="font-semibold tabular-nums">@rp($cek['total']['fee'])</div></div>
            <div><div class="text-xs text-gray-500">Selisih biaya layanan</div><div class="font-semibold tabular-nums">@rp($cek['total']['selisih'])</div></div>
            <div><div class="text-xs text-gray-500">Dana cair ke bank</div><div class="font-semibold tabular-nums text-emerald-700">@rp($cek['total']['cair'])</div></div>
        </div>
        @if (isset($laporan['ringkasan']['Total Settlement Amount']))
            <p class="mt-3 text-xs text-gray-500">Menurut ringkasan laporan DOKU: Total Settlement Amount {{ $laporan['ringkasan']['Total Settlement Amount'] }}, Total Fee {{ $laporan['ringkasan']['Total Fee'] ?? '—' }}.</p>
        @endif
    </div>

    @if ($kembar !== [])
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <b>Sebagian uang ini mungkin sudah tercatat</b> sebagai kas masuk belum teridentifikasi:
            <ul class="mt-1 list-disc pl-5">@foreach ($kembar as $k)<li>{{ $k }}</li>@endforeach</ul>
            Bila uangnya sama, void catatan itu dulu (atau hapus dari draf rekonsiliasinya), supaya tidak tercatat dua kali.
        </div>
    @endif
    @foreach ($cek['beda_tarif'] as $bt)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <b>Potongan DOKU berubah?</b> {{ $bt['jumlah'] }} transaksi (sejak {{ \Illuminate\Support\Carbon::parse($bt['sejak'])->format('d/m/Y') }})
            dipotong DOKU Rp {{ number_format((float) $bt['fee'], 0, ',', '.') }}, sedangkan tarif di ERP Rp {{ number_format((float) $bt['dijurnal'], 0, ',', '.') }}.
            Selisihnya dikoreksi otomatis di jurnal settlement ini. Supaya saldo akun penampung DOKU tetap sama dengan DOKU,
            @if (\App\Support\Akses::boleh('pg-doku', 'ubah'))
                <a href="{{ route('pg_doku.edit', ['potongan' => (int) $bt['fee']]) }}#potongan-doku" class="font-semibold underline">perbarui tarif potongan</a>.
            @else
                minta pemegang hak Pengaturan DOKU memperbarui tarif potongan.
            @endif
        </div>
    @endforeach
    @if ($cek['galat'] !== [])
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <div class="font-semibold">Belum bisa dibukukan:</div>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($cek['galat'] as $g)<li>{{ $g }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="mb-4 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Kanal</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3 text-right">Potongan dijurnal</th>
                    <th class="px-4 py-3 text-right">Fee DOKU</th><th class="px-4 py-3 text-right">Selisih</th><th class="px-4 py-3 text-right">Cair</th><th class="px-4 py-3">Keterangan</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($cek['baris'] as $b)
                    <tr @class(['bg-red-50' => $b['masalah'] !== null])>
                        <td class="px-4 py-2 font-mono text-xs">{{ $b['invoice'] }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $b['kanal'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">@rp($b['amount'])</td>
                        <td class="px-4 py-2 text-right tabular-nums">@if ($b['potongan_lunas'] !== null)@rp($b['potongan_lunas'])@else<span class="text-xs text-gray-500">belum (titipan @rp($b['biaya']))</span>@endif</td>
                        <td class="px-4 py-2 text-right tabular-nums">@rp($b['fee'])</td>
                        <td class="px-4 py-2 text-right tabular-nums">@rp($b['selisih'])</td>
                        <td class="px-4 py-2 text-right tabular-nums">@rp($b['cair'])</td>
                        <td class="px-4 py-2 text-xs {{ $b['masalah'] ? 'text-red-700' : 'text-emerald-700' }}">{{ $b['masalah'] ?? 'Cocok' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($cek['galat'] === [])
        <form method="POST" action="{{ route('settlement_doku.simpan') }}"
              data-confirm="Bukukan settlement {{ count($cek['baris']) }} transaksi, dana cair Rp {{ number_format((float) $cek['total']['cair'], 0, ',', '.') }}?" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="kode_rekening_tujuan" label="Rekening bank penerima dana" :value="$bawaanTujuan" :options="['' => '— pilih —'] + $opsiRekening" required />
                <div class="rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600">
                    Jurnal: D rekening penerima @rp($cek['total']['cair'])@if ($cek['total']['biaya'] > 0) · D Titipan Biaya Admin @rp($cek['total']['biaya'])@endif
                    @foreach ($cek['per_akun'] as $kode => $n)
                        · K {{ $namaAkun[$kode] ?? $kode }} @rp($n)
                    @endforeach
                    · selisih @rp($cek['total']['selisih']) ke Pendapatan Selisih.
                    Tanggal jurnal = Pay Out Date ({{ \Illuminate\Support\Carbon::parse($cek['tanggal_cair'])->format('d/m/Y') }}).
                </div>
            </div>
            <div class="mt-4 flex justify-end">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Bukukan settlement</button>
            </div>
        </form>
    @endif
@endsection
