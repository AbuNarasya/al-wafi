@extends('layouts.app')

@section('title', $baru ? 'Tambah Jenjang' : 'Ubah Jenjang ' . $row->kode)

@section('content')
    <div class="mx-auto max-w-lg">
        <a href="{{ route('jenjang.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

        <form method="POST" action="{{ $baru ? route('jenjang.store') : route('jenjang.update', $row->kode) }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @unless ($baru) @method('PUT') @endunless

            @if ($baru)
                <x-field name="kode" label="Kode Jenjang" :value="old('kode', $row->kode)" required placeholder="mis. SD"
                         hint="Huruf/angka/underscore. Dipakai sebagai kode jenjang di modul lain — tidak bisa diubah setelah disimpan." />
            @else
                <div><label class="mb-1 block text-sm font-medium text-gray-700">Kode Jenjang</label>
                <div class="rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-600">{{ $row->kode }}</div></div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="nama" label="Nama Jenjang" :value="old('nama', $row->nama)" required placeholder="mis. Sekolah Dasar" />
                <x-field name="jumlah_tingkat" label="Jumlah Tingkat" type="number" :value="old('jumlah_tingkat', $row->jumlah_tingkat)"
                         placeholder="mis. 6"
                         hint="Berapa tingkat (kelas) yang ada di jenjang ini — SDTQ 6, SMP 3, SMA 3." />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="tingkat_mulai" label="Tingkat Dimulai Dari" type="number" :value="old('tingkat_mulai', $row->tingkat_mulai)"
                         placeholder="mis. 7"
                         hint="Nomor kelas pertama jenjang ini: SDTQ 1, SMP 7, SMA 10. Penomorannya berkelanjutan supaya “Tingkat 8” hanya punya satu arti. Kosongkan bila jenjang ini mulai dari 1." />
                <div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-600">
                    <b>Rentang tingkat jenjang ini:</b>
                    @if ($row->jumlah_tingkat)
                        Tingkat {{ $row->tingkatMulai() }}–{{ $row->tingkatAkhir() }}
                    @else
                        <span class="text-amber-700">belum bisa dihitung — jumlah tingkatnya belum diisi.</span>
                    @endif
                    <span class="mt-1 block text-gray-500">Tingkat ini ikut tercetak di NIS santri, jadi mengubahnya tidak mengubah NIS yang sudah terbit.</span>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="kode_jenjang_lanjutan" label="Jenjang Lanjutan" :value="old('kode_jenjang_lanjutan', $row->kode_jenjang_lanjutan)"
                         :options="\App\Support\Referensi::withEmpty(collect(\App\Support\Referensi::jenjang())->except($row->kode ?? '')->all(), '— jenjang terakhir —')"
                         hint="Jenjang berikutnya saat santri tamat di sini (SDTQ→SMP, SMP→SMA). Dikosongkan berarti jenjang terakhir: santrinya menjadi alumni, bukan naik." />
            </div>

            @php($berasrama = old('_token') !== null ? (bool) old('berasrama') : ($row->berasrama ?? true))
            <label class="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm">
                <input type="checkbox" name="berasrama" value="1" class="mt-0.5 rounded border-gray-300" @checked($berasrama)>
                <span><b>Berasrama</b>
                    <span class="mt-0.5 block text-xs text-gray-500">Lepas centang untuk jenjang yang santrinya tidak tinggal di asrama (mis. SDTQ). Wali anak jenjang ini tidak melihat menu asrama di portal: Kehadiran &amp; Penilaian Asrama, Perizinan, Kegiatan, Laundry, dan tab Asrama di Absensi.</span>
                </span>
            </label>

            {{-- Urutan tampil TIDAK di sini: diatur dengan menyeret baris di
                 halaman daftar, agar susunannya terlihat sambil disusun. --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="status" label="Status" :value="old('status', $row->status ?? 'aktif')" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']"
                         hint="Nonaktif = tidak muncul di dropdown, data lama tetap utuh." />
            </div>

            <x-field name="id_kepala_sekolah" label="Kepala sekolah (memutus pengunduran diri)" :value="old('id_kepala_sekolah', $row->id_kepala_sekolah)"
                     :options="['' => '— belum ditetapkan —'] + \App\Models\User::where('status', 'aktif')->orderBy('nama')->pluck('nama', 'id_pengguna')->all()" />
            <x-field name="keterangan" label="Keterangan" :value="old('keterangan', $row->keterangan)" textarea />

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('jenjang.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $baru ? 'Simpan' : 'Perbarui' }}</button>
            </div>
        </form>
    </div>
@endsection
