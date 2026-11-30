@extends('layouts.app')

@section('title', 'Serah Terima '.$st->nomor)

@section('content')
    <a href="{{ route('laundry.serah_terima.index') }}" class="text-sm text-brand hover:underline">&larr; Serah Terima Laundry</a>

    <div class="mt-3 max-w-3xl space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-base font-semibold text-gray-900"><span class="font-mono">{{ $st->nomor }}</span> · {{ $st->labelArah() }}
                <span class="text-sm font-normal text-gray-500">· Laundry {{ \App\Support\BagianLaundry::BAGIAN[$st->bagian]['label'] }}</span></p>
            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold',
                'bg-amber-100 text-amber-800' => $st->status === 'menunggu', 'bg-emerald-100 text-emerald-800' => $st->status === 'diterima',
                'bg-gray-100 text-gray-600' => $st->status === 'dibatalkan'])>{{ \App\Models\SerahTerimaLaundry::STATUS[$st->status] }}</span>
        </div>
        <p class="text-xs text-gray-500">Diserahkan {{ $st->pembuat?->nama }} · {{ $st->dibuat_pada->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}
            @if ($st->diputus_pada) — {{ $st->status === 'dibatalkan' ? 'dibatalkan' : 'diterima' }} {{ $st->pemutus?->nama }} · {{ $st->diputus_pada->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}@endif</p>
        @if ($st->catatan)<p class="rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600">Catatan penyerah: {{ $st->catatan }}</p>@endif
        @if ($st->catatan_terima)<p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Catatan penerima: {{ $st->catatan_terima }}</p>@endif

        <form method="POST" action="{{ route('laundry.serah_terima.terima', $st->id) }}" data-no-confirm
              {{-- 1 Des 2026 (permintaan user): daftar bisa sangat panjang → kotak cari/pindai, dan centang kosong di awal. --}}
              x-data="{ pilih: [], semua: @js($st->detail->count()), q: '', pesan: '',
                        cocok(teks) { const s = this.q.trim().toLowerCase(); return ! s || teks.includes(s); },
                        tampil() { return [...this.$root.querySelectorAll('tr[data-cari]')].filter(r => this.cocok(r.dataset.cari)).map(r => Number(r.dataset.id)); },
                        pindai() {
                            const s = this.q.trim().toLowerCase(); if (! s) return;
                            const persis = [...this.$root.querySelectorAll('tr[data-cari]')].find(r => r.dataset.nomor === s);
                            const ids = persis ? [Number(persis.dataset.id)] : this.tampil();
                            if (ids.length !== 1) { this.pesan = ids.length ? ids.length + ' kantong cocok — perjelas pencarian.' : 'Tidak ada kantong yang cocok.'; return; }
                            if (! this.pilih.includes(ids[0])) this.pilih.push(ids[0]);
                            this.pesan = 'Dicentang: ' + (persis ? persis.dataset.nomor.toUpperCase() : 'kantong yang cocok') + '.'; this.q = '';
                        },
                        centangTampil() { this.tampil().forEach(id => { if (! this.pilih.includes(id)) this.pilih.push(id); }); } }">
            @csrf
            @if ($bisaTerima)
                <p class="mb-2 rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-800">Cocokkan fisik kantong: <b>centang</b> kantong yang benar-benar ada (atau scan/ketik nomornya lalu Enter).
                    Yang tidak dicentang tetap di penyerah.</p>
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <input type="text" x-model="q" @keydown.enter.prevent="pindai()" autofocus autocomplete="off" placeholder="Cari / scan nomor kantong, nama, atau NIS…"
                           class="min-w-[16rem] flex-1 rounded-lg border-gray-300 text-sm">
                    <button type="button" @click="centangTampil()" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs hover:bg-gray-50">Centang semua yang tampil</button>
                    <button type="button" x-show="pilih.length" @click="pilih = []" class="text-xs text-gray-500 hover:text-red-600">Kosongkan centang</button>
                </div>
                <p x-show="pesan" x-cloak class="mb-2 text-xs text-gray-600" x-text="pesan"></p>
            @endif
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>@if ($bisaTerima)<th class="py-1.5 pe-2"></th>@endif<th class="py-1.5 pe-3">Nomor</th><th class="py-1.5 pe-3">Santri</th><th class="py-1.5 pe-3 text-right">Berat</th><th class="py-1.5 pe-3 text-right">Potong</th>
                        @unless ($bisaTerima)<th class="py-1.5">Hasil</th>@endunless</tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($st->detail as $d)
                        @php $l = $d->laundry; @endphp
                        <tr @if ($bisaTerima) data-id="{{ $l->id }}" data-nomor="{{ mb_strtolower($l->nomor) }}"
                                data-cari="{{ mb_strtolower($l->nomor.' '.$l->santri?->nama.' '.$l->santri?->nis.' '.$l->santri?->kelas?->nama) }}"
                                x-show="cocok($el.dataset.cari)" @endif>
                            @if ($bisaTerima)<td class="py-1.5 pe-2"><input type="checkbox" name="id[]" value="{{ $l->id }}" x-model.number="pilih" class="rounded border-gray-300"></td>@endif
                            <td class="py-1.5 pe-3"><a href="{{ route('laundry.show', $l->id) }}" class="font-mono hover:underline">{{ $l->nomor }}</a></td>
                            <td class="py-1.5 pe-3">{{ $l->santri?->nama }} <span class="text-xs text-gray-400">{{ $l->santri?->kelas?->nama ?? $l->santri?->nis }}</span></td>
                            <td class="py-1.5 pe-3 text-right tabular-nums">{{ $l->berat }} kg</td>
                            <td class="py-1.5 pe-3 text-right tabular-nums">{{ $l->jumlahPotong() }}</td>
                            @unless ($bisaTerima)
                                <td class="py-1.5 text-xs">@if ($d->diterima === true)<span class="text-emerald-700">diterima</span>@elseif ($d->diterima === false)<span class="text-red-600">tidak diterima</span>@else<span class="text-gray-400">menunggu</span>@endif</td>
                            @endunless
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($bisaTerima)
                <label class="mt-3 block"><span class="text-xs text-gray-500">Catatan penerima <span x-show="pilih.length < semua" class="text-red-600">* wajib bila ada kantong tak dicentang</span></span>
                    <textarea name="catatan_terima" rows="2" maxlength="1000" class="w-full rounded-lg border-gray-300 text-sm">{{ old('catatan_terima') }}</textarea></label>
                <button class="mt-2 rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700">
                    Terima <span x-text="pilih.length"></span> dari {{ $st->detail->count() }} kantong</button>
            @elseif ($st->status === 'menunggu')
                <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Menunggu dikonfirmasi petugas {{ \App\Models\SerahTerimaLaundry::ARAH[$st->arah]['tujuan'] ?? 'tujuan' }} (orang lain dari penyerah).</p>
            @endif
        </form>

        <div class="flex flex-wrap gap-2 border-t border-gray-100 pt-3">
            <a href="{{ route('laundry.serah_terima.cetak', $st->id) }}?cetak=1" target="_blank" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm hover:bg-gray-50">Cetak lembar serah terima</a>
            @if ($bisaBatal)
                <form method="POST" action="{{ route('laundry.serah_terima.batal', $st->id) }}" data-confirm="Batalkan serah terima {{ $st->nomor }}?">
                    @csrf <button class="rounded-lg border border-red-300 px-3 py-1.5 text-sm text-red-600 hover:bg-red-50">Batalkan</button>
                </form>
            @endif
        </div>
    </div>
@endsection
