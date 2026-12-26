@extends('layouts.app')

@section('title', 'Nilai '.$p->nama)

@section('content')
    @php
        use App\Models\Hrd\Pelamar;
        use App\Models\Hrd\PelamarNilai;
        $kartu = 'rounded-xl border border-gray-200 bg-white p-5 shadow-sm';
        $lalu = $p->nilai->where('tahap', '!=', $p->tahap);
    @endphp
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ route('hrd.nilai_pelamar.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Penilaian Pelamar</a>
        <div class="{{ $kartu }} space-y-3">
            <div><h2 class="text-lg font-semibold text-gray-900">{{ $p->nama }} @include('hrd.pelamar._tahap', ['tahap' => $p->tahap])</h2>
                <p class="text-sm text-gray-500">Melamar sebagai {{ $p->lowongan->posisi }}</p></div>
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-gray-500">Jenis kelamin</dt><dd class="text-gray-900">{{ \App\Models\Karyawan::JENIS_KELAMIN[$p->jenis_kelamin] ?? '—' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Pendidikan terakhir</dt><dd class="text-gray-900">{{ collect([\App\Models\Hrd\Pendidikan::JENJANG[$p->jenjang] ?? null, $p->jurusan, $p->institusi, $p->tahun_lulus])->filter()->join(', ') ?: '—' }}</dd></div>
                @if ($p->pengalaman)<div class="sm:col-span-2"><dt class="text-xs text-gray-500">Pengalaman kerja</dt><dd class="whitespace-pre-line text-gray-900">{{ $p->pengalaman }}</dd></div>@endif
            </dl>
            @if ($p->berkas->isNotEmpty())
                <p class="flex flex-wrap gap-2 text-sm">@foreach ($p->berkas as $b)<a href="{{ route('hrd.nilai_pelamar.berkas', [$p->id, $b->id]) }}" target="_blank" rel="noopener" class="rounded-lg border border-gray-300 px-3 py-1.5 text-brand hover:bg-gray-50">{{ \App\Models\Hrd\PelamarBerkas::JENIS[$b->jenis] }}</a>@endforeach</p>
            @endif
            @foreach ($lalu as $n)<p class="text-sm text-gray-600">Nilai Anda pada {{ Pelamar::TAHAP[$n->tahap] }}: <b class="text-gray-900">{{ $n->nilai }}</b></p>@endforeach
        </div>
        @if (\App\Support\Akses::boleh('hrd-nilai-pelamar', 'buat'))
            <form method="POST" action="{{ route('hrd.nilai_pelamar.simpan', $p->id) }}" class="{{ $kartu }} space-y-4" data-no-confirm>
                @csrf <input type="hidden" name="tahap" value="{{ $p->tahap }}">
                <h3 class="font-semibold text-gray-900">Penilaian {{ Pelamar::TAHAP[$p->tahap] }}</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="nilai" label="Nilai (0–100)" type="number" min="0" max="100" :value="$kini?->nilai" required />
                    <x-field name="saran" label="Saran" :value="$kini?->saran" :options="PelamarNilai::SARAN" required />
                </div>
                <x-field name="catatan" label="Catatan" :value="$kini?->catatan" textarea />
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $kini ? 'Perbarui' : 'Simpan' }}</button></div>
            </form>
        @endif
    </div>
@endsection
