{{--
  Pilihan Virtual Account (VA BSI / VA bank lain). Induknya x-data yang memuat `penyedia` & `daftarVa`
  (PembayaranOnline::pilihan()). Satu pilihan = tak ditanyakan, hanya ikut terkirim.
--}}
@if (count($pilihanVa) > 1)
    <fieldset>
        <legend class="mb-1 block text-sm font-medium text-slate-700">{{ __('Pilih Virtual Account') }}</legend>
        <div class="space-y-2">
            @foreach ($pilihanVa as $v)
                <label class="flex cursor-pointer items-center gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1"
                       :class="penyedia === @js($v['kode']) ? 'ring-2 ring-brand' : 'ring-slate-200'">
                    <input type="radio" name="penyedia" value="{{ $v['kode'] }}" x-model="penyedia" class="h-5 w-5 shrink-0 border-slate-300 text-brand focus:ring-brand">
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-slate-900">{{ $v['label'] }}</span>
                        <span class="block text-xs text-slate-500">{{ $v['ket'] }}</span>
                    </span>
                    <span class="shrink-0 text-xs font-semibold tabular-nums text-slate-700">{{ $v['biaya'] > 0 ? __('Biaya :nominal', ['nominal' => 'Rp '.number_format($v['biaya'], 0, ',', '.')]) : __('Tanpa biaya') }}</span>
                </label>
            @endforeach
        </div>
    </fieldset>
@elseif ($pilihanVa !== [])
    <input type="hidden" name="penyedia" value="{{ $pilihanVa[0]['kode'] }}">
@endif
