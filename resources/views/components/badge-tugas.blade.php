{{--
  Angka pekerjaan menunggu untuk satu menu sidebar. Tidak menampilkan apa pun
  bila kosong. Angkanya dari TugasSaya (keadaan nyata) — bukan dari baris
  notifikasi — sehingga bertahan sampai dokumennya diproses dan tak bisa
  dipadamkan hanya dengan membuka menunya.
  `lonceng` = tampilkan ikon lonceng di depan angkanya (Pengingat Cicilan Bulanan).
--}}
@props(['url', 'lonceng' => false])
@php $jumlah = \App\Support\TugasSaya::untukUrl($url); @endphp
@if ($jumlah > 0)
    <span class="flex shrink-0 items-center gap-1">
        @if ($lonceng)
            <svg data-lonceng-menu class="h-3.5 w-3.5 animate-pulse text-amber-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
        @endif
        <span class="flex h-4 min-w-4 shrink-0 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white"
              title="{{ $jumlah }} {{ \App\Support\TugasSaya::labelUrl($url) }}">{{ $jumlah > 99 ? '99+' : $jumlah }}</span>
    </span>
@endif
