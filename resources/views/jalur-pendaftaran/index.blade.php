@extends('layouts.app')

@section('title', 'Jalur Pendaftaran')

@section('content')
    @php $bolehUrut = \App\Support\Akses::boleh('jalur-pendaftaran', 'ubah'); @endphp
    {{-- Saklar Pendaftaran baru lewat portal (keputusan user 16 Des 2026). --}}
    <div @class(['mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 text-sm',
                 'border-emerald-300 bg-emerald-50 text-emerald-900' => $saklar?->buka,
                 'border-rose-300 bg-rose-50 text-rose-900' => ! $saklar?->buka])>
        <div class="max-w-3xl">
            <p class="font-semibold">Pendaftaran baru lewat portal: {{ $saklar?->buka ? 'DIBUKA' : 'DITUTUP' }}</p>
            <p class="mt-0.5">
                @if ($saklar?->buka)
                    Siapa pun bisa membuat akun keluarga baru di portal, dan wali bisa mendaftarkan calon santri sendiri.
                @else
                    Portal tidak bisa membuat akun keluarga baru, dan wali yang sudah punya akun tidak bisa menekan
                    &ldquo;Daftarkan anak lain&rdquo;. Pendaftaran tetap bisa dicatat staf dari layar PPSB.
                @endif
            </p>
            @if ($saklar?->oleh)
                <p class="mt-1 text-xs opacity-75">Terakhir diubah {{ $saklar->oleh }} &middot; {{ \Illuminate\Support\Carbon::parse($saklar->pada)->translatedFormat('d M Y H:i') }}</p>
            @endif
        </div>
        @if ($bolehUrut)
            <form method="POST" action="{{ route('jalur_pendaftaran.saklar_pendaftaran') }}"
                  data-confirm="{{ $saklar?->buka ? 'Tutup pendaftaran baru lewat portal?' : 'Buka pendaftaran baru lewat portal? Siapa pun bisa membuat akun & mendaftarkan calon santri.' }}">
                @csrf @method('PUT')
                <input type="hidden" name="buka" value="{{ $saklar?->buka ? 0 : 1 }}">
                <button @class(['rounded-lg px-3 py-1.5 text-sm font-semibold text-white',
                                'bg-rose-600 hover:bg-rose-700' => $saklar?->buka,
                                'bg-emerald-600 hover:bg-emerald-700' => ! $saklar?->buka])>
                    {{ $saklar?->buka ? 'Tutup Pendaftaran' : 'Buka Pendaftaran' }}
                </button>
            </form>
        @endif
    </div>

    <div x-data="rowFilter" x-cloak>
    <p class="mb-3 text-sm text-gray-500">Master jalur pendaftaran calon santri (reguler, tahfizh, beasiswa, dst.). Kode dipakai pada data santri.</p>
    <x-urut-tabel :url="route('jalur_pendaftaran.urutan')" :boleh="$bolehUrut">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <x-filter-bar placeholder="Cari kode / nama…" />
        @if (\App\Support\Akses::boleh('jalur-pendaftaran', 'buat'))
            <a href="{{ route('jalur_pendaftaran.create') }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Tambah Jalur</a>
        @endif
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                {{-- Kolom T.A dibuang: jalur berlaku lintas tahun ajaran. --}}
                <tr><x-urut-kepala /><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                <tr class="bg-white">
                    <x-fcol type="blank" /><x-fcol :col="1" /><x-fcol :col="2" /><x-fcol :col="3" /><x-fcol :col="4" type="select" /><x-fcol type="blank" />
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $r)
                    <tr data-row data-kode="{{ $r->kode }}" class="hover:bg-gray-50">
                        <x-urut-sel :boleh="$bolehUrut" />
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $r->kode }}</td>
                        <td class="px-4 py-3">{{ $r->nama }}
                            @if ($r->tampil_di_portal)<span class="ml-1 rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] text-indigo-700" title="Boleh dipilih wali di Portal Wali">portal</span>@endif
                        </td>
                        <td class="px-4 py-3 text-gray-500">{{ $r->keterangan }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $r->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($r->status) }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                @if (\App\Support\Akses::boleh('jalur-pendaftaran', 'ubah'))<a href="{{ route('jalur_pendaftaran.edit', $r->kode) }}" class="text-brand hover:underline">Ubah</a>@endif
                                @if (\App\Support\Akses::boleh('jalur-pendaftaran', 'hapus'))
                                    <form method="POST" action="{{ route('jalur_pendaftaran.destroy', $r->kode) }}" onsubmit="return confirm('Hapus jalur {{ $r->kode }}?')">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada jalur pendaftaran.</td></tr>
                @endforelse
                <tr data-empty style="display:none"><td colspan="6" class="px-4 py-10 text-center text-gray-400">Tidak ada data yang cocok dengan filter.</td></tr>
            </tbody>
        </table>
    </div>
    </x-urut-tabel>
    </div>
@endsection
