@extends('layouts.app')

@section('title', 'Impor Data Karyawan')

@section('content')
    @php
        $warna = ['baru' => 'bg-emerald-100 text-emerald-700', 'ubah' => 'bg-sky-100 text-sky-700', 'sama' => 'bg-gray-100 text-gray-500', 'masalah' => 'bg-red-100 text-red-700'];
        $labelStatus = ['baru' => 'Baru', 'ubah' => 'Diperbarui', 'sama' => 'Tak berubah', 'masalah' => 'Bermasalah'];
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route('karyawan.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Karyawan</a>

        @if (session('status'))<div class="rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        @if (! $pratinjau)
            <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold text-gray-900">1. Unduh template, isi di Excel, simpan sebagai CSV</h3>
                <a href="{{ route('karyawan.impor.template') }}" class="inline-block rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Unduh template CSV</a>
                <ul class="list-disc space-y-1 pl-5 text-sm text-gray-600">
                    <li>Kode yang <b>sudah ada</b> → datanya diperbarui. <b>Sel kosong tidak mengubah</b> isian lama (bukan mengosongkannya).</li>
                    <li>Kode yang <b>belum ada</b> → karyawan baru; nama wajib diisi.</li>
                    <li>Kolom NPWP &amp; rekening hanya diterima saat brankas gaji Anda terbuka
                        @if ($terbuka)<span class="font-medium text-emerald-700">(sekarang terbuka)</span>@else<span class="font-medium text-amber-700">(sekarang terkunci — kosongkan kolom itu, atau buka brankas dulu)</span>@endif.</li>
                    <li>Hasilnya dipratinjau dulu; belum ada yang tersimpan sebelum Anda menekan <b>Impor</b>.</li>
                </ul>
                <details class="text-sm">
                    <summary class="cursor-pointer text-brand">Penjelasan kolom</summary>
                    <table class="mt-2 min-w-full text-xs">
                        @foreach ($kolom as $nama => $d)
                            <tr class="border-t border-gray-100"><td class="py-1 pr-3 font-mono">{{ $nama }}@if ($d['wajib'])<span class="text-red-500">*</span>@endif</td><td class="py-1 text-gray-600">{{ $d['ket'] }}</td></tr>
                        @endforeach
                    </table>
                </details>
            </div>

            <form method="POST" action="{{ route('karyawan.impor.unggah') }}" enctype="multipart/form-data" data-no-confirm
                  class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                @csrf
                <h3 class="font-semibold text-gray-900">2. Unggah berkas CSV</h3>
                <input type="file" name="berkas" accept=".csv,text/csv" required class="block text-sm">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Pratinjau</button>
            </form>
        @else
            @php $j = $pratinjau['jumlah']; $siap = $j['baru'] + $j['ubah']; @endphp
            <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold text-gray-900">Pratinjau: {{ $pratinjau['berkas'] }}</h3>
                @if ($pratinjau['kolom_hilang'])
                    <div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">Kolom wajib tidak ada: {{ implode(', ', $pratinjau['kolom_hilang']) }}.</div>
                @endif
                @if ($pratinjau['kolom_asing'])
                    <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Kolom tidak dikenal (diabaikan): {{ implode(', ', $pratinjau['kolom_asing']) }}.</div>
                @endif
                @if ($pratinjau['rahasia'])
                    <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Berkas memuat NPWP / rekening — disimpan terenkripsi brankas. Isinya tidak ditampilkan di pratinjau.</div>
                @endif
                <div class="flex flex-wrap gap-2 text-sm">
                    @foreach (['baru', 'ubah', 'sama', 'masalah'] as $s)
                        <span class="rounded-full px-3 py-1 font-medium {{ $warna[$s] }}">{{ $labelStatus[$s] }}: {{ $j[$s] }}</span>
                    @endforeach
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($siap > 0)
                        <form method="POST" action="{{ route('karyawan.impor.jalankan') }}" data-confirm="Impor {{ $siap }} baris sekarang? Baris bermasalah dilewati.">
                            @csrf
                            <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Impor {{ $siap }} baris</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('karyawan.impor.batal') }}" data-no-confirm>
                        @csrf
                        <button class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batalkan &amp; unggah berkas lain</button>
                    </form>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-3 py-2">Baris</th><th class="px-3 py-2">Kode</th><th class="px-3 py-2">Nama</th><th class="px-3 py-2">Hasil</th><th class="px-3 py-2">Keterangan</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($pratinjau['baris'] as $b)
                            <tr>
                                <td class="px-3 py-2 text-gray-500">{{ $b['nomor'] }}</td>
                                <td class="px-3 py-2 font-medium">{{ $b['kode'] ?: '—' }}</td>
                                <td class="px-3 py-2">{{ $b['nama'] ?: '—' }}</td>
                                <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $warna[$b['status']] }}">{{ $labelStatus[$b['status']] }}</span></td>
                                <td class="px-3 py-2 text-gray-600">
                                    @if ($b['status'] === 'masalah'){{ $b['alasan'] }}
                                    @elseif ($b['status'] === 'ubah')Mengubah: {{ implode(', ', $b['berubah']) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
