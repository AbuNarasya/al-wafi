{{-- Nomor VA BSI tetap milik keluarga (30 Des 2026). Hanya bisa dibayar selama ada pembayaran yang aktif. --}}
@if (\App\Services\PembayaranOnline\PembayaranOnline::tersedia('bsi'))
    <div class="mt-4 rounded-3xl bg-white p-4 text-sm shadow-sm ring-1 ring-slate-200">
        <p class="text-xs text-slate-500">{{ __('Nomor VA BSI keluarga Anda') }}</p>
        <p class="mt-0.5 font-mono text-base font-bold tracking-wide text-slate-900">{{ \App\Services\PembayaranOnline\KlienMaja::nomorVaTampil(\App\Services\PortalWali\SesiWali::wali()) }}</p>
        <p class="mt-1 text-xs text-slate-500">{{ __('Nomornya tetap. Buat pembayaran dulu di sini, baru transfer. Tanpa itu, bank menjawab "tagihan tidak ditemukan".') }}</p>
    </div>
@endif
