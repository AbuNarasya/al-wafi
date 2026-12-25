@extends('layouts.app')

@section('title', 'Atur Jadwal Cicilan — ' . $loan->nama_bank)

@php
    $awal = $jadwal->first();
    $barisAwal = $jadwal->map(fn ($j) => ['pokok' => (float) $j->pokok, 'margin' => (float) $j->margin])->values()->all();
@endphp

@section('content')
    <div class="mx-auto max-w-4xl"
         x-data="jadwalCicilan({
             pokokAwal: {{ (float) $loan->pokok_awal }},
             tenor: {{ (int) old('tenor', $loan->tenor_bulan ?: 12) }},
             cicilan: {{ (float) old('cicilan_per_bulan', $loan->cicilan_per_bulan ?: 0) }},
             hari: {{ (int) old('hari_jatuh_tempo', $loan->hari_jatuh_tempo ?: 10) }},
             bulan: @js(old('bulan_pertama', $awal ? $awal->jatuh_tempo->format('Y-m') : now()->addMonthNoOverflow()->format('Y-m'))),
             baris: @js($barisAwal),
         })">
        <a href="{{ route('bank_loans.show', $loan->id) }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali ke rincian</a>

        <form method="POST" action="{{ route('bank_loans.jadwal.simpan', $loan->id) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf
            <div>
                <h2 class="text-base font-semibold text-gray-900">Atur Jadwal Cicilan</h2>
                <p class="text-sm text-gray-500">{{ $loan->nama_bank }}{{ $loan->nomor_kontrak ? ' · ' . $loan->nomor_kontrak : '' }} — pokok <span class="font-medium text-gray-800">@rp($loan->pokok_awal)</span>.
                    Cicilan bulan berjalan akan muncul di <span class="font-medium">Pengingat Cicilan Bulanan</span>.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-4">
                <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Jumlah termin (bulan) <span class="text-red-500">*</span></span>
                    <input type="number" name="tenor" min="1" max="600" x-model.number="tenor" @input="susunRata()" required class="w-full rounded-lg border-gray-300 text-sm"></label>
                <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Nominal cicilan / bulan <span class="text-red-500">*</span></span>
                    <input type="number" name="cicilan_per_bulan" min="1" step="any" x-model.number="cicilan" @input="susunRata()" required class="w-full rounded-lg border-gray-300 text-sm"></label>
                <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Jatuh tempo tiap tanggal <span class="text-red-500">*</span></span>
                    <input type="number" name="hari_jatuh_tempo" min="1" max="31" x-model.number="hari" required class="w-full rounded-lg border-gray-300 text-sm"></label>
                <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Bulan termin pertama <span class="text-red-500">*</span></span>
                    <input type="month" name="bulan_pertama" x-model="bulan" required class="w-full rounded-lg border-gray-300 text-sm"></label>
            </div>

            <div class="grid gap-4 sm:grid-cols-4">
                <x-field name="kode_rekening_bayar" label="Rekening pembayar (bawaan)" :value="old('kode_rekening_bayar', $loan->kode_rekening_bayar ?? $loan->kode_rekening)" :options="['' => '— pilih —'] + $rekeningOptions" required />
                <x-field name="kode_unit_bayar" label="Unit bisnis (bawaan)" :value="old('kode_unit_bayar', $loan->kode_unit_bayar)" :options="['' => '— pilih —'] + $unitOptions" required />
                <x-field name="kode_coa_beban_bunga" label="Akun beban margin" :value="old('kode_coa_beban_bunga', $loan->kode_coa_beban_bunga)" :options="['' => '— tanpa margin —'] + $coaOptions" />
                <x-field name="kode_bagian_bayar" label="Bagian (beban margin)" :value="old('kode_bagian_bayar', $loan->kode_bagian_bayar)" :options="['' => '— pilih —'] + $bagianOptions" hint="Wajib bila ada margin." />
            </div>

            <div class="rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-600">
                Total kewajiban <span class="font-semibold text-gray-900" x-text="rp(totalPokok() + totalMargin())"></span>
                = pokok <span class="font-medium" x-text="rp(totalPokok())"></span>
                + margin <span class="font-medium" x-text="rp(totalMargin())"></span>.
                <template x-if="Math.round(totalPokok() * 100) !== Math.round(pokokAwal * 100)">
                    <span class="mt-1 block font-medium text-red-600">Jumlah pokok termin harus sama dengan pokok kewajiban (<span x-text="rp(pokokAwal)"></span>).</span>
                </template>
                <template x-if="tenor * cicilan < pokokAwal">
                    <span class="mt-1 block font-medium text-red-600">Termin × cicilan lebih kecil dari pokok — cicilan tidak akan melunasi pokoknya.</span>
                </template>
            </div>

            <div>
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-700">Rincian per termin</h3>
                    <button type="button" @click="susunRata()" class="rounded-lg border border-gray-300 px-3 py-1 text-xs hover:bg-gray-50">Susun ulang rata</button>
                </div>
                <p class="mb-2 text-xs text-gray-500">Bawaannya rata: setiap termin bernominal sama. Ubah pokok/margin per termin bila jadwal dari bank berbeda (mis. anuitas).</p>
                <div class="max-h-[28rem] overflow-y-auto rounded-xl border border-gray-200">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="sticky top-0 bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr><th class="px-3 py-2">Termin</th><th class="px-3 py-2">Jatuh tempo</th><th class="px-3 py-2 text-right">Pokok</th><th class="px-3 py-2 text-right">Margin</th><th class="px-3 py-2 text-right">Nominal</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template x-for="(b, i) in baris" :key="i">
                                <tr>
                                    <td class="px-3 py-1.5 text-gray-500" x-text="i + 1"></td>
                                    <td class="px-3 py-1.5 whitespace-nowrap" x-text="tanggal(i)"></td>
                                    <td class="px-3 py-1.5 text-right"><input type="number" step="any" min="0" :name="`termin[${i}][pokok]`" x-model.number="b.pokok" class="w-36 rounded border-gray-300 text-right text-sm"></td>
                                    <td class="px-3 py-1.5 text-right"><input type="number" step="any" min="0" :name="`termin[${i}][margin]`" x-model.number="b.margin" class="w-32 rounded border-gray-300 text-right text-sm"></td>
                                    <td class="px-3 py-1.5 text-right tabular-nums" x-text="rp((+b.pokok || 0) + (+b.margin || 0))"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('bank_loans.show', $loan->id) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan Jadwal</button>
            </div>
        </form>
    </div>

    <script>
        function jadwalCicilan(awal) {
            return {
                ...awal,
                init() {
                    if (this.baris.length !== this.tenor) this.susunRata();
                },
                // Sama dengan CicilanService::jadwalBawaan — dihitung dalam sen.
                susunRata() {
                    const n = parseInt(this.tenor) || 0, P = Math.round(this.pokokAwal * 100), C = Math.round((this.cicilan || 0) * 100);
                    if (n < 1 || n > 600) { this.baris = []; return; }
                    const M = Math.max(0, n * C - P), m = Math.floor(M / n), hasil = [];
                    for (let i = 1; i <= n; i++) {
                        const mg = i < n ? m : M - (n - 1) * m;
                        hasil.push({ pokok: C > 0 ? (C - mg) / 100 : Math.round(P / n) / 100, margin: mg / 100 });
                    }
                    this.baris = hasil;
                },
                tanggal(i) {
                    if (!this.bulan) return '—';
                    const [y, mo] = this.bulan.split('-').map(Number);
                    const d = new Date(y, mo - 1 + i, 1);
                    const akhir = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
                    d.setDate(Math.min(this.hari || 1, akhir));
                    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
                },
                totalPokok() { return this.baris.reduce((s, b) => s + (+b.pokok || 0), 0); },
                totalMargin() { return this.baris.reduce((s, b) => s + (+b.margin || 0), 0); },
                rp(v) { return 'Rp ' + Math.round(v).toLocaleString('id-ID'); },
            };
        }
    </script>
@endsection
