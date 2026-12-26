@extends('layouts.app')

@section('title', 'Akun Penggajian')

@section('content')
    @php $boleh = \App\Support\Akses::boleh('hrd-persetujuan-gaji', 'ubah'); @endphp
    <div class="mx-auto max-w-4xl space-y-4">
        <p class="text-sm text-gray-600">
            Akun yang dipakai jurnal gaji bulanan. Komponen <b>pendapatan</b> = akun beban (berawalan 5), dipecah otomatis per bagian
            karyawan. Komponen <b>potongan</b> = akun yang dikredit (mis. utang ke koperasi). Selama belum lengkap, HRD tak bisa mengajukan paket gaji.
        </p>
        @if ($kurang)
            <ul class="list-disc rounded bg-amber-50 py-2 pl-8 pr-3 text-sm text-amber-800">@foreach ($kurang as $k)<li>{{ $k }}</li>@endforeach</ul>
        @endif
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('hrd.akun_penggajian.simpan') }}" class="space-y-4" data-confirm="Simpan pemetaan akun penggajian?">
            @csrf
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <h3 class="mb-3 font-semibold text-gray-900">Akun tetap</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (\App\Models\Hrd\AkunPenggajian::KUNCI as $kunci => [$label, $awalan])
                        <label class="text-sm"><span class="block text-gray-700">{{ $label }} <span class="text-xs text-gray-400">(berawalan {{ $awalan }}{{ in_array($kunci, \App\Models\Hrd\AkunPenggajian::OPSIONAL, true) ? ', hanya bila dipakai' : '' }})</span></span>
                            <select name="akun[{{ $kunci }}]" @disabled(! $boleh) class="w-full rounded border-gray-300 text-sm">
                                <option value="">— pilih akun —</option>
                                @foreach ($coa as $c)
                                    <option value="{{ $c->kode_coa }}" @selected($peta[$kunci] === $c->kode_coa)>{{ $c->kode_coa }} — {{ $c->nama_coa }}</option>
                                @endforeach
                            </select></label>
                    @endforeach
                </div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <h3 class="mb-3 font-semibold text-gray-900">Akun per komponen gaji</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($komponen as $k)
                        <label class="text-sm"><span class="block text-gray-700">{{ $k->nama }}
                            <span class="text-xs text-gray-400">({{ $k->jenis }}{{ $k->aktif ? '' : ', nonaktif' }})</span></span>
                            <select name="komponen[{{ $k->kode }}]" @disabled(! $boleh) class="w-full rounded border-gray-300 text-sm">
                                <option value="">— pilih akun —</option>
                                @foreach ($coa as $c)
                                    <option value="{{ $c->kode_coa }}" @selected($k->kode_coa === $c->kode_coa)>{{ $c->kode_coa }} — {{ $c->nama_coa }}</option>
                                @endforeach
                            </select></label>
                    @endforeach
                </div>
            </div>
            @if ($boleh)<div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan akun</button></div>@endif
        </form>
    </div>
@endsection
