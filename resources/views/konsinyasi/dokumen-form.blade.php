@extends('layouts.app')

@section('title', $jenis === 'terima' ? 'Terima Barang Titipan' : 'Kembalikan Titipan ke Penitip')

@php
    $awal = old('details', [['kode_persediaan' => '', 'kuantiti' => '']]);
@endphp

@section('content')
    <div class="mx-auto max-w-4xl">
        <a href="{{ route('konsinyasi.index', ['tab' => 'dokumen']) }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Konsinyasi</a>
        <form method="POST" action="{{ route('konsinyasi.dokumen.store') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm"
              x-data="{ penitip: @js(old('kode_vendor', '')), rows: @js(array_values($awal)), semua: @js($barang),
                        get opsi() { return this.semua.filter(b => b.penitip === this.penitip) },
                        harga(kode) { return (this.semua.find(b => b.v === kode) || {}).harga || 0 },
                        get total() { return this.rows.reduce((s, r) => s + (parseFloat(r.kuantiti) || 0) * this.harga(r.kode_persediaan), 0) } }">
            @csrf
            <input type="hidden" name="jenis" value="{{ $jenis }}">
            <p class="text-sm text-gray-600">
                @if ($jenis === 'terima')
                    Stok titipan bertambah pada <b>harga titip</b> — <b>tanpa jurnal</b>, karena barangnya masih milik penitip.
                @else
                    Barang titipan yang tidak laku dikembalikan ke penitip — stok berkurang, <b>tanpa jurnal</b>.
                @endif
            </p>
            @if (empty($penitip))
                <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    <b>Belum ada barang titipan.</b> Daftar penitip dan barang diambil dari barang persediaan yang aktif dan bertanda
                    <b>"Barang titipan (konsinyasi)"</b>. Buka <a href="{{ route('inventory.index') }}" class="font-semibold underline">Persediaan</a>,
                    tambah atau ubah barangnya, centang <b>Barang titipan</b>, lalu isi penitip dan harga titipnya. Sesudah itu kembali ke sini.
                </div>
            @endif
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Penitip <span class="text-red-500">*</span></label>
                    <select name="kode_vendor" x-model="penitip" @change="rows = [{ kode_persediaan: '', kuantiti: '' }]" required class="w-full rounded-lg border-gray-300 text-sm">
                        <option value="">— pilih penitip —</option>
                        @foreach ($penitip as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Lokasi <span class="text-red-500">*</span></label>
                    <select name="kode_lokasi" required class="w-full rounded-lg border-gray-300 text-sm">
                        @foreach ($lokasi as $k => $n)<option value="{{ $k }}" @selected(old('kode_lokasi') === $k)>{{ $n }}</option>@endforeach
                    </select>
                </div>
                <x-field name="tanggal" label="Tanggal" type="date" :value="old('tanggal', now()->toDateString())" required />
            </div>

            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full min-w-[36rem] text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-2 py-2">Barang titipan</th><th class="px-2 py-2 text-right">Jumlah (satuan dasar)</th><th class="px-2 py-2 text-right">Harga titip</th><th></th></tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, i) in rows" :key="i">
                            <tr class="border-t border-gray-100">
                                <td class="px-2 py-1.5">
                                    <select :name="`details[${i}][kode_persediaan]`" x-model="row.kode_persediaan" class="w-full rounded border-gray-300 text-sm">
                                        <option value="">— pilih barang —</option>
                                        <template x-for="b in opsi" :key="b.v"><option :value="b.v" x-text="b.l" :selected="b.v === row.kode_persediaan"></option></template>
                                    </select>
                                </td>
                                <td class="px-2 py-1.5"><input type="number" step="0.0001" min="0" :name="`details[${i}][kuantiti]`" x-model="row.kuantiti" class="w-full rounded border-gray-300 text-right text-sm"></td>
                                <td class="px-2 py-1.5 text-right tabular-nums" x-text="'Rp ' + harga(row.kode_persediaan).toLocaleString('id-ID')"></td>
                                <td class="px-1 text-center"><button type="button" x-show="rows.length > 1" @click="rows.splice(i, 1)" class="text-red-500">&times;</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between">
                <button type="button" @click="rows.push({ kode_persediaan: '', kuantiti: '' })" class="text-sm text-brand hover:underline">+ Tambah baris</button>
                @if ($jenis === 'terima')<span class="text-sm">Nilai titipan: <b class="tabular-nums" x-text="'Rp ' + total.toLocaleString('id-ID')"></b></span>@endif
            </div>
            <x-field name="keterangan" label="Keterangan" :value="old('keterangan')" />
            <div class="flex justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('konsinyasi.index', ['tab' => 'dokumen']) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Simpan</button>
            </div>
        </form>
    </div>
@endsection
