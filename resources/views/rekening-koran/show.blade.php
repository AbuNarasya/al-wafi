@extends('layouts.app')

@section('title', 'Rekonsiliasi '.($koran->rekening?->nama_rekening ?? ''))

@section('content')
    @php
        $r = $ringkasan;
        $label = \App\Services\Modules\RekeningKoranService::PERLAKUAN;
        $rupiah = fn ($n) => ((float) $n < 0 ? '−' : '').'Rp '.number_format(abs((float) $n), fmod(abs((float) $n), 1) > 0 ? 2 : 0, ',', '.');
        $terbuka = $baris->where('selesai', false);
        $bolehProses = \App\Support\Akses::boleh('rekening-koran', 'buat');
        $bolehBuka = \App\Support\Akses::boleh('rekening-koran', 'hapus');
        $perlu = fn ($x) => ! $x['selesai'] && ($x['jenis'] !== 'cocok' || $x['ragu']);
        $awal = $terbuka->mapWithKeys(fn ($x) => [$x['b']->id => ['saran' => $x['jenis'], 'pilih' => $x['jenis'], 'lawan' => $x['lawan'] ?? '', 'catatan' => '']]);
        $warna = ['cocok' => 'bg-emerald-100 text-emerald-700', 'va_bsi' => 'bg-sky-100 text-sky-700', 'antrean' => 'bg-indigo-100 text-indigo-700', 'belum_jelas' => 'bg-amber-100 text-amber-700',
            'pindah_buku' => 'bg-violet-100 text-violet-700', 'doku' => 'bg-gray-200 text-gray-600', 'lewati' => 'bg-gray-100 text-gray-500', 'nanti' => 'bg-red-100 text-red-700'];
        $cip = ['cocok' => 'Sudah tercatat', 'va_bsi' => 'VA BSI', 'antrean' => 'Ada bukti', 'belum_jelas' => 'Belum jelas', 'pindah_buku' => 'Pindah buku', 'doku' => 'DOKU', 'lewati' => 'Dilewati', 'nanti' => 'Belum tercatat'];
    @endphp
    <a href="{{ route('rekening_koran.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

    @if (session('gagalKoran'))
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <b>{{ count(session('gagalKoran')) }} belum diproses:</b>
            <ul class="mt-1 list-disc pl-5">@foreach (session('gagalKoran') as $g)<li>{{ $g }}</li>@endforeach</ul>
        </div>
    @endif
    @unless ($akunSiap)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <b>Akun penampung kas masuk belum teridentifikasi belum dipilih.</b> Pilih dulu di <a class="font-semibold underline" href="{{ route('kas_belum_jelas.index') }}">Kas Masuk Belum Teridentifikasi</a>.
        </div>
    @endunless

    <div class="mb-5 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="text-sm font-semibold text-gray-800">{{ $koran->rekening?->nama_rekening }}</h2>
        <p class="text-xs text-gray-500">{{ $koran->dari->format('d/m/Y') }} – {{ $koran->sampai->format('d/m/Y') }}, {{ $baris->count() }} mutasi, {{ $koran->nama_berkas }}</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div><div class="text-xs text-gray-500">Saldo akhir di bank</div><div class="text-lg font-semibold tabular-nums">{{ $r['bank'] === null ? '—' : $rupiah($r['bank']) }}</div></div>
            <div><div class="text-xs text-gray-500">Saldo di ERP per {{ $koran->sampai->format('d/m/Y') }}</div><div class="text-lg font-semibold tabular-nums">{{ $rupiah($r['erp']) }}</div></div>
            <div><div class="text-xs text-gray-500">Selisih</div><div @class(['text-lg font-semibold tabular-nums', 'text-emerald-700' => (float) $r['selisih'] == 0, 'text-red-700' => (float) $r['selisih'] != 0])>{{ $r['selisih'] === null ? '—' : ((float) $r['selisih'] == 0 ? 'Cocok' : $rupiah($r['selisih'])) }}</div></div>
        </div>
        @if ($r['selisih'] !== null && (float) $r['selisih'] != 0)
            <dl class="mt-4 space-y-1 border-t border-gray-100 pt-3 text-sm text-gray-600">
                <p class="text-xs font-medium text-gray-500">Selisihnya berasal dari:</p>
                @foreach ([['n_masuk', 'masuk', 'uang masuk yang belum tercatat di ERP'], ['n_keluar', 'keluar', 'uang keluar yang belum tercatat di ERP'],
                    ['n_beda', 'beda_tanggal', 'transaksi yang di ERP tertanggal sesudah periode ini'], ['n_erp', 'erp_saja', 'catatan ERP yang tidak ada di rekening koran ini']] as [$n, $v, $t])
                    @if ($r[$n])
                        <div class="flex flex-wrap justify-between gap-2"><dt>{{ $r[$n] }} {{ $t }}</dt><dd class="tabular-nums">{{ $rupiah($r[$v]) }}</dd></div>
                    @endif
                @endforeach
                @if ((float) $r['sisa'] != 0)
                    <div class="flex flex-wrap justify-between gap-2 text-red-700"><dt>Selisih dari sebelum periode ini, misalnya saldo awal</dt><dd class="tabular-nums">{{ $rupiah($r['sisa']) }}</dd></div>
                @endif
            </dl>
        @endif
    </div>

    <form method="POST" action="{{ route('rekening_koran.proses', $koran->id) }}"
          x-data="{ isi: @js((object) $awal->all()), tampil: 'perlu', label: @js($label),
                    get hitung() { const h = {}; Object.values(this.isi).forEach(x => { if (! ['nanti', 'antrean', 'doku'].includes(x.pilih)) h[x.pilih] = (h[x.pilih] || 0) + 1 }); return h },
                    get ringkas() { return Object.entries(this.hitung).map(([k, n]) => n + ' ' + this.label[k]).join(', ') },
                    get kurang() { return Object.values(this.isi).filter(x => (x.pilih === 'pindah_buku' && ! x.lawan) || (x.pilih === 'lewati' && ! x.catatan.trim())).length },
                    get bertanda() { return Object.values(this.isi).some(x => x.pilih === 'doku' && x.saran !== 'doku' || x.saran === 'doku' && x.pilih !== 'doku') } }"
          :data-confirm="'Proses ' + (ringkas || 'perubahan tanda') + '?'">
        @csrf
        <input type="hidden" name="pilihan" :value="JSON.stringify(isi)">

        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            @foreach (['perlu' => 'Perlu diperiksa ('.$baris->filter($perlu)->count().')', 'semua' => "Semua ({$baris->count()})", 'masuk' => 'Uang masuk', 'keluar' => 'Uang keluar', 'selesai' => 'Sudah diproses'] as $k => $t)
                <button type="button" @click="tampil = '{{ $k }}'" :class="tampil === '{{ $k }}' ? 'bg-brand text-white' : 'bg-white text-gray-600 border-gray-300'" class="rounded-full border px-3 py-1">{{ $t }}</button>
            @endforeach
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Deskripsi di rekening koran</th><th class="px-4 py-3 text-right">Masuk</th><th class="px-4 py-3 text-right">Keluar</th>
                        <th class="px-4 py-3">Rekomendasi</th><th class="px-4 py-3">Perlakuan</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($baris as $x)
                        @php $b = $x['b']; $id = $b->id; @endphp
                        <tr @class(['align-top', 'bg-amber-50/60' => $x['ragu'] && ! $x['selesai'], 'bg-gray-50/70 text-gray-500' => $x['selesai']])
                            x-show="tampil === 'semua' || tampil === '{{ $b->arah }}'{{ $perlu($x) ? " || tampil === 'perlu'" : '' }}{{ $x['selesai'] ? " || tampil === 'selesai'" : '' }}">
                            <td class="whitespace-nowrap px-4 py-3">{{ $b->waktu->format('d/m/Y') }}<span class="block text-xs text-gray-400">{{ $b->waktu->format('H:i') }}</span></td>
                            <td class="min-w-[16rem] max-w-sm px-4 py-3"><span class="break-words">{{ $b->keterangan ?: '(tanpa deskripsi)' }}</span><span class="mt-0.5 block font-mono text-xs text-gray-400">{{ $b->ft }}</span></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums text-emerald-700">{{ $b->masuk() ? $rupiah($b->jumlah) : '' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums text-red-700">{{ $b->masuk() ? '' : $rupiah($b->jumlah) }}</td>
                            <td class="min-w-[14rem] max-w-xs px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $warna[$x['jenis']] ?? 'bg-gray-100' }}">{{ $x['jenis'] === 'nanti' && $b->masuk() ? 'Perlu dicek' : ($cip[$x['jenis']] ?? $x['jenis']) }}</span>
                                <span class="mt-1 block text-xs text-gray-600">{{ $x['teks'] }}</span>
                                @if ($x['url'])<a href="{{ $x['url'] }}" target="_blank" class="mt-1 inline-block text-xs font-semibold text-brand hover:underline">{{ $x['teks_url'] }}</a>@endif
                            </td>
                            <td class="min-w-[15rem] px-4 py-3">
                                @if ($x['selesai'])
                                    <span class="text-xs">{{ $b->pemroses?->nama }}, {{ $b->diproses_pada?->format('d/m/Y H:i') }}</span>
                                    @if ($bolehBuka && in_array($b->perlakuan, ['lewati', 'cocok'], true))
                                        <button type="submit" form="buka-{{ $id }}" class="mt-1 block text-xs text-brand hover:underline">Buka lagi</button>
                                    @endif
                                @elseif ($x['terkunci'] && $x['jenis'] === 'doku')
                                    <span class="text-xs text-gray-500">🔒 Dikunci</span>
                                @elseif (! $bolehProses || $x['terkunci'])
                                    <span class="text-xs text-gray-500">{{ $label[$x['jenis']] }}</span>
                                @else
                                    <select x-model="isi[{{ $id }}].pilih" aria-label="Perlakuan {{ $b->ft }}" class="w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm">
                                        @foreach ($x['pilihan'] as $p)<option value="{{ $p }}" @selected($p === $x['jenis'])>{{ $p === 'doku' && $x['jenis'] !== 'doku' ? 'Tandai pencairan DOKU' : $label[$p] }}</option>@endforeach
                                    </select>
                                    @if (in_array('pindah_buku', $x['pilihan'], true))
                                        <select x-show="isi[{{ $id }}].pilih === 'pindah_buku'" x-cloak x-model="isi[{{ $id }}].lawan" aria-label="Rekening lawan" class="mt-1.5 w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm">
                                            <option value="">{{ $b->masuk() ? '— dari rekening —' : '— ke rekening —' }}</option>
                                            @foreach ($opsiRekening as $kode => $nama)<option value="{{ $kode }}">{{ $nama }}</option>@endforeach
                                        </select>
                                    @endif
                                    @if (in_array('lewati', $x['pilihan'], true))
                                        <input x-show="isi[{{ $id }}].pilih === 'lewati'" x-cloak x-model="isi[{{ $id }}].catatan" maxlength="200" placeholder="Alasan dilewati" aria-label="Alasan dilewati" class="mt-1.5 w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm">
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($bolehProses && $terbuka->isNotEmpty())
            <div class="sticky bottom-0 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-5 py-3 text-sm shadow-lg">
                <div>
                    <p class="text-gray-700" x-text="ringkas ? 'Akan diproses: ' + ringkas : 'Tidak ada yang akan dibukukan.'"></p>
                    <p x-show="kurang" x-cloak class="text-xs text-red-600"><span x-text="kurang"></span> baris belum lengkap: pilih rekeningnya atau isi alasannya.</p>
                </div>
                <button :disabled="kurang > 0 || (! ringkas && ! bertanda)" class="rounded-lg bg-brand px-5 py-2 font-semibold text-white hover:bg-brand-dark disabled:opacity-50">Proses</button>
            </div>
        @endif
    </form>

    @if ($bolehBuka)
        @foreach ($baris->where('selesai', true)->whereIn('b.perlakuan', ['lewati', 'cocok']) as $x)
            <form id="buka-{{ $x['b']->id }}" method="POST" action="{{ route('rekening_koran.buka', $x['b']->id) }}" data-confirm="Buka lagi baris {{ $x['b']->ft }}?" class="hidden">@csrf</form>
        @endforeach
    @endif

    @if ($hanyaErp->isNotEmpty())
        <div class="mt-6 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-800">Ada di ERP, tetapi tidak ada di rekening koran ini ({{ $hanyaErp->count() }})</h2>
                <p class="text-xs text-gray-500">Periksa apakah salah rekening, salah nominal, salah tanggal, atau uangnya memang belum masuk.</p>
            </div>
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Nomor</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3 text-right">Masuk</th><th class="px-4 py-3 text-right">Keluar</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($hanyaErp as $k)
                        <tr><td class="whitespace-nowrap px-4 py-2">{{ \Illuminate\Support\Carbon::parse($k['tanggal'])->format('d/m/Y') }}</td><td class="px-4 py-2 font-mono text-xs">{{ $k['nomor'] }}</td>
                            <td class="px-4 py-2">{{ $k['label'] }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">{{ $k['arah'] === 'masuk' ? $rupiah($k['jumlah']) : '' }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">{{ $k['arah'] === 'keluar' ? $rupiah($k['jumlah']) : '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
