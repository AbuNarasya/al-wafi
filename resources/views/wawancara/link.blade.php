{{-- Halaman pewawancara (tanpa login ERP) — dibuka dari QR di layar PPSB, terikat ke HP ini. --}}
@php
    $tpl = $sesi->template;
    $s = $sesi->santri;
    $petunjuk = collect(preg_split('/\R/', (string) $tpl->petunjuk))->map(fn ($b) => trim($b))->filter()->values();
    $no = 0;
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $tpl->nama }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 text-gray-900">
<form method="POST" action="{{ route('wawancara_link.simpan', $kode) }}" class="mx-auto max-w-2xl space-y-3 p-3 pb-28" data-no-confirm
      x-data="{ berubah: false }" @input="berubah = true" @submit="berubah = false">
    @csrf
    <div class="rounded-xl bg-white p-4 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wide text-brand">{{ $tpl->labelJenis() }}</p>
        <h1 class="text-lg font-bold">{{ $tpl->nama }}</h1>
        <p class="mt-1 text-sm text-gray-600">Pewawancara: <b>{{ $sesi->pewawancara_nama }}</b></p>
        <div class="mt-2 rounded-lg bg-gray-50 p-3 text-sm">
            <p><b>{{ $s?->nama }}</b> · {{ $s?->jenjang?->nama }} · {{ $s?->jenis_kelamin === 'P' ? 'Putri' : 'Putra' }}</p>
            @if ($s?->asal_sekolah)<p class="text-gray-600">Asal sekolah: {{ $s->asal_sekolah }}</p>@endif
            @if ($sesi->jadwal)<p class="text-gray-600">Jadwal: {{ $sesi->jadwal->locale('id')->translatedFormat('l, j F Y H:i') }}{{ $sesi->tempat ? ' · '.$sesi->tempat : '' }}</p>@endif
        </div>
        @if ($petunjuk->isNotEmpty())
            <ol class="mt-3 list-decimal space-y-0.5 pl-5 text-sm text-gray-700">
                @foreach ($petunjuk as $b)<li>{{ $b }}</li>@endforeach
            </ol>
        @endif
        <p class="mt-3 text-xs text-gray-500">Link ini hanya berlaku di perangkat ini. Isian bisa disimpan sebagai draf dan dilanjutkan; setelah <b>Selesai</b>, isian terkunci.</p>
    </div>

    @if (session('status'))
        <p class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900">{{ session('error') }}</p>
    @endif
    @if ($errors->any())
        <div class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900">
            <p class="font-semibold">Isian belum tersimpan:</p>
            <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    @foreach ($tpl->bagian as $b)
        <div class="overflow-hidden rounded-xl bg-white shadow-sm">
            <div class="bg-brand px-4 py-2 text-sm font-semibold text-white">{{ $loop->iteration }}. {{ $b->nama }}</div>
            <div class="divide-y divide-gray-100">
                @foreach ($b->pertanyaan as $p)
                    @php $no++; $j = $jawaban[$p->id] ?? null; $nilai = old("j.{$p->id}.jawaban", $j?->jawaban); @endphp
                    <div class="space-y-2 px-4 py-3" x-data="{ ket: {{ $j?->keterangan ? 'true' : 'false' }} }">
                        @if ($p->sub_aspek)<p class="text-xs font-semibold uppercase tracking-wide text-brand">{{ $p->sub_aspek }}</p>@endif
                        <p class="text-sm font-medium">{{ $no }}. {{ $p->teks }} @if ($p->wajib)<span class="text-rose-600">*</span>@endif</p>
                        @if ($p->penjelasan)<p class="text-xs text-gray-500">{{ $p->penjelasan }}</p>@endif
                        @if ($p->tipe === 'teks')
                            <textarea name="j[{{ $p->id }}][jawaban]" rows="2" class="w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">{{ $nilai }}</textarea>
                        @else
                            <div class="flex flex-wrap gap-2">
                                @foreach ($p->pilihan() as $o)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="j[{{ $p->id }}][jawaban]" value="{{ $o }}" @checked($nilai === $o) class="peer sr-only">
                                        <span class="inline-block rounded-lg border border-gray-300 px-3 py-1.5 text-sm peer-checked:border-brand peer-checked:bg-brand peer-checked:text-white">{{ $o }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                        @if ($p->tindak_lanjut)
                            <label class="block text-xs text-gray-600">{{ $p->tindak_lanjut }}
                                <input name="j[{{ $p->id }}][tindak_lanjut]" value="{{ old("j.{$p->id}.tindak_lanjut", $j?->tindak_lanjut) }}" class="mt-0.5 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                            </label>
                        @endif
                        <button type="button" x-show="! ket" @click="ket = true" class="text-xs text-brand">+ keterangan</button>
                        <input x-show="ket" x-cloak name="j[{{ $p->id }}][keterangan]" value="{{ old("j.{$p->id}.keterangan", $j?->keterangan) }}" placeholder="Keterangan (opsional)" class="w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    <div class="rounded-xl bg-white p-4 shadow-sm">
        <p class="text-sm font-semibold">Hasil dan rekomendasi <span class="text-rose-600">*</span></p>
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach (\App\Models\SesiWawancara::REKOMENDASI as $k => $label)
                <label class="cursor-pointer">
                    <input type="radio" name="rekomendasi" value="{{ $k }}" @checked(old('rekomendasi', $sesi->rekomendasi) === $k) class="peer sr-only">
                    <span @class(['inline-block rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold peer-checked:text-white',
                                  'peer-checked:border-emerald-600 peer-checked:bg-emerald-600' => $k === 'direkomendasikan',
                                  'peer-checked:border-rose-600 peer-checked:bg-rose-600' => $k !== 'direkomendasikan'])>{{ $label }}</span>
                </label>
            @endforeach
        </div>
        <textarea name="catatan_hasil" rows="3" placeholder="Catatan untuk panitia seleksi (opsional)" class="mt-3 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">{{ old('catatan_hasil', $sesi->catatan_hasil) }}</textarea>
    </div>

    <div class="fixed inset-x-0 bottom-0 border-t border-gray-200 bg-white/95 p-3">
        <div class="mx-auto flex max-w-2xl gap-2">
            <button name="aksi" value="draf" class="flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm font-semibold text-gray-700">Simpan draf</button>
            <button name="aksi" value="selesai" onclick="return confirm('Selesaikan wawancara? Setelah ini isian terkunci dan link tidak bisa dibuka lagi.')"
                    class="flex-1 rounded-lg bg-brand px-3 py-2.5 text-sm font-semibold text-white">Selesai &amp; kunci</button>
        </div>
    </div>
</form>
<script>window.addEventListener('beforeunload', (e) => { const f = document.querySelector('form[x-data]'); if (f && f._x_dataStack && f._x_dataStack[0].berubah) { e.preventDefault(); e.returnValue = ''; } });</script>
</body>
</html>
