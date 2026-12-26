@extends('layouts.app')

@section('title', 'Bayar Gaji '.$paket->namaPeriode())

@section('content')
    @php
        $masihSisa = $posisi->filter(fn ($o) => $o['sisa'] > 0);
        $dataBayar = $masihSisa->map(fn ($o) => ['bersih' => $o['bersih'], 'sisa' => $o['sisa'], 'rekening' => $o['rekening']]);
    @endphp
    <div class="space-y-4">
        <a href="{{ route('hrd.penggajian.show', $paket->id) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Gaji {{ $paket->namaPeriode() }}</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <div>
            <h2 class="text-lg font-semibold text-gray-900">Pembayaran Gaji {{ $paket->namaPeriode() }}
                <span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-700">{{ \App\Models\Hrd\PaketGaji::STATUS[$paket->status] }}</span></h2>
            <p class="text-sm text-gray-500">Gaji boleh dibayar bertahap. Centang yang didahulukan, sisanya menyusul di gelombang berikutnya.</p>
        </div>

        <dl class="grid grid-cols-2 gap-2 text-sm md:grid-cols-5">
            @foreach (['Gaji bersih' => $r['bersih'], 'Sudah dibayar' => $r['dibayar'], 'Sedang disiapkan' => $r['disiapkan'], 'Belum disiapkan' => $r['sisa'] - $r['disiapkan']] as $label => $n)
                <div class="rounded-xl border border-gray-200 bg-white px-3 py-2 shadow-sm"><dt class="text-xs text-gray-500">{{ $label }}</dt><dd class="font-semibold tabular-nums">@rp($n)</dd></div>
            @endforeach
            <div class="col-span-2 rounded-xl border border-gray-200 bg-white px-3 py-2 shadow-sm md:col-span-1"><dt class="text-xs text-gray-500">Karyawan</dt>
                <dd>{{ $r['orang']['lunas'] }} lunas · {{ $r['orang']['sebagian'] }} sebagian · {{ $r['orang']['belum'] }} belum</dd></div>
        </dl>

        @if ($paket->pembayaran->isNotEmpty())
            <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
                <h3 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Gelombang pembayaran</h3>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($paket->pembayaran as $g)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div>
                                <p><b>Gelombang {{ $g->gelombang }}</b> · {{ \App\Models\Hrd\PembayaranGaji::METODE[$g->metode] }} · {{ $g->jumlah_orang }} orang · <span class="font-semibold">@rp($g->total)</span>
                                    <span class="ml-1 rounded-full px-2 py-0.5 text-xs {{ $g->status === 'siap' ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800' }}">{{ \App\Models\Hrd\PembayaranGaji::STATUS[$g->status] }}</span></p>
                                <p class="text-xs text-gray-500">
                                    @if ($g->status === 'dibayar') Dibayar {{ $g->tanggal_bayar?->format('d/m/Y') }} dari {{ $g->rekening?->nama_rekening ?? $g->kode_coa_bank }}
                                    @else Disiapkan {{ $g->penyiap?->nama ?? '—' }} {{ $g->disiapkan_pada?->format('d/m/Y H:i') }}, menunggu dicatat keuangan
                                    @endif
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($g->metode === 'tunai')
                                    <a href="{{ route('hrd.penggajian.bayar.tanda_terima', [$paket->id, $g->id]) }}" target="_blank" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Cetak tanda terima</a>
                                @elseif ($g->cara === 'berkas')
                                    <a href="{{ route('hrd.penggajian.bayar.berkas', [$paket->id, $g->id]) }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Unduh berkas transfer (CSV)</a>
                                @endif
                                @if ($g->status === 'siap')
                                    <form method="POST" action="{{ route('hrd.penggajian.bayar.tarik', [$paket->id, $g->id]) }}" data-confirm="Tarik gelombang {{ $g->gelombang }}? Karyawannya kembali belum disiapkan dan bisa dimasukkan ke gelombang lain.">
                                        @csrf <button class="rounded-lg border border-red-300 px-3 py-1.5 text-red-700 hover:bg-red-50">Tarik pembayaran</button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (! $cara)
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Cara bayar gaji belum dipilih. <a href="{{ route('hrd.pembayaran_gaji.index') }}" class="font-semibold underline">Pilih dulu</a>, baru pembayaran bisa disiapkan.</div>
        @endif

        <div x-data="rowFilter" x-cloak class="space-y-3">
            <div x-data="susunBayar(@js($dataBayar))" class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <x-filter-bar placeholder="Cari nama / bagian…" />
                    @if ($cara && $masihSisa->isNotEmpty())
                        <button type="button" @click="pilihTampak(true)" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm hover:bg-gray-50 md:hidden">Centang semua yang tampil</button>
                    @endif
                </div>

                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-3 py-3">@if ($cara && $masihSisa->isNotEmpty())<input type="checkbox" aria-label="Pilih semua yang tampil" @change="pilihTampak($event.target.checked)" class="rounded border-gray-300">@endif</th>
                                <th class="px-3 py-3">Nama</th><th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3 text-right">Gaji bersih</th><th class="px-3 py-3 text-right">Sudah dibayar</th><th class="px-3 py-3 text-right">Sisa</th>
                                @if ($cara && $masihSisa->isNotEmpty())<th class="px-3 py-3 text-right">Dibayar sekarang</th>@endif
                            </tr>
                            <tr class="bg-white"><x-fcol type="blank" /><x-fcol :col="1" placeholder="Nama / bagian" class="min-w-32" /><x-fcol :col="2" type="select" class="min-w-36" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" />@if ($cara && $masihSisa->isNotEmpty())<x-fcol type="blank" />@endif</tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($posisi as $id => $o)
                                <tr data-row data-slip="{{ $id }}" class="hover:bg-gray-50">
                                    <td class="px-3 py-2">@if ($cara && $o['sisa'] > 0)<input type="checkbox" aria-label="Bayar {{ $o['nama'] }}" x-model="pilih[{{ $id }}]" class="rounded border-gray-300">@endif</td>
                                    <td class="px-3 py-2">{{ $o['nama'] }}<span class="block text-xs text-gray-500">{{ $o['slip']->bagian?->nama_bagian ?? 'tanpa bagian' }}</span>
                                        @if (! $o['rekening'] && $o['sisa'] > 0)<span class="block text-xs text-amber-700">rekening belum lengkap, hanya bisa tunai</span>@endif</td>
                                    <td class="px-3 py-2"><x-status-gaji :status="$o['status']" /></td>
                                    <td class="px-3 py-2 text-right tabular-nums">@rp($o['bersih'])</td>
                                    <td class="px-3 py-2 text-right tabular-nums">@rp($o['dibayar'])
                                        @if ($o['disiapkan'])<span class="block text-xs text-amber-700">disiapkan @rp($o['disiapkan'])</span>@endif</td>
                                    <td class="px-3 py-2 text-right font-semibold tabular-nums">@rp($o['sisa'])</td>
                                    @if ($cara && $masihSisa->isNotEmpty())
                                        <td class="px-3 py-2 text-right">@if ($o['sisa'] > 0)
                                            <input type="text" inputmode="numeric" autocomplete="off" aria-label="Dibayar sekarang untuk {{ $o['nama'] }}" :value="fmtRupiah(nominal[{{ $id }}])" @input="nominal[{{ $id }}] = ketikRupiah($event); pilih[{{ $id }}] = true"
                                                   class="w-36 rounded border px-3 py-1.5 text-right text-sm tabular-nums" :class="salah({{ $id }}) ? 'border-red-500 text-red-700' : 'border-gray-300'">
                                        @endif</td>
                                    @endif
                                </tr>
                            @endforeach
                            <tr data-empty style="display:none"><td colspan="7" class="px-4 py-6 text-center text-gray-400">Tidak ada karyawan yang cocok.</td></tr>
                        </tbody>
                    </table>
                </div>

                @if ($cara && $masihSisa->isNotEmpty())
                    <form method="POST" action="{{ route('hrd.penggajian.bayar.siapkan', $paket->id) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm"
                          data-confirm="{{ $cara === 'rincian' ? 'Siapkan pembayaran ini? Nama, rekening, dan nominal per orang di gelombang ini akan TERBUKA bagi keuangan.' : 'Siapkan pembayaran ini? Keuangan hanya melihat jumlah orang dan total gelombangnya.' }}">
                        @csrf
                        <input type="hidden" name="pilihan" :value="kiriman()">
                        <h3 class="font-semibold text-gray-900">Siapkan gelombang berikutnya</h3>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-gray-600">Isi nominal yang dicentang:</span>
                            <button type="button" @click="isiPersen(null)" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Seluruh sisanya</button>
                            <input type="number" min="1" max="100" x-model="persen" aria-label="Persen dari gaji bersih" class="w-20 rounded border border-gray-300 px-3 py-1.5 text-right">
                            <button type="button" @click="isiPersen(persen)" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">% dari gaji bersih</button>
                            <span class="text-xs text-gray-500">atau ketik sendiri di kolom Dibayar sekarang.</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-4">
                            <span class="text-gray-600">Dibayar lewat:</span>
                            @foreach (\App\Models\Hrd\PembayaranGaji::METODE as $k => $label)
                                <label class="flex items-center gap-2"><input type="radio" name="metode" value="{{ $k }}" x-model="metode"> {{ $label }}</label>
                            @endforeach
                        </div>
                        <p x-show="metode === 'transfer' && tanpaRekening()" class="rounded bg-amber-50 px-3 py-2 text-amber-800"><span x-text="tanpaRekening()"></span> orang yang dicentang rekeningnya belum lengkap. Lengkapi dulu, lepas centangnya, atau bayar tunai.</p>
                        @if ($cara === 'berkas')
                            <p x-show="terpilih().length > 0 && terpilih().length < 3" class="rounded bg-amber-50 px-3 py-2 text-amber-800">Keuangan melihat total gelombang ini. Bila isinya kurang dari 3 orang, gaji per orang mudah ditebak.</p>
                        @endif
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-3">
                            <p><b x-text="terpilih().length"></b> orang · total <b class="tabular-nums">Rp <span x-text="fmtRupiah(total()) || '0'"></span></b>
                                <span class="block text-xs text-gray-500">{{ \App\Models\Hrd\PembayaranGaji::CARA[$cara] }} (<a href="{{ route('hrd.pembayaran_gaji.index') }}" class="text-brand hover:underline">ubah</a>)</span></p>
                            <button :disabled="! bolehKirim()" class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark disabled:opacity-40">Siapkan pembayaran</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection
