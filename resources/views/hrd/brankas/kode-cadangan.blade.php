@extends('layouts.app')

@section('title', 'Kode Cadangan Brankas Gaji')

@section('content')
<div class="mx-auto max-w-2xl space-y-4">
    <div class="rounded-xl border-2 border-red-300 bg-white p-6 shadow-sm print:border-black print:shadow-none">
        <h2 class="text-xl font-semibold text-gray-900">Kode Cadangan Brankas Gaji HRD</h2>
        <p class="mt-1 text-sm text-gray-600">{{ \App\Support\Instans::nama() }} · dibuat {{ $oleh->nama }}, {{ $pada->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</p>

        @isset($catatan)
            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm font-medium text-amber-800">{{ $catatan }}</p>
        @endisset

        <div class="my-6 select-all rounded-lg bg-gray-50 p-4 text-center font-mono text-xl font-bold tracking-widest text-gray-900 sm:text-2xl">
            {{ $kode }}
        </div>

        <ul class="list-disc space-y-1 pl-5 text-sm text-gray-700">
            <li>Kode ini membuka <b>seluruh</b> data gaji bila semua sandi brankas anggota hilang.</li>
            <li><b>Hanya tampil sekali ini.</b> Sistem tidak menyimpannya dalam bentuk yang bisa dibaca — tak ada yang bisa menampilkannya lagi.</li>
            <li>Cetak atau salin dengan tangan, masukkan ke amplop tersegel, simpan di tempat aman. Jangan difoto ke ponsel atau dikirim lewat chat/email.</li>
            <li>Bila amplop sampai dibuka atau kode diketahui orang lain, laporkan ke tim IT untuk mengganti kunci brankas.</li>
        </ul>
    </div>

    <div class="flex flex-wrap gap-2 print:hidden">
        <button type="button" onclick="window.print()" class="rounded-lg bg-gray-800 px-4 py-2 text-sm font-semibold text-white">Cetak</button>
        <a href="{{ route('hrd.brankas.index') }}" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white"
           onclick="return confirm('Sudah mencetak / menyalin kode cadangan? Setelah halaman ini ditinggalkan, kode tak bisa ditampilkan lagi.')">Sudah saya simpan — lanjut</a>
    </div>
</div>
@endsection
