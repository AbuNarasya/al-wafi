@extends('layouts.app')

@section('title', 'BPJS '.$k->nama)

@section('content')
    @php
        $program = \App\Models\Hrd\AturanBpjs::PROGRAM;
        $persen = fn ($p) => str_replace('.', ',', $p).'%';
        $ikut = \App\Services\Hrd\Bpjs::ikut($kp);
    @endphp
    <div class="mx-auto max-w-4xl space-y-4">
        <a href="{{ route('hrd.bpjs.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; BPJS Karyawan</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">{{ $k->nama }} <span class="text-sm font-normal text-gray-500">· iuran per {{ $tanggal->format('d/m/Y') }}</span></h2>
            <p class="px-4 pt-3 text-sm text-gray-600">Dasar upah:
                <b class="tabular-nums">@rp($hasil['dasar_upah'])</b>
                {{ $hasil['pengganti'] ? '(dasar upah pengganti)' : '(jumlah komponen gaji bertanda "Dasar BPJS")' }}
            </p>
            @if ($hasil['dasar_upah'] === 0)
                <p class="mx-4 mt-2 rounded bg-amber-50 px-3 py-2 text-xs text-amber-800">Dasar upah nol — tetapkan dulu gaji di Gaji Karyawan, atau isi dasar upah pengganti di bawah.</p>
            @endif
            <table class="mt-2 min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Program</th><th class="px-4 py-2 text-right">Dasar</th><th class="px-4 py-2 text-right">Yayasan</th><th class="px-4 py-2 text-right">Pegawai</th></tr></thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($hasil['program'] as $p => $r)
                        <tr>
                            <td class="px-4 py-2">{{ $program[$p] }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($r['dasar'])@if ($r['batas'] !== null && $r['dasar'] === $r['batas'])<span class="block text-xs text-gray-500">kena batas atas</span>@endif</td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($r['yayasan']) <span class="text-xs text-gray-500">({{ $persen($r['tarif_yayasan']) }})</span></td>
                            <td class="px-4 py-2 text-right tabular-nums text-rose-700">@rp($r['pegawai']) <span class="text-xs text-gray-500">({{ $persen($r['tarif_pegawai']) }})</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-4 text-gray-400">Tidak ikut program apa pun.</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-gray-50 font-semibold">
                    <tr><td colspan="2" class="px-4 py-2">Total</td><td class="px-4 py-2 text-right tabular-nums">@rp($hasil['beban_yayasan'])</td><td class="px-4 py-2 text-right tabular-nums text-rose-700">@rp($hasil['potongan_gaji'])</td></tr>
                </tfoot>
            </table>
            <p class="px-4 py-3 text-xs text-gray-500">
                Untuk PPh 21: premi yang menambah bruto @rp($hasil['premi_bruto']) · iuran pengurang neto @rp($hasil['pengurang_neto'])
                @if ($hasil['tanpa_aturan'])<span class="block text-amber-700">Belum ada aturan berlaku untuk: {{ implode(', ', $hasil['tanpa_aturan']) }}.</span>@endif
            </p>
        </div>

        <form method="POST" action="{{ route('hrd.bpjs.update', $k->kode) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
              data-confirm="Simpan kepesertaan BPJS {{ $k->nama }}?">
            @csrf @method('PUT')
            <h3 class="font-semibold text-gray-900">Kepesertaan</h3>
            @unless ($kp)<p class="text-xs text-gray-500">Belum pernah diatur — dianggap ikut semua program.</p>@endunless
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($program as $p => $nama)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="ikut[]" value="{{ $p }}" @checked($ikut[$p]) class="rounded border-gray-300"> {{ $nama }}</label>
                @endforeach
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <span class="block text-sm font-medium text-gray-700">Dasar upah pengganti</span>
                    <span class="block text-xs text-gray-500">Kosong = dari komponen "Dasar BPJS". Isi bila upah yang dilaporkan ke BPJS berbeda.</span>
                    <x-input-rupiah name="gaji[dasar_upah]" :value="$kp?->dasar_upah" lebar="w-full" placeholder="kosong = otomatis" />
                </div>
                <x-field name="keterangan" label="Keterangan" :value="$kp?->keterangan" />
            </div>
            <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
        </form>
    </div>
@endsection
