@extends('layouts.app')

@section('title', 'Aturan Pajak PPh 21')

@section('content')
    @php
        $persen = fn ($p) => str_replace('.', ',', (string) $p).'%';
        $batasTeks = fn ($b) => $b === null ? 'tanpa batas' : 'Rp '.number_format((int) $b, 0, ',', '.');
        $judul = \App\Http\Controllers\Hrd\AturanPajakController::TABEL;
        $hariIni = \App\Models\Hrd\AturanPph21::pada(now());
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <p class="text-sm text-gray-600">
            Aturan yang dipakai mesin hitung PPh 21. Isinya peraturan publik — tidak memuat data gaji. Mengubah aturan berarti
            membuat <b>versi baru dengan tanggal berlaku</b>; versi lama tetap dipakai untuk masa pajak sebelumnya.
        </p>

        @if (! $aturan)
            <p class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Belum ada aturan PPh 21.</p>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3">
                <form method="GET" class="flex items-center gap-2 text-sm" data-no-confirm>
                    <label>Versi
                        <select name="id" class="ml-1 rounded border-gray-300 text-sm" onchange="this.form.submit()">
                            @foreach ($semua as $v)
                                <option value="{{ $v->id }}" @selected($v->id === $aturan->id)>berlaku mulai {{ $v->berlaku_mulai->format('d/m/Y') }}{{ $hariIni?->id === $v->id ? ' (berlaku hari ini)' : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                </form>
                @if (\App\Support\Akses::boleh('hrd-aturan-pajak', 'buat'))
                    <a href="{{ route('hrd.aturan_pajak.create', ['dari' => $aturan->id]) }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Versi baru dari aturan ini</a>
                @endif
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-semibold text-gray-900">Berlaku mulai {{ $aturan->berlaku_mulai->format('d/m/Y') }}
                    @if ($hariIni?->id === $aturan->id)<span class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">berlaku hari ini</span>@endif
                </h2>
                @if ($aturan->dasar_hukum)<p class="mt-1 text-sm text-gray-600">Dasar: {{ $aturan->dasar_hukum }}</p>@endif
                @if ($aturan->keterangan)<p class="mt-1 text-sm text-gray-500">{{ $aturan->keterangan }}</p>@endif
                <p class="mt-1 text-xs text-gray-400">Terakhir diubah {{ $aturan->updated_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}{{ $aturan->pengubah ? ' oleh '.$aturan->pengubah->nama : ' (isian awal sistem)' }}</p>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                    <div class="rounded-lg bg-gray-50 p-3"><dt class="text-xs text-gray-500">PTKP wajib pajak sendiri</dt><dd class="font-semibold tabular-nums">@rp($aturan->ptkp_dasar) / tahun</dd></div>
                    <div class="rounded-lg bg-gray-50 p-3"><dt class="text-xs text-gray-500">Tambahan kawin</dt><dd class="font-semibold tabular-nums">@rp($aturan->ptkp_kawin)</dd></div>
                    <div class="rounded-lg bg-gray-50 p-3"><dt class="text-xs text-gray-500">Tambahan per tanggungan</dt><dd class="font-semibold tabular-nums">@rp($aturan->ptkp_tanggungan) <span class="font-normal text-gray-500">(maks. {{ $aturan->maks_tanggungan }} orang)</span></dd></div>
                    <div class="rounded-lg bg-gray-50 p-3 sm:col-span-3"><dt class="text-xs text-gray-500">Biaya jabatan</dt><dd class="font-semibold">{{ $persen($aturan->biaya_jabatan_persen + 0) }} dari bruto, maks. @rp($aturan->biaya_jabatan_maks_bulan) per bulan bekerja <span class="font-normal text-gray-500">(setahun penuh = @rp($aturan->biaya_jabatan_maks_bulan * 12))</span></dd></div>
                </dl>

                <h3 class="mt-5 font-semibold text-gray-900">Tarif Pasal 17 (masa pajak terakhir)</h3>
                <table class="mt-2 min-w-full text-sm">
                    <thead class="text-left text-xs text-gray-500"><tr><th class="py-1">Penghasilan kena pajak setahun sampai dengan</th><th class="py-1 text-right">Tarif</th></tr></thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach ($aturan->lapisan_pasal17 as [$b, $t])
                            <tr><td class="py-1 tabular-nums">{{ $batasTeks($b) }}</td><td class="py-1 text-right tabular-nums">{{ $persen($t) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>

                <h3 class="mt-5 font-semibold text-gray-900">Kategori TER menurut status PTKP</h3>
                <p class="mt-1 text-sm text-gray-600">
                    <b>A</b>: TK/0, TK/1, K/0 · <b>B</b>: TK/2, TK/3, K/1, K/2 · <b>C</b>: K/3 <span class="text-gray-400">(PP 58/2023 Pasal 2 ayat 4 — status pada awal tahun pajak)</span>
                </p>

                <div class="mt-4 grid gap-4 lg:grid-cols-3">
                    @foreach (['A', 'B', 'C'] as $kat)
                        <details class="rounded-lg border border-gray-200" @if ($loop->first) open @endif>
                            <summary class="cursor-pointer px-3 py-2 text-sm font-semibold text-gray-900">{{ $judul[$kat] }} ({{ count($aturan->ter[$kat] ?? []) }} baris)</summary>
                            <table class="min-w-full text-xs">
                                <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-3 py-1">Bruto sebulan s.d.</th><th class="px-3 py-1 text-right">Tarif</th></tr></thead>
                                <tbody class="divide-y divide-gray-50">
                                    @foreach ($aturan->ter[$kat] ?? [] as [$b, $t])
                                        <tr><td class="px-3 py-0.5 tabular-nums">{{ $batasTeks($b) }}</td><td class="px-3 py-0.5 text-right tabular-nums">{{ $persen($t) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </details>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-gray-500">TER harian (pegawai tidak tetap):
                    @foreach ($aturan->ter['harian'] ?? [] as [$b, $t]) s.d. {{ $batasTeks($b) }} → {{ $persen($t) }}{{ $loop->last ? '' : ';' }} @endforeach
                </p>
            </div>
        @endif
    </div>
@endsection
