{{-- Keterangan kuning untuk petugas: kartu santri sedang ditangguhkan, tetapi pemakaian ini TIDAK dicentang
     di pengaturan penangguhan, jadi tetap dilayani. Variabel: $idSantri, $pemakaian (kode PenangguhanKartuService::PEMAKAIAN). --}}
@php $pesanTangguh = \App\Services\Modules\PenangguhanKartuService::peringatan((int) $idSantri, $pemakaian); @endphp
@if ($pesanTangguh)
    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-amber-200">⚠ {{ $pesanTangguh }}</p>
@endif
