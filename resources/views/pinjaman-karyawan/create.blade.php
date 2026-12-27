@extends('layouts.app')

@section('title', $judul.' Baru')

@section('content')
    <div class="mx-auto max-w-2xl" x-data="{ cairkan: @js((bool) old('posting_pencairan', '1')) }">
        <a href="{{ route($rute.'.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

        @if (session('error'))<div class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</div>@endif

        @if ($errors->any())<div class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if ($lain && ! $jenisOptions)<div class="mb-3 rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Belum ada jenis piutang. Minta keuangan menambahkannya lewat tombol Jenis Piutang di halaman Piutang Karyawan Lain.</div>@endif

        <form method="POST" action="{{ route($rute.'.store') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf

            <x-field name="kode_karyawan" label="Karyawan" :value="old('kode_karyawan')" :options="$karyawanOptions" required />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="tanggal" :label="$lain ? 'Tanggal' : 'Tanggal Akad'" type="date" :value="old('tanggal', now()->toDateString())" required />
                <div><span class="mb-1 block text-sm font-medium text-gray-700">{{ $lain ? 'Jumlah' : 'Pokok Pinjaman' }} <span class="text-red-500">*</span></span>
                    <x-input-rupiah name="pokok" class="rounded-lg border px-3 py-2" :value="old('pokok')" required /></div>
            </div>

            @if ($lain)
                <x-field name="id_jenis_piutang" label="Jenis Piutang" :value="old('id_jenis_piutang')" :options="$jenisOptions" required hint="Akunnya mengikuti jenis ini, diatur keuangan." />
            @else
                <x-field name="kode_coa_piutang" label="Akun Piutang Karyawan" :value="old('kode_coa_piutang')" :options="$piutangOptions" required
                         hint="Akun aset tempat hutang karyawan dicatat." />
            @endif

            <label class="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm">
                <input type="hidden" name="posting_pencairan" value="0">
                <input type="checkbox" name="posting_pencairan" value="1" x-model="cairkan" class="mt-0.5 rounded border-gray-300 text-brand focus:ring-brand">
                <span>
                    @if ($lain)
                        <b>Catat jurnalnya sekarang</b>: debit akun piutang, kredit akun lawan jenis itu.
                        <span class="block text-xs text-gray-500">Matikan bila piutangnya sudah ada sebelum aplikasi ini dipakai; saldonya masuk lewat jurnal pembuka.</span>
                    @else
                        <b>Catat pencairan uangnya sekarang</b>: jurnal debit Piutang Karyawan, kredit kas.
                        <span class="block text-xs text-gray-500">Matikan bila pinjamannya sudah cair sebelum aplikasi ini dipakai; saldonya masuk lewat jurnal pembuka.</span>
                    @endif
                </span>
            </label>

            @unless ($lain)
                <div x-show="cairkan" x-cloak>
                    <x-field name="kode_rekening" label="Kas/Rekening Pencairan" :value="old('kode_rekening')" :options="$rekeningOptions" />
                </div>
            @endunless

            @include('pinjaman-karyawan._cara', ['cara' => old('cara_bayar', 'potong_gaji'), 'kali' => old('kali_potong'), 'mulai' => old('mulai_potong', $bulanBerikut), 'termin' => old('termin', [])])

            <x-field name="keterangan" label="Keterangan" :value="old('keterangan')" />

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route($rute.'.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
            </div>
        </form>
    </div>
@endsection
