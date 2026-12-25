@extends('layouts.app')

@section('title', 'Template: '.$tpl->nama)

@section('content')
    @php $no = 0; @endphp
    <div class="mx-auto max-w-5xl">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <a href="{{ route('template_wawancara.index') }}" class="text-sm text-brand hover:underline">&larr; Daftar template</a>
                <h2 class="mt-1 text-lg font-semibold text-gray-900">{{ $tpl->nama }}</h2>
                <p class="text-sm text-gray-500">
                    {{ $tpl->labelJenis() }} &middot; {{ $tpl->jenjang->pluck('nama')->implode(', ') ?: 'Semua jenjang' }}
                    &middot; {{ $tpl->aktif ? 'Aktif' : 'Nonaktif' }} &middot; dipakai {{ $dipakai }} sesi
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($dipakai === 0 && \App\Support\Akses::boleh('template-wawancara', 'ubah'))
                    <a href="{{ route('template_wawancara.edit', $tpl) }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">Ubah</a>
                @endif
                @if (\App\Support\Akses::boleh('template-wawancara', 'ubah'))
                    <form method="POST" action="{{ route('template_wawancara.aktif', $tpl) }}" data-no-confirm>
                        @csrf
                        <button class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ $tpl->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                    </form>
                @endif
                @if (\App\Support\Akses::boleh('template-wawancara', 'buat'))
                    <form method="POST" action="{{ route('template_wawancara.duplikat', $tpl) }}">
                        @csrf
                        <button class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Duplikat</button>
                    </form>
                @endif
                @if ($dipakai === 0 && \App\Support\Akses::boleh('template-wawancara', 'hapus'))
                    <form method="POST" action="{{ route('template_wawancara.destroy', $tpl) }}" data-confirm="Hapus template {{ $tpl->nama }}?">
                        @csrf @method('DELETE')
                        <button class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                    </form>
                @endif
            </div>
        </div>

        @if ($dipakai > 0)
            <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                Template ini sudah dipakai, jadi isinya dikunci. Untuk mengubah pertanyaan, tekan <b>Duplikat</b>, ubah salinannya,
                lalu tekan <b>Nonaktifkan</b> pada template ini.
            </p>
        @endif

        <div class="mb-4 grid gap-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm sm:grid-cols-2">
            <div><span class="text-gray-500">Judul cetakan:</span> {{ $tpl->judul_cetak ?: $tpl->nama }}</div>
            <div><span class="text-gray-500">Penanda tangan:</span> {{ $tpl->penanda }}</div>
            @if ($tpl->petunjuk)
                <div class="sm:col-span-2">
                    <span class="text-gray-500">Petunjuk pengisian:</span>
                    <ol class="ml-5 mt-1 list-decimal text-gray-700">
                        @foreach (preg_split('/\R/', $tpl->petunjuk) as $baris)
                            @if (trim($baris) !== '')<li>{{ $baris }}</li>@endif
                        @endforeach
                    </ol>
                </div>
            @endif
        </div>

        @foreach ($tpl->bagian as $b)
            <div class="mb-4 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-100 bg-gray-50 px-4 py-2 text-sm font-semibold text-gray-800">{{ $loop->iteration }}. {{ $b->nama }}</div>
                <ul class="divide-y divide-gray-100">
                    @foreach ($b->pertanyaan as $p)
                        @php $no++; @endphp
                        <li class="px-4 py-3 text-sm">
                            <div class="flex flex-wrap items-start gap-2">
                                <span class="font-semibold text-gray-500">{{ $no }}.</span>
                                <div class="min-w-0 flex-1">
                                    @if ($p->sub_aspek)<p class="text-xs font-semibold uppercase tracking-wide text-brand">{{ $p->sub_aspek }}</p>@endif
                                    <p class="text-gray-900">{{ $p->teks }} @if ($p->wajib)<span class="text-rose-600">*</span>@endif</p>
                                    @if ($p->penjelasan)<p class="mt-0.5 text-xs text-gray-500">{{ $p->penjelasan }}</p>@endif
                                    <p class="mt-1 text-xs text-gray-600">
                                        <span class="rounded bg-gray-100 px-1.5 py-0.5">{{ \App\Models\TemplateWawancaraPertanyaan::TIPE[$p->tipe] }}</span>
                                        @if ($p->tipe !== 'teks') {{ implode(' · ', $p->pilihan()) }} @endif
                                    </p>
                                    @if ($p->tindak_lanjut)<p class="mt-1 text-xs italic text-gray-500">Isian lanjutan: {{ $p->tindak_lanjut }}</p>@endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
@endsection
