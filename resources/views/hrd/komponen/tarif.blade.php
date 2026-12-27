@extends('layouts.app')

@section('title', 'Tarif '.$c->nama)

@section('content')
    @php $masaKerja = $c->cara_hitung === 'masa_kerja'; @endphp
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ route('hrd.komponen.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Komponen Gaji</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('hrd.komponen.tarif.simpan', $c->kode) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
              data-confirm="Simpan tarif {{ $c->nama }}?">
            @csrf
            <div>
                <h2 class="font-semibold text-gray-900">{{ $c->nama }}</h2>
                <p class="mt-1 text-sm text-gray-600">
                    @switch($c->cara_hitung)
                        @case('pendidikan') Memakai pendidikan tertinggi yang <b>diakui</b> di Profil karyawan. @break
                        @case('masa_kerja') Memakai baris dengan batas tahun terbesar yang sudah dicapai, dihitung dari tanggal masuk. @break
                        @case('jabatan') Karyawan yang merangkap beberapa jabatan mendapat jumlah tarif semua jabatannya. @break
                        @default Dikalikan jumlah {{ $c->satuan }} yang diisi tiap bulan. Tarif khusus per orang diatur di Gaji Karyawan.
                    @endswitch
                    Mengosongkan baris yang terisi berarti tarif itu <b>dihentikan</b> sejak tanggal berlaku.
                </p>
            </div>
            <div class="max-w-xs"><x-field name="berlaku_mulai" label="Berlaku mulai" type="date" :value="now()->toDateString()" required /></div>
            <div class="divide-y divide-gray-100 rounded-lg border border-gray-200">
                @foreach ($label as $kunci => $nama)
                    <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                        <span class="text-sm text-gray-800">{{ $nama }}</span>
                        <x-input-rupiah name="gaji[{{ $kunci }}]" :value="$berlaku[$kunci] ?? null" lebar="w-44" placeholder="kosong = tidak ada" />
                    </div>
                @endforeach
                @if ($masaKerja)
                    @for ($i = 0; $i < 5; $i++)
                        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                            <label class="flex items-center gap-2 text-sm text-gray-800">Mulai
                                <input type="number" min="0" max="60" name="tahun_baru[{{ $i }}]" value="{{ old('tahun_baru.'.$i) }}" class="w-20 rounded border-gray-300 text-sm"> tahun</label>
                            <x-input-rupiah name="gaji_baru[{{ $i }}]" lebar="w-44" placeholder="baris baru" />
                        </div>
                    @endfor
                @elseif ($label === [])
                    <p class="px-3 py-4 text-sm text-gray-500">Belum ada jabatan. Tambahkan dulu di HRD › Pengaturan › Jabatan.</p>
                @endif
            </div>
            <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
        </form>

        <details class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <summary class="cursor-pointer font-semibold text-gray-900">Riwayat tarif ({{ $riwayat->count() }} tanggal berlaku)</summary>
            @forelse ($riwayat as $tanggal => $baris)
                <div class="mt-3 text-sm">
                    <div class="font-medium text-gray-900">Berlaku mulai {{ \Illuminate\Support\Carbon::parse($tanggal)->format('d/m/Y') }}
                        <span class="font-normal text-gray-500">· {{ $baris->first()->pembuat?->nama ?? '—' }}</span></div>
                    <ul class="mt-1 space-y-0.5 pl-4 text-gray-700">
                        @foreach ($baris as $r)
                            <li>{{ $namaKunci($r->kunci) }}: @if ($r->nominal === null)<span class="italic text-gray-500">dihentikan</span>@else @rp($r->nominal) @endif</li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <p class="mt-3 text-sm text-gray-400">Belum ada tarif.</p>
            @endforelse
        </details>
    </div>
@endsection
