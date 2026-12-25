@extends('layouts.app')

@section('title', 'Rapel '.$paket->namaPeriode())

@section('content')
    @php $draf = $paket->draf(); @endphp
    <div class="space-y-4">
        <a href="{{ route('hrd.penggajian.show', $paket->id) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Gaji {{ $paket->namaPeriode() }}</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <p class="max-w-3xl text-sm text-gray-600">Selisih bulan-bulan lalu yang dibayar bersama gaji {{ $paket->namaPeriode() }}, misalnya karena kenaikan gaji yang tanggal berlakunya mundur.
            Usulan disusun otomatis setiap paket dihitung ulang, dari slip 12 bulan terakhir yang sudah disetujui. Angka minus berarti dulu kelebihan bayar. Hanya yang <b>diterima</b> yang masuk slip.</p>

        <form method="POST" action="{{ route('hrd.penggajian.rapel.putuskan', $paket->id) }}" class="rounded-xl border border-gray-200 bg-white shadow-sm" data-no-confirm x-data>
            @csrf
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr>
                        <th class="px-4 py-2">@if ($draf)<input type="checkbox" aria-label="Centang semua usulan" @change="$root.querySelectorAll('input[data-usulan]').forEach(e => e.checked = $event.target.checked)">@endif</th>
                        <th class="px-4 py-2">Nama</th><th class="px-4 py-2">Untuk bulan</th><th class="px-4 py-2">Komponen</th><th class="px-4 py-2 text-right">Nominal</th><th class="px-4 py-2">Status</th><th class="px-4 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse ($rows as $r)
                            <tr>
                                <td class="px-4 py-2">@if ($draf && $r->jenis === 'otomatis')<input type="checkbox" name="id[]" value="{{ $r->id }}" aria-label="Pilih rapel {{ $r->karyawan?->nama }}" @if ($r->status === 'usulan') data-usulan @endif>@endif</td>
                                <td class="px-4 py-2">{{ $r->karyawan?->nama }}</td>
                                <td class="px-4 py-2">{{ \App\Models\Hrd\PaketGaji::namaBulan($r->bulan) }}</td>
                                <td class="px-4 py-2">{{ $r->komponen?->nama }}@if ($r->alasan)<span class="block text-xs text-gray-500">{{ $r->alasan }}</span>@endif</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums {{ (int) $r->nominal < 0 ? 'text-rose-700' : '' }}">{{ (int) $r->nominal < 0 ? '−' : '' }} @rp(abs((int) $r->nominal))</td>
                                <td class="px-4 py-2"><span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {{ ['usulan' => 'bg-amber-100 text-amber-800', 'diterima' => 'bg-emerald-100 text-emerald-700', 'ditolak' => 'bg-gray-100 text-gray-600'][$r->status] }}">{{ \App\Models\Hrd\Rapel::STATUS[$r->status] }}</span>
                                    <span class="block text-xs text-gray-400">{{ $r->jenis === 'manual' ? 'manual' : 'otomatis' }}{{ $r->pemutus ? ' · '.$r->pemutus->nama : '' }}</span></td>
                                <td class="px-4 py-2 text-right">@if ($draf && $r->jenis === 'manual')<button type="submit" form="hapus-{{ $r->id }}" class="text-red-600 hover:underline">Hapus</button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Tidak ada rapel. Bila baru mengubah gaji bertanggal mundur, tekan Hitung ulang di halaman paket.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($draf && $rows->where('jenis', 'otomatis')->isNotEmpty())
                <div class="flex flex-wrap justify-end gap-2 border-t border-gray-100 px-4 py-3 text-sm">
                    <button name="status" value="ditolak" class="rounded-lg border border-gray-300 px-4 py-2 hover:bg-gray-50">Tolak yang dicentang</button>
                    <button name="status" value="diterima" class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">Terima yang dicentang</button>
                </div>
            @endif
        </form>
        @foreach ($rows->where('jenis', 'manual') as $r)
            <form id="hapus-{{ $r->id }}" method="POST" action="{{ route('hrd.penggajian.rapel.destroy', [$paket->id, $r->id]) }}" data-confirm="Hapus rapel manual {{ $r->karyawan?->nama }}?">@csrf @method('DELETE')</form>
        @endforeach

        @if ($draf)
            <form method="POST" action="{{ route('hrd.penggajian.rapel.store', $paket->id) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                @csrf
                <h2 class="font-semibold text-gray-900">Tambah rapel manual</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-field name="kode_karyawan" label="Karyawan" :options="$karyawan" required />
                    <x-field name="kode_komponen" label="Komponen" :options="$komponen" required />
                    <x-field name="bulan" label="Untuk bulan" type="month" :value="$paket->periode->copy()->subMonth()->format('Y-m')" required />
                    <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Dulu</span>
                        <select name="arah" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><option value="kurang">Kurang dibayar (ditambahkan)</option><option value="lebih" @selected(old('arah') === 'lebih')>Kelebihan bayar (dikurangkan)</option></select></label>
                    <div class="text-sm"><span class="mb-1 block font-medium text-gray-700">Nominal</span><x-input-rupiah name="gaji[nominal]" class="border px-3 py-2" required placeholder="0" /></div>
                    <x-field name="alasan" label="Alasan" required />
                </div>
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Tambahkan</button></div>
            </form>
        @endif
    </div>
@endsection
