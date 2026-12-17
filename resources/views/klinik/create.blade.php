@extends('layouts.app')

@section('title', 'Catat Kunjungan Klinik')

@section('content')
    <a href="{{ route('klinik.index') }}" class="text-sm text-brand hover:underline">&larr; Klinik</a>

    @unless ($santri)
        {{-- Santri WAJIB tap kartu RFID. Pembaca kartu USB mengetik UID lalu Enter — formulir langsung terkirim. --}}
        <form method="GET" class="mx-auto mt-6 max-w-md rounded-2xl border-2 border-dashed border-brand/40 bg-white p-8 text-center shadow-sm">
            <p class="text-lg font-bold text-gray-900">Tap kartu santri</p>
            <p class="mt-1 text-sm text-gray-500">Tempelkan kartu RFID santri ke pembaca kartu.</p>
            <input name="kartu" autofocus autocomplete="off" placeholder="Menunggu kartu…" class="mt-4 w-full rounded-lg border-gray-300 text-center font-mono text-sm">
            @if ($galat)<p class="mt-3 rounded-lg bg-red-50 p-2 text-sm text-red-700">{{ $galat }}</p>@endif
        </form>

        {{-- Tidak bawa kartu (cara B, 15 Des 2026): cari nama/NIS → kunjungan ditandai "tanpa kartu" + alasan wajib. --}}
        <div class="mx-auto mt-4 max-w-md rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" data-cari-tanpa-kartu>
            <form method="GET" class="flex gap-2">
                <label class="sr-only" for="cari">Cari nama atau NIS</label>
                <input id="cari" name="cari" value="{{ $cari }}" autocomplete="off" placeholder="Tidak bawa kartu? Cari nama / NIS"
                       class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm">
                <button class="rounded-lg bg-gray-800 px-3 py-2 text-sm font-semibold text-white">Cari</button>
            </form>
            <p class="mt-1 text-xs text-amber-700">Kunjungan akan ditandai <b>tanpa kartu</b> dan alasannya wajib diisi.</p>
            @if ($hasilCari !== null)
                <div class="mt-3 divide-y divide-gray-100 text-sm">
                    @forelse ($hasilCari as $h)
                        <a href="{{ route('klinik.create', ['santri' => $h->id]) }}" class="block py-2 hover:bg-gray-50" data-hasil-santri="{{ $h->id }}">
                            <span class="font-medium text-gray-900">{{ $h->nama }}</span>
                            <span class="block text-xs text-gray-500">{{ $h->nis }} · {{ $h->jenjang?->nama }}{{ $h->kelas ? ' · '.$h->kelas->nama : '' }}</span>
                        </a>
                    @empty
                        <p class="py-2 text-gray-500">Tidak ada santri aktif yang cocok.</p>
                    @endforelse
                </div>
            @endif
        </div>
    @else
        <div class="mt-3 grid gap-4 lg:grid-cols-3">
            <form method="POST" action="{{ route('klinik.store') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm lg:col-span-2"
                  x-data="{ tl: @js(old('tindak_lanjut', 'kembali_kelas')), obat: @js(old('obat', [['id_obat' => '', 'nama' => '', 'dosis' => '', 'jumlah' => '']])), stok: @js($daftarObat->mapWithKeys(fn ($o) => [$o->id => ['stok' => $o->stok, 'satuan' => $o->satuan]])),
                          daftarObat: @js($daftarObat->map(fn ($o) => ['id' => (string) $o->id, 'nama' => $o->nama, 'stok' => (int) $o->stok,
                              'label' => $o->nama.' (stok '.$o->stok.' '.$o->satuan.')'])->values()),
                          labelObat(id) { return this.daftarObat.find(d => d.id === String(id))?.label ?? '' },
                          cocokObat(cari) { const q = cari.trim().toLowerCase(); return this.daftarObat.filter(d => ! q || d.nama.toLowerCase().includes(q)) } }">
                @csrf
                @if ($manual)
                    <input type="hidden" name="id_santri" value="{{ $santri->id }}">
                @else
                    <input type="hidden" name="kartu" value="{{ $uid }}">
                @endif
                <div class="flex items-center justify-between">
                    <p class="text-base font-semibold text-gray-900">{{ $santri->nama }} <span class="text-sm font-normal text-gray-500">{{ $santri->nis }} · {{ $santri->jenjang?->nama }}{{ $santri->kelas ? ' · '.$santri->kelas->nama : '' }}</span></p>
                    <a href="{{ route('klinik.create') }}" class="text-xs text-brand hover:underline">{{ $manual ? 'ganti santri' : 'tap kartu lain' }}</a>
                </div>
                @if ($manual)
                    <label class="block rounded-lg border border-amber-200 bg-amber-50 p-3" data-alasan-tanpa-kartu>
                        <span class="text-xs font-semibold text-amber-800">Tanpa kartu — alasan *</span>
                        <input name="alasan_tanpa_kartu" value="{{ old('alasan_tanpa_kartu') }}" required maxlength="255" placeholder="mis. kartu tertinggal di asrama"
                               class="mt-1 w-full rounded-lg border-amber-300 text-sm">
                        <span class="mt-1 block text-xs text-amber-700">Pastikan santri yang datang benar orang ini (tanya nama &amp; kamar).</span>
                    </label>
                @endif
                @include('partials.peringatan-penangguhan', ['idSantri' => $santri->id, 'pemakaian' => 'klinik'])
                <label class="block"><span class="text-xs text-gray-500">Keluhan *</span>
                    <textarea name="keluhan" rows="2" required class="w-full rounded-lg border-gray-300 text-sm">{{ old('keluhan') }}</textarea></label>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <label><span class="text-xs text-gray-500">Suhu (°C)</span><input name="suhu" type="number" step="0.1" value="{{ old('suhu') }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
                    <label><span class="text-xs text-gray-500">Tensi</span><input name="tensi" value="{{ old('tensi') }}" placeholder="110/70" class="w-full rounded-lg border-gray-300 text-sm"></label>
                    <label><span class="text-xs text-gray-500">Nadi (/menit)</span><input name="nadi" type="number" value="{{ old('nadi') }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
                    <label><span class="text-xs text-gray-500">Berat (kg)</span><input name="berat" type="number" step="0.1" value="{{ old('berat') }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
                </div>
                <label class="block"><span class="text-xs text-gray-500">Pemeriksaan / diagnosis</span>
                    <textarea name="pemeriksaan" rows="2" class="w-full rounded-lg border-gray-300 text-sm">{{ old('pemeriksaan') }}</textarea></label>
                <label class="block"><span class="text-xs text-gray-500">Tindakan</span>
                    <textarea name="tindakan" rows="2" class="w-full rounded-lg border-gray-300 text-sm">{{ old('tindakan') }}</textarea></label>

                <div>
                    <span class="text-xs text-gray-500">Obat yang diberikan{{ $klinik ? ' — stok '.\App\Support\BagianKlinik::label($klinik) : '' }}</span>
                    <p class="text-[11px] text-gray-400">Obat dari persediaan mengurangi stok klinik santri ini. Pilih "Obat lain / bawaan santri" untuk obat di luar persediaan (stok tidak berubah).</p>
                    <template x-for="(o, i) in obat" :key="i">
                        <div class="mt-1 flex flex-wrap gap-2">
                            {{-- Pemilih obat yang bisa dicari (18 Des 2026): ketik sebagian nama, Enter memilih hasil pertama yang ada stoknya. --}}
                            <div class="relative min-w-[12rem] flex-1" x-data="{ buka: false, cari: '' }" @click.outside="buka = false" @keydown.escape="buka = false">
                                <input type="hidden" :name="`obat[${i}][id_obat]`" :value="o.id_obat">
                                <button type="button" @click="buka = ! buka; cari = ''; $nextTick(() => buka && $refs.cari.focus())"
                                        class="flex w-full items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-left text-sm">
                                    <span class="truncate" :class="o.id_obat ? 'text-gray-800' : 'text-gray-500'"
                                          x-text="o.id_obat ? labelObat(o.id_obat) : '— Obat lain / bawaan santri —'"></span>
                                    <span class="shrink-0 text-gray-400">▾</span>
                                </button>
                                <div x-show="buka" x-cloak class="absolute z-30 mt-1 w-full min-w-[16rem] rounded-lg border border-gray-200 bg-white shadow-lg">
                                    <input x-ref="cari" x-model="cari" type="search" placeholder="Cari obat…" autocomplete="off"
                                           @keydown.enter.prevent="const p = cocokObat(cari).find(d => d.stok > 0); if (p) { o.id_obat = p.id; buka = false }"
                                           class="w-full rounded-t-lg border-0 border-b border-gray-200 text-sm focus:ring-0">
                                    <ul class="max-h-60 overflow-y-auto py-1">
                                        <li><button type="button" @click="o.id_obat = ''; buka = false"
                                                    class="w-full px-3 py-1.5 text-left text-sm text-gray-600 hover:bg-gray-50">— Obat lain / bawaan santri —</button></li>
                                        <template x-for="d in cocokObat(cari)" :key="d.id">
                                            <li><button type="button" :disabled="d.stok <= 0" @click="o.id_obat = d.id; buka = false" x-text="d.label"
                                                        class="w-full px-3 py-1.5 text-left text-sm hover:bg-gray-50 disabled:cursor-not-allowed disabled:text-gray-300"
                                                        :class="o.id_obat === d.id ? 'font-semibold text-brand' : 'text-gray-800'"></button></li>
                                        </template>
                                        <li x-show="cocokObat(cari).length === 0" class="px-3 py-1.5 text-sm text-gray-500">Tidak ada obat yang cocok.</li>
                                    </ul>
                                </div>
                            </div>
                            <input x-show="!o.id_obat" :name="`obat[${i}][nama]`" x-model="o.nama" placeholder="Nama obat" class="min-w-[10rem] flex-1 rounded-lg border-gray-300 text-sm">
                            <input :name="`obat[${i}][dosis]`" x-model="o.dosis" placeholder="Dosis (3×1)" class="w-28 rounded-lg border-gray-300 text-sm">
                            <div class="flex items-center gap-1">
                                <input :name="`obat[${i}][jumlah]`" x-model="o.jumlah" :type="o.id_obat ? 'number' : 'text'" :min="o.id_obat ? 1 : null"
                                       :max="o.id_obat ? stok[o.id_obat]?.stok : null" :required="!!o.id_obat" placeholder="Jumlah" class="w-24 rounded-lg border-gray-300 text-sm">
                                <span x-show="o.id_obat" x-text="stok[o.id_obat]?.satuan" class="text-xs text-gray-500"></span>
                            </div>
                            <button type="button" @click="obat.splice(i, 1)" class="px-2 text-gray-400" x-show="obat.length > 1">&times;</button>
                        </div>
                    </template>
                    <button type="button" @click="obat.push({ id_obat: '', nama: '', dosis: '', jumlah: '' })" class="mt-1 text-xs text-brand hover:underline">+ obat</button>
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    <label><span class="text-xs text-gray-500">Tindak lanjut *</span>
                        <select name="tindak_lanjut" x-model="tl" class="w-full rounded-lg border-gray-300 text-sm">
                            @foreach (\App\Models\KunjunganKlinik::TINDAK_LANJUT as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select></label>
                    <label x-show="tl === 'dirujuk'" x-cloak><span class="text-xs text-gray-500">Dirujuk ke *</span>
                        <input name="rujukan_ke" value="{{ old('rujukan_ke') }}" placeholder="RS …" class="w-full rounded-lg border-gray-300 text-sm"></label>
                </div>
                <p class="text-xs text-gray-500">Wali santri langsung dikabari (push notification kategori Klinik dan kesehatan).</p>
                <button class="rounded-lg bg-brand px-4 py-2 font-semibold text-white">Simpan kunjungan</button>
            </form>

            <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                <p class="mb-2 font-semibold text-gray-900">5 kunjungan terakhir</p>
                @forelse ($riwayat as $r)
                    <a href="{{ route('klinik.show', $r->id) }}" class="block border-t border-gray-100 py-1.5 first:border-0 hover:underline">
                        <span class="text-xs text-gray-500">{{ $r->datang_pada->timezone('Asia/Jakarta')->format('d/m/Y') }}</span> {{ \Illuminate\Support\Str::limit($r->keluhan, 40) }}</a>
                @empty
                    <p class="text-gray-400">Belum pernah ke klinik.</p>
                @endforelse
                <a href="{{ route('klinik.riwayat', $santri->id) }}" class="mt-2 block text-xs text-brand hover:underline">Semua riwayat &rarr;</a>
            </div>
        </div>
    @endunless
@endsection
