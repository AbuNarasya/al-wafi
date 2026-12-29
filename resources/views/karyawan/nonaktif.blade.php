@extends('layouts.app')

@section('title', 'Karyawan Nonaktif')

@section('content')
    @php
        use App\Models\Hrd\KaryawanKeluar;
        use App\Support\Akses;

        // Alasan berhenti bagian dari profil kepegawaian: hak Data Karyawan saja tak menampilkannya.
        $profil = Akses::boleh('hrd-kepegawaian', 'lihat');
        $kolom = $profil ? 8 : 7;
    @endphp
    <div x-data="rowFilter" x-cloak>
    <p class="mb-3 text-sm text-gray-500">
        {{ $rows->count() }} karyawan yang sudah berhenti, yang terakhir keluar di atas. Yang masih bekerja ada di
        <a href="{{ route('karyawan.index') }}" class="text-brand hover:underline">Karyawan Aktif</a>.
    </p>
    <div class="mb-4"><x-filter-bar placeholder="Cari kode / nama…" /></div>

    @if (session('status'))<div class="mb-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</div>@endif

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Jabatan</th><th class="px-4 py-3">Bagian</th>
                    <th class="px-4 py-3">Masuk</th><th class="px-4 py-3">Keluar</th>
                    @if ($profil)<th class="px-4 py-3">Alasan</th>@endif
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
                <tr class="bg-white">
                    <x-fcol :col="0" /><x-fcol :col="1" /><x-fcol :col="2" /><x-fcol :col="3" type="select" />
                    <x-fcol :col="4" /><x-fcol :col="5" />
                    @if ($profil)<x-fcol :col="6" type="select" />@endif
                    <x-fcol type="blank" />
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $r)
                    <tr data-row class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $r->kode }}</td>
                        <td class="px-4 py-3">{{ $r->nama }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $r->jabatan ?: '—' }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $r->bagian?->nama_bagian ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-500">{{ $r->tanggal_masuk?->format('d/m/Y') ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-500">{{ $r->tanggal_keluar?->format('d/m/Y') ?? '—' }}</td>
                        @if ($profil)
                            <td class="px-4 py-3 text-gray-500">{{ KaryawanKeluar::ALASAN[$r->catatanKeluar?->alasan] ?? '—' }}</td>
                        @endif
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                @if ($profil)<a href="{{ route('hrd.profil.show', $r->kode) }}" class="text-brand hover:underline">Profil</a>@endif
                                @if (Akses::boleh('karyawan', 'ubah'))<a href="{{ route('karyawan.edit', $r->kode) }}" class="text-brand hover:underline">Ubah</a>@endif
                                @if (Akses::boleh('karyawan', 'hapus'))
                                    <form method="POST" action="{{ route('karyawan.destroy', $r->kode) }}" onsubmit="return confirm('Hapus karyawan {{ $r->kode }}?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $kolom }}" class="px-4 py-10 text-center text-gray-400">Belum ada karyawan nonaktif.</td></tr>
                @endforelse
                <tr data-empty style="display:none"><td colspan="{{ $kolom }}" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
            </tbody>
        </table>
    </div>
    </div>
@endsection
