{{-- Pilihan lama penangguhan: pilihan cepat (jam) atau "Atur sendiri" (tanggal & jam berakhir). Variabel: $bawaan (jam). --}}
@php
    $pilihan = \App\Services\Modules\PenangguhanKartuService::PILIHAN_JAM;
    if (! isset($pilihan[$bawaan])) {
        $pilihan[$bawaan] = $bawaan % 24 === 0 ? ($bawaan / 24).' hari' : $bawaan.' jam';
        ksort($pilihan);
    }
@endphp
<span x-data="{ jam: @js((string) $bawaan) }" class="inline-flex flex-wrap items-center gap-2">
    <select name="jam" x-model="jam" class="rounded border-gray-300 py-1 text-xs">
        @foreach ($pilihan as $j => $label)
            <option value="{{ $j }}">{{ $label }}{{ $j === $bawaan ? ' (bawaan)' : '' }}</option>
        @endforeach
        <option value="lain">Atur sendiri…</option>
    </select>
    <input x-show="jam === 'lain'" x-cloak type="datetime-local" name="sampai" :required="jam === 'lain'" :disabled="jam !== 'lain'"
           class="rounded border-gray-300 py-1 text-xs" title="Berakhir pada">
</span>
