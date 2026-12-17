@extends('layouts.app')

@section('title', 'Persediaan Obat')

@section('content')
    @php
        $inp = 'w-full rounded-lg border-gray-300 text-sm';
        $aktif = $obat->where('aktif', true);
        $namaKlinik = \App\Support\BagianKlinik::label($bagian);
    @endphp
    @include('klinik._tab', ['rute' => 'klinik.obat.index'])
    <p class="mb-4 text-sm text-gray-500">
        Daftar obat dipakai bersama; stoknya terpisah per klinik (dalam satuan, tanpa nilai rupiah). Obat yang dipilih saat
        <b>Catat Kunjungan</b> mengurangi stok klinik santri itu (putra → Klinik Ikhwan, putri → Klinik Akhwat).
    </p>

    @if ($menipis->isNotEmpty() || $kedaluwarsa->isNotEmpty())
        <div class="mb-4 grid gap-3 md:grid-cols-2">
            @if ($menipis->isNotEmpty())
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="mb-1 font-semibold">Stok menipis ({{ $menipis->count() }})</p>
                    @foreach ($menipis as $s)<p>{{ $s->obat->nama }} — sisa {{ $s->stok }} {{ $s->obat->satuan }} (minimal {{ $s->stok_minimal }})</p>@endforeach
                </div>
            @endif
            @if ($kedaluwarsa->isNotEmpty())
                <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                    <p class="mb-1 font-semibold">Kedaluwarsa ≤ 30 hari</p>
                    @foreach ($kedaluwarsa as $m)
                        <p>{{ $m->obat->nama }} — masuk {{ $m->tanggal->format('d/m/Y') }} ({{ $m->jumlah }} {{ $m->obat->satuan }}), kedaluwarsa
                            <b>{{ $m->kedaluwarsa->format('d/m/Y') }}</b>{{ $m->kedaluwarsa->isPast() ? ' — sudah lewat' : '' }}</p>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <div class="mb-6 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Obat</th><th class="px-4 py-3">Satuan</th><th class="px-4 py-3 text-right">Stok {{ $namaKlinik }}</th>
                    <th class="px-4 py-3 text-right">Minimal</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($obat as $o)
                    @php $s = $stok[$o->id] ?? null; @endphp
                    <tr @class(['hover:bg-gray-50', 'text-gray-400' => ! $o->aktif])>
                        <td class="px-4 py-2 font-medium">{{ $o->nama }}@if ($o->keterangan)<span class="block text-xs font-normal text-gray-500">{{ $o->keterangan }}</span>@endif</td>
                        <td class="px-4 py-2">{{ $o->satuan }}</td>
                        <td @class(['px-4 py-2 text-right font-semibold tabular-nums', 'text-amber-700' => $o->aktif && $s?->menipis()])>{{ $s?->stok ?? 0 }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $s?->stok_minimal ?: '—' }}</td>
                        <td class="px-4 py-2">{{ $o->aktif ? 'Aktif' : 'Nonaktif' }}</td>
                        <td class="px-4 py-2 text-right"><a href="{{ route('klinik.obat.kartu', ['obat' => $o->id, 'klinik' => $bagian]) }}" class="text-brand hover:underline">Kartu stok</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">Belum ada obat. Tambahkan lewat formulir "Obat baru".</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mb-6 grid gap-4 lg:grid-cols-2">
        @if ($bolehMutasi)
            <form method="POST" action="{{ route('klinik.obat.mutasi') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
                  x-data="{ jenis: @js(old('jenis', 'masuk')) }">
                @csrf
                <input type="hidden" name="klinik" value="{{ $bagian }}">
                <p class="text-sm font-semibold text-gray-800">Catat mutasi stok — {{ $namaKlinik }}</p>
                <div class="flex flex-wrap gap-3 text-sm">
                    @foreach (['masuk' => 'Stok masuk', 'keluar_karyawan' => 'Keluar untuk karyawan', 'penyesuaian' => 'Penyesuaian'] + ($tujuanPindah ? ['pindah' => 'Pindah ke klinik lain'] : []) as $k => $l)
                        <label class="flex items-center gap-1"><input type="radio" name="jenis" value="{{ $k }}" x-model="jenis"> {{ $l }}</label>
                    @endforeach
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="sm:col-span-2"><span class="text-xs text-gray-500">Obat *</span>
                        <select name="id_obat" required class="{{ $inp }}">
                            <option value="">— pilih —</option>
                            @foreach ($aktif as $o)<option value="{{ $o->id }}" @selected(old('id_obat') == $o->id)>{{ $o->nama }} (stok {{ $stok[$o->id]->stok ?? 0 }} {{ $o->satuan }})</option>@endforeach
                        </select></label>
                    <div x-show="jenis === 'penyesuaian'" class="sm:col-span-2 flex flex-wrap gap-4 text-sm">
                        <label class="flex items-center gap-1"><input type="radio" name="arah" value="kurang" @checked(old('arah', 'kurang') === 'kurang')> Kurangi (rusak, kedaluwarsa, selisih hitung)</label>
                        <label class="flex items-center gap-1"><input type="radio" name="arah" value="tambah" @checked(old('arah') === 'tambah')> Tambah (koreksi hitung)</label>
                    </div>
                    @if ($tujuanPindah)
                        <label x-show="jenis === 'pindah'" class="sm:col-span-2"><span class="text-xs text-gray-500">Pindah ke *</span>
                            <select name="klinik_tujuan" :disabled="jenis !== 'pindah'" class="{{ $inp }}">
                                @foreach ($tujuanPindah as $t)<option value="{{ $t }}">{{ \App\Support\BagianKlinik::label($t) }}</option>@endforeach
                            </select></label>
                    @endif
                    <label><span class="text-xs text-gray-500">Jumlah *</span>
                        <input type="number" name="jumlah" min="1" required value="{{ old('jumlah') }}" class="{{ $inp }}"></label>
                    <label><span class="text-xs text-gray-500">Tanggal *</span>
                        <input type="date" name="tanggal" required max="{{ today()->toDateString() }}" value="{{ old('tanggal', today()->toDateString()) }}" class="{{ $inp }}"></label>
                    <label x-show="jenis === 'masuk'"><span class="text-xs text-gray-500">Kedaluwarsa</span>
                        <input type="date" name="kedaluwarsa" value="{{ old('kedaluwarsa') }}" :disabled="jenis !== 'masuk'" class="{{ $inp }}"></label>
                    <label x-show="jenis === 'keluar_karyawan'"><span class="text-xs text-gray-500">Nama karyawan *</span>
                        <input name="nama_karyawan" list="daftar-karyawan" value="{{ old('nama_karyawan') }}" :disabled="jenis !== 'keluar_karyawan'" :required="jenis === 'keluar_karyawan'" class="{{ $inp }}">
                        <datalist id="daftar-karyawan">@foreach ($namaKaryawan as $n)<option value="{{ $n }}">@endforeach</datalist></label>
                    <label x-show="jenis === 'keluar_karyawan'" class="sm:col-span-2"><span class="text-xs text-gray-500">Keluhan singkat</span>
                        <input name="keluhan" maxlength="255" value="{{ old('keluhan') }}" :disabled="jenis !== 'keluar_karyawan'" class="{{ $inp }}"></label>
                    <label x-show="jenis !== 'keluar_karyawan'" class="sm:col-span-2">
                        <span class="text-xs text-gray-500" x-text="jenis === 'penyesuaian' ? 'Alasan *' : (jenis === 'pindah' ? 'Keterangan' : 'Keterangan (mis. sumber: beli, donasi)')"></span>
                        <input name="keterangan" maxlength="500" value="{{ old('keterangan') }}" :disabled="jenis === 'keluar_karyawan'" :required="jenis === 'penyesuaian'" class="{{ $inp }}"></label>
                </div>
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
            </form>
        @endif

        @if (\App\Support\BagianKlinik::bolehSalahSatu('ubah'))
            <form method="POST" action="{{ route('klinik.obat.simpan') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                @csrf
                <p class="text-sm font-semibold text-gray-800">Obat baru (daftar bersama)</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="sm:col-span-2"><span class="text-xs text-gray-500">Nama obat *</span>
                        <input name="nama" required maxlength="150" value="{{ old('nama') }}" placeholder="mis. Paracetamol 500 mg" class="{{ $inp }}"></label>
                    <label><span class="text-xs text-gray-500">Satuan *</span>
                        <input name="satuan" required maxlength="30" list="daftar-satuan" value="{{ old('satuan', 'tablet') }}" class="{{ $inp }}">
                        <datalist id="daftar-satuan">@foreach (\App\Models\ObatKlinik::SATUAN as $s)<option value="{{ $s }}">@endforeach</datalist></label>
                    <label><span class="text-xs text-gray-500">Keterangan</span>
                        <input name="keterangan" maxlength="500" value="{{ old('keterangan') }}" class="{{ $inp }}"></label>
                </div>
                <p class="text-xs text-gray-500">Stok awal tiap klinik dicatat sesudahnya lewat "Stok masuk"; stok minimal diatur di Kartu stok.</p>
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Tambah obat</button></div>
            </form>
        @endif
    </div>

    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm font-semibold text-gray-800">Mutasi terakhir — {{ $namaKlinik }}</p>
        <form method="GET" class="flex items-center gap-2 text-sm">
            <input type="hidden" name="klinik" value="{{ $bagian }}">
            <select name="jenis" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm">
                <option value="">Semua jenis</option>
                @foreach (\App\Models\MutasiObatKlinik::JENIS as $k => $l)<option value="{{ $k }}" @selected($jenis === $k)>{{ $l }}</option>@endforeach
            </select>
        </form>
    </div>
    @include('klinik.obat._mutasi', ['mutasi' => $mutasi, 'denganObat' => true])
@endsection
