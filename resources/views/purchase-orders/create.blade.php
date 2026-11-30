@extends('layouts.app')

@section('title', 'Purchase Order Baru')

@php
    $kosong = ['kode_persediaan' => '', 'kode_coa' => '', 'keterangan' => '', 'kuantiti' => '1', 'harga_satuan' => ''];
    $initRows = array_values(old('details', [$kosong]));
    $opts = ['coa' => $coaOptions, 'item' => $itemOptions];
@endphp

@section('content')
    <div class="mx-auto max-w-5xl">
        <a href="{{ route('purchase_orders.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

        <form method="POST" action="{{ route('purchase_orders.store') }}" x-data="po(@js($initRows), @js($opts))"
              @inventory-baru.window="barangBaru($event.detail)"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf

            <div class="max-w-xs">
                <label class="mb-1 block text-sm font-medium text-gray-700">No. PO (otomatis)</label>
                <div class="rounded-lg border border-gray-300 bg-gray-50 px-3 py-2 font-mono text-sm text-gray-700">{{ $nomorPreview }}</div>
                <p class="mt-1 text-xs text-gray-400">Nomor final ditetapkan saat simpan.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-field name="tanggal_po" label="Tanggal PO" type="date" :value="old('tanggal_po', now()->toDateString())" required />
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Vendor <span class="text-red-500">*</span></label>
                    <x-search-select name="kode_vendor" :options="$vendorOptions" :value="old('kode_vendor')" placeholder="— pilih vendor —" required />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Unit Bisnis <span class="text-red-500">*</span></label>
                    <x-search-select name="kode_unit" :options="$unitOptions" :value="old('kode_unit')" placeholder="— pilih unit —" required />
                </div>
            </div>
            <x-field name="keterangan" label="Keterangan" :value="old('keterangan')" />

            @include('inventory._pindai-dan-cepat', ['bagian' => 'pindai'])
            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full min-w-[48rem] text-sm">
                    <colgroup><col style="width:34%"><col style="width:28%"><col style="width:11%"><col style="width:13%"><col style="width:12%"><col style="width:2%"></colgroup>
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-2 py-2">Barang / Akun</th><th class="px-2 py-2">Keterangan</th><th class="px-2 py-2 text-right">Qty</th><th class="px-2 py-2 text-right">Harga</th><th class="px-2 py-2 text-right">Subtotal</th><th></th></tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, i) in rows" :key="i">
                            <tr class="border-t border-gray-100 align-top">
                                {{-- Barang dulu: memilihnya mengisi & mengunci akun ke akun persediaan barang itu.
                                     Kosongkan untuk pembelian jasa / non-persediaan, lalu pilih akunnya. --}}
                                <td class="space-y-1 px-2 py-1.5"
                                    x-effect="if (row.kode_persediaan) { const it = itemOpts.find(o => o.v === row.kode_persediaan); if (it && it.coa) row.kode_coa = it.coa; }">
                                    <x-search-cell name="`details[${i}][kode_persediaan]`" model="row.kode_persediaan" options="itemOpts" placeholder="— barang (opsional) —" />
                                    @if (\App\Support\Akses::boleh('inventory', 'buat'))
                                        <button type="button" x-show="!row.kode_persediaan" @click="$dispatch('buka-inventory-baru', { baris: i, barcode: '' })"
                                                class="text-[11px] font-semibold text-brand hover:underline">+ Inventory baru</button>
                                    @endif
                                    <template x-if="!row.kode_persediaan">
                                        <x-search-cell name="`details[${i}][kode_coa]`" model="row.kode_coa" options="coaOpts" placeholder="— pilih akun —" />
                                    </template>
                                    <template x-if="row.kode_persediaan">
                                        <div class="flex items-center justify-between gap-1 text-[11px] text-gray-500">
                                            <span class="truncate" x-text="'Akun: ' + ((coaOpts.find(o => o.v === row.kode_coa) || {}).l || row.kode_coa || '—')"></span>
                                            <button type="button" @click="row.kode_persediaan = ''" class="shrink-0 text-red-500 hover:underline">lepas</button>
                                            <input type="hidden" :name="`details[${i}][kode_coa]`" :value="row.kode_coa">
                                        </div>
                                    </template>
                                </td>
                                <td class="px-2 py-1.5"><input type="text" :name="`details[${i}][keterangan]`" x-model="row.keterangan" class="w-full rounded border border-gray-400 px-2 py-1.5 text-sm focus:border-brand focus:ring-1 focus:ring-brand"></td>
                                <td class="px-2 py-1.5"><input type="number" step="0.01" min="0" :name="`details[${i}][kuantiti]`" x-model="row.kuantiti" class="w-full rounded border border-gray-400 px-2 py-1.5 text-right text-sm focus:border-brand focus:ring-1 focus:ring-brand"></td>
                                <td class="px-2 py-1.5"><input type="text" inputmode="numeric" :value="fmtRupiah(row.harga_satuan)" @input="row.harga_satuan = ketikRupiah($event)" class="w-full rounded border border-gray-400 px-2 py-1.5 text-right text-sm tabular-nums focus:border-brand focus:ring-1 focus:ring-brand"><input type="hidden" :name="`details[${i}][harga_satuan]`" :value="row.harga_satuan"></td>
                                <td class="px-2 py-1.5 text-right tabular-nums text-gray-600" x-text="fmt((parseFloat(row.kuantiti)||0) * (parseFloat(row.harga_satuan)||0))"></td>
                                <td class="px-1 py-1.5 text-center"><button type="button" @click="hapus(i)" x-show="rows.length > 1" class="text-red-500 hover:text-red-700">&times;</button></td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot class="bg-gray-50">
                        <tr class="border-t border-gray-200 font-medium">
                            <td class="px-2 py-2" colspan="4"><button type="button" @click="tambah()" class="text-sm text-brand hover:underline">+ Tambah baris</button></td>
                            <td class="px-2 py-2 text-right tabular-nums" x-text="fmt(total)"></td><td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('purchase_orders.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button type="submit" :disabled="total <= 0"
                        class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark disabled:opacity-50">Simpan PO</button>
            </div>
        </form>
        {{-- Di LUAR <form>: isian jendela Inventory baru tak boleh ikut terkirim bersama PO. --}}
        @include('inventory._pindai-dan-cepat', ['bagian' => 'jendela'])
    </div>

    <script>
        function po(initRows, opts) {
            const kosong = () => ({ kode_persediaan: '', kode_coa: '', keterangan: '', kuantiti: '1', harga_satuan: '' });
            return {
                rows: initRows.length ? initRows : [{}],
                coaOpts: opts.coa || [],
                itemOpts: opts.item || [],
                pesanPindai: '', pesanPindaiGalat: false, barcodeTakDikenal: '',
                tambah() { this.rows.push(kosong()); },
                // ---- Pindai barcode & Inventory baru (30 Nov 2026). Qty PO = satuan dasar: barcode dus menambah isi dus. ----
                async pindai(kode) {
                    kode = (kode || '').trim();
                    if (!kode) return;
                    const h = await cariBarcodeBarang(kode);
                    if (h.galat) { this.pesanPindai = h.galat; this.pesanPindaiGalat = true; this.barcodeTakDikenal = kode; return; }
                    this.masukkanBarang(h.barang, h.barang.isi, null);
                    this.pesanPindai = '+' + h.barang.isi + ' ' + h.barang.satuan_dasar + ' ' + h.barang.nama + (h.barang.isi > 1 ? ' (1 ' + h.barang.satuan + ')' : '');
                    this.pesanPindaiGalat = false; this.barcodeTakDikenal = '';
                },
                barangBaru(d) {
                    this.masukkanBarang(d, null, d.baris);
                    this.pesanPindai = d.message; this.pesanPindaiGalat = false; this.barcodeTakDikenal = '';
                },
                masukkanBarang(b, tambahQty, baris) {
                    if (!this.itemOpts.some((o) => o.v === b.kode)) this.itemOpts.push({ v: b.kode, l: b.nama + ' (' + (b.satuan_dasar || b.satuan) + ')', coa: b.coa });
                    let r = baris !== null && baris !== undefined ? this.rows[baris] : null;
                    if (!r && tambahQty) r = this.rows.find((x) => x.kode_persediaan === b.kode);
                    if (!r) r = this.rows.find((x) => !x.kode_persediaan && !x.kode_coa && !x.harga_satuan && !x.keterangan);
                    if (!r) { this.rows.push(kosong()); r = this.rows[this.rows.length - 1]; }
                    const sama = r.kode_persediaan === b.kode;
                    r.kode_persediaan = b.kode; r.kode_coa = b.coa || r.kode_coa;
                    if (tambahQty) r.kuantiti = String(sama ? (parseFloat(r.kuantiti) || 0) + Number(tambahQty) : Number(tambahQty));
                },
                hapus(i) { if (this.rows.length > 1) this.rows.splice(i, 1); },
                get total() { return this.rows.reduce((s, r) => s + (parseFloat(r.kuantiti) || 0) * (parseFloat(r.harga_satuan) || 0), 0); },
                fmt(n) { return 'Rp ' + (n || 0).toLocaleString('id-ID'); },
            };
        }
    </script>
@endsection
