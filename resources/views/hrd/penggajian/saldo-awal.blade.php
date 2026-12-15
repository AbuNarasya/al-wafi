@extends('layouts.app')

@section('title', 'Saldo Awal PPh 21')

@section('content')
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route('hrd.penggajian.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Proses Gaji</a>
        <p class="text-sm text-gray-600">
            Hanya diisi bila sebagian gaji tahun {{ $tahun }} diproses <b>di luar aplikasi</b> (mis. aplikasi baru dipakai mulai Juli).
            Angka ini ikut dijumlah saat menghitung PPh 21 masa pajak terakhir (Desember / bulan keluar). Kosongkan seluruh baris untuk menghapus.
        </p>
        <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
            <label>Tahun <input type="number" name="tahun" value="{{ $tahun }}" min="2024" max="2100" class="w-24 rounded border-gray-300 text-sm"></label>
            <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Tampilkan</button>
        </form>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('hrd.penggajian.saldo_awal.simpan') }}" data-confirm="Simpan saldo awal PPh 21 tahun {{ $tahun }}?">
            @csrf
            <input type="hidden" name="tahun" value="{{ $tahun }}">
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-3 py-2">Nama</th><th class="px-3 py-2">Jumlah bulan</th><th class="px-3 py-2">Bruto</th><th class="px-3 py-2">PPh 21 sudah dipotong</th><th class="px-3 py-2">Iuran JHT + JP pegawai</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse ($karyawan as $k)
                            @php $a = $awal[$k->kode] ?? null; @endphp
                            <tr>
                                <td class="px-3 py-2">{{ $k->nama }}</td>
                                <td class="px-3 py-2"><input type="number" name="bulan[{{ $k->kode }}]" value="{{ $a?->jumlah_bulan }}" min="0" max="11" class="w-20 rounded border-gray-300 text-sm"></td>
                                <td class="px-3 py-2"><x-input-rupiah name="gaji[{{ $k->kode }}][bruto]" :value="$a?->bruto" lebar="w-36" /></td>
                                <td class="px-3 py-2"><x-input-rupiah name="gaji[{{ $k->kode }}][pph]" :value="$a?->pph" lebar="w-36" /></td>
                                <td class="px-3 py-2"><x-input-rupiah name="gaji[{{ $k->kode }}][iuran]" :value="$a?->iuran_pensiun" lebar="w-36" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada karyawan aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3 flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan saldo awal</button></div>
        </form>
    </div>
@endsection
