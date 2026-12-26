@extends('layouts.app')

@section('title', 'Pola Kerja & Hari Libur')

@section('content')
    @php
        $boleh = fn ($a) => \App\Support\Akses::boleh('hrd-komponen-gaji', $a);
        $hari = \App\Models\Hrd\PolaKerja::HARI;
        $namaHari = fn ($p) => implode(', ', array_map(fn ($h) => $hari[$h], $p->hari));
        $namaPola = $pola->pluck('nama', 'id');
        $bawaan = $pola->firstWhere('bawaan', true);
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('hrd.pola_kerja.dasar') }}" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf
            <h2 class="font-semibold text-gray-900">Dasar prorata</h2>
            <p class="mt-1 text-sm text-gray-600">Dipakai untuk karyawan yang masuk atau keluar di tengah bulan: hari aktif dibagi jumlah hari bulan itu. Satu komponen bisa memakai dasar lain lewat Komponen Gaji.</p>
            <div class="mt-3 flex flex-wrap items-center gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="dasar" value="kerja" @checked($dasar === 'kerja') @disabled(! $boleh('ubah'))> Hari kerja (pola kerja dikurangi hari libur)</label>
                <label class="flex items-center gap-2"><input type="radio" name="dasar" value="kalender" @checked($dasar === 'kalender') @disabled(! $boleh('ubah'))> Hari kalender</label>
                @if ($boleh('ubah'))<button class="rounded-lg bg-brand px-3 py-1.5 font-semibold text-white hover:bg-brand-dark">Simpan</button>@endif
            </div>
        </form>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <div class="space-y-4">
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Pola kerja</h2>
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <tbody class="divide-y divide-gray-50">
                            @foreach ($pola as $p)
                                <tr class="{{ $ubah?->id === $p->id ? 'bg-amber-50' : '' }}">
                                    <td class="px-4 py-2"><span class="font-medium text-gray-900">{{ $p->nama }}</span>
                                        @if ($p->bawaan)<span class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-700">bawaan</span>@endif
                                        <span class="block text-xs text-gray-500">{{ $namaHari($p) }}</span>
                                        <span class="block text-xs {{ $p->jam ? 'text-gray-500' : 'text-amber-700' }}">{{ $p->jam ? collect($p->jam)->map(fn ($j) => implode('–', $j))->unique()->implode(', ') : 'Jam kerja belum diisi, jadi tidak dinilai telat' }}</span></td>
                                    <td class="px-4 py-2">
                                        <div class="flex justify-end gap-2">
                                            @if ($boleh('ubah'))<a href="{{ route('hrd.pola_kerja.index', ['ubah' => $p->id]) }}#isian-pola" class="text-brand hover:underline">Ubah</a>@endif
                                            @if ($boleh('hapus') && ! $p->bawaan)
                                                <form method="POST" action="{{ route('hrd.pola_kerja.destroy', $p->id) }}" data-confirm="Hapus pola {{ $p->nama }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($boleh($ubah ? 'ubah' : 'buat'))
                    <form id="isian-pola" method="POST" action="{{ $ubah ? route('hrd.pola_kerja.update', $ubah->id) : route('hrd.pola_kerja.store') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
                          x-data="{ hari: @js(array_map('strval', old('hari', $ubah?->hari ?? []))) }">
                        @csrf @if ($ubah) @method('PUT') @endif
                        <h3 class="font-semibold text-gray-900">{{ $ubah ? 'Ubah pola' : 'Tambah pola' }}</h3>
                        <x-field name="nama" label="Nama pola" :value="$ubah?->nama" required placeholder="mis. Satpam sif malam" />
                        <div class="space-y-2 text-sm">
                            @foreach ($hari as $n => $nama)
                                <div class="flex min-h-10 flex-wrap items-center gap-x-3 gap-y-1">
                                    <label class="flex w-24 items-center gap-2"><input type="checkbox" name="hari[]" value="{{ $n }}" x-model="hari"> {{ $nama }}</label>
                                    <span x-show="hari.includes('{{ $n }}')" class="flex items-center gap-2">
                                        <input type="time" name="jam[{{ $n }}][masuk]" value="{{ old("jam.{$n}.masuk", $ubah?->jam[$n][0] ?? '') }}" aria-label="Jam masuk {{ $nama }}" class="rounded-lg border border-gray-300 px-2 py-1 text-sm"> s.d.
                                        <input type="time" name="jam[{{ $n }}][pulang]" value="{{ old("jam.{$n}.pulang", $ubah?->jam[$n][1] ?? '') }}" aria-label="Jam pulang {{ $nama }}" class="rounded-lg border border-gray-300 px-2 py-1 text-sm">
                                    </span>
                                </div>
                            @endforeach
                            <p class="text-xs text-gray-500">Jam pulang yang lebih kecil dari jam masuk berarti pulang keesokan harinya (sif malam). Jam boleh dikosongkan bila tidak dinilai telat.</p>
                        </div>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="bawaan" value="1" @checked($ubah?->bawaan) @disabled($ubah?->bawaan)> Pola bawaan (untuk karyawan yang polanya tidak diatur)</label>
                        <div class="flex justify-end gap-2">
                            @if ($ubah)<a href="{{ route('hrd.pola_kerja.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>@endif
                            <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $ubah ? 'Perbarui' : 'Simpan' }}</button>
                        </div>
                    </form>
                @endif
            </div>

            <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3">
                    <h2 class="font-semibold text-gray-900">Hari libur karyawan {{ $tahun }}</h2>
                    <div class="flex gap-3 text-sm">
                        <a href="{{ route('hrd.pola_kerja.index', ['tahun' => $tahun - 1]) }}" class="text-brand hover:underline">&larr; {{ $tahun - 1 }}</a>
                        <a href="{{ route('hrd.pola_kerja.index', ['tahun' => $tahun + 1]) }}" class="text-brand hover:underline">{{ $tahun + 1 }} &rarr;</a>
                    </div>
                </div>
                <p class="px-4 pt-3 text-xs text-gray-500">Terpisah dari kalender libur santri, karena libur santri belum tentu libur bagi karyawan.</p>
                <ul class="divide-y divide-gray-50 px-4 py-2 text-sm">
                    @forelse ($libur as $l)
                        <li class="flex items-center justify-between gap-2 py-2">
                            <span>{{ $l->nama }} <span class="block text-xs text-gray-500">{{ $l->mulai->format('d/m/Y') }}{{ $l->selesai->gt($l->mulai) ? ' s.d. '.$l->selesai->format('d/m/Y') : '' }}</span></span>
                            @if ($boleh('hapus'))
                                <form method="POST" action="{{ route('hrd.pola_kerja.libur.destroy', $l->id) }}" data-confirm="Hapus hari libur {{ $l->nama }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                            @endif
                        </li>
                    @empty
                        <li class="py-4 text-gray-400">Belum ada hari libur tahun ini.</li>
                    @endforelse
                </ul>
                @if ($boleh('buat'))
                    <form method="POST" action="{{ route('hrd.pola_kerja.libur.store') }}" class="space-y-3 border-t border-gray-100 p-4">
                        @csrf
                        <label class="block text-sm"><span class="block text-gray-700">Nama libur</span><input name="nama" required maxlength="150" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block text-sm"><span class="block text-gray-700">Mulai</span><input type="date" name="mulai" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                            <label class="block text-sm"><span class="block text-gray-700">Selesai (kosong = sehari)</span><input type="date" name="selesai" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                        </div>
                        <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Tambah libur</button></div>
                    </form>
                @endif
            </div>
        </div>

        <form method="POST" action="{{ route('hrd.pola_kerja.karyawan') }}" x-data="rowFilter" x-cloak class="rounded-xl border border-gray-200 bg-white shadow-sm" data-confirm="Ubah pola kerja karyawan yang dicentang?">
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                <h2 class="font-semibold text-gray-900">Pola kerja per karyawan</h2>
                <x-filter-bar placeholder="Cari nama / bagian…" />
            </div>
            <div class="max-h-96 overflow-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Nama</th><th class="px-4 py-2">Bagian</th><th class="px-4 py-2">Pola</th></tr></thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse ($karyawan as $k)
                            <tr data-row>
                                <td class="px-4 py-2"><label class="flex items-center gap-2">@if ($boleh('ubah'))<input type="checkbox" name="karyawan[]" value="{{ $k->kode }}">@endif {{ $k->nama }}</label></td>
                                <td class="px-4 py-2 text-gray-600">{{ $k->bagian?->nama_bagian ?? '—' }}</td>
                                <td class="px-4 py-2 text-gray-600">{{ $namaPola[$k->id_pola_kerja] ?? 'Bawaan: '.($bawaan?->nama ?? '—') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-4 py-6 text-center text-gray-400">Belum ada karyawan aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($boleh('ubah') && $karyawan->isNotEmpty())
                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-gray-100 px-4 py-3 text-sm">
                    <label>Ubah yang dicentang ke
                        <select name="id_pola_kerja" class="ml-1 rounded border-gray-300 text-sm">
                            <option value="">Ikut pola bawaan</option>
                            @foreach ($pola as $p)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endforeach
                        </select></label>
                    <button class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">Simpan</button>
                </div>
            @endif
        </form>
    </div>
@endsection
