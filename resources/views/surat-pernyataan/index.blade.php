@extends('layouts.app')

@section('title', 'Surat Pernyataan Wali')

@section('content')
    @php
        $bolehBuat = \App\Support\Akses::boleh('surat-pernyataan', 'buat');
        $bolehUbah = \App\Support\Akses::boleh('surat-pernyataan', 'ubah');
        $bolehHapus = \App\Support\Akses::boleh('surat-pernyataan', 'hapus');
    @endphp

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <p class="min-w-0 max-w-3xl flex-1 text-sm text-gray-500">
            Teks yang dibaca dan disetujui wali saat mendaftarkan anaknya lewat portal wali. Ada <b>empat jenis</b>:
            <b>SDTQ</b> (jenjang tak berasrama), <b>SMP/SMA</b> (jenjang berasrama), dan versi <b>indent</b> masing-masing
            &mdash; indent = mendaftar untuk T.A <i>setelah</i> T.A pendaftaran yang sedang dibuka (Setting Awal &rarr; Tahun Ajaran).
            Tiap jenis punya <b>satu versi aktif</b>. Versi yang <b>sudah disetujui</b> seorang wali terkunci: untuk mengubah isinya, buat versi baru.
        </p>
        @if ($bolehBuat)
            <a href="{{ route('surat_pernyataan.create', ['jenis' => $jenis]) }}" class="shrink-0 self-start whitespace-nowrap rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Versi Baru {{ \App\Services\Modules\SuratPernyataanService::JENIS[$jenis] }}</a>
        @endif
    </div>

    {{-- Tab per jenis; titik merah = jenis ini belum punya versi aktif (wali jenis ini belum bisa mendaftar). --}}
    <div class="mb-4 flex flex-wrap gap-2 border-b border-gray-200">
        @foreach (\App\Services\Modules\SuratPernyataanService::JENIS as $kode => $label)
            <a href="{{ route('surat_pernyataan.index', ['jenis' => $kode]) }}" data-tab-jenis="{{ $kode }}"
               @class(['-mb-px flex items-center gap-1.5 rounded-t-lg border px-3 py-2 text-sm font-medium',
                       'border-gray-200 border-b-white bg-white text-brand' => $kode === $jenis,
                       'border-transparent text-gray-500 hover:text-gray-700' => $kode !== $jenis])>
                {{ $label }}
                @if ($aktifSemua[$kode])
                    <span class="rounded-full bg-emerald-100 px-1.5 text-[11px] font-semibold text-emerald-700">v{{ $aktifSemua[$kode]->versi }}</span>
                @else
                    <span class="h-2 w-2 rounded-full bg-red-500" title="Belum ada versi aktif"></span>
                @endif
            </a>
        @endforeach
    </div>

    {{-- Hard copy bermaterai (21 Des 2026): wali mencetak & menyerahkan ke PPSB; tidak diunggah. --}}
    <div @class(['mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 text-sm',
                 'border-emerald-300 bg-emerald-50 text-emerald-900' => $cetakWajib, 'border-gray-200 bg-white text-gray-700' => ! $cetakWajib])>
        <div class="max-w-3xl">
            <p class="font-semibold">Hard copy bermaterai: {{ $cetakWajib ? 'WAJIB sebelum Siap Aktivasi' : 'tidak menghalangi aktivasi' }}</p>
            <p class="mt-0.5">Wali diminta mencetak surat pernyataan, menandatanganinya di atas materai, lalu menyerahkannya ke PPSB.
                Petugas mencentang <b>Hard copy diterima</b> di halaman Berkas calon santri.
                @if ($cetakWajib) Calon yang hard copy-nya belum diterima tidak bisa ditandai Siap Aktivasi. @endif</p>
        </div>
        @if ($bolehUbah)
            <form method="POST" action="{{ route('surat_pernyataan.saklar_cetak') }}" data-no-confirm>
                @csrf @method('PUT')
                <input type="hidden" name="wajib" value="{{ $cetakWajib ? 0 : 1 }}">
                <button class="rounded-lg border border-current px-3 py-1.5 text-sm font-semibold">{{ $cetakWajib ? 'Jadikan tidak wajib' : 'Jadikan wajib' }}</button>
            </form>
        @endif
    </div>

    @if ($rows->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-800">
            Belum ada surat pernyataan {{ \App\Services\Modules\SuratPernyataanService::JENIS[$jenis] }}. Selama kosong, wali calon
            jenis ini <b>tidak bisa menyelesaikan pendaftaran</b> di portal.
        </div>
    @elseif ($rows->where('status', 'aktif')->isEmpty())
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            Tak ada versi {{ \App\Services\Modules\SuratPernyataanService::JENIS[$jenis] }} yang aktif. Selama itu, wali calon jenis ini
            <b>tidak bisa menyelesaikan pendaftaran</b> di portal.
        </div>
    @endif

    <div class="space-y-4">
        @foreach ($rows as $r)
            @php $dipakai = $r->persetujuan_count; @endphp
            <div x-data="{ buka: {{ $r->status === 'aktif' ? 'true' : 'false' }} }"
                 @class(['rounded-xl border bg-white shadow-sm', 'border-emerald-400' => $r->status === 'aktif', 'border-gray-200' => $r->status !== 'aktif'])>
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <button type="button" @click="buka = ! buka" class="flex min-w-0 items-center gap-2 text-left">
                        <span class="text-gray-400" x-text="buka ? '▾' : '▸'"></span>
                        <span class="font-semibold text-gray-900">Versi {{ $r->versi }}</span>
                        <span class="truncate text-gray-600">&middot; {{ $r->judul }}</span>
                    </button>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        @if ($r->status === 'aktif')
                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-medium text-emerald-700">Aktif</span>
                        @else
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 font-medium text-gray-500">Nonaktif</span>
                        @endif
                        @if ($dipakai > 0)
                            <span class="rounded-full bg-indigo-100 px-2 py-0.5 font-medium text-indigo-700" title="Terkunci — tak bisa diubah atau dihapus">Disetujui {{ $dipakai }} wali &middot; terkunci</span>
                        @endif
                        <span class="text-gray-400">Berlaku {{ $r->berlaku_mulai?->format('d/m/Y') }}</span>
                    </div>
                </div>

                <div x-show="buka" x-cloak class="border-t border-gray-100 px-4 py-4">
                    <div class="max-h-96 overflow-y-auto whitespace-pre-line rounded-lg bg-gray-50 p-4 text-sm leading-relaxed text-gray-800">{{ $r->isi }}</div>

                    <div class="mt-3 flex flex-wrap items-center justify-end gap-3 text-sm">
                        @if ($r->berkas_pdf)
                            <a href="{{ route('surat_pernyataan.pdf', $r->id) }}" target="_blank" rel="noopener" class="me-auto text-brand hover:underline">&#128196; {{ $r->berkas_pdf_nama }}</a>
                        @else
                            <span class="me-auto text-xs text-gray-400">Tanpa PDF &mdash; wali hanya membaca teks di atas.</span>
                        @endif
                        @if ($bolehUbah && $r->status !== 'aktif')
                            <form method="POST" action="{{ route('surat_pernyataan.aktifkan', $r->id) }}"
                                  onsubmit="return confirm('Jadikan versi {{ $r->versi }} sebagai surat {{ \App\Services\Modules\SuratPernyataanService::JENIS[$jenis] }} yang tampil kepada wali? Versi aktif jenis ini akan dinonaktifkan.')">
                                @csrf
                                <button class="rounded-lg border border-emerald-600 px-3 py-1.5 font-medium text-emerald-700 hover:bg-emerald-50">Jadikan Aktif</button>
                            </form>
                        @endif
                        @if ($bolehUbah && $dipakai === 0)
                            <a href="{{ route('surat_pernyataan.edit', $r->id) }}" class="text-brand hover:underline">Ubah</a>
                        @endif
                        @if ($bolehHapus && $dipakai === 0 && $r->status !== 'aktif')
                            <form method="POST" action="{{ route('surat_pernyataan.destroy', $r->id) }}" onsubmit="return confirm('Hapus versi {{ $r->versi }}?')">
                                @csrf @method('DELETE')
                                <button class="text-red-600 hover:underline">Hapus</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
