@extends('layouts.app')

@section('title', 'Berkas Pendaftaran')

@section('content')
    @php
        $bolehUbah = \App\Support\Akses::boleh('berkas-pendaftaran', 'ubah');
        $kelompokTampil = ['registrasi' => 'Berkas registrasi', 'pindahan' => 'Berkas pindahan dari sekolah asal', 'pasca_lulus' => 'Berkas setelah lulus (baru dituntut sesudah calon lulus)'];
    @endphp
    <div class="mx-auto max-w-4xl">
        <p class="mb-3 text-sm text-gray-500">
            Tentukan berkas yang <b>Wajib</b>, <b>Opsional</b>, atau <b>Tidak diminta</b>. Berkas wajib harus sudah
            <b>diterima</b> petugas sebelum calon bisa ditandai Siap Aktivasi; berkas opsional boleh dikosongkan; berkas
            yang tidak diminta disembunyikan dari portal wali. KTP Wali hanya diminta dari keluarga yang punya wali tersendiri.
        </p>
        <p class="mb-4 rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">
            Kolom <b>Santri pindahan</b> berlaku untuk calon di jalur bertanda &ldquo;Jalur santri pindahan&rdquo;
            (PPSB › Setting Awal › Jalur Pendaftaran):
            {{ $jalurPindahan ? implode(', ', $jalurPindahan) : 'belum ada jalur yang ditandai' }}.
        </p>

        <form method="POST" action="{{ route('berkas_pendaftaran.update') }}" class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            @csrf @method('PUT')
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Berkas</th>
                        @foreach (\App\Services\Ppsb\DokumenPolicy::KELOMPOK_SANTRI as $label)
                            <th class="px-4 py-2">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($kelompokTampil as $kel => $judul)
                        <tr class="bg-gray-50/60"><td colspan="3" class="px-4 py-1.5 text-xs font-semibold text-gray-600">{{ $judul }}</td></tr>
                        @foreach ($jenis as $j)
                            @continue (\App\Services\Ppsb\DokumenPolicy::KELOMPOK_DOKUMEN[$j] !== $kel)
                            <tr>
                                <td class="px-4 py-2 text-gray-800">{{ \App\Services\Ppsb\DokumenPolicy::LABEL_DOKUMEN[$j] }}</td>
                                @foreach (array_keys(\App\Services\Ppsb\DokumenPolicy::KELOMPOK_SANTRI) as $k)
                                    <td class="px-4 py-2">
                                        <select name="aturan[{{ $k }}][{{ $j }}]" @disabled(! $bolehUbah)
                                                class="min-w-[10rem] rounded-lg border-gray-300 py-1 text-sm focus:border-brand focus:ring-brand">
                                            @foreach (\App\Services\Ppsb\DokumenPolicy::ATURAN as $nilai => $label)
                                                <option value="{{ $nilai }}" @selected(old("aturan.$k.$j", $aturan[$k][$j]) === $nilai)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                    <tr>
                        <td class="px-4 py-2 text-gray-500">Dokumen Lainnya</td>
                        <td colspan="2" class="px-4 py-2 text-xs text-gray-400">Selalu opsional.</td>
                    </tr>
                </tbody>
            </table>
            @if ($bolehUbah)
                <div class="flex justify-end border-t border-gray-100 bg-gray-50 px-4 py-3">
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan aturan berkas</button>
                </div>
            @endif
        </form>
    </div>
@endsection
