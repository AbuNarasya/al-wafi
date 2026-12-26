@extends('layouts.app')

@section('title', 'Daycare')

@section('content')
    @php $ubah = \App\Support\Akses::boleh('hrd-daycare', 'ubah'); @endphp
    <div class="space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-gray-600">Biaya daycare anak karyawan per bulan. Setelah bulannya dikunci, nominalnya dipotong dari gaji orang tuanya.</p>
            <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
                <input type="month" name="bulan" value="{{ $bulan }}" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm" aria-label="Bulan daycare">
                <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Tampilkan</button>
            </form>
        </div>

        @if ($kunci)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded bg-blue-50 px-3 py-2 text-sm text-blue-800">
                <span>{{ $namaBulan }} sudah dikunci{{ $kunci->pengunci ? ' oleh '.$kunci->pengunci->nama : '' }} pada {{ $kunci->dikunci_pada->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}.{{ $terpakai ? ' Sudah masuk paket gaji.' : '' }}</span>
                @if ($ubah && ! $terpakai)
                    <form method="POST" action="{{ route('hrd.daycare.buka') }}" data-confirm="Buka kunci daycare {{ $namaBulan }}? Selama terbuka, nominalnya tidak dipotong dari gaji.">@csrf <input type="hidden" name="bulan" value="{{ $bulan }}">
                        <button class="font-semibold underline">Buka kunci</button></form>
                @endif
            </div>
        @elseif (\App\Support\Akses::boleh('hrd-daycare', 'buat'))
            <form method="POST" action="{{ route('hrd.daycare.store') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm" data-no-confirm>
                @csrf <input type="hidden" name="bulan" value="{{ $bulan }}">
                <h2 class="font-semibold text-gray-900">Tambah isian {{ $namaBulan }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-field name="kode_karyawan" label="Karyawan" :options="$karyawan" required />
                    <x-field name="nama_anak" label="Nama anak" required />
                    <x-field name="hari" label="Jumlah hari" inputmode="decimal" placeholder="boleh kosong" />
                    <div class="text-sm"><span class="mb-1 block font-medium text-gray-700">Nominal <span class="text-red-500">*</span></span>
                        <x-input-rupiah name="nominal" class="border px-3 py-2" :value="old('nominal')" required placeholder="0" /></div>
                    <div class="lg:col-span-2"><x-field name="catatan" label="Catatan" placeholder="mis. masuk mulai tanggal 10" /></div>
                </div>
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
            </form>
        @endif

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                <h2 class="font-semibold text-gray-900">Daycare {{ $namaBulan }}</h2>
                @if ($ubah && ! $kunci && $rows->isNotEmpty())
                    <form method="POST" action="{{ route('hrd.daycare.kunci') }}" data-confirm="Kunci daycare {{ $namaBulan }}? {{ $rows->count() }} isian senilai Rp {{ number_format((float) $rows->sum('nominal'), 0, ',', '.') }} akan dipotong dari gaji.">@csrf <input type="hidden" name="bulan" value="{{ $bulan }}">
                        <button class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">Kunci bulan ini</button></form>
                @endif
            </div>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Karyawan</th><th class="px-4 py-2">Anak</th><th class="px-4 py-2 text-right">Hari</th><th class="px-4 py-2 text-right">Nominal</th><th class="px-4 py-2">Catatan</th><th class="px-4 py-2"></th></tr></thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($rows as $d)
                        <tr>
                            <td class="px-4 py-2">{{ $d->karyawan?->nama }}</td>
                            <td class="px-4 py-2">{{ $d->nama_anak }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $d->hari === null ? '' : str_replace('.', ',', (string) (float) $d->hari) }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@rp($d->nominal)</td>
                            <td class="px-4 py-2 text-gray-600">{{ $d->catatan }} <span class="block text-xs text-gray-500">{{ $d->pembuat?->nama }}</span></td>
                            <td class="px-4 py-2 text-right">@if (! $kunci && \App\Support\Akses::boleh('hrd-daycare', 'hapus'))<form method="POST" action="{{ route('hrd.daycare.destroy', $d->id) }}" data-confirm="Hapus daycare {{ $d->nama_anak }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Belum ada isian daycare bulan ini.</td></tr>
                    @endforelse
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot class="bg-gray-50 font-semibold"><tr><td colspan="3" class="px-4 py-2">Total</td><td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@rp($rows->sum('nominal'))</td><td colspan="2"></td></tr></tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
