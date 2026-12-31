@extends('layouts.app')

@section('title', 'Pengaturan Dompet Santri')

@section('content')
    @php $bolehUbah = \App\Support\Akses::boleh('pengaturan-dompet', 'ubah'); @endphp
    <div class="mx-auto max-w-2xl">
        @if (\App\Support\Akses::boleh('dompet', 'lihat'))
            <a href="{{ route('dompet.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Dompet &amp; Tabungan</a>
        @endif
        <form method="POST" action="{{ route('dompet.pengaturan.simpan') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @method('PUT')
            <h2 class="text-base font-semibold text-gray-900">Pengaturan Dompet Santri</h2>

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
                    <input type="hidden" name="topup_tunai_dompet_santri" value="0">
                    <input type="checkbox" name="topup_tunai_dompet_santri" value="1" @disabled(! $bolehUbah)
                           @checked(old('topup_tunai_dompet_santri', $s?->topup_tunai_dompet_santri ?? true))
                           class="rounded border-gray-300 text-brand focus:ring-brand">
                    Izinkan setor tunai langsung ke Dompet Santri
                </label>
                <p class="mt-2 text-xs text-gray-500">
                    Bila dimatikan, tombol <b>Setor Tunai Santri</b> ditolak; uang santri diisi lewat Dompet Wali lalu didistribusikan.
                </p>
            </div>

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <label class="mb-1 block text-sm font-medium text-gray-700">Batas belanja kartu harian (bawaan)</label>
                <div class="max-w-xs"><x-input-rupiah name="batas_jajan_harian" :value="old('batas_jajan_harian', $s?->batas_jajan_harian ?? 20000)" /></div>
                <p class="mt-2 text-xs text-gray-500">
                    Untuk santri yang batasnya belum diatur wali. Belanja kartu sampai batas ini cukup tempel kartu;
                    di atasnya santri mengetik PIN belanja yang dipasang walinya.
                </p>
            </div>

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
                    <input type="hidden" name="auto_debet_aktif" value="0">
                    <input type="checkbox" name="auto_debet_aktif" value="1" @disabled(! $bolehUbah)
                           @checked(old('auto_debet_aktif', $s?->auto_debet_aktif ?? false))
                           class="rounded border-gray-300 text-brand focus:ring-brand">
                    Aktifkan auto-debet (potong otomatis) Dompet Wali
                </label>
                <p class="mt-2 text-xs text-gray-500">
                    Bila dimatikan, tidak ada saldo Dompet Wali yang terpotong otomatis dan pilihannya tidak tampil di portal wali;
                    wali membayar sendiri dari halaman Tagihan. Bila dinyalakan, hanya keluarga yang mengizinkan yang dipotong.
                </p>
            </div>

            @if ($bolehUbah)
                <div class="flex justify-end border-t border-gray-100 pt-4">
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
                </div>
            @else
                <p class="text-xs text-gray-500">Mengubah pengaturan ini butuh hak Pengaturan Dompet Santri (Ubah).</p>
            @endif
        </form>
    </div>
@endsection
