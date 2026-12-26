@php $w = ['diajukan' => 'bg-amber-100 text-amber-800', 'disetujui' => 'bg-emerald-100 text-emerald-700', 'ditolak' => 'bg-red-100 text-red-700', 'batal' => 'bg-gray-100 text-gray-600']; @endphp
<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs {{ $w[$status] }}">{{ \App\Models\Hrd\Izin::STATUS[$status] }}</span>
