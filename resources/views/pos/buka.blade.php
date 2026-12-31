@extends('layouts.pos')

@section('title', 'Buka Shift')
@section('kepala', 'Buka Shift Kasir')

@section('content')
    <div class="mx-auto mt-6 max-w-md">
        @if ($tokoOptions->isEmpty())
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800">
                Belum ada lokasi berjenis <b>toko</b>. Bagian keuangan perlu menambahkannya di
                <b>{{ \App\Support\Instans::adalah('wafimart') ? 'WAFI MART → Toko & Gudang (Lokasi)' : 'Keuangan → Aset & Persediaan → Lokasi Persediaan' }}</b>, lengkap dengan akun kasirnya.
            </div>
        @else
            <form method="POST" action="{{ route('pos.buka_shift') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm"
                  x-data="{ modal: @js((string) old('modal_awal', '')), sisa: @js($sisaLaci), lokasi: @js(old('kode_lokasi', $tokoOptions->first(fn ($t) => ! $t->akunKasirKurang() && ! isset($terbuka[$t->kode]))?->kode)) }">
                @csrf
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Toko</label>
                    <select name="kode_lokasi" required x-model="lokasi" class="w-full rounded-lg border-gray-300">
                        @foreach ($tokoOptions as $t)
                            @php $kurang = $t->akunKasirKurang(); @endphp
                            <option value="{{ $t->kode }}" @disabled($kurang || isset($terbuka[$t->kode])) @selected(old('kode_lokasi') === $t->kode)>
                                {{ $t->nama }}{{ $kurang ? ' — belum siap (akun kasir belum lengkap)' : (isset($terbuka[$t->kode]) ? ' — sedang dibuka '.$terbuka[$t->kode] : '') }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Modal awal di laci</label>
                    <input type="text" inputmode="numeric" :value="fmtRupiah(modal)" @input="modal = ketikRupiah($event)" placeholder="0"
                           class="w-full rounded-lg border-gray-300 text-right text-lg tabular-nums">
                    <input type="hidden" name="modal_awal" :value="modal || 0">
                    <p class="mt-1 text-xs text-gray-500">Hitung uang kembalian yang ada di laci sebelum mulai. Uang setoran shift sebelumnya tidak dihitung — harus sudah dipisahkan dari laci.</p>
                    <template x-if="sisa[lokasi]">
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-900">
                            <span>Menurut shift terakhir (<span x-text="sisa[lokasi].shift"></span>) laci seharusnya berisi
                                <b x-text="'Rp ' + Math.round(sisa[lokasi].sisa).toLocaleString('id-ID')"></b>.</span>
                            <button type="button" @click="modal = String(Math.round(sisa[lokasi].sisa))" class="font-semibold underline">Pakai angka ini</button>
                        </div>
                    </template>
                    {{-- Modal WAJIB sama dengan sisa laci (10 Nov 2026). Beda → alasan + PIN pengawas; bedanya dijurnal ke Selisih Kas. --}}
                    <div x-show="sisa[lokasi] && modal !== '' && Math.round(Number(modal)) !== Math.round(sisa[lokasi].sisa)" x-cloak
                         class="mt-2 space-y-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                        <p class="font-semibold">Berbeda <span x-text="'Rp ' + Math.round(Number(modal) - sisa[lokasi]?.sisa).toLocaleString('id-ID')"></span> dari sisa laci shift terakhir.
                            Bila uang di laci memang kurang/lebih, tulis alasannya dan minta pengawas mengetik PIN. Bedanya dicatat sebagai selisih kas.</p>
                        <input type="text" name="alasan_beda" maxlength="255" value="{{ old('alasan_beda') }}" placeholder="Alasan (mis. uang Rp 50.000 dipakai beli plastik)"
                               class="w-full rounded-lg border-amber-300 text-sm">
                        <div class="flex gap-2">
                            <select name="id_pengawas" class="flex-1 rounded-lg border-amber-300 text-sm">
                                <option value="">— pilih pengawas —</option>
                                @foreach ($pengawas as $p)<option value="{{ $p['id'] }}" @selected((int) old('id_pengawas') === $p['id'])>{{ $p['nama'] }}</option>@endforeach
                            </select>
                            <input type="password" name="pin" inputmode="numeric" maxlength="6" placeholder="PIN pengawas" autocomplete="off"
                                   class="w-32 rounded-lg border-amber-300 text-center text-sm tracking-widest">
                        </div>
                    </div>
                </div>
                <button class="w-full rounded-lg bg-brand py-3 text-base font-semibold text-white hover:bg-brand-dark">Buka Shift</button>
            </form>
        @endif
    </div>
@endsection
