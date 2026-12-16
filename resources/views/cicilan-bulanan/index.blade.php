@extends('layouts.app')

@section('title', 'Pengingat Cicilan Bulanan')

@php
    $fmtTgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->translatedFormat('d M Y') : '—';
    $outstanding = collect($baris)->filter(fn ($b) => (float) $b['keadaan']['kurang'] > 0);
    $totalKurang = $outstanding->sum(fn ($b) => (float) $b['keadaan']['kurang']);
@endphp

@section('content')
    <div class="mx-auto max-w-5xl">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-sm text-gray-500">Cicilan kewajiban yang jatuh tempo bulan <span class="font-medium text-gray-800">{{ $bulan->translatedFormat('F Y') }}</span>.
                    Jadwalnya diatur di <a href="{{ route('bank_loans.index') }}" class="text-brand hover:underline">Register Kewajiban</a>.</p>
                <p class="mt-1 text-xs text-gray-400">Bayar penuh, sebagian, atau lebih. Kekurangan ditumpuk ke termin terakhir (tagihan bulanan tetap); kelebihan memangkas termin dari belakang.</p>
            </div>
            @if ($outstanding->isNotEmpty())
                <div data-lonceng-cicilan class="flex items-center gap-2 rounded-xl border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                    <svg class="h-5 w-5 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                    <span><span class="font-semibold">{{ $outstanding->count() }}</span> cicilan belum lunas · @rp($totalKurang)</span>
                </div>
            @elseif (count($baris))
                <div class="rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">Semua cicilan bulan ini sudah lunas.</div>
            @endif
        </div>

        <div class="space-y-3">
            @forelse ($baris as $b)
                @php
                    $loan = $b['loan'];
                    $k = $b['keadaan'];
                    $kurang = (float) $k['kurang'];
                    $termin = $loan->jadwal->firstWhere('termin_ke', max(1, $k['termin_ke']));
                @endphp
                <div class="rounded-xl border {{ $kurang > 0 ? ($k['terlambat'] ? 'border-red-300' : 'border-amber-300') : 'border-gray-200' }} bg-white p-4 shadow-sm"
                     x-data="bayarCicilan({
                         kurang: {{ $kurang }},
                         pokokTermin: {{ (float) $termin->pokok }},
                         marginTermin: {{ (float) $termin->margin }},
                         sisaPokok: {{ (float) $k['sisa_pokok'] }},
                         sisaMargin: {{ (float) $k['sisa_margin'] }},
                         buka: {{ old('_loan') == $loan->id ? 'true' : 'false' }},
                         lama: @js(old('_loan') == $loan->id ? ['pokok' => old('pokok'), 'margin' => old('margin')] : null),
                     })">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('bank_loans.show', $loan->id) }}" class="font-semibold text-gray-900 hover:text-brand">{{ $loan->nama_bank }}</a>
                            <div class="text-xs text-gray-500">{{ $loan->nomor_kontrak ?: 'tanpa nomor kontrak' }} · termin {{ $k['termin_ke'] }}/{{ $k['tenor'] }} · jatuh tempo {{ $fmtTgl($k['jatuh_tempo']) }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($kurang <= 0)
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">Lunas bulan ini</span>
                            @elseif ($k['terlambat'])
                                <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">{{ $k['status'] === 'lewat_tenor' ? 'Lewat tenor' : 'Lewat jatuh tempo' }}</span>
                            @else
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">Belum lunas</span>
                            @endif
                            @if ($bolehBayar)
                                <button type="button" @click="buka = !buka" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">Bayar</button>
                            @endif
                        </div>
                    </div>

                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-5">
                        <div><dt class="text-xs text-gray-400">Tagihan bulan ini</dt><dd class="tabular-nums">@rp($k['tagihan'])</dd></div>
                        <div><dt class="text-xs text-gray-400">Sudah dibayar</dt><dd class="tabular-nums">@rp($k['dibayar_termin'])</dd></div>
                        <div><dt class="text-xs text-gray-400">Kurang</dt><dd class="font-semibold tabular-nums {{ $kurang > 0 ? 'text-red-600' : 'text-emerald-700' }}">@rp($k['kurang'])</dd></div>
                        <div><dt class="text-xs text-gray-400">Tumpukan di termin akhir</dt>
                            <dd class="tabular-nums">@if ((float) $k['tumpukan_akhir'] > 0) +@rp($k['tumpukan_akhir']) @elseif ((float) $k['tumpukan_akhir'] < 0) <span class="text-emerald-700">−@rp(abs((float) $k['tumpukan_akhir']))</span> @else — @endif</dd></div>
                        <div><dt class="text-xs text-gray-400">Sisa kewajiban</dt><dd class="font-medium tabular-nums">@rp($k['sisa'])</dd></div>
                    </dl>

                    @if ($bolehBayar)
                        <form x-show="buka" x-cloak method="POST" action="{{ route('cicilan_bulanan.bayar', $loan->id) }}"
                              class="mt-4 space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-4">
                            @csrf
                            <input type="hidden" name="_loan" value="{{ $loan->id }}">
                            <input type="hidden" name="termin_ke" value="{{ max(1, $k['termin_ke']) }}">
                            <div class="grid gap-3 sm:grid-cols-4">
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Tanggal bayar</span>
                                    <input type="date" name="tanggal" value="{{ old('tanggal', now()->toDateString()) }}" required class="w-full rounded border-gray-300 text-sm"></label>
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Nominal dibayar</span>
                                    <input type="number" step="any" min="0" x-model.number="nominal" @input="bagi()" class="w-full rounded border-gray-300 text-right text-sm"></label>
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Bagian pokok</span>
                                    <input type="number" step="any" min="0" name="pokok" x-model.number="pokok" required class="w-full rounded border-gray-300 text-right text-sm"></label>
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Bagian margin</span>
                                    <input type="number" step="any" min="0" name="margin" x-model.number="margin" class="w-full rounded border-gray-300 text-right text-sm"></label>
                            </div>
                            <div class="flex flex-wrap gap-2 text-xs">
                                <button type="button" @click="nominal = kurang; bagi()" class="rounded border border-gray-300 bg-white px-2 py-1 hover:bg-gray-100">Bayar penuh (@rp($k['kurang']))</button>
                                <span class="self-center text-gray-500">Total: <span class="font-semibold text-gray-800" x-text="rp((+pokok || 0) + (+margin || 0))"></span>
                                    <template x-if="(+pokok || 0) + (+margin || 0) < kurang"><span class="text-amber-700">— sebagian; kekurangannya ditumpuk ke termin terakhir</span></template>
                                    <template x-if="(+pokok || 0) + (+margin || 0) > kurang"><span class="text-emerald-700">— lebih; kelebihannya memangkas termin dari belakang</span></template>
                                </span>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Rekening</span>
                                    <select name="kode_rekening" required class="w-full rounded border-gray-300 text-sm">
                                        @foreach ($rekeningOptions as $kode => $nama)
                                            <option value="{{ $kode }}" @selected((string) old('kode_rekening', $loan->kode_rekening_bayar) === (string) $kode)>{{ $nama }}</option>
                                        @endforeach
                                    </select></label>
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Unit bisnis</span>
                                    <select name="kode_unit" required class="w-full rounded border-gray-300 text-sm">
                                        @foreach ($unitOptions as $kode => $nama)
                                            <option value="{{ $kode }}" @selected((string) old('kode_unit', $loan->kode_unit_bayar) === (string) $kode)>{{ $nama }}</option>
                                        @endforeach
                                    </select></label>
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Bagian (beban margin)</span>
                                    <select name="kode_bagian" class="w-full rounded border-gray-300 text-sm">
                                        <option value="">— pilih —</option>
                                        @foreach ($bagianOptions as $kode => $nama)
                                            <option value="{{ $kode }}" @selected((string) old('kode_bagian', $loan->kode_bagian_bayar) === (string) $kode)>{{ $nama }}</option>
                                        @endforeach
                                    </select></label>
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Referensi (opsional)</span>
                                    <input type="text" name="referensi" maxlength="255" value="{{ old('referensi') }}" placeholder="no. bukti transfer" class="w-full rounded border-gray-300 text-sm"></label>
                                <label class="block text-sm"><span class="mb-1 block text-xs font-medium text-gray-600">Keterangan (opsional)</span>
                                    <input type="text" name="keterangan" maxlength="500" value="{{ old('keterangan') }}" class="w-full rounded border-gray-300 text-sm"></label>
                            </div>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="buka = false" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm hover:bg-gray-50">Batal</button>
                                <button class="rounded-lg bg-brand px-4 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">Simpan Pembayaran</button>
                            </div>
                        </form>
                    @endif
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-gray-300 bg-white px-4 py-10 text-center text-sm text-gray-500">
                    Tidak ada cicilan berjalan bulan ini. Kewajiban baru muncul di sini setelah jadwal cicilannya diatur di Register Kewajiban.
                </div>
            @endforelse
        </div>
    </div>

    <script>
        function bayarCicilan(a) {
            return {
                ...a,
                nominal: a.kurang, pokok: 0, margin: 0,
                init() {
                    if (this.lama) {  // kembali dari galat: pertahankan isian petugas
                        this.pokok = +this.lama.pokok || 0; this.margin = +this.lama.margin || 0; this.nominal = this.pokok + this.margin;
                    } else this.bagi();
                },
                // Sama dengan CicilanService::usulPembagian — ikut komposisi termin, dibatasi sisa pokok.
                bagi() {
                    const X = Math.round((+this.nominal || 0) * 100), P = Math.round(this.pokokTermin * 100), M = Math.round(this.marginTermin * 100);
                    let mg = P + M > 0 ? Math.floor(X * M / (P + M) / 100) * 100 : 0, pk = X - mg;  // margin dibulatkan ke rupiah
                    const sp = Math.round(this.sisaPokok * 100);
                    if (pk > sp) { mg += pk - sp; pk = sp; }
                    this.pokok = Math.max(0, pk) / 100;
                    this.margin = Math.max(0, mg) / 100;
                },
                rp(v) { return 'Rp ' + Math.round(v).toLocaleString('id-ID'); },
            };
        }
    </script>
@endsection
