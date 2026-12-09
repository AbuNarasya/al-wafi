@extends('layouts.app')

@section('title', 'Papan Laundry '.$labelBagian)

@section('content')
    @php $bagianBoleh = \App\Support\BagianLaundry::boleh('lihat'); @endphp
    @if (count($bagianBoleh) > 1)
        <div class="mb-3 flex gap-2 text-sm">
            @foreach ($bagianBoleh as $b)
                <a href="{{ route('laundry.papan', $b) }}" @class(['rounded-full px-4 py-1.5 font-semibold',
                    'bg-brand text-white' => $b === $bagian, 'bg-white text-gray-600 ring-1 ring-gray-300 hover:bg-gray-50' => $b !== $bagian])>{{ \App\Support\BagianLaundry::BAGIAN[$b]['label'] }}</a>
            @endforeach
        </div>
    @endif
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <input name="cari" value="{{ $cari }}" placeholder="Cari nama / NIS / nomor" class="w-64 rounded-lg border-gray-300 text-sm">
            <button class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm hover:bg-gray-50">Cari</button>
        </form>
        {{-- Tombol per tahap (1 Des 2026): hak bagian + hak tahap (App\Support\TahapLaundry). --}}
        @php
            $modulBagian = \App\Support\BagianLaundry::BAGIAN[$bagian]['modul'];
            $bolehTahap = fn (string $t) => \App\Support\TahapLaundry::boleh($t) && \App\Support\Akses::boleh($modulBagian, \App\Support\TahapLaundry::aksiBagian($t));
        @endphp
        <div class="flex flex-wrap gap-2">
            @if ($bolehTahap('penerimaan'))
                <a href="{{ route('laundry.terima') }}" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">+ Terima cucian</a>
            @endif
            @if ($bolehTahap('pemeriksaan'))
                <a href="{{ route('laundry.pemeriksaan') }}" class="rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white">Pemeriksaan</a>
            @endif
            <a href="{{ route('laundry.serah_terima.index') }}" class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-semibold text-white">Serah Terima
                @if (count($tertahan))<span class="ms-1 rounded-full bg-white/90 px-1.5 text-xs text-amber-800">{{ count(array_unique($tertahan)) }}</span>@endif</a>
            @if ($bolehTahap('penyerahan'))
                <a href="{{ route('laundry.serahkan') }}" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">Serahkan cucian</a>
            @endif
        </div>
    </div>
    <p class="mt-2 text-xs text-gray-500">Diserahkan hari ini: <b>{{ $diserahkanHariIni }}</b> kantong.
        Kantong <b>Siap Diambil</b> (sudah sampai di bagian penyerahan) diserahkan lewat <b>Serahkan cucian</b> (tap kartu santri &amp; cocokkan pakaian).</p>

    {{-- CETAK LABEL MASSAL (2 Des 2026, permintaan user): mode pilih → centang khusus cetak di SETIAP kartu (terpisah dari
         centang memajukan status), "Pilih semua" = semua kartu yang tampil (ikut kotak cari kolom), lalu Cetak label (N).
         Hanya mencetak — siapa pun yang bisa melihat papan. --}}
    @php $maksCetak = \App\Http\Controllers\LaundryController::LABEL_MASSAL_MAKS; @endphp
    <div x-data="{ modeCetak: false, cetak: [], maks: @js($maksCetak), dasar: @js(route('laundry.label_massal')),
                  tampil() { return [...this.$root.querySelectorAll('[data-cetak]')].filter(el => el.style.display !== 'none').map(el => Number(el.dataset.cetak)); },
                  pilihSemua() { this.cetak = this.tampil(); },
                  {{-- Status cetak label (2 Des 2026): yang belum dicetak / perlu cetak ulang saja — cetak massal bertahap tanpa ganda. --}}
                  pilihBelum() { this.cetak = this.tampil().filter(id => this.$root.querySelector(`[data-cetak='${id}']`)?.dataset.label !== 'sudah').slice(0, this.maks); },
                  get url() { return this.dasar + '?' + this.cetak.map(i => 'id[]=' + i).join('&') + '&cetak=1'; } }">
    <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
        <button type="button" @click="modeCetak = ! modeCetak; if (! modeCetak) cetak = []"
                class="rounded-lg border border-gray-300 bg-white px-3 py-2 font-semibold text-gray-700 hover:bg-gray-50"
                x-text="modeCetak ? 'Batal pilih' : 'Pilih untuk cetak label'">Pilih untuk cetak label</button>
        <template x-if="modeCetak">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="pilihBelum()" class="rounded-lg bg-brand px-3 py-2 font-semibold text-white">Pilih yang belum dicetak</button>
                <button type="button" @click="pilihSemua()" class="rounded-lg border border-brand px-3 py-2 font-semibold text-brand hover:bg-brand-soft">Pilih semua</button>
                <button type="button" @click="cetak = []" x-show="cetak.length" class="px-2 py-2 text-gray-500 hover:text-red-600">Kosongkan</button>
                <span class="text-xs text-gray-500">Centang kartu yang labelnya dicetak (maks. {{ $maksCetak }}).</span>
            </div>
        </template>
    </div>
    {{-- Bilah cetak menempel di bawah layar selama mode pilih. --}}
    <div x-show="modeCetak" x-cloak class="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3">
            <p class="text-sm text-gray-700"><b x-text="cetak.length"></b> kantong dipilih
                <span x-show="cetak.length > maks" class="font-semibold text-red-600">— paling banyak {{ $maksCetak }} sekali cetak</span></p>
            <a :href="url" :class="(cetak.length === 0 || cetak.length > maks) ? 'pointer-events-none opacity-40' : ''"
               class="rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Cetak label (<span x-text="cetak.length"></span>)</a>
        </div>
    </div>

    {{-- Lima kolom: Diterima → (meja pemeriksaan) → Diperiksa → Diproses → Selesai → Siap Diambil (9 Des 2026). --}}
    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-5" :class="modeCetak ? 'pb-20' : ''">
        @foreach ($kolom as $status => $daftar)
            @php
                // Kolom Diterima digerakkan tahap Penerimaan; Diperiksa, Diproses, Selesai oleh tahap Proses (1 Des 2026).
                $bolehUbah = $bolehTahap(\App\Support\TahapLaundry::KOLOM[$status] ?? 'proses');
                // Serah terima antar-tim (koreksi user 30 Nov 2026): Diterima → tim pemeriksaan, Selesai → tim penyerahan ke santri.
                // Hanya mencatat — tidak mengunci Periksa maupun penyerahan. Diperiksa → Diproses → Selesai tetap langsung.
                $arah = ['diterima' => 'ke_pemeriksaan', 'selesai' => 'ke_penyerahan'][$status] ?? null;
                // Siap Diambil (9 Des 2026): tim PENYERAHAN memajukan Selesai → Siap Diambil untuk kantong yang sampai tanpa
                // dokumen serah terima; kantong yang serah terimanya dikonfirmasi otomatis menjadi Siap Diambil.
                $bolehSiapkan = $status === 'selesai' && $bolehTahap('penyerahan');
                $bisaMaju = ($bolehUbah && ($arah !== null || (isset(\App\Models\Laundry::MAJU[$status]) && $status !== 'selesai'))) || $bolehSiapkan;
                $keSerahTerima = $arah !== null && $bolehUbah;
                $bisaPilih = fn ($l) => ! isset($tertahan[$l->id]) && ! isset($sudahSampai[$l->id]);
                $dapatDipilih = $daftar->filter($bisaPilih);
                // Teks pencarian per kartu (1 Des 2026): nama, NIS, kelas, nomor kantong.
                $teksCari = fn ($l) => mb_strtolower(trim($l->santri?->nama.' '.$l->santri?->nis.' '.$l->santri?->kelas?->nama.' '.$l->nomor));
            @endphp
            {{-- Tanpa dialog konfirmasi: dipakai puluhan kali sehari, dan langkahnya ringan (tak menyentuh uang). --}}
            <form method="POST" action="{{ $keSerahTerima ? route('laundry.serah_terima.store') : ($bolehSiapkan ? route('laundry.siapkan') : route('laundry.majukan')) }}" data-no-confirm class="flex flex-col rounded-xl border border-gray-200 bg-gray-50 shadow-sm"
                  {{-- Kotak cari per kolom (1 Des 2026, permintaan user): menyaring kartu di kolom ini saja; "semua" mencentang yang tampil. --}}
                  x-data="{ pilih: [], q: '', semua: @js($dapatDipilih->map(fn ($l) => ['id' => $l->id, 'cari' => $teksCari($l)])->values()->all()),
                            cocok(t) { const s = this.q.trim().toLowerCase(); return ! s || t.includes(s); },
                            get tampil() { return this.semua.filter(k => this.cocok(k.cari)).map(k => k.id); } }">
                @csrf
                @if ($arah)<input type="hidden" name="arah" value="{{ $arah }}">@endif
                <input type="hidden" name="dari" value="{{ $status }}">
                <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
                    <p class="font-semibold text-gray-900">{{ \App\Models\Laundry::LABEL[$status] }} <span class="ms-1 rounded-full bg-white px-2 text-xs text-gray-600 ring-1 ring-gray-200">{{ $daftar->count() }}</span></p>
                    @if ($bisaMaju && $dapatDipilih->isNotEmpty())
                        <label class="flex items-center gap-1 text-xs text-gray-500">
                            <input type="checkbox" class="rounded border-gray-300" @change="pilih = $event.target.checked ? [...tampil] : []"> semua</label>
                    @endif
                </div>
                @if ($daftar->isNotEmpty())
                    <div class="border-b border-gray-200 px-3 py-2">
                        <input type="search" x-model="q" @keydown.enter.prevent autocomplete="off" placeholder="Cari nama / NIS / kelas / nomor…"
                               class="w-full rounded-lg border-gray-300 py-1.5 text-sm">
                    </div>
                @endif
                <div class="max-h-[60vh] flex-1 space-y-2 overflow-y-auto p-2">
                    @forelse ($daftar as $l)
                        <div class="rounded-lg bg-white p-2.5 text-sm ring-1 ring-gray-200" data-cari="{{ $teksCari($l) }}" data-cetak="{{ $l->id }}" data-label="{{ $l->statusCetakLabel() }}" x-show="cocok($el.dataset.cari)"
                             :class="modeCetak && cetak.includes({{ $l->id }}) ? 'ring-2 ring-emerald-500' : ''">
                            <div class="flex items-start gap-2">
                                {{-- Centang CETAK (mode pilih) menggantikan centang memajukan selama mode itu — tanpa `name`, tak ikut terkirim. --}}
                                <input type="checkbox" x-show="modeCetak" x-cloak :value="{{ $l->id }}" x-model.number="cetak" aria-label="Pilih untuk cetak label"
                                       class="mt-0.5 h-5 w-5 rounded border-emerald-500 text-emerald-600">
                                @if ($bisaMaju)<input type="checkbox" name="id[]" value="{{ $l->id }}" x-model.number="pilih" x-show="! modeCetak" @disabled(! $bisaPilih($l)) class="mt-0.5 rounded border-gray-300 disabled:opacity-30">@endif
                                {{-- Papan 5 kolom (9 Des 2026): kartu sempit — nama utuh (boleh beberapa baris), berat & pcs pindah ke baris sendiri. --}}
                                <a href="{{ route('laundry.show', $l->id) }}" class="min-w-0 flex-1 hover:underline">
                                    <p class="break-words font-medium leading-snug text-gray-900">{{ $l->santri?->nama }}</p>
                                    <p class="text-xs text-gray-500">{{ $l->santri?->kelas?->nama ?? $l->santri?->nis }} · {{ $l->nomor }}</p>
                                    <p class="text-xs font-medium text-gray-600">{{ $l->berat }} kg · {{ $l->jumlahPotong() }} pcs</p>
                                </a>
                            </div>
                            @if (isset($tertahan[$l->id]))
                                <p class="mt-1 text-[11px] font-medium text-amber-700">menunggu diterima · {{ $tertahan[$l->id] }}</p>
                            @elseif ($arah)
                                @php $sampai = isset($sudahSampai[$l->id]); @endphp
                                <p class="mt-1 text-[11px] font-medium {{ $sampai ? 'text-emerald-700' : 'text-gray-400' }}">
                                    {{ $sampai ? 'sudah di '.\App\Models\SerahTerimaLaundry::ARAH[$arah]['tujuan'] : ($status === 'diterima' ? 'masih di tim penerima' : 'masih di tim proses') }}</p>
                            @endif
                            @php $cetakLabel = $l->statusCetakLabel(); @endphp
                            <p @class(['mt-1 text-[11px] font-medium', 'text-gray-400' => $cetakLabel === 'belum', 'text-amber-700' => $cetakLabel === 'usang', 'text-emerald-700' => $cetakLabel === 'sudah'])>
                                {{ match ($cetakLabel) { 'belum' => 'Label belum dicetak', 'usang' => 'Label perlu dicetak ulang (sesudah diperiksa)',
                                    default => 'Label ✓ '.$l->label_dicetak_kali.'×' } }}</p>
                            <p class="mt-1 flex justify-between text-xs text-gray-400"><span>{{ \App\Models\Laundry::LABEL[$status] }} {{ $l->{"{$status}_pada"}?->timezone('Asia/Jakarta')->format('d/m H:i') }}</span>
                                @if ($status === 'diterima' && $bolehTahap('pemeriksaan'))<a href="{{ route('laundry.periksa', $l->id) }}" class="font-semibold text-sky-700 hover:underline">Periksa &rarr;</a>@endif</p>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-gray-400">Kosong</p>
                    @endforelse
                    @if ($daftar->isNotEmpty())
                        <p x-show="q.trim() && ! [...$el.parentElement.querySelectorAll('[data-cari]')].some(d => cocok(d.dataset.cari))" x-cloak
                           class="py-6 text-center text-sm text-gray-400">Tidak ada yang cocok.</p>
                    @endif
                </div>
                @if ($bisaMaju && $dapatDipilih->isNotEmpty())
                    <div class="space-y-2 border-t border-gray-200 p-3">
                        @if ($keSerahTerima || ($bolehUbah && ! $arah && $status !== 'selesai'))
                            <button :disabled="pilih.length === 0" class="w-full rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-white disabled:opacity-40">
                                <span x-text="pilih.length"></span> kantong &rarr; {{ $arah ? 'serahkan ke '.\App\Models\SerahTerimaLaundry::ARAH[$arah]['tujuan'] : \App\Models\Laundry::LABEL[\App\Models\Laundry::MAJU[$status]] }}</button>
                        @endif
                        @if ($bolehSiapkan)
                            {{-- Tim penyerahan: kantong sudah ada di meja penyerahan (diantar tanpa dokumen serah terima). --}}
                            <button formaction="{{ route('laundry.siapkan') }}" :disabled="pilih.length === 0" class="w-full rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white disabled:opacity-40">
                                <span x-text="pilih.length"></span> kantong &rarr; Siap Diambil</button>
                        @endif
                    </div>
                @endif
            </form>
        @endforeach
    </div>
    </div>
@endsection
