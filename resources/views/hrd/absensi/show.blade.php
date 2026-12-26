@extends('layouts.app')

@section('title', 'Absensi '.$k->nama)

@section('content')
    @php
        $ubah = \App\Support\Akses::boleh('hrd-absensi', 'ubah') && ! $kunci && ! $sendiri;
        $status = \App\Services\Hrd\Absensi::STATUS;
        $warna = ['alpa' => 'bg-red-100 text-red-700', 'hadir' => 'bg-emerald-100 text-emerald-700', 'libur' => 'bg-gray-100 text-gray-600', 'belum' => 'bg-gray-100 text-gray-600'];
        $besok = now()->addDay()->toDateString();
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <a href="{{ route('hrd.absensi.index', ['bulan' => $bulan]) }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Rekap {{ $namaBulan }}</a>
            <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
                <input type="month" name="bulan" value="{{ $bulan }}" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm" aria-label="Bulan absensi">
                <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Tampilkan</button>
            </form>
        </div>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if ($sendiri)<div class="rounded bg-blue-50 px-3 py-2 text-sm text-blue-800">Ini absensi Anda sendiri, jadi koreksinya harus dilakukan petugas lain.</div>@endif
        @if ($kunci)<div class="rounded bg-blue-50 px-3 py-2 text-sm text-blue-800">{{ $namaBulan }} sudah dikunci, jadi tidak bisa dikoreksi.</div>@endif

        @if (! $r)
            <p class="rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-500 shadow-sm">Tidak ada rekap untuk bulan ini.</p>
        @else
            <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ $k->nama }}</h2>
                <p class="text-gray-600">{{ $k->bagian?->nama_bagian ?? 'tanpa bagian' }} · {{ $r['jumlah']['hadir'] }} hadir dari {{ $r['jumlah']['hari_kerja'] }} hari kerja · telat {{ $r['jumlah']['telat_menit'] }} menit</p>
                @if ($r['pelanggaran'])<p class="mt-1 text-gray-700">Kena aturan potongan: {{ collect($r['pelanggaran'])->map(fn ($x) => $x['label'].' '.$x['kali'].'×')->implode(', ') }}.</p>@endif
            </div>
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Tanggal</th><th class="px-4 py-2">Status</th><th class="px-4 py-2">Jadwal</th><th class="px-4 py-2">Masuk</th><th class="px-4 py-2">Pulang</th><th class="px-4 py-2">Catatan</th>@if ($ubah)<th class="px-4 py-2"></th>@endif</tr></thead>
                    @foreach ($r['hari'] as $tgl => $h)
                        @php $t = \Illuminate\Support\Carbon::parse($tgl); $ini = old('tanggal') === $tgl; @endphp
                        <tbody x-data="{ buka: @js($ini) }" class="border-t border-gray-50">
                            <tr class="{{ $h['kerja'] ? '' : 'text-gray-500' }}">
                                <td class="whitespace-nowrap px-4 py-2">{{ \App\Models\Hrd\PolaKerja::HARI[$t->isoWeekday()] }}, {{ $t->format('d/m') }}</td>
                                <td class="px-4 py-2"><span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs {{ $warna[$h['status']] ?? 'bg-sky-100 text-sky-700' }}">{{ $status[$h['status']] }}</span></td>
                                <td class="whitespace-nowrap px-4 py-2 tabular-nums text-gray-600">{{ $h['jadwal'] ? implode('–', $h['jadwal']) : '—' }}</td>
                                <td class="px-4 py-2 tabular-nums">{{ $h['masuk'] ?? '—' }}@if ($h['telat'])<span class="block whitespace-nowrap text-xs text-red-700">telat {{ $h['telat'] }} menit</span>@endif</td>
                                <td class="px-4 py-2 tabular-nums">{{ $h['pulang'] ?? '—' }}@if ($h['pulang_cepat'])<span class="block whitespace-nowrap text-xs text-red-700">{{ $h['pulang_cepat'] }} menit lebih awal</span>@endif</td>
                                <td class="px-4 py-2 text-xs text-gray-600">@if ($h['koreksi'])<b>Dikoreksi:</b> @endif{{ $h['ket'] }}@if ($h['kurang'])<span class="block text-amber-700">Tap tidak lengkap</span>@endif</td>
                                @if ($ubah)
                                    <td class="whitespace-nowrap px-4 py-2 text-right">
                                        @if ($tgl < $besok)<button type="button" @click="buka = ! buka" class="text-brand hover:underline">Koreksi</button>@endif
                                        @if ($h['koreksi'])<form method="POST" action="{{ route('hrd.absensi.koreksi.hapus', $h['koreksi']) }}" class="inline" data-confirm="Hapus koreksi {{ $t->format('d/m/Y') }} dan kembali mengikuti mesin?">@csrf @method('DELETE')<button class="ml-2 text-red-600 hover:underline">Hapus</button></form>@endif
                                    </td>
                                @endif
                            </tr>
                            @if ($ubah && $tgl < $besok)
                                <tr x-show="buka" x-cloak><td colspan="7" class="bg-gray-50 px-4 py-3">
                                    <form method="POST" action="{{ route('hrd.absensi.koreksi', $k->kode) }}" class="flex flex-wrap items-end gap-3" x-data="{ status: @js($ini ? old('status') : 'hadir') }" data-no-confirm>
                                        @csrf <input type="hidden" name="tanggal" value="{{ $tgl }}">
                                        <label class="text-sm"><span class="mb-1 block text-gray-700">Status</span>
                                            <select name="status" x-model="status" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">@foreach (\App\Services\Hrd\Absensi::STATUS_KOREKSI as $s)<option value="{{ $s }}">{{ $status[$s] }}</option>@endforeach</select></label>
                                        <label x-show="status === 'hadir'" class="text-sm"><span class="mb-1 block text-gray-700">Masuk</span><input type="time" name="masuk" value="{{ $ini ? old('masuk') : $h['masuk'] }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                                        <label x-show="status === 'hadir'" class="text-sm"><span class="mb-1 block text-gray-700">Pulang</span><input type="time" name="pulang" value="{{ $ini ? old('pulang') : $h['pulang'] }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                                        <label class="min-w-48 flex-1 text-sm"><span class="mb-1 block text-gray-700">Alasan <span class="text-red-500">*</span></span><input name="alasan" required maxlength="500" value="{{ $ini ? old('alasan') : '' }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                                        <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
                                        <p x-show="status === 'hadir'" class="w-full text-xs text-gray-500">Jam masuk yang dikosongkan tidak dinilai telat.</p>
                                    </form>
                                </td></tr>
                            @endif
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    </div>
@endsection
