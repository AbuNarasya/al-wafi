@extends('layouts.app')

@section('title', 'Kelompok Akun Barang')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-500">
            Akun pembukuan barang diatur di sini, sekali untuk satu kelompok. Saat memasukkan barang, petugas cukup memilih kelompoknya.
            Kelompok bertanda bawaan terpilih sendiri di barang baru.
        </p>
        @if (\App\Support\Akses::boleh('kelompok-akun-barang', 'buat'))
            <a href="{{ route('kelompok_akun_barang.create') }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Tambah Kelompok</a>
        @endif
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">Kelompok</th><th class="px-4 py-3">Akun Persediaan</th><th class="px-4 py-3">Beban Pemakaian</th>
                    <th class="px-4 py-3">Selisih Persediaan</th><th class="px-4 py-3 text-right">Barang</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $r->nama }}
                            @if ($r->bawaan)<span class="ml-1 rounded bg-brand-soft px-1.5 py-0.5 text-[10px] font-medium text-brand">bawaan</span>@endif
                        </td>
                        @foreach ([$r->akunPersediaan, $r->akunBeban, $r->akunSelisih] as $a)
                            <td class="px-4 py-3 text-gray-600">{{ $a?->nama_coa ?? '—' }}</td>
                        @endforeach
                        <td class="px-4 py-3 text-right tabular-nums">{{ number_format($r->barang_count, 0, ',', '.') }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $r->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($r->status) }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                @if (\App\Support\Akses::boleh('kelompok-akun-barang', 'ubah'))<a href="{{ route('kelompok_akun_barang.edit', $r->kode) }}" class="text-brand hover:underline">Ubah</a>@endif
                                @if (\App\Support\Akses::boleh('kelompok-akun-barang', 'hapus') && ! $r->bawaan && $r->barang_count === 0)
                                    <form method="POST" action="{{ route('kelompok_akun_barang.destroy', $r->kode) }}" data-confirm="Hapus kelompok {{ $r->nama }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">Belum ada kelompok. Buat satu dulu supaya barang bisa dimasukkan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection