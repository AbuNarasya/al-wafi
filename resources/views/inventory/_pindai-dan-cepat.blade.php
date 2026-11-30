{{-- Kotak PINDAI BARCODE + jendela "Inventory baru" untuk formulir PO & Kas Keluar (30 Nov 2026).
     Kotak pindai memanggil `pindai(kode)` milik formulir induk (yang tahu bentuk barisnya). Jendela berdiri sendiri:
     dibuka lewat peristiwa `buka-inventory-baru` {baris, barcode}, dan sesudah tersimpan mengabarkan `inventory-baru`
     {kode, nama, satuan, coa, baris} — formulir induk menambah pilihannya lalu mengisi baris itu. --}}
@php $bolehBuat = \App\Support\Akses::boleh('inventory', 'buat'); @endphp

@if (($bagian ?? 'pindai') === 'pindai')
    <div class="flex flex-wrap items-center gap-2 rounded-lg border border-dashed border-brand/40 bg-brand-soft/40 px-3 py-2">
        <span class="text-sm font-medium text-gray-700">Scan barcode</span>
        <input type="text" autocomplete="off" placeholder="arahkan pemindai ke sini, lalu scan…" data-pindai-barcode
               @keydown.enter.prevent="pindai($event.target.value); $event.target.value = ''"
               class="min-w-[14rem] flex-1 rounded border border-gray-400 px-2 py-1.5 font-mono text-sm focus:border-brand focus:ring-1 focus:ring-brand">
        @if ($bolehBuat)
            <button type="button" @click="$dispatch('buka-inventory-baru', { baris: null, barcode: '' })"
                    class="rounded border border-brand px-2 py-1.5 text-xs font-semibold text-brand hover:bg-brand-soft">+ Inventory baru</button>
        @endif
        <p x-show="pesanPindai" x-cloak class="w-full text-xs" :class="pesanPindaiGalat ? 'text-red-600' : 'text-emerald-700'">
            <span x-text="pesanPindai"></span>
            @if ($bolehBuat)
                <button type="button" x-show="pesanPindaiGalat && barcodeTakDikenal" class="ml-1 font-semibold text-brand underline"
                        @click="$dispatch('buka-inventory-baru', { baris: null, barcode: barcodeTakDikenal })">Daftarkan sebagai inventory baru</button>
            @endif
        </p>
    </div>
@endif

