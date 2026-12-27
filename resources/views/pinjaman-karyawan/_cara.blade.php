{{-- Cara bayar pinjaman / piutang karyawan. Potong gaji cukup berapa kali & mulai kapan; jadwal hanya untuk yang tunai.
     Butuh: $cara, $kali, $mulai, $termin; $jumlahTetap diisi bila nominalnya sudah pasti (halaman detail). --}}
<div class="space-y-4" x-data="{ cara: @js($cara), kali: @js((string) $kali), jumlah: @js((int) ($jumlahTetap ?? old('pokok', 0))),
        termin: @js(array_values($termin) ?: [['nominal' => '', 'jatuh_tempo' => '', 'keterangan' => '']]),
        sekali() { const n = Number(this.kali); return n > 0 && this.jumlah > 0 ? Math.ceil(this.jumlah / n) : 0 } }"
     @isset($jumlahTetap) @else @input.window="if ($event.target.closest('form') === $root.closest('form')) $nextTick(() => jumlah = Number($root.closest('form').querySelector('input[name=pokok]')?.value || 0))" @endisset>
    <div>
        <span class="mb-1 block text-sm font-medium text-gray-700">Cara Bayar <span class="text-red-500">*</span></span>
        <div class="flex flex-wrap gap-4 text-sm">
            @foreach (['potong_gaji' => 'Potong gaji', 'tunai' => 'Tunai / transfer'] as $v => $l)
                <label class="flex items-center gap-2"><input type="radio" name="cara_bayar" value="{{ $v }}" x-model="cara" @checked($cara === $v) class="border-gray-300 text-brand focus:ring-brand"> {{ $l }}</label>
            @endforeach
        </div>
    </div>

    <div x-show="cara === 'potong_gaji'" class="space-y-2">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Berapa kali potong gaji</span>
                <input name="kali_potong" type="number" min="1" max="{{ \App\Services\Modules\PinjamanKaryawanService::MAKS_KALI }}" x-model="kali" :required="cara === 'potong_gaji'" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
            <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Mulai gaji bulan</span>
                <input name="mulai_potong" type="month" value="{{ $mulai }}" :required="cara === 'potong_gaji'" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
        </div>
        <p class="text-xs text-gray-600"><span x-show="sekali() > 0">Dipotong <b x-text="'Rp ' + fmtRupiah(sekali())"></b> setiap gajian sampai lunas.</span>
            @if ($hrd) Potongan dan jurnalnya masuk otomatis saat proses gaji, jadi tidak perlu jadwal. @endif</p>
    </div>

    <fieldset x-show="cara === 'tunai'" x-cloak class="rounded-lg border border-gray-200 p-4">
        <legend class="px-2 text-sm font-semibold text-gray-700">Jadwal Termin (opsional)</legend>
        <p class="mb-2 text-xs text-gray-500">Bila diisi, jumlah seluruh termin harus sama dengan {{ isset($jumlahTetap) ? 'sisa yang belum dibayar' : 'jumlah hutangnya' }}.</p>
        <template x-for="(t, i) in termin" :key="i">
            <div class="mb-2 grid grid-cols-12 gap-2">
                <input type="number" :name="`termin[${i}][nominal]`" x-model="t.nominal" placeholder="Nominal" aria-label="Nominal termin" class="col-span-5 rounded-lg border border-gray-300 px-2 py-1.5 text-sm sm:col-span-4">
                <input type="date" :name="`termin[${i}][jatuh_tempo]`" x-model="t.jatuh_tempo" aria-label="Jatuh tempo termin" class="col-span-6 rounded-lg border border-gray-300 px-2 py-1.5 text-sm sm:col-span-4">
                <button type="button" @click="termin.splice(i, 1)" aria-label="Hapus termin" class="col-span-1 text-red-600 hover:text-red-700 sm:order-last">&times;</button>
                <input type="text" :name="`termin[${i}][keterangan]`" x-model="t.keterangan" placeholder="Keterangan" aria-label="Keterangan termin" class="col-span-11 rounded-lg border border-gray-300 px-2 py-1.5 text-sm sm:col-span-3">
            </div>
        </template>
        <button type="button" @click="termin.push({ nominal: '', jatuh_tempo: '', keterangan: '' })" class="rounded-lg border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:bg-gray-50">+ Tambah Termin</button>
    </fieldset>
</div>