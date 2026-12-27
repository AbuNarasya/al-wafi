@extends('layouts.app')

@section('title', $baru ? 'Tambah Komponen Gaji' : 'Ubah Komponen '.$row->kode)

@section('content')
    @php $cek = fn ($nama) => old($nama, $row->{$nama} ? '1' : null) ? 'checked' : ''; @endphp
    <div class="mx-auto max-w-xl">
        <a href="{{ route('hrd.komponen.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

        <form method="POST" action="{{ $baru ? route('hrd.komponen.store') : route('hrd.komponen.update', $row->kode) }}"
              x-data="{ cara: @js(old('cara_hitung', $row->cara_hitung)), prorata: @js((bool) ($errors->any() ? old('prorata') : $row->prorata)) }"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @unless ($baru) @method('PUT') @endunless

            @if ($terpakai)
                <div class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Komponen ini sudah dipakai — jenisnya tidak bisa diubah, dan cara hitungnya tidak bisa berpindah antara nilai tetap dan isian bulanan / per satuan.</div>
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
                <div>
                    <label for="cara_hitung" class="mb-1 block text-sm font-medium text-gray-700">Cara hitung <span class="text-red-500">*</span></label>
                    <select id="cara_hitung" name="cara_hitung" x-model="cara" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        @foreach (\App\Models\Hrd\KomponenGaji::CARA as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                    </select>
                    @error('cara_hitung')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <x-field name="objek_pph" label="Objek PPh 21" :value="$row->objek_pph" :options="\App\Models\Hrd\KomponenGaji::OBJEK_PPH" required
                         hint="Penghasilan tidak teratur (THR, bonus) diperlakukan berbeda pada hitungan PPh 21 akhir tahun." />
                <x-field name="urutan" label="Urutan di slip" type="number" :value="$row->urutan" required />
            </div>

            <div class="space-y-3 rounded-lg bg-gray-50 p-3 text-sm text-gray-700">
                <p class="text-xs text-gray-600">
                    <span x-show="cara === 'tetap'">Nominalnya diisi per orang di Gaji Karyawan atau lewat Templat Gaji.</span>
                    <span x-show="cara === 'bulanan'">Nominalnya diketik tiap bulan di Proses Gaji, cocok untuk insentif, bonus, dan THR.</span>
                    <span x-show="cara === 'satuan'">Jumlahnya diisi tiap bulan di Proses Gaji, dikalikan tarif. Cocok untuk jam mengajar, kehadiran, dan lembur.</span>
                    <span x-show="['pendidikan', 'masa_kerja', 'jabatan', 'satuan'].includes(cara)">Nominalnya diisi di <b>Tabel tarif</b> setelah komponen disimpan.</span>
                    <span x-show="cara === 'absensi'">Dihitung dari rekap absensi yang sudah dikunci, menurut HRD › Pengaturan › Aturan Absensi. Jenisnya harus Potongan, dan akunnya akun beban supaya mengurangi beban gaji.</span>
                    <span x-show="cara === 'persen'">Dihitung dari nilai sebulan penuh komponen dasarnya.</span>
                </p>
                <div x-show="cara === 'satuan'" class="max-w-xs"><x-field name="satuan" label="Nama satuan" :value="$row->satuan" placeholder="mis. jam" /></div>
                <label x-show="cara === 'satuan'" class="flex items-start gap-2"><input type="checkbox" name="dari_absensi" value="1" class="mt-0.5" {{ $cek('dari_absensi') }}> Jumlahnya otomatis dari hari hadir di rekap absensi (untuk tunjangan kehadiran)</label>
                <div x-show="cara === 'absensi'" class="max-w-sm"><x-field name="kode_dasar_hadir" label="Tunjangan kehadiran yang dipotong" :value="$row->kode_dasar" :options="$dasarHadir" hint="Dasar aturan persen, sekaligus batas tertinggi potongannya. Boleh kosong bila semua aturan memakai rupiah." /></div>
                <div x-show="cara === 'persen'" class="grid gap-3 sm:grid-cols-2">
                    <x-field name="persen" label="Persentase (%)" :value="$row->persen === null ? null : str_replace('.', ',', (string) $row->persen)" inputmode="decimal" placeholder="mis. 7,5" />
                    <x-field name="kode_dasar" label="Dari komponen" :value="$row->kode_dasar" :options="$dasar" />
                </div>
                <div x-show="! ['tetap', 'bulanan', 'absensi'].includes(cara)">
                    <label for="mode_bawaan" class="mb-1 block font-medium">Bila belum diatur per orang</label>
                    <select id="mode_bawaan" name="mode_bawaan" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <option value="otomatis">Otomatis: semua karyawan yang memenuhi syarat mendapatkannya</option>
                        <option value="manual" @selected(old('mode_bawaan', $row->mode_bawaan) === 'manual')>Manual: hanya yang diisi di Gaji Karyawan</option>
                    </select>
                </div>
                <div x-show="! ['satuan', 'bulanan', 'absensi'].includes(cara)" class="space-y-2">
                    <label class="flex items-center gap-2"><input type="checkbox" name="prorata" value="1" x-model="prorata"> Diprorata bila masuk atau keluar di tengah bulan</label>
                    <label x-show="prorata" class="block">Dasar prorata
                        <select name="dasar_prorata" class="ml-1 rounded border-gray-300 text-sm">
                            <option value="">Ikut setelan di Pola Kerja &amp; Hari Libur</option>
                            @foreach (\App\Models\Hrd\KomponenGaji::DASAR_PRORATA as $v => $l)<option value="{{ $v }}" @selected(old('dasar_prorata', $row->dasar_prorata) === $v)>{{ $l }}</option>@endforeach
                        </select></label>
                </div>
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