@if (($bagian ?? '') === 'jendela' && $bolehBuat)
    @php $pilihan = \App\Http\Controllers\InventoryController::pilihanCepat(); @endphp
    <div x-data="inventoryCepat(@js(route('inventory.cepat')), @js($pilihan))" @buka-inventory-baru.window="buka($event.detail)">
        <div x-show="terbuka" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4" @keydown.escape.window="terbuka = false">
            <div class="max-h-[90vh] w-full max-w-lg space-y-3 overflow-y-auto rounded-xl bg-white p-5 text-sm shadow-xl">
                <div class="font-semibold text-gray-900">Inventory baru</div>
                <label class="block"><span class="text-xs text-gray-500">Nama barang *</span>
                    <input x-ref="nama" type="text" x-model="f.nama_persediaan" maxlength="255" class="w-full rounded-lg border-gray-300 text-sm"></label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="text-xs text-gray-500">Satuan dasar *</span>
                        <input type="text" x-model="f.satuan" maxlength="50" placeholder="pcs" class="w-full rounded-lg border-gray-300 text-sm"></label>
                    <label class="block"><span class="text-xs text-gray-500">Kategori</span>
                        <select x-model="f.kode_kategori" class="w-full rounded-lg border-gray-300 text-sm">
                            <option value="">— tanpa kategori —</option>
                            <template x-for="k in pilihan.kategori" :key="k.v"><option :value="k.v" x-text="k.l"></option></template>
                        </select></label>
                </div>
                <label class="block"><span class="text-xs text-gray-500">Barcode (satuan dasar)</span>
                    <input type="text" x-model="f.barcode" maxlength="64" class="w-full rounded-lg border-gray-300 font-mono text-sm"></label>
                <div class="grid grid-cols-2 items-end gap-3">
                    <label class="flex items-center gap-2 pb-2"><input type="checkbox" x-model="f.dijual_di_toko" class="rounded border-gray-300"> <span>Dijual di toko</span></label>
                    <label class="block" x-show="f.dijual_di_toko"><span class="text-xs text-gray-500">Harga jual (satuan dasar) *</span>
                        <input type="text" inputmode="numeric" :value="fmtRupiah(f.harga_jual)" @input="f.harga_jual = ketikRupiah($event)" class="w-full rounded-lg border-gray-300 text-right text-sm tabular-nums"></label>
                </div>
                <details class="rounded-lg border border-gray-200 px-3 py-2">
                    <summary class="cursor-pointer text-xs text-gray-600">Akun (terisi otomatis dari barang lain — ubah bila perlu)</summary>
                    <div class="mt-2 space-y-2">
                        <label class="block"><span class="text-xs text-gray-500">Akun persediaan *</span>
                            <x-search-cell name="'kode_coa'" model="f.kode_coa" options="pilihan.coa" placeholder="— pilih akun —" /></label>
                        <label class="block"><span class="text-xs text-gray-500">Akun beban pemakaian *</span>
                            <x-search-cell name="'kode_coa_beban'" model="f.kode_coa_beban" options="pilihan.coa" placeholder="— pilih akun —" /></label>
                        <label class="block"><span class="text-xs text-gray-500">Akun selisih persediaan *</span>
                            <x-search-cell name="'kode_coa_selisih'" model="f.kode_coa_selisih" options="pilihan.coa" placeholder="— pilih akun —" /></label>
                    </div>
                </details>
                <p class="text-xs text-gray-400">Satuan konversi (dus, pak), merk, promo, dan stok minimum bisa dilengkapi nanti di menu Inventory.</p>
                <ul x-show="galat.length" x-cloak class="list-disc rounded-lg bg-red-50 py-2 pl-6 pr-3 text-xs text-red-700">
                    <template x-for="g in galat" :key="g"><li x-text="g"></li></template>
                </ul>
                <div class="flex gap-2">
                    <button type="button" @click="terbuka = false" class="flex-1 rounded-lg border border-gray-300 py-2">Batal</button>
                    <button type="button" @click="simpan()" :disabled="sibuk" class="flex-1 rounded-lg bg-brand py-2 font-semibold text-white disabled:opacity-50"
                            x-text="sibuk ? 'Menyimpan…' : 'Simpan & pakai'"></button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function inventoryCepat(url, pilihan) {
            const kosong = () => ({ nama_persediaan: '', satuan: 'pcs', kode_kategori: '', barcode: '', dijual_di_toko: !!pilihan.toko, harga_jual: '',
                kode_coa: pilihan.bawaan.kode_coa || '', kode_coa_beban: pilihan.bawaan.kode_coa_beban || '', kode_coa_selisih: pilihan.bawaan.kode_coa_selisih || '' });
            return {
                pilihan, terbuka: false, sibuk: false, galat: [], baris: null, f: kosong(),
                buka(d) {
                    this.f = kosong(); this.f.barcode = (d && d.barcode) || ''; this.baris = d ? d.baris : null; this.galat = [];
                    this.terbuka = true; this.$nextTick(() => this.$refs.nama.focus());
                },
                async simpan() {
                    this.sibuk = true; this.galat = [];
                    try {
                        const r = await fetch(url, { method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ ...this.f, barcode: this.f.barcode.trim() ? [{ barcode: this.f.barcode.trim(), satuan: '' }] : [] }) });
                        const data = await r.json();
                        if (!r.ok) { this.galat = data.errors ? Object.values(data.errors).flat() : [data.message || 'Gagal menyimpan.']; return; }
                        this.terbuka = false;
                        this.$dispatch('inventory-baru', { ...data, baris: this.baris });
                    } catch (e) {
                        this.galat = ['Koneksi bermasalah — coba simpan lagi.'];
                    } finally {
                        this.sibuk = false;
                    }
                },
            };
        }
    </script>
@endif

@if (($bagian ?? '') === 'jendela')
    <script>
        // Dipakai formulir induk: cari barang dari barcode → { barang } atau { galat }.
        async function cariBarcodeBarang(kode) {
            const r = await fetch(@js(route('inventory.barcode')) + '?' + new URLSearchParams({ barcode: kode }), { headers: { Accept: 'application/json' } });
            const data = await r.json().catch(() => ({}));
            return r.ok ? { barang: data } : { galat: data.message || 'Barcode tak dikenal.' };
        }
    </script>
@endif
