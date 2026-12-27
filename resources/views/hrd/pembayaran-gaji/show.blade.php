@extends('layouts.app')

@section('title', 'Bayar Gaji '.$paket->namaPeriode())

@section('content')
    <div class="space-y-4">
        <a href="{{ route('hrd.penggajian.show', $paket->id) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Gaji {{ $paket->namaPeriode() }}</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <div>
            <h2 class="text-lg font-semibold text-gray-900">Pembayaran Gaji {{ $paket->namaPeriode() }}
                <span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-700">{{ \App\Models\Hrd\PaketGaji::STATUS[$paket->status] }}</span></h2>
            <p class="text-sm text-gray-500">Keuangan yang menentukan siapa didahulukan dan berapa yang dibayar. HRD membukakan datanya di sini.</p>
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
                                <p><b>Gelombang {{ $g->gelombang }}</b> · {{ \App\Models\Hrd\PembayaranGaji::METODE[$g->metode] }} · {{ $g->jumlah_orang }} orang @if ($g->status !== 'diminta')· <span class="font-semibold">@rp($g->total)</span>@endif
                                    <span class="ml-1 rounded-full px-2 py-0.5 text-xs {{ $g->status === 'dibayar' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' }}">{{ \App\Models\Hrd\PembayaranGaji::STATUS[$g->status] }}</span></p>
                                <p class="text-xs text-gray-500">
                                    @if ($g->status === 'dibayar') Dibayar {{ $g->tanggal_bayar?->format('d/m/Y') }} dari {{ $g->rekening?->nama_rekening ?? $g->kode_coa_bank }}
                                    @elseif ($g->status === 'diminta') Dipilih {{ $g->pemilih?->nama ?? '—' }} {{ $g->created_at?->format('d/m/Y H:i') }}, menunggu berkas dari HRD
                                    @else {{ $g->dipilih_oleh ? 'Dipilih '.($g->pemilih?->nama ?? '—') : 'Disiapkan '.($g->penyiap?->nama ?? '—') }} {{ $g->disiapkan_pada?->format('d/m/Y H:i') }}, menunggu dicatat keuangan
                                    @endif
                                </p>
                                @if ($g->status === 'diminta')
                                    <ul class="mt-2 space-y-0.5 text-gray-700">
                                        @foreach ($g->orang as $o)
                                            <li>{{ $posisi[$o->id_slip]['nama'] ?? '—' }} · {{ $o->persen }}% · <b class="tabular-nums">@rp($permintaan[$g->id][$o->id_slip] ?? 0)</b>
                                                @if ($g->metode === 'transfer' && ! ($posisi[$o->id_slip]['rekening'] ?? false))<span class="text-xs text-amber-700">rekening belum lengkap</span>@endif</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($g->status === 'diminta')
                                    <form method="POST" action="{{ route('hrd.penggajian.bayar.penuhi', [$paket->id, $g->id]) }}" data-confirm="Siapkan gelombang {{ $g->gelombang }}? Keuangan akan melihat totalnya dan bisa mencatat pembayarannya.">
                                        @csrf <button class="rounded-lg bg-brand px-3 py-1.5 font-semibold text-white hover:bg-brand-dark">Siapkan</button>
                                    </form>
                                @elseif ($g->metode === 'tunai')
                                    <a href="{{ route('hrd.penggajian.bayar.tanda_terima', [$paket->id, $g->id]) }}" target="_blank" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Cetak tanda terima</a>
                                @elseif ($g->cara === 'berkas')
                                    <a href="{{ route('hrd.penggajian.bayar.berkas', [$paket->id, $g->id]) }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Unduh berkas transfer (CSV)</a>
                                @endif
                                @if ($g->status !== 'dibayar')
                                    <form method="POST" action="{{ route('hrd.penggajian.bayar.tarik', [$paket->id, $g->id]) }}" data-confirm="Tarik gelombang {{ $g->gelombang }}? Karyawannya kembali belum dipilih, dan keuangan memilih ulang.">
                                        @csrf <button class="rounded-lg border border-red-300 px-3 py-1.5 text-red-700 hover:bg-red-50">{{ $g->status === 'diminta' ? 'Tolak' : 'Tarik pembayaran' }}</button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (! $cara)
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Cara bayar gaji belum dipilih. <a href="{{ route('hrd.pembayaran_gaji.index') }}" class="font-semibold underline">Pilih dulu</a>, baru keuangan bisa membayar.</div>
        @elseif ($cara === 'rincian' && ($paket->daftar_bayar !== null || $r['sisa'] > $r['disiapkan']))
            <div class="space-y-3 rounded-xl border bg-white p-4 text-sm shadow-sm {{ $paket->daftar_bayar === null || $basi ? 'border-amber-300' : 'border-gray-200' }}">
                <h3 class="font-semibold text-gray-900">Daftar gaji untuk keuangan</h3>
                @if ($paket->daftar_bayar === null)
                    <p class="text-gray-600">Keuangan belum bisa memilih siapa yang dibayar sebelum daftar ini diserahkan. Isinya nama, bagian, rekening, dan gaji bersih semua karyawan di tabel bawah.</p>
                @else
                    <p class="text-gray-600">Diserahkan {{ $paket->penyerah?->nama ?? '—' }} {{ $paket->diserahkan_pada?->format('d/m/Y H:i') }}. Daftar ini terhapus sendiri setelah semua gaji lunas.</p>
                    @if ($basi)<p class="rounded bg-amber-50 px-3 py-2 text-amber-800">Data berubah sejak daftar diserahkan, misalnya rekening yang baru dilengkapi. Tekan Perbarui daftar supaya keuangan memakai data terbaru.</p>@endif
                @endif
                @if ($n = $posisi->where('sisa', '>', 0)->where('rekening', false)->count())<p class="text-xs text-amber-700">{{ $n }} orang rekeningnya belum lengkap, jadi hanya bisa dibayar tunai.</p>@endif
                <div class="flex flex-wrap gap-2">
                    @if ($paket->daftar_bayar === null || $basi)
                        <form method="POST" action="{{ route('hrd.penggajian.bayar.serahkan', $paket->id) }}" data-confirm="Serahkan daftar gaji {{ $paket->namaPeriode() }}? Nama, rekening, dan gaji bersih semua karyawan di paket ini akan TERBUKA bagi keuangan.">
                            @csrf <button class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">{{ $paket->daftar_bayar === null ? 'Serahkan ke keuangan' : 'Perbarui daftar' }}</button>
                        </form>
                    @endif
                    @if ($paket->daftar_bayar !== null)
                        <form method="POST" action="{{ route('hrd.penggajian.bayar.tarik_daftar', $paket->id) }}" data-confirm="Tarik daftar gaji ini? Keuangan tidak bisa memilih karyawan lagi sampai diserahkan ulang. Gelombang yang sudah dibuat tetap ada.">
                            @csrf <button class="rounded-lg border border-red-300 px-4 py-2 text-red-700 hover:bg-red-50">Tarik daftar</button>
                        </form>
                    @endif
                </div>
            </div>
        @elseif ($cara === 'berkas' && $permintaan->isEmpty() && $r['sisa'] > $r['disiapkan'])
            <p class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 shadow-sm">Menunggu keuangan memilih siapa yang dibayar. Pilihannya muncul di sini untuk dibuatkan berkas transfernya.</p>
        @endif

        <div x-data="rowFilter" x-cloak class="space-y-3">
            <x-filter-bar placeholder="Cari nama / bagian…" />
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-3 py-3">Nama</th><th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3 text-right">Gaji bersih</th><th class="px-3 py-3 text-right">Sudah dibayar</th><th class="px-3 py-3 text-right">Sisa</th>
                        </tr>
                        <tr class="bg-white"><x-fcol :col="0" placeholder="Nama / bagian" class="min-w-32" /><x-fcol :col="1" type="select" class="min-w-36" /><x-fcol type="blank" /><x-fcol type="blank" /><x-fcol type="blank" /></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($posisi as $o)
                            <tr data-row class="hover:bg-gray-50">
                                <td class="px-3 py-2">{{ $o['nama'] }}<span class="block text-xs text-gray-500">{{ $o['slip']->bagian?->nama_bagian ?? 'tanpa bagian' }}</span>
                                    @if (! $o['rekening'] && $o['sisa'] > 0)<span class="block text-xs text-amber-700">rekening belum lengkap, hanya bisa tunai</span>@endif</td>
                                <td class="px-3 py-2"><x-status-gaji :status="$o['status']" /></td>
                                <td class="px-3 py-2 text-right tabular-nums">@rp($o['bersih'])</td>
                                <td class="px-3 py-2 text-right tabular-nums">@rp($o['dibayar'])
                                    @if ($o['disiapkan'])<span class="block text-xs text-amber-700">menunggu dicatat @rp($o['disiapkan'])</span>@endif</td>
                                <td class="px-3 py-2 text-right font-semibold tabular-nums">@rp($o['sisa'])</td>
                            </tr>
                        @endforeach
                        <tr data-empty style="display:none"><td colspan="5" class="px-4 py-6 text-center text-gray-400">Tidak ada karyawan yang cocok.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
