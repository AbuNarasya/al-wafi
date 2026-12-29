@extends('layouts.app')

@section('title', 'Jabatan')

@section('content')
    @php $boleh = fn ($aksi) => \App\Support\Akses::boleh('hrd-kepegawaian', $aksi); @endphp
    <div class="space-y-4" x-data="rowFilter" x-cloak>
        <p class="text-sm text-gray-500">
            Daftar jabatan struktural (mis. kepala sekolah) dan fungsional (mis. guru, wali kelas). Siapa yang memangkunya diisi di
            <b>HRD › Karyawan › Karyawan Aktif › Profil</b>, tab Jabatan; satu orang boleh merangkap.
        </p>
        <x-filter-bar placeholder="Cari jabatan…" />
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Dipangku sekarang</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $r)
                        <tr data-row class="{{ $ubah?->id === $r->id ? 'bg-amber-50' : 'hover:bg-gray-50' }}">
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $r->nama }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ \App\Models\Hrd\Jabatan::JENIS[$r->jenis] }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $r->berlaku_count }} orang</td>
                            <td class="px-4 py-3 text-gray-500">{{ $r->keterangan ?: '—' }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $r->aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->aktif ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-2">
                                    @if ($boleh('ubah'))<a href="{{ route('hrd.jabatan.index', ['ubah' => $r->id]) }}#isian" class="text-brand hover:underline">Ubah</a>@endif
                                    @if ($boleh('hapus') && ! $r->pemangku_count)
                                        <form method="POST" action="{{ route('hrd.jabatan.destroy', $r->id) }}" data-confirm="Hapus jabatan {{ $r->nama }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada jabatan.</td></tr>
                    @endforelse
                    <tr data-empty style="display:none"><td colspan="6" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
                </tbody>
            </table>
        </div>

        @if ($boleh($ubah ? 'ubah' : 'buat'))
            <form id="isian" method="POST" action="{{ $ubah ? route('hrd.jabatan.update', $ubah->id) : route('hrd.jabatan.store') }}"
                  class="max-w-2xl space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                @csrf @if ($ubah) @method('PUT') @endif
                <h3 class="font-semibold text-gray-900">{{ $ubah ? 'Ubah jabatan' : 'Tambah jabatan' }}</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="nama" label="Nama Jabatan" :value="$ubah?->nama" required />
                    <x-field name="jenis" label="Jenis" :value="$ubah?->jenis" :options="\App\Models\Hrd\Jabatan::JENIS" required />
                    <x-field name="urutan" label="Urutan Tampil" type="number" :value="$ubah?->urutan ?? 100" required />
                </div>
                <x-field name="keterangan" label="Keterangan" :value="$ubah?->keterangan" textarea />
                <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="aktif" value="1" @checked($errors->any() ? old('aktif') : ($ubah?->aktif ?? true))> Aktif</label>
                <div class="flex items-center justify-end gap-2">
                    @if ($ubah)<a href="{{ route('hrd.jabatan.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>@endif
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $ubah ? 'Perbarui' : 'Simpan' }}</button>
                </div>
            </form>
        @endif
    </div>
@endsection
