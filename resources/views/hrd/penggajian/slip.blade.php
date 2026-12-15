@extends('layouts.app')

@section('title', 'Slip '.$s->karyawan->nama)

@section('content')
    @php
        $program = \App\Models\Hrd\AturanBpjs::PROGRAM;
        $pph = $r['pph'] ?? [];
        $draf = $paket->draf();
        $tambahan = $isian['tambahan'] ?? [];
        $timpaCicilan = $isian['cicilan'] ?? [];
        $persen = fn ($p) => str_replace('.', ',', \App\Services\Hrd\Bpjs::persen($p)).'%';
    @endphp
    <div class="mx-auto max-w-4xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <a href="{{ route('hrd.penggajian.show', $paket->id) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Gaji {{ $paket->namaPeriode() }}</a>
            <div class="flex gap-2 text-sm">
                <a href="{{ route('hrd.penggajian.cetak', [$paket->id, 'slip' => $s->id]) }}" target="_blank" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Cetak slip</a>
                <a href="{{ route('hrd.penggajian.cetak', [$paket->id, 'slip' => $s->id, 'pdf' => 1]) }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">PDF</a>
            </div>
        </div>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-4 py-3">
                <h2 class="font-semibold text-gray-900">{{ $s->karyawan->nama }} <span class="text-sm font-normal text-gray-500">· {{ $paket->namaPeriode() }}</span></h2>
                <p class="text-xs text-gray-500">{{ $s->bagian?->nama_bagian ?? 'tanpa bagian' }} · PTKP {{ $s->status_ptkp ?? '—' }}{{ $s->masa_terakhir ? ' · masa pajak terakhir' : '' }}</p>
            </div>
            @if (! empty($r['peringatan']))
                <ul class="mx-4 mt-3 list-disc rounded bg-amber-50 py-2 pl-8 pr-3 text-sm text-amber-800">
                    @foreach ($r['peringatan'] as $p)<li>{{ $p }}</li>@endforeach
                </ul>
            @endif

            <table class="mt-2 min-w-full text-sm">
                <tbody class="divide-y divide-gray-50">
                    @foreach ($r['komponen'] ?? [] as $c)
                        <tr>
                            <td class="px-4 py-1.5">{{ $c['nama'] }} @if ($c['sifat'] === 'tidak_tetap')<span class="text-xs text-gray-500">(isian bulan ini)</span>@endif</td>
                            <td class="px-4 py-1.5 text-right tabular-nums {{ $c['jenis'] === 'potongan' ? 'text-rose-700' : '' }}">{{ $c['jenis'] === 'potongan' ? '−' : '' }} @rp($c['nominal'])</td>
                        </tr>
                    @endforeach
                    @foreach ($r['bpjs']['program'] ?? [] as $p => $b)
                        @if ($b['pegawai'] > 0)
                            <tr><td class="px-4 py-1.5">Iuran {{ $program[$p] ?? $p }} ({{ $persen($b['tarif_pegawai']) }})</td><td class="px-4 py-1.5 text-right tabular-nums text-rose-700">− @rp($b['pegawai'])</td></tr>
                        @endif
                    @endforeach
                    <tr>
                        <td class="px-4 py-1.5">PPh 21
                            <span class="text-xs text-gray-500">
                                @if (isset($pph['akhir'])) masa terakhir: PPh setahun @rp($pph['akhir']['pph_setahun']) − sudah dipotong @rp($pph['akhir']['pph_sebelumnya'])
                                @elseif (isset($pph['tarif'])) bruto @rp($pph['bruto']) × TER {{ $pph['kategori'] }} {{ str_replace('.', ',', $pph['tarif']) }}% @endif
                            </span></td>
                        <td class="px-4 py-1.5 text-right tabular-nums {{ ($pph['pph'] ?? 0) < 0 ? 'text-green-700' : 'text-rose-700' }}">{{ ($pph['pph'] ?? 0) < 0 ? '+ ' : '− ' }}@rp(abs($pph['pph'] ?? 0))</td>
                    </tr>
                    @foreach ($r['cicilan'] ?? [] as $c)
                        @if ($c['nominal'] > 0)
                            <tr><td class="px-4 py-1.5">Cicilan pinjaman {{ $c['nomor'] }}</td><td class="px-4 py-1.5 text-right tabular-nums text-rose-700">− @rp($c['nominal'])</td></tr>
                        @endif
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 font-semibold">
                    <tr><td class="px-4 py-2">Gaji bersih</td><td class="px-4 py-2 text-right tabular-nums {{ ($r['bersih'] ?? 0) < 0 ? 'text-red-700' : '' }}">@rp($r['bersih'] ?? 0)</td></tr>
                </tfoot>
            </table>
            <p class="px-4 py-3 text-xs text-gray-500">
                Ditanggung yayasan di luar gaji bersih: iuran BPJS @rp($r['bpjs']['beban_yayasan'] ?? 0)
                (premi Kesehatan, JKK, JKM @rp($r['bpjs']['premi_bruto'] ?? 0) ikut bruto PPh 21).
            </p>
            @if (isset($pph['akhir']))
                @php $a = $pph['akhir']; @endphp
                <details class="border-t border-gray-100 px-4 py-3 text-sm">
                    <summary class="cursor-pointer text-gray-700">Hitungan masa pajak terakhir</summary>
                    <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-gray-700">
                        <dt>Bruto setahun ({{ $a['jumlah_bulan'] }} bulan)</dt><dd class="text-right tabular-nums">@rp($a['bruto_setahun'])</dd>
                        <dt>− Biaya jabatan</dt><dd class="text-right tabular-nums">@rp($a['biaya_jabatan'])</dd>
                        <dt>− Iuran JHT &amp; JP pegawai</dt><dd class="text-right tabular-nums">@rp($a['iuran_pensiun'])</dd>
                        <dt>Neto</dt><dd class="text-right tabular-nums">@rp($a['neto'])</dd>
                        <dt>− PTKP</dt><dd class="text-right tabular-nums">@rp($a['ptkp'])</dd>
                        <dt>PKP</dt><dd class="text-right tabular-nums">@rp($a['pkp'])</dd>
                        <dt>PPh setahun (Pasal 17)</dt><dd class="text-right tabular-nums">@rp($a['pph_setahun'])</dd>
                        <dt>− Sudah dipotong Jan–bulan lalu</dt><dd class="text-right tabular-nums">@rp($a['pph_sebelumnya'])</dd>
                    </dl>
                </details>
            @endif
        </div>

        @if ($draf)
            <form method="POST" action="{{ route('hrd.penggajian.slip.simpan', [$paket->id, $s->id]) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                @csrf @method('PUT')
                <h3 class="font-semibold text-gray-900">Isian bulan ini</h3>
                @if ($tidakTetap->isEmpty())
                    <p class="text-sm text-gray-500">Belum ada komponen tidak tetap. Tambahkan di Komponen Gaji (sifat "tidak tetap"), mis. lembur.</p>
                @else
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($tidakTetap as $c)
                            <label class="text-sm"><span class="block text-gray-700">{{ $c->nama }} <span class="text-xs text-gray-500">({{ $c->jenis }})</span></span>
                                <x-input-rupiah name="gaji[tambahan][{{ $c->kode }}]" :value="$tambahan[$c->kode] ?? null" placeholder="0" /></label>
                        @endforeach
                    </div>
                @endif
                @if (! empty($r['cicilan']))
                    <div>
                        <h4 class="text-sm font-medium text-gray-900">Cicilan pinjaman</h4>
                        <p class="text-xs text-gray-500">Kosong = otomatis (termin jatuh tempo s.d. akhir bulan yang belum dibayar). Isi 0 untuk menunda.</p>
                        <div class="mt-2 grid gap-3 sm:grid-cols-2">
                            @foreach ($r['cicilan'] as $c)
                                <label class="text-sm"><span class="block text-gray-700">{{ $c['nomor'] }} <span class="text-xs text-gray-500">sisa Rp {{ number_format($c['sisa'], 0, ',', '.') }} · otomatis Rp {{ number_format($c['otomatis'], 0, ',', '.') }}</span></span>
                                    <x-input-rupiah name="gaji[cicilan][{{ $c['id'] }}]" :value="array_key_exists($c['id'], $timpaCicilan) ? (string) $timpaCicilan[$c['id']] : null" placeholder="otomatis" /></label>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="flex items-center justify-between">
                    <button type="submit" form="keluarkan" class="text-sm text-red-700 hover:underline">Keluarkan dari paket</button>
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan &amp; hitung ulang</button>
                </div>
            </form>
            <form id="keluarkan" method="POST" action="{{ route('hrd.penggajian.slip.keluarkan', [$paket->id, $s->id]) }}" data-confirm="Keluarkan {{ $s->karyawan->nama }} dari paket gaji ini?">
                @csrf @method('DELETE')
            </form>
        @endif
    </div>
@endsection
