@extends('layouts.app')

@section('title', 'Versi Baru Aturan PPh 21')

@section('content')
    @php
        $teks = fn ($t) => \App\Http\Controllers\Hrd\AturanPajakController::teks($t ?? []);
        $judul = \App\Http\Controllers\Hrd\AturanPajakController::TABEL;
    @endphp
    <div class="mx-auto max-w-4xl space-y-4">
        <a href="{{ route('hrd.aturan_pajak.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Aturan Pajak</a>

        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('hrd.aturan_pajak.store') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
              data-confirm="Simpan aturan PPh 21 ini? Penggajian sejak tanggal berlakunya akan memakai angka ini.">
            @csrf
            <p class="text-sm text-gray-600">
                Terisi dari aturan berlaku mulai {{ $dasar?->berlaku_mulai?->format('d/m/Y') ?? '—' }}. Ubah yang berubah saja.
                Tanggal yang sama dengan versi yang sudah ada = versi itu <b>ditimpa</b>.
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="berlaku_mulai" label="Berlaku mulai" type="date" :value="now()->addYear()->startOfYear()->toDateString()" required />
                <x-field name="dasar_hukum" label="Dasar hukum" :value="$dasar?->dasar_hukum" />
                <x-field name="ptkp_dasar" label="PTKP wajib pajak sendiri (setahun)" :value="$dasar?->ptkp_dasar" required inputmode="numeric" />
                <x-field name="ptkp_kawin" label="Tambahan kawin" :value="$dasar?->ptkp_kawin" required inputmode="numeric" />
                <x-field name="ptkp_tanggungan" label="Tambahan per tanggungan" :value="$dasar?->ptkp_tanggungan" required inputmode="numeric" />
                <x-field name="maks_tanggungan" label="Maks. tanggungan" type="number" :value="$dasar?->maks_tanggungan" required />
                <x-field name="biaya_jabatan_persen" label="Biaya jabatan (%)" :value="$dasar ? $dasar->biaya_jabatan_persen + 0 : null" required />
                <x-field name="biaya_jabatan_maks_bulan" label="Biaya jabatan maks. per bulan" :value="$dasar?->biaya_jabatan_maks_bulan" required inputmode="numeric" />
            </div>

            <div class="rounded bg-gray-50 px-3 py-2 text-xs text-gray-600">
                Tabel bertingkat: <b>satu baris per lapis</b> — batas atas (rupiah, "sampai dengan") lalu tarif persen, dipisah spasi.
                Baris terakhir memakai <b>-</b> sebagai batas (tanpa batas). Contoh: <code>5400000 0</code>, <code>5650000 0.25</code>, … <code>- 34</code>.
            </div>

            <x-field name="lapisan_pasal17" label="Tarif Pasal 17 (PKP setahun)" textarea :value="$teks($dasar?->lapisan_pasal17)" required />
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($judul as $kunci => $nama)
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700" for="ter-{{ $kunci }}">{{ $nama }}</label>
                        <textarea id="ter-{{ $kunci }}" name="ter[{{ $kunci }}]" rows="{{ $kunci === 'harian' ? 3 : 12 }}" required
                                  class="w-full rounded-lg border-gray-300 font-mono text-xs">{{ old('ter.'.$kunci, $teks($dasar?->ter[$kunci] ?? [])) }}</textarea>
                    </div>
                @endforeach
            </div>
            <x-field name="keterangan" label="Keterangan" textarea :value="null" />

            <div class="flex justify-end">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan aturan</button>
            </div>
        </form>
    </div>
@endsection
