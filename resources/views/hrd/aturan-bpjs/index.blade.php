@extends('layouts.app')

@section('title', 'Aturan BPJS')

@section('content')
    @php
        $persen = fn ($p) => str_replace('.', ',', \App\Services\Hrd\Bpjs::persen($p)).'%';
        $program = \App\Models\Hrd\AturanBpjs::PROGRAM;
        $boleh = \App\Support\Akses::boleh('hrd-aturan-pajak', 'buat');
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <p class="text-sm text-gray-600">
            Tarif iuran dan batas atas upah tiap program BPJS. Isinya peraturan publik — tidak memuat data gaji. Tiap program
            punya riwayatnya sendiri: perubahan (mis. batas upah JP yang naik tiap Maret) = baris baru dengan tanggal berlaku.
        </p>

        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Berlaku hari ini</h2>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Program</th><th class="px-4 py-2 text-right">Yayasan</th><th class="px-4 py-2 text-right">Pegawai</th><th class="px-4 py-2 text-right">Batas atas upah</th><th class="px-4 py-2">Sejak</th><th class="px-4 py-2">PPh 21</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach ($program as $p => $nama)
                        @php $a = $berlaku[$p] ?? null; @endphp
                        <tr>
                            <td class="px-4 py-2 font-medium text-gray-900">{{ $nama }}</td>
                            @if ($a)
                                <td class="px-4 py-2 text-right tabular-nums">{{ $persen($a->tarif_yayasan) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ $persen($a->tarif_pegawai) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">@if ($a->batas_upah !== null)@rp($a->batas_upah)@else<span class="text-gray-400">tanpa batas</span>@endif</td>
                                <td class="px-4 py-2 text-gray-600">{{ $a->berlaku_mulai->format('d/m/Y') }}</td>
                            @else
                                <td colspan="4" class="px-4 py-2 text-amber-700">Belum ada aturan yang berlaku.</td>
                            @endif
                            <td class="px-4 py-2 text-xs text-gray-500">
                                @if (in_array($p, \App\Models\Hrd\AturanBpjs::MENAMBAH_BRUTO, true)) bagian yayasan menambah bruto
                                @else bagian pegawai mengurangi neto; bagian yayasan bukan objek @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($boleh)
            <form method="POST" action="{{ route('hrd.aturan_bpjs.store') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
                  data-confirm="Simpan aturan BPJS ini? Iuran sejak tanggal berlakunya akan memakai angka ini.">
                @csrf
                <h3 class="font-semibold text-gray-900">Tambah / ubah aturan</h3>
                <p class="text-xs text-gray-500">Program + tanggal yang sama dengan baris yang sudah ada = baris itu ditimpa. Batas upah kosong = tanpa batas.</p>
                <div class="grid gap-3 sm:grid-cols-3">
                    <x-field name="program" label="Program" :options="$program" required />
                    <x-field name="berlaku_mulai" label="Berlaku mulai" type="date" required />
                    <x-field name="batas_upah" label="Batas atas upah (rupiah)" inputmode="numeric" />
                    <x-field name="tarif_yayasan" label="Tarif yayasan (%)" required placeholder="mis. 3.7" />
                    <x-field name="tarif_pegawai" label="Tarif pegawai (%)" required placeholder="mis. 2" :value="'0'" />
                    <x-field name="keterangan" label="Keterangan / dasar" />
                </div>
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan aturan</button></div>
            </form>
        @endif

        <details class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <summary class="cursor-pointer font-semibold text-gray-900">Riwayat aturan</summary>
            @foreach ($riwayat as $p => $baris)
                <div class="mt-3">
                    <div class="text-sm font-medium text-gray-900">{{ $program[$p] ?? $p }}</div>
                    <ul class="mt-1 space-y-0.5 pl-4 text-sm text-gray-700">
                        @foreach ($baris as $a)
                            <li>sejak {{ $a->berlaku_mulai->format('d/m/Y') }}: yayasan {{ $persen($a->tarif_yayasan) }}, pegawai {{ $persen($a->tarif_pegawai) }},
                                batas {{ $a->batas_upah !== null ? 'Rp '.number_format($a->batas_upah, 0, ',', '.') : 'tanpa batas' }}
                                <span class="text-xs text-gray-500">{{ $a->keterangan ? '· '.$a->keterangan : '' }}{{ $a->pengubah ? ' · diubah '.$a->pengubah->nama : '' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </details>
    </div>
@endsection
