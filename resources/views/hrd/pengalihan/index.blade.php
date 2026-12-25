@extends('layouts.app')

@section('title', 'Pengalihan Tunjangan')

@section('content')
    <div class="space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-gray-600">Untuk guru pengganti: tunjangan yang digantikan berpindah ke penggantinya, total gaji lembaga tetap sama. Komponen per satuan memakai tarif orang yang digantikan.</p>
            <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
                <input type="month" name="bulan" value="{{ $bulan }}" class="rounded border-gray-300 text-sm" aria-label="Bulan gaji">
                <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Tampilkan</button>
            </form>
        </div>

        @if ($terkunci)
            <div class="rounded bg-blue-50 px-3 py-2 text-sm text-blue-800">Paket gaji {{ $namaBulan }} sudah {{ strtolower(\App\Models\Hrd\PaketGaji::STATUS[$paket->status] ?? $paket->status) }}, jadi pengalihan bulan ini tidak bisa diubah.</div>
        @elseif ($komponen->isEmpty())
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Belum ada komponen pendapatan yang aktif.</div>
        @else
            <form method="POST" action="{{ route('hrd.pengalihan.store') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
                  x-data="{ kode: @js(old('kode_komponen', $komponen->first()->kode)), satuan: @js($komponen->where('cara_hitung', 'satuan')->pluck('satuan', 'kode')->all() ?: (object) []) }">
                @csrf
                <h2 class="font-semibold text-gray-900">Catat pengalihan</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-field name="tanggal" label="Tanggal digantikan" type="date" :value="$bulan === now()->format('Y-m') ? now()->toDateString() : $bulan.'-01'" required />
                    <x-field name="dari" label="Yang digantikan" :options="$karyawan" required />
                    <x-field name="kepada" label="Penggantinya" :options="$karyawan" required />
                    <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Komponen <span class="text-red-500">*</span></span>
                        <select name="kode_komponen" x-model="kode" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                            @foreach ($komponen as $c)<option value="{{ $c->kode }}">{{ $c->nama }}</option>@endforeach
                        </select></label>
                    <label class="block text-sm" x-show="satuan[kode] !== undefined"><span class="mb-1 block font-medium text-gray-700">Jumlah <span x-text="satuan[kode]"></span></span>
                        <input name="jumlah" inputmode="decimal" value="{{ old('jumlah') }}" :disabled="satuan[kode] === undefined" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" placeholder="mis. 2 atau 1,5"></label>
                    <div class="text-sm" x-show="satuan[kode] === undefined"><span class="mb-1 block font-medium text-gray-700">Nominal dialihkan</span>
                        <x-input-rupiah name="gaji[nominal]" class="border px-3 py-2" nonaktif="satuan[kode] !== undefined" placeholder="0" /></div>
                </div>
                <x-field name="alasan" label="Alasan" required placeholder="mis. Menggantikan jam ke-3 dan 4 karena sakit" />
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
            </form>
        @endif

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Pengalihan {{ $namaBulan }}</h2>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Tanggal</th><th class="px-4 py-2">Digantikan</th><th class="px-4 py-2">Pengganti</th><th class="px-4 py-2">Komponen</th><th class="px-4 py-2 text-right">Besaran</th><th class="px-4 py-2">Alasan</th><th class="px-4 py-2"></th></tr></thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($rows as $p)
                        <tr>
                            <td class="px-4 py-2">{{ $p->tanggal->format('d/m/Y') }}</td>
                            <td class="px-4 py-2">{{ $p->asal?->nama }}</td>
                            <td class="px-4 py-2">{{ $p->penerima?->nama }}</td>
                            <td class="px-4 py-2">{{ $p->komponen?->nama }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@if ($p->jumlah !== null){{ str_replace('.', ',', \App\Services\Hrd\HitungKomponen::jumlah($p->jumlah)) }} {{ $p->komponen?->satuan }}@else @rp($p->nominal) @endif</td>
                            <td class="px-4 py-2 text-gray-600">{{ $p->alasan }} <span class="block text-xs text-gray-400">{{ $p->pembuat?->nama }}</span></td>
                            <td class="px-4 py-2 text-right">@unless ($terkunci)<form method="POST" action="{{ route('hrd.pengalihan.destroy', $p->id) }}" data-confirm="Hapus pengalihan {{ $p->asal?->nama }} ke {{ $p->penerima?->nama }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>@endunless</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada pengalihan bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
