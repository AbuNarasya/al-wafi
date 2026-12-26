{{-- Lencana status bayar gaji satu karyawan: <x-status-gaji status="lunas" /> --}}
@props(['status'])
@php
    $warna = ['belum' => 'bg-gray-100 text-gray-700', 'sebagian' => 'bg-amber-100 text-amber-800', 'lunas' => 'bg-green-100 text-green-800', 'nihil' => 'bg-gray-50 text-gray-500'][$status];
@endphp
<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs {{ $warna }}">{{ \App\Services\Hrd\BayarGaji::STATUS_ORANG[$status] }}</span>
