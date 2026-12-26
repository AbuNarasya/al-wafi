@extends('layouts.app')

@section('title', 'Nomor Mesin Absensi')

@section('content')
    @php $ubah = \App\Support\Akses::boleh('hrd-absensi', 'ubah'); @endphp
    <div class="space-y-4">
        @include('hrd.absensi._tab')
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if ($mesin->count() > 1)
            <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
                <label>Mesin <select name="mesin" onchange="this.form.submit()" class="ml-1 rounded-lg border border-gray-300 px-3 py-1.5 text-sm">@foreach ($mesin as $x)<option value="{{ $x->id }}" @selected($x->id === $m->id)>{{ $x->nama }}</option>@endforeach</select></label>
                <noscript><button>Tampilkan</button></noscript>
            </form>
        @endif
        <form method="POST" action="{{ route('hrd.absensi.nomor.simpan') }}" x-data="rowFilter" x-cloak class="rounded-xl border border-gray-200 bg-white shadow-sm" data-confirm="Simpan nomor mesin dan daftar karyawan yang tidak wajib absen?">
            @csrf <input type="hidden" name="id_mesin" value="{{ $m?->id }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                <div><h2 class="font-semibold text-gray-900">{{ $m ? 'Nomor di mesin '.$m->nama : 'Karyawan' }}</h2>
                    <p class="max-w-2xl text-xs text-gray-500">{{ $m ? 'Lebih dari satu nomor dipisah koma.' : 'Nomor diisi sesudah mesin pertama dibuat di Impor mesin.' }} Yang tidak wajib absen dianggap hadir di setiap hari kerja.</p></div>
                <x-filter-bar placeholder="Cari nama / bagian…" />
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Nama</th><th class="px-4 py-2">Bagian</th>@if ($m)<th class="px-4 py-2">Nomor</th>@endif<th class="px-4 py-2">Tidak wajib absen</th></tr></thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse ($karyawan as $k)
                            <tr data-row><td class="px-4 py-2">{{ $k->nama }}<input type="hidden" name="tampil[]" value="{{ $k->kode }}"></td><td class="px-4 py-2 text-gray-600">{{ $k->bagian?->nama_bagian ?? '—' }}</td>
                                @if ($m)<td class="px-4 py-2"><input name="nomor[{{ $k->kode }}]" value="{{ old('nomor.'.$k->kode, $nomor[$k->kode] ?? '') }}" maxlength="100" @disabled(! $ubah) aria-label="Nomor {{ $k->nama }}" class="w-32 rounded-lg border border-gray-300 px-3 py-1.5 text-sm tabular-nums"></td>@endif
                                <td class="px-4 py-2"><input type="checkbox" name="bebas[]" value="{{ $k->kode }}" @checked($k->bebas_absen) @disabled(! $ubah) aria-label="{{ $k->nama }} tidak wajib absen"></td></tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Belum ada karyawan aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($ubah && $karyawan->isNotEmpty())<div class="flex justify-end border-t border-gray-100 px-4 py-3"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>@endif
        </form>
        @if ($abaikan->isNotEmpty())
            <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm"><h2 class="font-semibold text-gray-900">Nomor yang diabaikan</h2>
                <ul class="mt-2 flex flex-wrap gap-2">@foreach ($abaikan as $a)<li class="flex items-center gap-2 rounded-full bg-gray-100 px-3 py-1">{{ $a->nomor }}
                    @if ($ubah)<form method="POST" action="{{ route('hrd.absensi.nomor.hapus', $a->id) }}" data-confirm="Tanyakan lagi nomor {{ $a->nomor }} pada impor berikutnya?">@csrf @method('DELETE')<button class="text-brand hover:underline">Pakai lagi</button></form>@endif</li>@endforeach</ul></div>
        @endif
    </div>
@endsection
