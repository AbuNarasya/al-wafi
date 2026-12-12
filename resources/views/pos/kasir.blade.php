@extends('layouts.pos')

@section('title', 'Kasir')
@section('kepala', 'Kasir — '.$shift->lokasi->nama)
@section('subkepala', 'Shift '.$shift->nomor.' · dibuka '.$shift->dibuka_pada->format('d/m H:i'))

@section('aksi')
    <a href="{{ route('pos.riwayat') }}" class="rounded border border-white/30 px-2 py-1 text-xs hover:bg-white/10">Riwayat Struk</a>
    <a href="{{ route('pos.retur') }}" class="rounded border border-white/30 px-2 py-1 text-xs hover:bg-white/10">Retur</a>
    <a href="{{ route('pos.tutup') }}" class="rounded bg-amber-400 px-2 py-1 text-xs font-semibold text-amber-950 hover:bg-amber-300">Tutup Shift</a>
@endsection

@section('content')
    <div x-data="kasir(@js(['cari' => route('pos.cari'), 'jual' => route('pos.jual'), 'kartu' => route('pos.kartu'), 'pastikan' => route('pos.kartu_pastikan', ['permintaan' => '__ID__']),
                              'cekSaldo' => route('pos.cek_saldo'), 'topup' => route('pos.topup')]), @js($ringkas))"
         @keydown.window.f2.prevent="$refs.cari.focus()"
         @keydown.window.f9.prevent="bayarBuka ? simpan() : bukaBayar()"
         @keydown.window.f8.prevent="bayarBuka = false; bukaKartu()"
         @keydown.window="alihkanKetikan($event)"
         class="grid gap-3 lg:grid-cols-3">

        {{-- Kiri: scan & keranjang --}}
        <section class="space-y-2 lg:col-span-2">
            <div class="relative">
                {{-- F2 tak selalu sampai (papan ketik laptop butuh tombol Fn) — karena itu ketikan/pindaian apa pun saat
                     fokus tak di kotak isian ikut dialihkan ke sini (alihkanKetikan, 30 Nov 2026). --}}
                <input x-ref="cari" x-model="q" @input.debounce.250ms="cariNama()" @keydown.enter.prevent="enter()" @keydown.escape="q = ''; hasil = []"
                       autofocus autocomplete="off" placeholder="Scan barcode atau ketik nama barang…  (F2) · Enter saat kosong = Bayar"
                       class="w-full rounded-xl border-2 border-brand/40 bg-white px-4 py-2 text-lg shadow-sm focus:border-brand focus:ring-0">
                <div x-show="hasil.length" x-cloak @click.outside="hasil = []"
                     class="absolute z-20 mt-1 max-h-80 w-full overflow-auto rounded-xl border border-gray-200 bg-white shadow-xl">
                    <template x-for="(h, i) in hasil" :key="h.kode">
                        <button type="button" @click="tambah(h)" class="flex w-full items-center justify-between gap-3 px-4 py-2 text-left hover:bg-brand-soft">
                            <span><span class="font-medium" x-text="h.nama"></span> <span class="text-xs text-gray-400" x-text="h.kode"></span></span>
                            <span class="text-right text-sm">
                                <span class="font-semibold tabular-nums" x-text="rp(h.opsi[0].harga)"></span>
                                <span class="block text-xs" :class="h.stok > 0 ? 'text-gray-500' : 'text-red-600'" x-text="'stok ' + h.stok + ' ' + h.satuan_dasar"></span>
                            </span>
                        </button>
                    </template>
                </div>
            </div>

            <div x-show="pesan" x-cloak class="rounded-lg px-4 py-2 text-sm" :class="pesanJenis === 'galat' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-800'" x-text="pesan"></div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-3 py-2">Barang</th><th class="px-3 py-2">Satuan</th><th class="px-3 py-2 text-center">Jumlah</th><th class="px-3 py-2 text-right">Harga</th><th class="px-3 py-2 text-right">Subtotal</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="(r, i) in keranjang" :key="r.kode + '|' + r.satuan">
                            {{-- data-label ditulis di templat: tabelTumpuk (app.js) hanya melabeli baris yang
                                 sudah ada saat halaman dimuat, sedangkan baris keranjang lahir belakangan. --}}
                            <tr :class="kurang(r) ? 'bg-red-50' : ''">
                                <td class="px-3 py-2" data-label="Barang" data-tumpuk-judul>
                                    <div class="font-medium" x-text="r.nama"></div>
                                    <div class="text-xs" :class="kurang(r) ? 'text-red-600' : 'text-gray-400'" x-text="'stok ' + r.stok + ' ' + r.satuan_dasar"></div>
                                </td>
                                <td class="px-3 py-2" data-label="Satuan">
                                    <select x-model="r.satuan" @change="gantiSatuan(r)" class="rounded border-gray-300 py-1 text-sm" x-show="r.opsi.length > 1">
                                        <template x-for="o in r.opsi" :key="o.satuan"><option :value="o.satuan" x-text="o.satuan" :selected="o.satuan === r.satuan"></option></template>
                                    </select>
                                    <span x-show="r.opsi.length === 1" x-text="r.satuan"></span>
                                </td>
                                <td class="px-3 py-2" data-label="Jumlah">
                                    <div class="flex items-center gap-1 sm:justify-center">
                                        {{-- Sesudah ubah jumlah, kursor kembali ke kotak scan (1 Des 2026): Enter berikutnya = Bayar,
                                             bukan menekan "+" lagi. Di isian jumlah: Enter = selesai, kembali ke kotak scan. --}}
                                        <button type="button" @click="ubahQty(r, -1); fokus()" class="h-8 w-8 rounded bg-gray-100 text-lg leading-none hover:bg-gray-200">−</button>
                                        <input type="number" min="1" step="1" x-model.number="r.qty" @keydown.enter.prevent="fokus()" class="w-14 rounded border-gray-300 py-1 text-center text-sm">
                                        <button type="button" @click="ubahQty(r, 1); fokus()" class="h-8 w-8 rounded bg-gray-100 text-lg leading-none hover:bg-gray-200">+</button>
                                    </div>
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums" data-label="Harga">
                                    <span x-text="rp(r.harga)"></span>
                                    <template x-if="r.normal > r.harga">
                                        <div class="text-[11px]"><span class="text-gray-400 line-through" x-text="rp(r.normal)"></span> <span class="rounded bg-rose-100 px-1 font-medium text-rose-700">promo</span></div>
                                    </template>
                                </td>
                                <td class="px-3 py-2 text-right font-semibold tabular-nums" data-label="Subtotal">
                                    <span x-text="rp(r.harga * r.qty - (r.diskon || 0))"></span>
                                    {{-- Diskon manual per barang — butuh PIN pengawas saat bayar. --}}
                                    <div class="text-[11px] font-normal">
                                        <button type="button" x-show="!r.bukaDiskon && !r.diskon" @click="r.bukaDiskon = true" class="text-gray-400 hover:text-brand">+ diskon</button>
                                        <span x-show="r.diskon > 0" class="text-rose-600" x-text="'− ' + rp(r.diskon)"></span>
                                        <input x-show="r.bukaDiskon" type="text" inputmode="numeric" :value="fmtRupiah(r.diskon)" @input="r.diskon = parseInt(ketikRupiah($event) || 0, 10)"
                                               @keydown.enter.prevent="r.bukaDiskon = false; fokus()" @blur="r.bukaDiskon = false" placeholder="nominal"
                                               class="mt-0.5 w-24 rounded border-gray-300 py-0.5 text-right text-xs">
                                    </div>
                                </td>
                                <td class="px-2 py-2 text-center" data-tumpuk-aksi><button type="button" @click="keranjang.splice(i, 1); fokus()" class="text-red-500 hover:text-red-700" title="Hapus">&times;</button></td>
                            </tr>
                        </template>
                        <tr x-show="!keranjang.length"><td colspan="6" class="px-4 py-12 text-center text-gray-400">Keranjang kosong — scan barcode untuk mulai.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Kanan: pembayaran --}}
        {{-- Dibuat ringkas (30 Nov 2026): di layar kasir tombol BAYAR KARTU dulu baru terlihat sesudah digulir. --}}
        <aside class="space-y-2">
            <div class="rounded-xl bg-brand-dark px-4 py-3 text-white shadow">
                <div class="flex items-baseline justify-between text-xs text-white/70">
                    <span>Total belanja</span><span x-text="jumlahBarang + ' barang'"></span>
                </div>
                <div class="text-3xl font-bold tabular-nums" x-text="rp(total)"></div>
                <div class="mt-0.5 text-[11px] text-white/60">Shift ini: <span x-text="ringkas.struk"></span> struk · <span class="tabular-nums" x-text="rp(ringkas.omzet)"></span></div>
            </div>

            <div class="space-y-2 rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
                <div x-show="keranjang.length" class="flex items-center justify-between gap-2 text-sm">
                    <span class="text-gray-600">Diskon struk</span>
                    <input type="text" inputmode="numeric" :value="fmtRupiah(diskonStruk)" @input="diskonStruk = parseInt(ketikRupiah($event) || 0, 10)"
                           placeholder="0" class="w-32 rounded border-gray-300 py-1 text-right text-sm tabular-nums">
                </div>
                <div x-show="adaDiskon" x-cloak class="rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-800">
                    Ada diskon <b x-text="rp(totalDiskon)"></b> — butuh persetujuan pengawas saat bayar.
                </div>
                <label class="block text-xs font-medium text-gray-700">Uang diterima</label>
                <input x-ref="bayar" type="text" inputmode="numeric" :value="fmtRupiah(bayar)" @input="bayar = ketikRupiah($event)" @keydown.enter.prevent="simpan()"
                       placeholder="0" class="w-full rounded-lg border-gray-300 py-1.5 text-right text-xl tabular-nums">
                {{-- Pecahan 5rb & 10rb ditambah 1 Des 2026 (permintaan user). --}}
                <div class="grid grid-cols-3 gap-1.5 text-xs">
                    <button type="button" @click="bayar = String(total)" class="rounded-lg bg-gray-100 py-1.5 hover:bg-gray-200">Pas</button>
                    <template x-for="n in [5000, 10000, 20000, 50000, 100000]" :key="n">
                        <button type="button" @click="bayar = String(n)" class="rounded-lg bg-gray-100 py-1.5 tabular-nums hover:bg-gray-200" x-text="(n / 1000) + 'rb'"></button>
                    </template>
                </div>
                <div class="flex items-center justify-between border-t border-gray-100 pt-2">
                    <span class="text-xs text-gray-600">Kembalian</span>
                    <span class="text-xl font-bold tabular-nums" :class="kembalian < 0 ? 'text-red-600' : 'text-emerald-700'" x-text="kembalian < 0 ? 'kurang ' + rp(-kembalian) : rp(kembalian)"></span>
                </div>
                <button type="button" @click="simpan()" :disabled="sibuk || !keranjang.length || kembalian < 0"
                        class="w-full rounded-xl bg-emerald-600 py-2.5 text-base font-bold text-white shadow hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40">
                    <span x-text="sibuk ? 'Menyimpan…' : 'BAYAR TUNAI'"></span>
                </button>
                <button type="button" @click="bukaKartu()" :disabled="sibuk || !keranjang.length"
                        class="w-full rounded-xl bg-sky-600 py-2.5 text-sm font-bold text-white shadow hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-40">
                    BAYAR KARTU  (F8)
                </button>
                @if ($qrisAktif || $pelangganTempo)
                    {{-- Flex + w-1/2: satu tombol saja (QRIS atau TEMPO) → di tengah; dua tombol → berdampingan. --}}
                    <div class="flex justify-center gap-1.5">
                        @if ($qrisAktif)
                            <button type="button" @click="bukaQris()" :disabled="sibuk || !keranjang.length"
                                    class="w-1/2 rounded-xl bg-violet-600 py-2 text-sm font-bold text-white shadow hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-40">QRIS</button>
                        @endif
                        @if ($pelangganTempo)
                            <button type="button" @click="bukaTempo()" :disabled="sibuk || !keranjang.length"
                                    class="w-1/2 rounded-xl bg-amber-600 py-2 text-sm font-bold text-white shadow hover:bg-amber-700 disabled:cursor-not-allowed disabled:opacity-40">TEMPO</button>
                        @endif
                    </div>
                @endif
                <button type="button" x-show="keranjang.length" @click="if (confirm('Kosongkan keranjang?')) { keranjang = []; bayar = ''; kunci = null; fokus(); }"
                        class="w-full text-xs text-gray-500 hover:text-red-600">Kosongkan keranjang</button>
            </div>

            {{-- Cek saldo kartu (tanpa PIN, keputusan user 3 Des 2026) & top-up tunai kartu saldo karyawan. --}}
            <div class="grid gap-1.5 {{ $saldoAktif ? 'grid-cols-2' : 'grid-cols-1' }}">
                <button type="button" @click="bukaCekSaldo()" class="rounded-xl border border-sky-300 bg-white py-2 text-xs font-semibold text-sky-700 hover:bg-sky-50">Cek Saldo Kartu</button>
                @if ($saldoAktif)
                    <button type="button" @click="bukaTopup()" class="rounded-xl border border-emerald-300 bg-white py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">Top-up Kartu (tunai)</button>
                @endif
            </div>

            <div x-show="terakhir" x-cloak class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm">
                <div class="font-semibold text-emerald-900">Tersimpan <span class="font-mono" x-text="terakhir?.nomor"></span></div>
                <div class="text-emerald-800">Kembalian <b class="text-lg tabular-nums" x-text="rp(terakhir?.kembalian || 0)"></b>
                    <button type="button" @click="cetak(terakhir.struk)" class="ml-2 text-xs font-medium text-emerald-700 underline">Cetak ulang struk</button></div>
            </div>
        </aside>

        {{-- Jendela BAYAR (30 Nov 2026): dibuka dengan Enter di kotak cari yang kosong atau F9 — pilih tunai atau tap kartu. --}}
        <div x-show="bayarBuka" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4"
             @keydown.escape.window="if (bayarBuka) { bayarBuka = false; fokus(); }">
            <div class="w-full max-w-md space-y-3 rounded-xl bg-white p-5 shadow-xl" @click.outside="bayarBuka = false">
                <div class="flex items-baseline justify-between">
                    <span class="font-semibold text-gray-900">Bayar</span>
                    <span class="text-xs text-gray-500" x-text="jumlahBarang + ' barang'"></span>
                </div>
                <div class="rounded-lg bg-brand-dark px-4 py-3 text-white">
                    <div class="text-xs text-white/70">Total</div>
                    <div class="text-3xl font-bold tabular-nums" x-text="rp(total)"></div>
                </div>
                <div class="space-y-2 rounded-lg border border-emerald-200 p-3">
                    <div class="text-sm font-semibold text-emerald-800">Tunai</div>
                    <input x-ref="bayarJendela" type="text" inputmode="numeric" :value="fmtRupiah(bayar)" @input="bayar = ketikRupiah($event)"
                           @keydown.enter.prevent="simpan()" placeholder="Uang diterima"
                           class="w-full rounded-lg border-gray-300 text-right text-2xl tabular-nums">
                    <div class="grid grid-cols-3 gap-1.5 text-sm">
                        <button type="button" @click="bayar = String(total); $refs.bayarJendela.focus()" class="rounded-lg bg-gray-100 py-1.5 hover:bg-gray-200">Pas</button>
                        <template x-for="n in [5000, 10000, 20000, 50000, 100000]" :key="n">
                            <button type="button" @click="bayar = String(n); $refs.bayarJendela.focus()" class="rounded-lg bg-gray-100 py-1.5 tabular-nums hover:bg-gray-200" x-text="(n / 1000) + 'rb'"></button>
                        </template>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-600">Kembalian</span>
                        <span class="text-xl font-bold tabular-nums" :class="kembalian < 0 ? 'text-red-600' : 'text-emerald-700'" x-text="kembalian < 0 ? 'kurang ' + rp(-kembalian) : rp(kembalian)"></span>
                    </div>
                    <button type="button" @click="simpan()" :disabled="sibuk || kembalian < 0"
                            class="w-full rounded-xl bg-emerald-600 py-3 text-base font-bold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40"
                            x-text="sibuk ? 'Menyimpan…' : 'BAYAR TUNAI  (Enter)'"></button>
                </div>
                <button type="button" @click="bayarBuka = false; bukaKartu()" :disabled="sibuk"
                        class="w-full rounded-xl bg-sky-600 py-3 text-base font-bold text-white hover:bg-sky-700">TAP KARTU — santri / karyawan  (F8)</button>
                @if ($qrisAktif || $pelangganTempo)
                    <div class="flex justify-center gap-2">
                        @if ($qrisAktif)
                            <button type="button" @click="bayarBuka = false; bukaQris()" :disabled="sibuk"
                                    class="w-1/2 rounded-xl bg-violet-600 py-3 text-base font-bold text-white hover:bg-violet-700">QRIS</button>
                        @endif
                        @if ($pelangganTempo)
                            <button type="button" @click="bayarBuka = false; bukaTempo()" :disabled="sibuk"
                                    class="w-1/2 rounded-xl bg-amber-600 py-3 text-base font-bold text-white hover:bg-amber-700">TEMPO</button>
                        @endif
                    </div>
                @endif
                <button type="button" @click="bayarBuka = false; fokus()" class="w-full text-center text-xs text-gray-500 hover:text-gray-700">Kembali ke keranjang (Esc)</button>
            </div>
        </div>

        {{-- Bayar KARTU: santri menempelkan kartu (pembaca RFID USB mengetik UID + Enter). Di atas
             batas harian santri mengetik PIN belanjanya. Saldo sengaja tak ditampilkan ke kasir. --}}
        <div x-show="kartuBuka" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4" @keydown.escape.window="if (!tertunda) kartuBuka = false">
            <form @submit.prevent="info ? bayarKartu() : cekKartu()" class="w-full max-w-sm space-y-3 rounded-xl bg-white p-5 shadow-xl">
                <div class="font-semibold text-gray-900">Bayar dengan kartu</div>
                <div class="text-sm text-gray-600">Total <b class="tabular-nums" x-text="rp(total)"></b></div>
                <input x-ref="uid" type="password" x-model="uid" :readonly="!!info" autocomplete="off" placeholder="Tempelkan kartu ke pembaca…"
                       class="w-full rounded-lg border-gray-300 text-center font-mono">
                <template x-if="info">
                    <div class="space-y-2 rounded-lg bg-sky-50 p-3 text-sm">
                        <div class="text-base font-semibold text-sky-900" x-text="info.nama"></div>
                        {{-- Kartu saldo karyawan: saldonya milik Wafi Mart & boleh tampil (cek saldo tanpa PIN, 3 Des 2026). --}}
                        <template x-if="info.jenis === 'saldo'">
                            <div class="text-xs text-sky-800">
                                <span x-text="info.keterangan + ' · saldo ' + rp(info.saldo)"></span>
                                <span x-show="info.sisa_batas !== null" x-text="' · sisa batas hari ini ' + rp(info.sisa_batas)"></span>
                                <div x-show="!info.cukup" class="mt-1 font-semibold text-red-700">Saldo tidak cukup — top-up dulu atau bayar cara lain.</div>
                            </div>
                        </template>
                        <div x-show="info.jenis !== 'saldo'" class="text-xs text-sky-800" x-text="'NIS ' + (info.nis || '-') + ' · sisa batas hari ini ' + rp(info.sisa_batas)"></div>
                        <template x-if="info.perlu_pin">
                            <div class="space-y-1">
                                <div class="text-xs font-medium text-amber-800" x-text="info.punya_pin ? 'Melewati batas harian — pemilik kartu mengetik PIN-nya.' : (info.jenis === 'saldo' ? 'Melewati batas harian, dan PIN kartu ini belum dipasang — kurangi belanja atau bayar cara lain.' : 'Melewati batas harian, dan wali belum memasang PIN belanja — kurangi belanja atau bayar tunai.')"></div>
                                <input x-show="info.punya_pin" x-ref="pinSantri" type="password" inputmode="numeric" x-model="pinSantri" maxlength="6" autocomplete="off" placeholder="PIN kartu"
                                       class="w-full rounded-lg border-gray-300 text-center text-lg tracking-widest">
                            </div>
                        </template>
                    </div>
                </template>
                <template x-if="info && adaDiskon">
                    <div class="space-y-2 rounded-lg bg-rose-50 p-3 text-sm">
                        <div class="text-xs text-rose-800">Ada diskon <b x-text="rp(totalDiskon)"></b> — persetujuan pengawas:</div>
                        <select x-model="idPengawas" class="w-full rounded-lg border-gray-300 text-sm">
                            <option value="">— pilih pengawas —</option>
                            @foreach ($pengawas as $p)<option value="{{ $p['id'] }}">{{ $p['nama'] }}</option>@endforeach
                        </select>
                        <input type="text" x-model="alasanDiskon" placeholder="Alasan diskon" class="w-full rounded-lg border-gray-300 text-sm">
                        <input type="password" inputmode="numeric" x-model="pin" maxlength="6" placeholder="PIN pengawas" autocomplete="off" class="w-full rounded-lg border-gray-300 text-center tracking-widest">
                    </div>
                </template>
                {{-- Pembayaran kartu yang nasibnya belum selesai (Fase 3c-1): keranjang ditahan, tunai DILARANG
                     sampai "Cek lagi" memastikan terpotong (struk disimpan) atau tidak (aman). --}}
                <template x-if="tertunda">
                    <div class="space-y-2 rounded-lg border-2 border-amber-400 bg-amber-50 p-3 text-sm text-amber-900">
                        <div class="font-semibold">Jangan terima tunai dulu</div>
                        <div class="text-xs" x-text="kartuGalat"></div>
                        <button type="button" @click="cekTertunda()" :disabled="sibuk"
                                class="w-full rounded-lg bg-amber-500 py-2 text-sm font-semibold text-white hover:bg-amber-600">Cek lagi</button>
                        <button type="button" @click="lepaskan()" :disabled="sibuk"
                                class="w-full text-center text-xs text-amber-800 underline">Lepaskan &amp; layani tunai (potongan kartu, bila ada, kembali ke santri malam ini)</button>
                    </div>
                </template>
                <p x-show="kartuGalat && !tertunda" class="text-sm text-red-600" x-text="kartuGalat"></p>
                <div class="flex gap-2" x-show="!tertunda">
                    <button type="button" @click="kartuBuka = false" class="flex-1 rounded-lg border border-gray-300 py-2 text-sm">Batal</button>
                    <button class="flex-1 rounded-lg bg-sky-600 py-2 text-sm font-semibold text-white hover:bg-sky-700" :disabled="sibuk"
                            x-text="info ? 'Bayar ' + rp(total) : 'Baca kartu'"></button>
                </div>
            </form>
        </div>

        {{-- QRIS statis (3 Des 2026): pembeli memindai stiker QRIS, kasir mencocokkan notifikasi di aplikasi merchant
             lalu mengetik nomor referensinya. JANGAN menerima bukti dari layar HP pembeli. --}}
        <div x-show="qrisBuka" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4" @keydown.escape.window="if (qrisBuka) { qrisBuka = false; fokus(); }">
            <form @submit.prevent="bayarLain({ metode: 'qris', ref_qris: refQris })" class="w-full max-w-sm space-y-3 rounded-xl bg-white p-5 shadow-xl">
                <div class="font-semibold text-gray-900">Bayar QRIS</div>
                <div class="rounded-lg bg-violet-700 px-4 py-3 text-white"><div class="text-xs text-white/70">Total</div><div class="text-3xl font-bold tabular-nums" x-text="rp(total)"></div></div>
                <ol class="list-decimal space-y-0.5 pl-5 text-xs text-gray-600">
                    <li>Pembeli memindai QRIS toko dan membayar <b x-text="rp(total)"></b>.</li>
                    <li>Cocokkan <b>notifikasi masuk di aplikasi merchant</b> — bukan layar HP pembeli.</li>
                    <li>Ketik nomor referensinya di bawah.</li>
                </ol>
                <input x-ref="refQris" type="text" x-model="refQris" required maxlength="64" autocomplete="off" placeholder="Nomor referensi QRIS"
                       class="w-full rounded-lg border-gray-300 text-center font-mono">
                <p x-show="lainGalat" class="text-sm text-red-600" x-text="lainGalat"></p>
                <div class="flex gap-2">
                    <button type="button" @click="qrisBuka = false; fokus()" class="flex-1 rounded-lg border border-gray-300 py-2 text-sm">Batal</button>
                    <button class="flex-1 rounded-lg bg-violet-600 py-2 text-sm font-semibold text-white hover:bg-violet-700" :disabled="sibuk || !refQris.trim()">Simpan</button>
                </div>
            </form>
        </div>

        {{-- TEMPO (3 Des 2026): barang diambil sekarang, ditagih bulanan ke pelanggan (mis. unit Al Wafi). --}}
        <div x-show="tempoBuka" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4" @keydown.escape.window="if (tempoBuka) { tempoBuka = false; fokus(); }">
            <form @submit.prevent="bayarLain({ metode: 'tempo', kode_customer: kodeCustomer, pengambil })" class="w-full max-w-sm space-y-3 rounded-xl bg-white p-5 shadow-xl">
                <div class="font-semibold text-gray-900">Tempo — ditagih bulanan</div>
                <div class="text-sm text-gray-600">Total <b class="tabular-nums" x-text="rp(total)"></b></div>
                <select x-ref="kodeCustomer" x-model="kodeCustomer" required class="w-full rounded-lg border-gray-300 text-sm">
                    <option value="">— pilih pelanggan —</option>
                    @foreach ($pelangganTempo as $p)<option value="{{ $p['kode'] }}">{{ $p['nama'] }}</option>@endforeach
                </select>
                <input type="text" x-model="pengambil" required maxlength="255" placeholder="Nama orang yang mengambil barang" class="w-full rounded-lg border-gray-300 text-sm">
                <p class="text-xs text-gray-500">Struk dicetak dengan kolom tanda tangan penerima barang.</p>
                <p x-show="lainGalat" class="text-sm text-red-600" x-text="lainGalat"></p>
                <div class="flex gap-2">
                    <button type="button" @click="tempoBuka = false; fokus()" class="flex-1 rounded-lg border border-gray-300 py-2 text-sm">Batal</button>
                    <button class="flex-1 rounded-lg bg-amber-600 py-2 text-sm font-semibold text-white hover:bg-amber-700" :disabled="sibuk || !kodeCustomer || !pengambil.trim()">Simpan</button>
                </div>
            </form>
        </div>

        {{-- CEK SALDO kartu santri / karyawan — tanpa PIN (keputusan user 3 Des 2026). --}}
        <div x-show="saldoBuka" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4" @keydown.escape.window="if (saldoBuka) { saldoBuka = false; fokus(); }">
            <form @submit.prevent="cekSaldo()" class="w-full max-w-sm space-y-3 rounded-xl bg-white p-5 shadow-xl">
                <div class="font-semibold text-gray-900">Cek saldo kartu</div>
                <input x-ref="cekUid" type="password" x-model="cekUid" autocomplete="off" placeholder="Tempelkan kartu ke pembaca…"
                       class="w-full rounded-lg border-gray-300 text-center font-mono">
                <template x-if="cekInfo">
                    <div class="space-y-1 rounded-lg bg-sky-50 p-3 text-sm">
                        <div class="text-base font-semibold text-sky-900" x-text="cekInfo.nama"></div>
                        <div class="text-xs text-sky-800" x-text="cekInfo.jenis + (cekInfo.nis ? ' · NIS ' + cekInfo.nis : '')"></div>
                        <div class="pt-1 text-2xl font-bold tabular-nums text-sky-900" x-text="rp(cekInfo.saldo)"></div>
                        <div x-show="cekInfo.sisa_batas !== null && cekInfo.sisa_batas !== undefined" class="text-xs text-sky-800" x-text="'Sisa batas belanja hari ini ' + rp(cekInfo.sisa_batas)"></div>
                        <div x-show="cekInfo.catatan" class="text-xs font-semibold text-red-700" x-text="cekInfo.catatan"></div>
                    </div>
                </template>
                <p x-show="cekGalat" class="text-sm text-red-600" x-text="cekGalat"></p>
                <div class="flex gap-2">
                    <button type="button" @click="saldoBuka = false; fokus()" class="flex-1 rounded-lg border border-gray-300 py-2 text-sm">Tutup</button>
                    <button class="flex-1 rounded-lg bg-sky-600 py-2 text-sm font-semibold text-white hover:bg-sky-700" :disabled="sibuk" x-text="cekInfo ? 'Cek kartu lain' : 'Baca kartu'"></button>
                </div>
            </form>
        </div>

        @if ($saldoAktif)
            {{-- TOP-UP TUNAI kartu saldo karyawan: uang masuk laci shift ini (bukan omzet). --}}
            <div x-show="topupBuka" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4" @keydown.escape.window="if (topupBuka) { topupBuka = false; fokus(); }">
                <form @submit.prevent="topupInfo ? kirimTopup() : bacaTopup()" class="w-full max-w-sm space-y-3 rounded-xl bg-white p-5 shadow-xl">
                    <div class="font-semibold text-gray-900">Top-up kartu saldo (tunai)</div>
                    <input x-ref="topupUid" type="password" x-model="topupUid" :readonly="!!topupInfo" autocomplete="off" placeholder="Tempelkan kartu ke pembaca…"
                           class="w-full rounded-lg border-gray-300 text-center font-mono">
                    <template x-if="topupInfo">
                        <div class="space-y-2">
                            <div class="rounded-lg bg-emerald-50 p-3 text-sm">
                                <div class="font-semibold text-emerald-900" x-text="topupInfo.nama"></div>
                                <div class="text-xs text-emerald-800" x-text="'Saldo sekarang ' + rp(topupInfo.saldo)"></div>
                            </div>
                            <input x-ref="topupNominal" type="text" inputmode="numeric" :value="fmtRupiah(topupNominal)" @input="topupNominal = ketikRupiah($event)"
                                   placeholder="Uang diterima" class="w-full rounded-lg border-gray-300 text-right text-2xl tabular-nums">
                            <div class="grid grid-cols-4 gap-1.5 text-xs">
                                <template x-for="n in [10000, 20000, 50000, 100000]" :key="n">
                                    <button type="button" @click="topupNominal = String(n)" class="rounded-lg bg-gray-100 py-1.5 tabular-nums hover:bg-gray-200" x-text="(n / 1000) + 'rb'"></button>
                                </template>
                            </div>
                        </div>
                    </template>
                    <p x-show="topupGalat" class="text-sm text-red-600" x-text="topupGalat"></p>
                    <div class="flex gap-2">
                        <button type="button" @click="topupBuka = false; fokus()" class="flex-1 rounded-lg border border-gray-300 py-2 text-sm">Batal</button>
                        <button class="flex-1 rounded-lg bg-emerald-600 py-2 text-sm font-semibold text-white hover:bg-emerald-700" :disabled="sibuk || (topupInfo && !(parseInt(topupNominal || 0, 10) > 0))"
                                x-text="topupInfo ? 'Simpan top-up ' + rp(parseInt(topupNominal || 0, 10)) : 'Baca kartu'"></button>
                    </div>
                </form>
            </div>
        @endif

        {{-- Persetujuan pengawas (diskon manual) — PIN diketik pengawas di perangkat ini. --}}
        <div x-show="minta" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4" @keydown.escape.window="minta = false">
            <form @submit.prevent="setujui()" class="w-full max-w-sm space-y-3 rounded-xl bg-white p-5 shadow-xl">
                <div class="font-semibold text-gray-900">Persetujuan pengawas</div>
                <p class="text-xs text-gray-500">Diskon <b x-text="rp(totalDiskon)"></b>. Pengawas memilih namanya dan mengetik PIN.</p>
                @if (! $pengawas)
                    <div class="rounded bg-amber-50 px-3 py-2 text-xs text-amber-800">Belum ada pengawas yang memasang PIN (menu Profil). Diskon tak bisa disetujui.</div>
                @endif
                <select x-model="idPengawas" required class="w-full rounded-lg border-gray-300 text-sm">
                    <option value="">— pilih pengawas —</option>
                    @foreach ($pengawas as $p)<option value="{{ $p['id'] }}">{{ $p['nama'] }}</option>@endforeach
                </select>
                <input type="text" x-model="alasanDiskon" required maxlength="255" placeholder="Alasan diskon (mis. kemasan penyok)" class="w-full rounded-lg border-gray-300 text-sm">
                <input type="password" inputmode="numeric" x-ref="pin" x-model="pin" required maxlength="6" placeholder="PIN pengawas" autocomplete="off"
                       class="w-full rounded-lg border-gray-300 text-center text-lg tracking-widest">
                <div class="flex gap-2">
                    <button type="button" @click="minta = false" class="flex-1 rounded-lg border border-gray-300 py-2 text-sm">Batal</button>
                    <button class="flex-1 rounded-lg bg-emerald-600 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Setujui &amp; Bayar</button>
                </div>
            </form>
        </div>

        {{-- Struk dicetak lewat iframe tersembunyi: jendela baru sesudah fetch diblokir peramban. --}}
        <iframe x-ref="cetakan" class="hidden" title="Struk"></iframe>
        @if (session('cetak_retur'))
            <iframe class="hidden" title="Struk retur" src="{{ session('cetak_retur') }}"></iframe>
        @endif
    </div>

    <script>
        function kasir(url, ringkas) {
            return {
                q: '', hasil: [], keranjang: [], bayar: '', sibuk: false, pesan: '', pesanJenis: '', terakhir: null, ringkas,
                diskonStruk: 0, minta: false, idPengawas: '', pin: '', alasanDiskon: '',
                kartuBuka: false, uid: '', info: null, pinSantri: '', kartuGalat: '', tertunda: null, kunci: null,
                bayarBuka: false,
                // Cara bayar 3 Des 2026 + cek saldo + top-up.
                qrisBuka: false, refQris: '', tempoBuka: false, kodeCustomer: '', pengambil: '', lain: null, lainGalat: '',
                saldoBuka: false, cekUid: '', cekInfo: null, cekGalat: '',
                topupBuka: false, topupUid: '', topupInfo: null, topupNominal: '', topupGalat: '',

                get adaJendela() { return this.bayarBuka || this.kartuBuka || this.minta || this.qrisBuka || this.tempoBuka || this.saldoBuka || this.topupBuka; },
                get totalDiskon() { return this.keranjang.reduce((s, r) => s + (r.diskon || 0), 0) + (this.diskonStruk || 0); },
                get adaDiskon() { return this.totalDiskon > 0; },
                get total() { return Math.max(0, this.keranjang.reduce((s, r) => s + r.harga * (r.qty || 0) - (r.diskon || 0), 0) - (this.diskonStruk || 0)); },
                get kembalian() { return (parseInt(this.bayar || 0, 10)) - this.total; },
                get jumlahBarang() { return this.keranjang.reduce((s, r) => s + (r.qty || 0), 0); },
                rp(n) { return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID'); },
                fokus() { this.$nextTick(() => this.$refs.cari.focus()); },
                beri(teks, jenis = 'galat') { this.pesan = teks; this.pesanJenis = jenis; if (teks) setTimeout(() => { if (this.pesan === teks) this.pesan = ''; }, 5000); },

                async ambil(params) {
                    const r = await fetch(url.cari + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' } });
                    if (!r.ok) throw new Error('Gagal mencari barang (' + r.status + ').');
                    return (await r.json()).items;
                },
                async cariNama() {
                    const q = this.q.trim();
                    if (q.length < 2 || /^\d{6,}$/.test(q)) { this.hasil = []; return; }
                    try { this.hasil = await this.ambil({ q }); } catch (e) { this.beri(e.message); }
                },
                // Enter = hasil pemindai (barcode + Enter) atau memilih satu-satunya hasil ketikan.
                async enter() {
                    const q = this.q.trim();
                    if (!q) { this.bukaBayar(); return; }
                    try {
                        const pindai = await this.ambil({ barcode: q });
                        if (pindai.length) { this.tambah(pindai[0]); return; }
                        if (this.hasil.length === 1) { this.tambah(this.hasil[0]); return; }
                        if (!this.hasil.length) this.hasil = await this.ambil({ q });
                        if (this.hasil.length === 1) { this.tambah(this.hasil[0]); return; }
                        if (!this.hasil.length) this.beri('Barang "' + q + '" tidak ditemukan atau belum dijual di toko.');
                    } catch (e) { this.beri(e.message); }
                },
                tambah(h) {
                    const satuan = h.satuan_dipilih || h.opsi[0].satuan;
                    // Dicocokkan TANPA membedakan huruf besar-kecil, dan bila tetap tak ketemu DITOLAK — dulu jatuh
                    // diam-diam ke satuan dasar: pindaian 1 dus terjual sebagai 1 pcs (audit 21 Okt 2026).
                    const o = h.opsi.find(x => String(x.satuan).toLowerCase() === String(satuan).toLowerCase());
                    if (!o) { this.beri('Satuan "' + satuan + '" pada barcode ini tidak dikenal untuk ' + h.nama + ' — perbaiki di master barang.'); return; }
                    const ada = this.keranjang.find(r => r.kode === h.kode && r.satuan === o.satuan);
                    if (ada) { ada.qty += 1; ada.stok = h.stok; }
                    else this.keranjang.push({ kode: h.kode, nama: h.nama, satuan: o.satuan, isi: o.isi, harga: o.harga, normal: o.normal ?? o.harga, qty: 1,
                        stok: h.stok, satuan_dasar: h.satuan_dasar, opsi: h.opsi, barcode: h.barcode, diskon: 0, bukaDiskon: false });
                    const r = this.keranjang.find(x => x.kode === h.kode && x.satuan === o.satuan);
                    if (this.kurang(r)) this.beri('Stok ' + h.nama + ' di toko tidak cukup.', 'peringatan');
                    this.q = ''; this.hasil = []; this.fokus();
                },
                gantiSatuan(r) { const o = r.opsi.find(x => x.satuan === r.satuan); if (o) { r.isi = o.isi; r.harga = o.harga; r.normal = o.normal ?? o.harga; } },
                ubahQty(r, d) { r.qty = Math.max(1, (parseInt(r.qty, 10) || 1) + d); },
                // Stok dicek per BARANG (dus + pcs barang yang sama dijumlahkan dalam satuan dasar).
                kurang(r) {
                    const pakai = this.keranjang.filter(x => x.kode === r.kode).reduce((s, x) => s + (x.qty || 0) * x.isi, 0);
                    return pakai > r.stok;
                },
                cetak(alamat) { this.$refs.cetakan.src = alamat; },

                // Jendela Bayar: pilihan tunai atau tap kartu dalam satu layar.
                bukaBayar() {
                    if (this.sibuk || !this.keranjang.length || this.adaJendela) return;
                    if (this.tertunda) { this.kartuBuka = true; return; }
                    this.hasil = [];
                    this.bayarBuka = true;
                    this.$nextTick(() => { this.$refs.bayarJendela.focus(); this.$refs.bayarJendela.select(); });
                },
                // Ketikan/pindaian saat fokus TIDAK di kotak isian (mis. sesudah mengeklik tombol) dialihkan ke kotak
                // cari — huruf yang sedang diketik ikut mendarat di sana karena fokus dipindah sebelum huruf ditulis.
                alihkanKetikan(e) {
                    if (e.ctrlKey || e.altKey || e.metaKey) return;
                    if (this.adaJendela) return;
                    const t = e.target;
                    if (t && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName))) return;
                    // Enter saat fokus di luar isian (1 Des 2026): diperlakukan seperti Enter di kotak scan — kosong = Bayar.
                    // Juga bila fokus tertinggal di tombol keranjang (+, −, diskon, hasil cari): Enter tak menekan tombol itu.
                    // Tombol lain (hasil cari, Bayar, panel Bantuan) tetap bekerja seperti biasa.
                    if (e.key === 'Enter') {
                        if (t && t !== document.body && ! (t.closest && t.closest('table'))) return;
                        e.preventDefault(); this.$refs.cari.focus(); this.enter(); return;
                    }
                    if (e.key.length !== 1) return;
                    this.$refs.cari.focus();
                },

                // Ada diskon → minta PIN pengawas dulu; tanpa diskon langsung simpan.
                simpan() {
                    if (this.sibuk || !this.keranjang.length) return;
                    if (this.tertunda) { this.bayarBuka = false; this.kartuBuka = true; return; }   // pembayaran kartu tertahan → selesaikan dulu
                    if (this.kembalian < 0) { this.beri('Uang diterima kurang dari total.'); (this.bayarBuka ? this.$refs.bayarJendela : this.$refs.bayar).focus(); return; }
                    this.bayarBuka = false;
                    if (this.adaDiskon) { this.pin = ''; this.minta = true; this.$nextTick(() => this.$refs.pin.focus()); return; }
                    this.kirim();
                },
                setujui() { this.minta = false; const lain = this.lain; this.lain = null; this.kirim(lain ? { lain } : {}); },

                // ---- QRIS & Tempo (3 Des 2026) ----
                bukaQris() {
                    if (this.sibuk || !this.keranjang.length) return;
                    if (this.tertunda) { this.kartuBuka = true; return; }
                    this.refQris = ''; this.lainGalat = ''; this.qrisBuka = true;
                    this.$nextTick(() => this.$refs.refQris.focus());
                },
                bukaTempo() {
                    if (this.sibuk || !this.keranjang.length) return;
                    if (this.tertunda) { this.kartuBuka = true; return; }
                    this.lainGalat = ''; this.tempoBuka = true;
                    this.$nextTick(() => this.$refs.kodeCustomer.focus());
                },
                // Ada diskon → PIN pengawas dulu (jendela QRIS/Tempo ditutup sementara), lalu kirim dengan cara bayar ini.
                bayarLain(lain) {
                    if (this.sibuk) return;
                    this.lainGalat = '';
                    if (this.adaDiskon) { this.lain = lain; this.qrisBuka = false; this.tempoBuka = false; this.pin = ''; this.minta = true; this.$nextTick(() => this.$refs.pin.focus()); return; }
                    this.kirim({ lain });
                },

                // ---- Cek saldo kartu (tanpa PIN) ----
                bukaCekSaldo() {
                    this.cekUid = ''; this.cekInfo = null; this.cekGalat = ''; this.saldoBuka = true;
                    this.$nextTick(() => this.$refs.cekUid.focus());
                },
                async ambilSaldo(uid) {
                    const r = await fetch(url.cekSaldo + '?' + new URLSearchParams({ uid }), { headers: { Accept: 'application/json' } });
                    const data = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(data.message || 'Kartu tak terbaca.');
                    return data;
                },
                async cekSaldo() {
                    if (this.cekInfo) { this.cekUid = ''; this.cekInfo = null; this.cekGalat = ''; this.$refs.cekUid.focus(); return; }
                    this.cekGalat = ''; this.sibuk = true;
                    try { this.cekInfo = await this.ambilSaldo(this.cekUid); }
                    catch (e) { this.cekGalat = e.message; this.cekUid = ''; this.$refs.cekUid.focus(); }
                    finally { this.sibuk = false; this.cekUid = this.cekInfo ? this.cekUid : ''; }
                },

                // ---- Top-up tunai kartu saldo ----
                bukaTopup() {
                    this.topupUid = ''; this.topupInfo = null; this.topupNominal = ''; this.topupGalat = ''; this.topupBuka = true;
                    this.$nextTick(() => this.$refs.topupUid.focus());
                },
                async bacaTopup() {
                    this.topupGalat = ''; this.sibuk = true;
                    try {
                        const d = await this.ambilSaldo(this.topupUid);
                        if (!d.kartu_saldo) throw new Error('Ini kartu santri — uang saku santri diisi lewat Al Wafi, bukan di kasir.');
                        if (d.catatan) throw new Error(d.catatan);
                        this.topupInfo = d;
                        this.$nextTick(() => this.$refs.topupNominal.focus());
                    } catch (e) { this.topupGalat = e.message; this.topupUid = ''; this.$refs.topupUid.focus(); }
                    finally { this.sibuk = false; }
                },
                async kirimTopup() {
                    const nominal = parseInt(this.topupNominal || 0, 10);
                    if (!(nominal > 0) || this.sibuk) return;
                    if (!confirm('Terima uang tunai ' + this.rp(nominal) + ' untuk top-up kartu ' + this.topupInfo.nama + '?')) return;
                    this.sibuk = true; this.topupGalat = '';
                    try {
                        const r = await fetch(url.topup, { method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ uid: this.topupUid, nominal }) });
                        const data = await r.json().catch(() => ({}));
                        if (!r.ok) { this.topupGalat = data.message || 'Top-up gagal.'; return; }
                        this.topupBuka = false;
                        this.beri('Top-up ' + data.nomor + ' tersimpan — saldo ' + data.nama + ' kini ' + this.rp(data.saldo) + '.', 'peringatan');
                        this.cetak(data.struk);
                        this.fokus();
                    } catch (e) {
                        this.topupGalat = 'Koneksi bermasalah — cek saldo kartu dulu sebelum mengulang, supaya top-up tak tercatat dua kali.';
                    } finally { this.sibuk = false; }
                },

                // ---- Bayar kartu ----
                bukaKartu() {
                    if (this.sibuk || !this.keranjang.length) return;
                    this.kartuBuka = true;
                    if (this.tertunda) return;   // tahanan tetap: kartu & pesan dipertahankan untuk "Cek lagi"
                    this.uid = ''; this.info = null; this.pinSantri = ''; this.kartuGalat = '';
                    this.$nextTick(() => this.$refs.uid.focus());
                },
                async cekKartu() {
                    this.kartuGalat = '';
                    const r = await fetch(url.kartu + '?' + new URLSearchParams({ uid: this.uid, total: this.total }), { headers: { Accept: 'application/json' } });
                    const data = await r.json();
                    if (!r.ok) { this.kartuGalat = data.message || 'Kartu tak terbaca.'; this.uid = ''; this.$refs.uid.focus(); return; }
                    this.info = data;
                    this.$nextTick(() => this.$refs.pinSantri?.focus());
                },
                async bayarKartu() {
                    const ok = await this.kirim({ kartu: true });
                    if (ok) this.kartuBuka = false;
                },
                // Jalan keluar bila Al Wafi lama tak terjangkau: pencocokan malam mengembalikan potongan tanpa struk.
                lepaskan() {
                    if (!confirm('Lepaskan pembayaran kartu ini? Bila kartu ternyata sudah terpotong, uangnya dikembalikan otomatis ke santri malam ini.')) return;
                    this.tertunda = null; this.kartuGalat = ''; this.kartuBuka = false; this.uid = ''; this.info = null; this.kunci = null;
                },
                // "Cek lagi": terpotong → simpan struk tanpa memotong lagi; tidak terjadi → aman, tahanan dilepas.
                async cekTertunda() {
                    this.sibuk = true;
                    let data = null;
                    try {
                        const r = await fetch(url.pastikan.replace('__ID__', this.tertunda), { method: 'POST',
                            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                        data = await r.json();
                        if (!r.ok) throw new Error(data.message);
                    } catch (e) {
                        this.kartuGalat = 'Server toko tak terjangkau — status masih BELUM PASTI. Coba "Cek lagi" sebentar lagi.';
                        return;
                    } finally {
                        this.sibuk = false;
                    }
                    if (data.sudah_struk) { this.tertunda = null; this.kartuBuka = false; this.beri('Pembayaran ini sudah tersimpan sebagai struk — lihat Riwayat Struk.'); return; }
                    if (data.status === 'berhasil') {
                        if (await this.kirim({ kartu: true })) this.kartuBuka = false;
                    } else if (data.status === 'gagal') {
                        this.tertunda = null;
                        this.kartuGalat = 'Dipastikan TIDAK terpotong — aman: ulangi bayar kartu, atau terima tunai.';
                    } else {
                        this.kartuGalat = 'Status masih BELUM PASTI (ERP Al Wafi tak terjangkau). Jangan terima tunai — coba lagi sebentar lagi.';
                    }
                },

                async kirim(opsi = {}) {
                    this.sibuk = true;
                    // Satu kunci per keranjang, dipertahankan sampai struknya tersimpan: kiriman ulang sesudah koneksi
                    // putus mengembalikan struk yang sama, tak menggandakan struk/potongan kartu (audit 21 Okt 2026).
                    if (!this.kunci) this.kunci = (crypto.randomUUID ? crypto.randomUUID() : Date.now() + '-' + Math.random().toString(36).slice(2));
                    try {
                        const r = await fetch(url.jual, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({
                                bayar: (opsi.kartu || opsi.lain) ? this.total : parseInt(this.bayar || 0, 10),
                                metode: opsi.lain ? opsi.lain.metode : null,
                                ref_qris: opsi.lain ? (opsi.lain.ref_qris || null) : null,
                                kode_customer: opsi.lain ? (opsi.lain.kode_customer || null) : null,
                                pengambil: opsi.lain ? (opsi.lain.pengambil || null) : null,
                                kartu_uid: opsi.kartu ? this.uid : null,
                                pin_santri: opsi.kartu ? this.pinSantri : null,
                                permintaan_kartu: opsi.kartu ? this.tertunda : null,
                                baris: this.keranjang.map(x => ({ kode_persediaan: x.kode, satuan: x.satuan, kuantiti: x.qty, barcode: x.barcode, diskon: x.diskon || 0 })),
                                diskon_struk: this.diskonStruk || 0,
                                alasan_diskon: this.adaDiskon ? this.alasanDiskon : null,
                                id_pengawas: this.adaDiskon ? (parseInt(this.idPengawas, 10) || null) : null,
                                pin: this.adaDiskon ? this.pin : null,
                                kunci: this.kunci,
                            }),
                        });
                        const data = await r.json();
                        this.pin = ''; this.pinSantri = '';   // PIN tak disimpan di layar, berhasil atau gagal
                        if (!r.ok) {
                            if (data.tertunda) this.tertunda = data.tertunda;
                            // 409 = kiriman lama sudah jadi struk dengan isi lain: keranjang ini dibayar dengan kunci BARU.
                            if (data.kode === 409 && (data.message || '').includes('isi keranjang kini berbeda')) this.kunci = null;
                            if (opsi.kartu) this.kartuGalat = data.message || 'Gagal menyimpan.';
                            else if (opsi.lain && (this.qrisBuka || this.tempoBuka)) this.lainGalat = data.message || 'Gagal menyimpan.';
                            else this.beri(data.message || 'Gagal menyimpan.');
                            return false;
                        }
                        this.qrisBuka = false; this.tempoBuka = false; this.refQris = ''; this.pengambil = ''; this.lainGalat = '';
                        this.terakhir = data; this.ringkas = data.ringkas;
                        this.keranjang = []; this.bayar = ''; this.diskonStruk = 0; this.alasanDiskon = ''; this.idPengawas = '';
                        this.uid = ''; this.info = null; this.tertunda = null; this.kartuGalat = ''; this.kunci = null;
                        this.cetak(data.struk);
                        this.fokus();
                        return true;
                    } catch (e) {
                        // Putus/bukan JSON: server MUNGKIN sudah menyimpan. Jangan terima tunai lain — ulangi saja;
                        // kunci yang sama membuat struknya tak tersimpan dua kali.
                        const pesan = 'Koneksi bermasalah — status struk BELUM PASTI. Tekan bayar lagi (aman: tidak akan tersimpan atau terpotong dua kali).';
                        if (opsi.kartu) this.kartuGalat = pesan; else if (opsi.lain && (this.qrisBuka || this.tempoBuka)) this.lainGalat = pesan; else this.beri(pesan);
                        return false;
                    } finally {
                        this.sibuk = false;
                    }
                },
            };
        }
    </script>
@endsection
