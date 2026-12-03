@extends('layouts.app')

@section('title', 'Rekap Belanja per Pelanggan')

@section('content')
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route('shift_kasir.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Shift Kasir</a>
        <form method="GET" class="flex flex-wrap items-end gap-2 text-sm">
            <div><label class="mb-1 block text-xs text-gray-500">Dari</label><input type="date" name="dari" value="{{ $filter['dari'] }}" class="rounded-lg border-gray-300 text-sm"></div>
            <div><label class="mb-1 block text-xs text-gray-500">Sampai</label><input type="date" name="sampai" value="{{ $filter['sampai'] }}" class="rounded-lg border-gray-300 text-sm"></div>
            <div><label class="mb-1 block text-xs text-gray-500">Toko</label>
                <select name="lokasi" class="rounded-lg border-gray-300 text-sm">
                    <option value="">Semua toko</option>
                    @foreach ($lokasiOptions as $k => $n)<option value="{{ $k }}" @selected($filter['lokasi'] === $k)>{{ $n }}</option>@endforeach
                </select></div>
            <button class="rounded-lg bg-brand px-3 py-2 font-semibold text-white hover:bg-brand-dark">Tampilkan</button>
        </form>
        <p class="text-xs text-gray-500">Menurut tanggal struk. Struk batal tidak dihitung; retur atas struk di rentang ini mengurangi belanja.</p>
        @include('shift-kasir._rekap-pelanggan', ['rekap' => $rekap])
    </div>
@endsection
