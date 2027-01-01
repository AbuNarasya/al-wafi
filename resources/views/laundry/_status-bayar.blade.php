{{-- Status bayar satu tagihan laundry (1 Jan 2027): $status = tagihan_santri.status, $sisa. Dipakai kedua tab Kuota & Tagihan. --}}
@php $batal = in_array($status, \App\Models\TagihanSantri::TIDAK_BERLAKU, true); @endphp
<span @class(['inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold',
    'bg-emerald-100 text-emerald-800' => $status === 'lunas', 'bg-gray-100 text-gray-600' => $batal,
    'bg-red-100 text-red-800' => $status !== 'lunas' && ! $batal])>{{ $status === 'lunas' ? 'Lunas' : ($batal ? 'Tagihan dibatalkan' : 'Belum lunas') }}</span>
@if ($status === 'sebagian')
    <span class="block text-xs text-gray-500">dibayar sebagian, sisa @rp($sisa)</span>
@endif
