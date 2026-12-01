{{--
  Daftar pakaian (jenis + warna opsional + jumlah) dengan PENCARIAN: jenis diketik, saran muncul di DROPDOWN tepat di bawah isian
  (1 Des 2026 — dulu <datalist>, yang di Chrome Android tampil di bilah atas papan ketik, jauh dari isiannya).
  Yang terkirim tetap id jenisnya (hidden), dicocokkan dari nama.
  Pakai: @include('laundry._isian-pakaian', ['jenis' => $jenis, 'awal' => $l->item ?? collect()])
--}}
@php
    $namaDari = $jenis->pluck('nama', 'id');
    // Warna opsional, diketik bebas (1 Des 2026).
    $awal = collect(old('item', ($awal ?? collect())->map(fn ($it) => ['id_jenis_pakaian' => $it->id_jenis_pakaian, 'warna' => $it->warna, 'jumlah' => $it->jumlah])->all()))
        ->map(fn ($b) => ['nama' => $namaDari[(int) ($b['id_jenis_pakaian'] ?? 0)] ?? '', 'warna' => (string) ($b['warna'] ?? ''), 'jumlah' => $b['jumlah'] ?? ''])
        ->filter(fn ($b) => $b['nama'] !== '' || $b['jumlah'] !== '')->values()->all() ?: [['nama' => '', 'warna' => '', 'jumlah' => '']];
    $idDariNama = $jenis->mapWithKeys(fn ($j) => [mb_strtolower(trim($j->nama)) => $j->id]);
@endphp
<div x-data="{ item: @js(array_map(fn ($b) => $b + ['buka' => false], $awal)), peta: @js($idDariNama), nama: @js($jenis->pluck('nama')->values()),
               idDari(n) { return this.peta[(n || '').trim().toLowerCase()] ?? '' },
               saran(q) {
                   const s = (q || '').trim().toLowerCase();
                   if (! s) return this.nama;
                   const ada = this.nama.filter(n => n.toLowerCase().includes(s));
                   return [...ada.filter(n => n.toLowerCase().startsWith(s)), ...ada.filter(n => ! n.toLowerCase().startsWith(s))];
               },
               pilih(b, n) { b.nama = n; b.buka = false; if (! parseInt(b.jumlah)) b.jumlah = 1; },
               pilihPertama(b) { const s = this.saran(b.nama); if (s.length) this.pilih(b, s[0]); },
               ubahJumlah(b, d) { b.jumlah = Math.min(200, Math.max(1, (parseInt(b.jumlah) || 0) + d)) },
               get potong() { return this.item.reduce((t, b) => t + (parseInt(b.jumlah) || 0), 0) } }">
    <div class="flex items-baseline justify-between">
        <span class="text-xs text-gray-500">{{ $judul ?? 'Daftar pakaian — dicocokkan lagi saat diserahkan' }}</span>
        <span class="text-xs text-gray-500"><b x-text="potong"></b> potong</span>
    </div>
    <template x-for="(b, i) in item" :key="i">
        <div class="mt-1">
            <div class="flex flex-wrap items-center justify-end gap-x-2 gap-y-1">
                <div class="relative min-w-[10rem] flex-1">
                    {{-- Fokus → isian digulir ke tengah layar agar dropdown tak tertutup papan ketik ponsel. --}}
                    <input type="text" x-model="b.nama" placeholder="ketik jenis pakaian…" autocomplete="off"
                           @focus="b.buka = true; setTimeout(() => $el.scrollIntoView({ block: 'center', behavior: 'smooth' }), 250)"
                           @input="b.buka = true" @blur="setTimeout(() => b.buka = false, 150)"
                           @keydown.enter.prevent="pilihPertama(b)" @keydown.escape="b.buka = false"
                           class="w-full rounded-lg border-gray-300 text-sm" :class="b.nama && ! idDari(b.nama) ? 'border-red-400' : ''">
                    <div x-show="b.buka && saran(b.nama).length && ! (idDari(b.nama) && saran(b.nama).length === 1)" x-cloak
                         class="absolute inset-x-0 top-full z-30 mt-1 max-h-56 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                        <template x-for="n in saran(b.nama)" :key="n">
                            {{-- mousedown.prevent: pilihan masuk sebelum isian kehilangan fokus (blur menutup dropdown). --}}
                            <button type="button" @mousedown.prevent="pilih(b, n)" x-text="n"
                                    class="block w-full border-b border-gray-100 px-3 py-2.5 text-left text-sm last:border-0 hover:bg-brand-soft"
                                    :class="n.toLowerCase() === (b.nama || '').trim().toLowerCase() ? 'bg-brand-soft font-semibold text-brand' : 'text-gray-700'"></button>
                        </template>
                    </div>
                </div>
                <input type="hidden" :name="`item[${i}][id_jenis_pakaian]`" :value="idDari(b.nama)">
                <input type="text" :name="`item[${i}][warna]`" x-model="b.warna" maxlength="50" autocomplete="off" placeholder="warna (opsional)"
                       class="w-32 shrink-0 rounded-lg border-gray-300 text-sm">                <div class="flex shrink-0 items-center gap-1.5">
                    <button type="button" @click="ubahJumlah(b, -1)" :disabled="(parseInt(b.jumlah) || 0) <= 1"
                            class="h-8 w-8 rounded-full bg-gray-100 font-bold text-gray-700 disabled:opacity-40" aria-label="Kurangi">−</button>
                    <input :name="`item[${i}][jumlah]`" x-model="b.jumlah" type="number" min="1" max="200" placeholder="0" inputmode="numeric" data-bukan-rupiah
                           @focus="$event.target.select()"
                           class="w-12 rounded-lg border-gray-200 px-1 text-center text-sm font-bold tabular-nums text-brand [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                    <button type="button" @click="ubahJumlah(b, 1)" class="h-8 w-8 rounded-full bg-brand font-bold text-white" aria-label="Tambah">+</button>
                    <button type="button" @click="item.splice(i, 1)" class="px-1 text-gray-400" x-show="item.length > 1" aria-label="Hapus baris">&times;</button>
                </div>
            </div>
            <p x-show="b.nama && ! idDari(b.nama) && ! b.buka" x-cloak class="mt-0.5 text-[11px] text-red-600">Jenis tidak ada di daftar — pilih dari saran, atau tambahkan di master Jenis Pakaian.</p>
        </div>
    </template>
    <button type="button" @click="item.push({ nama: '', warna: '', jumlah: '', buka: false })" class="mt-1 text-xs text-brand hover:underline">+ pakaian</button>
</div>
