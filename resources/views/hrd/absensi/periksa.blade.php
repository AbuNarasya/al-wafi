@extends('layouts.app')

@section('title', 'Periksa Berkas Absensi')

@section('content')
    @php
        $huruf = function (int $i) { return $i < 26 ? chr(65 + $i) : chr(64 + intdiv($i, 26)).chr(65 + $i % 26); };
        $judul = $peta['judul'] > 0 ? ($t['baris'][$peta['judul'] - 1] ?? []) : [];
        $kolom = collect(range(0, $lebar - 1))->mapWithKeys(fn ($i) => [$i => $huruf($i).(filled($judul[$i] ?? null) ? ': '.\Illuminate\Support\Str::limit($judul[$i], 25) : '')]);
        $tanda = [$peta['nomor'] => 'nomor', $peta['tanggal'] => 'tanggal'] + ($peta['nama'] === null ? [] : [$peta['nama'] => 'nama']) + array_fill_keys($peta['jam'], 'jam');
        $angka = fn ($n) => number_format($n, 0, ',', '.');
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
            <div class="space-y-1">
                <h2 class="break-all font-semibold text-gray-900">{{ $t['berkas'] }} <span class="font-normal text-gray-500">· {{ $t['mesin']->nama }}</span></h2>
                <p class="text-gray-700"><b>{{ $angka(count($p['masuk'])) }}</b> tap dari <b>{{ $p['orang'] }}</b> karyawan siap diimpor{{ $p['dari'] ? ', '.\Illuminate\Support\Carbon::parse($p['dari'])->format('d/m/Y').' s.d. '.\Illuminate\Support\Carbon::parse($p['sampai'])->format('d/m/Y') : '' }}.</p>
                @if ($p['tanpa_jam'])<p class="text-red-700">Tanggalnya terbaca, tetapi jamnya tidak. Centang kolom jam di Susunan kolom.</p>@endif
                @if ($p['belum'])<p class="text-amber-700">{{ count($p['belum']) }} nomor belum dikenal; tap-nya belum ikut.</p>@endif
                @if ($p['gagal'])<p class="text-amber-700">{{ $angka($p['gagal']) }} baris dilewati karena tanggalnya tidak terbaca, mis. "{{ $p['contoh_gagal'] }}".</p>@endif
                @if ($p['lewat']['terkunci'])<p class="text-amber-700">{{ $angka($p['lewat']['terkunci']) }} tap dilewati karena bulannya sudah dikunci.</p>@endif
                @if ($p['lewat']['depan'])<p class="text-amber-700">{{ $angka($p['lewat']['depan']) }} tap dilewati karena tanggalnya belum tiba. Periksa urutan tanggalnya.</p>@endif
                @if ($p['lewat']['abaikan'])<p class="text-gray-500">{{ $angka($p['lewat']['abaikan']) }} tap dari nomor yang diabaikan.</p>@endif
            </div>
            <div class="flex gap-2">
                <form method="POST" action="{{ route('hrd.absensi.buang') }}" data-no-confirm>@csrf<button class="rounded-lg border border-gray-300 px-4 py-2 hover:bg-gray-50">Batal</button></form>
                @if ($p['masuk'])<form method="POST" action="{{ route('hrd.absensi.jalankan') }}" data-confirm="Impor {{ $angka(count($p['masuk'])) }} tap dari {{ $p['orang'] }} karyawan?{{ $p['belum'] ? ' '.count($p['belum']).' nomor yang belum dikenal tidak ikut.' : '' }}">@csrf<button class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">Impor</button></form>@endif
            </div>
        </div>

        @if ($p['belum'])
            <form method="POST" action="{{ route('hrd.absensi.nomor_berkas') }}" class="rounded-xl border border-gray-200 bg-white shadow-sm" data-no-confirm>
                @csrf
                <div class="border-b border-gray-100 px-4 py-3"><h2 class="font-semibold text-gray-900">Nomor yang belum dikenal</h2>
                    <p class="text-xs text-gray-500">Pilih karyawannya sekali saja; impor berikutnya sudah mengenalinya. Nama yang sama persis dipilihkan, tetapi tetap periksa.</p></div>
                <div class="max-h-96 overflow-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Nomor</th><th class="px-4 py-2">Nama di mesin</th><th class="px-4 py-2 text-right">Tap</th><th class="px-4 py-2">Karyawan</th></tr></thead>
                        <tbody class="divide-y divide-gray-50">
                            @foreach ($p['belum'] as $nomor => $b)
                                <tr><td class="px-4 py-2 tabular-nums">{{ $nomor }}</td><td class="px-4 py-2 text-gray-600">{{ $b['nama'] ?? '—' }}</td><td class="px-4 py-2 text-right tabular-nums">{{ $b['tap'] }}</td>
                                    <td class="px-4 py-2"><select name="karyawan[{{ $nomor }}]" aria-label="Karyawan nomor {{ $nomor }}" class="w-full max-w-xs rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                        <option value="">Belum dipilih</option><option value="-">Abaikan nomor ini</option>
                                        @foreach ($karyawan as $kode => $nama)<option value="{{ $kode }}" @selected($saran[$nomor] === (string) $kode)>{{ $nama }}</option>@endforeach
                                    </select></td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex justify-end border-t border-gray-100 px-4 py-3"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan nomor</button></div>
            </form>
        @endif

        <details class="rounded-xl border border-gray-200 bg-white shadow-sm" @if (! $p['masuk'] && ! $p['belum'] || $p['gagal'] || $p['tanpa_jam'] || $p['lewat']['depan']) open @endif>
            <summary class="cursor-pointer px-4 py-3 font-semibold text-gray-900">Susunan kolom</summary>
            <form method="POST" action="{{ route('hrd.absensi.peta') }}" class="space-y-4 border-t border-gray-100 p-4 text-sm" data-no-confirm>
                @csrf
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <label class="block"><span class="mb-1 block text-gray-700">Baris judul (0 = tidak ada)</span><input type="number" name="judul" min="0" max="30" value="{{ $peta['judul'] }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                    @foreach (['nomor' => 'Nomor karyawan', 'nama' => 'Nama (boleh kosong)', 'tanggal' => 'Tanggal, atau tanggal & jam'] as $f => $l)
                        <label class="block"><span class="mb-1 block text-gray-700">{{ $l }}</span><select name="{{ $f }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                            @if ($f === 'nama')<option value="">Tidak ada</option>@endif
                            @foreach ($kolom as $i => $n)<option value="{{ $i }}" @selected($peta[$f] === $i)>{{ $n }}</option>@endforeach</select></label>
                    @endforeach
                    <label class="block"><span class="mb-1 block text-gray-700">Urutan tanggal</span><select name="urutan" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        @foreach (\App\Services\Hrd\ImporAbsensi::URUTAN as $v => $l)<option value="{{ $v }}" @selected($peta['urutan'] === $v)>{{ $l }}</option>@endforeach</select></label>
                </div>
                <fieldset><legend class="mb-1 text-gray-700">Kolom jam tap (kosongkan bila jamnya menyatu dengan tanggal; jangan centang jam jadwal)</legend>
                    <div class="flex flex-wrap gap-x-4 gap-y-1">@foreach ($kolom as $i => $n)<label class="flex items-center gap-1"><input type="checkbox" name="jam[]" value="{{ $i }}" @checked(in_array($i, $peta['jam'], true))> {{ $n }}</label>@endforeach</div></fieldset>
                <div class="flex justify-end"><button class="rounded-lg border border-gray-300 px-4 py-2 font-semibold hover:bg-gray-50">Simpan susunan & baca ulang</button></div>
            </form>
            <div class="overflow-x-auto border-t border-gray-100">
                <table class="min-w-full text-xs" data-matriks>
                    <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-2 py-1"></th>@foreach (range(0, $lebar - 1) as $i)<th class="whitespace-nowrap px-2 py-1">{{ $huruf($i) }} @if (isset($tanda[$i]))<span class="text-brand">{{ $tanda[$i] }}</span>@endif</th>@endforeach</tr></thead>
                    <tbody>@foreach (array_slice($t['baris'], 0, 8) as $n => $b)<tr class="{{ $n + 1 === $peta['judul'] ? 'bg-amber-50 font-semibold' : '' }}"><td class="px-2 py-1 text-gray-400">{{ $n + 1 }}</td>@foreach (range(0, $lebar - 1) as $i)<td class="whitespace-nowrap px-2 py-1">{{ \Illuminate\Support\Str::limit($b[$i] ?? '', 30) }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        </details>
    </div>
@endsection
