@extends('layouts.app')

@section('title', $baru ? 'Tambah Komponen Gaji' : 'Ubah Komponen '.$row->kode)

@section('content')
    @php $cek = fn ($nama) => old($nama, $row->{$nama} ? '1' : null) ? 'checked' : ''; @endphp
    <div class="mx-auto max-w-xl">
        <a href="{{ route('hrd.komponen.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

        <form method="POST" action="{{ $baru ? route('hrd.komponen.store') : route('hrd.komponen.update', $row->kode) }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @unless ($baru) @method('PUT') @endunless

            @if ($terpakai)
                <div class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Komponen ini sudah dipakai — jenis &amp; sifatnya tidak bisa diubah.</div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                @if ($baru)
                    <x-field name="kode" label="Kode" :value="$row->kode" required placeholder="mis. TJAB" hint="Huruf besar, angka, garis bawah. Tak bisa diubah kemudian." />
                @else
                    <div><label class="mb-1 block text-sm font-medium text-gray-700">Kode</label>
                    <div class="rounded-lg bg-gray-100 px-3 py-2 font-mono text-sm text-gray-600">{{ $row->kode }}</div></div>
                @endif
                <x-field name="nama" label="Nama" :value="$row->nama" required />
                <x-field name="jenis" label="Jenis" :value="$row->jenis" :options="\App\Models\Hrd\KomponenGaji::JENIS" required />
                <x-field name="sifat" label="Sifat" :value="$row->sifat" :options="\App\Models\Hrd\KomponenGaji::SIFAT" required />
                <x-field name="objek_pph" label="Objek PPh 21" :value="$row->objek_pph" :options="\App\Models\Hrd\KomponenGaji::OBJEK_PPH" required
                         hint="Penghasilan tidak teratur (THR, bonus) diperlakukan berbeda pada hitungan PPh 21 akhir tahun." />
                <x-field name="urutan" label="Urutan di slip" type="number" :value="$row->urutan" required />
            </div>

            <div class="space-y-2 text-sm text-gray-700">
                <label class="flex items-center gap-2"><input type="checkbox" name="kena_pph" value="1" {{ $cek('kena_pph') }}> Kena PPh 21 <span class="text-xs text-gray-400">(untuk potongan: mengurangi penghasilan kena pajak)</span></label>
                <label class="flex items-center gap-2"><input type="checkbox" name="dasar_bpjs" value="1" {{ $cek('dasar_bpjs') }}> Ikut dasar perhitungan iuran BPJS</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="aktif" value="1" {{ $cek('aktif') }}> Aktif</label>
            </div>

            <x-field name="keterangan" label="Keterangan" :value="$row->keterangan" textarea />

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('hrd.komponen.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $baru ? 'Simpan' : 'Perbarui' }}</button>
            </div>
        </form>
    </div>
@endsection
