{{--
  Auto-debet: izin keluarga, bukan per orang. MENGAKTIFKAN = izin memotong untuk seterusnya → wajib memilih
  urutan prioritas (31 Des 2026) lalu PIN; mengubah urutan lewat formulir yang sama. Mematikan cukup konfirmasi.
  Memakai: $autoDebet, $prioritas (kunci → nama, berurutan), $prioritasDipilih.
--}}
@php
    $daftarPrioritas = collect($prioritas)->map(fn ($nama, $kunci) => ['kunci' => (string) $kunci, 'nama' => __($nama)])->values()->all();
@endphp
<section class="mt-4 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200"
         x-data="{
            panel: false, daftar: @js($daftarPrioritas), pilihan: @js($prioritasDipilih ? array_column($daftarPrioritas, 'kunci') : []),
            ketuk(k) { this.pilihan = this.pilihan.includes(k) ? this.pilihan.filter(x => x !== k) : [...this.pilihan, k]; },
            get lengkap() { return this.pilihan.length === this.daftar.length; },
         }">
    <form method="POST" action="{{ route('portal.dompet.auto_debet') }}" class="flex items-center gap-3"
          data-confirm="{{ __('Matikan auto-debet? Tagihan harus dibayar manual dari halaman Tagihan.') }}">
        @csrf
        <input type="hidden" name="aktif" value="0">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-slate-100 text-slate-600"><x-portal.ikon nama="otomatis" kelas="h-5 w-5" /></span>
        <div class="min-w-0 flex-1 text-sm">
            <p class="font-semibold text-slate-900">{{ __('Auto-debet tagihan') }}</p>
            <p class="text-xs text-slate-500">
                @if ($autoDebet)
                    {{ __('Aktif — tagihan rutin bulanan (SPP, laundry, dll.) dibayar otomatis saat saldo cukup.') }}
                @else
                    {{ __('Mati — tagihan dibayar manual.') }}
                @endif
            </p>
        </div>
        {{-- Saklar 56×32 px. Kenop & jalur memakai kelas khusus (app.css) supaya tak ikut penimpaan
             warna mode gelap. `tanpa-sentuh`: aturan layar sentuh (min-height 44px untuk SEMUA tombol)
             memanjangkan jalurnya & kenopnya jadi menempel di atas; sasaran sentuhnya diganti
             lapisan tak terlihat `before:-inset-2` (72×48 px).
             Mati → saklar hanya membuka pilihan prioritas; menyala setelah urutannya dikirim. --}}
        <button type="{{ $autoDebet ? 'submit' : 'button' }}" @unless ($autoDebet) @click="panel = ! panel" :aria-expanded="panel" @endunless
                @class(['tanpa-sentuh relative h-8 w-14 shrink-0 rounded-full transition-colors before:absolute before:-inset-2', 'bg-emerald-500' => $autoDebet, 'bg-slate-300 saklar-mati' => ! $autoDebet])
                role="switch" aria-checked="{{ $autoDebet ? 'true' : 'false' }}" aria-label="{{ __('Auto-debet tagihan') }}">
            <span @class(['saklar-kenop absolute top-1 h-6 w-6 rounded-full shadow-md transition-all', 'start-7' => $autoDebet, 'start-1' => ! $autoDebet])></span>
        </button>
    </form>

    @if ($autoDebet)
        <div class="mt-3 flex items-center justify-between gap-3 border-t border-slate-100 pt-3 text-sm">
            <p class="min-w-0 text-slate-600">{{ __('Prioritas') }}: <b class="text-slate-900">{{ collect($daftarPrioritas)->map(fn ($p, $i) => ($i + 1).'. '.$p['nama'])->join(' · ') }}</b></p>
            <button type="button" @click="panel = ! panel" class="shrink-0 px-2 font-semibold text-brand">{{ __('Ubah urutan') }}</button>
        </div>
    @endif

    <form method="POST" action="{{ route('portal.dompet.auto_debet') }}" x-show="panel" x-cloak class="mt-3 border-t border-slate-100 pt-3"
          data-no-confirm x-data="pinPad(@js(\App\Services\PortalWali\SesiWali::punyaPin()), @js(route('portal.pin')))" @submit.prevent="lengkap && buka()">
        @csrf
        <input type="hidden" name="aktif" value="1">
        <template x-for="k in pilihan" :key="k"><input type="hidden" name="prioritas[]" :value="k"></template>

        <p class="text-sm font-semibold text-slate-900">{{ __('Tagihan mana yang dibayar lebih dulu?') }}</p>
        <p class="mt-0.5 text-xs text-slate-500">{{ __('Ketuk satu per satu, mulai dari yang paling penting. Ketuk lagi untuk membatalkan pilihan.') }}</p>
        <div class="mt-3 space-y-2">
            <template x-for="j in daftar" :key="j.kunci">
                <button type="button" @click="ketuk(j.kunci)" :aria-pressed="pilihan.includes(j.kunci)"
                        class="flex w-full items-center gap-3 rounded-2xl px-4 py-3 text-start text-sm font-semibold text-slate-900 ring-1"
                        :class="pilihan.includes(j.kunci) ? 'bg-blue-50 ring-brand' : 'bg-white ring-slate-200'">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                          :class="pilihan.includes(j.kunci) ? 'bg-brand text-white' : 'bg-slate-100 text-slate-400'"
                          x-text="pilihan.includes(j.kunci) ? pilihan.indexOf(j.kunci) + 1 : '–'"></span>
                    <span x-text="j.nama"></span>
                </button>
            </template>
        </div>
        <p class="mt-3 text-xs text-slate-500">{{ __('Berlaku untuk semua anak. Tagihan hanya dipotong bila saldo cukup untuk melunasinya sekaligus; bila belum cukup, tagihan prioritas berikutnya yang cukup dibayar lebih dulu.') }}</p>
        <p class="mt-2 rounded-2xl bg-amber-50 px-3 py-2 text-xs text-amber-800">{{ __('Begitu disimpan, tagihan rutin yang belum lunas langsung dibayar dari saldo Dompet Wali bila cukup.') }}</p>
        <button type="submit" :disabled="! lengkap" class="mt-3 w-full rounded-2xl bg-brand py-3 text-sm font-bold text-white disabled:opacity-40">
            {{ $autoDebet ? __('Simpan urutan') : __('Aktifkan auto-debet') }}
        </button>
        @include('portal._pin', ['judul' => $autoDebet ? __('Ubah prioritas auto-debet') : __('Aktifkan auto-debet tagihan')])
    </form>
</section>
