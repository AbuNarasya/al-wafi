@extends('layouts.app')

@section('title', 'Persetujuan Gaji '.$paket->namaPeriode())

@section('content')
    @php
        $r = $paket->ringkasan_jurnal;
        $boleh = \App\Support\Akses::boleh('hrd-persetujuan-gaji', 'ubah');
        $sendiri = $paket->diajukan_oleh === auth()->user()->id_pengguna;
        $label = ['pendapatan' => 'Pendapatan (beban gaji)', 'bpjs_yayasan' => 'BPJS bagian yayasan', 'potongan' => 'Potongan komponen',
            'bpjs_pegawai' => 'Iuran BPJS pegawai', 'pph' => 'PPh 21', 'cicilan' => 'Pinjaman & piutang karyawan', 'terhubung' => 'Tagihan anak, daycare, laundry', 'bersih' => 'Gaji bersih (utang gaji)'];
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route('hrd.persetujuan_gaji.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Persetujuan Gaji</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-gray-900">Gaji {{ $paket->namaPeriode() }}
                    <span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-700">{{ \App\Models\Hrd\PaketGaji::STATUS[$paket->status] ?? $paket->status }}</span></h2>
                <p class="text-xs text-gray-500">Diajukan {{ $paket->pengaju?->nama ?? '—' }} {{ $paket->diajukan_pada?->format('d/m/Y H:i') }}
                    @if ($paket->pemutus) · diputus {{ $paket->pemutus->nama }} {{ $paket->diputus_pada?->format('d/m/Y H:i') }}@endif
                    @if ($paket->jurnal) · jurnal <b>{{ $paket->jurnal->referensi }}</b> tanggal {{ \Illuminate\Support\Carbon::parse($paket->jurnal->tanggal)->format('d/m/Y') }}@endif</p>
            </div>
        </div>
        @if ($paket->catatan_keuangan)<div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Catatan keuangan: {{ $paket->catatan_keuangan }}</div>@endif

        @if (! $r)
            <div class="rounded-xl border border-gray-200 bg-white p-6 text-center text-sm text-gray-500">Paket ini sedang di HRD (Draf) — belum ada ringkasan jurnal.</div>
        @else
            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <h3 class="mb-2 font-semibold text-gray-900">Rekap ({{ $r['jumlah_slip'] }} karyawan)</h3>
                    <dl class="grid grid-cols-2 gap-y-1 text-sm">
                        @foreach ($label as $k => $nama)
                            <dt class="text-gray-600">{{ $nama }}</dt><dd class="text-right tabular-nums">@rp($r['total'][$k] ?? 0)</dd>
                        @endforeach
                    </dl>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <h3 class="mb-2 font-semibold text-gray-900">Per akun @if ($lalu)<span class="text-xs font-normal text-gray-500">dibanding {{ $lalu->namaPeriode() }}</span>@endif</h3>
                    <table class="min-w-full text-sm">
                        @foreach ($rekap as $kode => $a)
                            @php $n = $a['debet'] - $a['kredit']; $nl = isset($rekapLalu[$kode]) ? $rekapLalu[$kode]['debet'] - $rekapLalu[$kode]['kredit'] : null; @endphp
                            <tr>
                                <td class="py-0.5 text-gray-700">{{ $a['nama'] }} <span class="text-xs text-gray-400">{{ $kode }}</span></td>
                                <td class="whitespace-nowrap py-0.5 text-right tabular-nums">{{ $n >= 0 ? 'D' : 'K' }} @rp(abs($n))</td>
                                <td class="py-0.5 pl-2 text-right text-xs tabular-nums {{ $nl !== null && $nl !== $n ? 'text-amber-700' : 'text-gray-400' }}">
                                    @if ($nl === null) baru @elseif ($nl === $n) = @else {{ $n - $nl > 0 ? '+' : '−' }}{{ number_format(abs(abs($n) - abs($nl)), 0, ',', '.') }} @endif</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <h3 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Pratinjau jurnal</h3>
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-2">Akun</th><th class="px-4 py-2">Bagian</th><th class="px-4 py-2">Unit</th><th class="px-4 py-2">Keterangan</th><th class="px-4 py-2 text-right">Debet</th><th class="px-4 py-2 text-right">Kredit</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach ($r['baris'] as $l)
                            <tr>
                                <td class="px-4 py-1.5">{{ $l['nama_coa'] }} <span class="text-xs text-gray-400">{{ $l['kode_coa'] }}</span></td>
                                <td class="px-4 py-1.5 text-gray-600">{{ $l['nama_bagian'] ?? '' }}</td>
                                <td class="px-4 py-1.5 text-gray-600">{{ $l['nama_unit'] ?? '' }}</td>
                                <td class="px-4 py-1.5 text-xs text-gray-500">{{ $l['keterangan'] }}</td>
                                <td class="px-4 py-1.5 text-right tabular-nums">@if ($l['debet'])@rp($l['debet'])@endif</td>
                                <td class="px-4 py-1.5 text-right tabular-nums">@if ($l['kredit'])@rp($l['kredit'])@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 font-semibold"><tr><td colspan="4" class="px-4 py-2">Total</td><td class="px-4 py-2 text-right tabular-nums">@rp($r['total_debet'])</td><td class="px-4 py-2 text-right tabular-nums">@rp($r['total_debet'])</td></tr></tfoot>
                </table>
                @if ($r['cicilan'])
                    <p class="px-4 py-3 text-xs text-gray-500">Pinjaman dan piutang yang berkurang saat disetujui:
                        @foreach ($r['cicilan'] as $c){{ $c['nomor'] }} Rp {{ number_format($c['nominal'], 0, ',', '.') }}{{ $loop->last ? '' : ' · ' }}@endforeach</p>
                @endif
                @if (collect($r['terhubung'] ?? [])->contains('jenis', 'daftar_ulang'))
                    <p class="px-4 py-3 text-xs text-gray-500">Tagihan anak karyawan berkurang Rp {{ number_format(collect($r['terhubung'])->where('jenis', 'daftar_ulang')->sum('nominal'), 0, ',', '.') }} saat disetujui, tercatat di Pembayaran Santri sebagai &quot;Potong gaji&quot;.</p>
                @endif
            </div>
        @endif

        @if ($boleh && $paket->status === 'diajukan')
            <div class="grid gap-4 md:grid-cols-2">
                <form method="POST" action="{{ route('hrd.persetujuan_gaji.setujui', $paket->id) }}" class="rounded-xl border border-green-200 bg-white p-4 shadow-sm"
                      data-confirm="Setujui gaji {{ $paket->namaPeriode() }} dan posting jurnalnya sebesar Rp {{ number_format($r['total_debet'] ?? 0, 0, ',', '.') }}?">
                    @csrf
                    <p class="mb-3 text-sm text-gray-600">Jurnal diposting bertanggal akhir bulan gaji; pinjaman, piutang, dan tagihan anak karyawan ikut berkurang.</p>
                    @if ($sendiri)<p class="mb-2 text-xs text-amber-700">Anda yang mengajukan paket ini — persetujuan harus oleh orang lain.</p>@endif
                    <button @disabled($sendiri) class="rounded-lg bg-green-700 px-4 py-2 text-sm font-semibold text-white hover:bg-green-800 disabled:opacity-40">Setujui &amp; posting</button>
                </form>
                <form method="POST" action="{{ route('hrd.persetujuan_gaji.tolak', $paket->id) }}" class="space-y-2 rounded-xl border border-red-200 bg-white p-4 shadow-sm"
                      data-confirm="Kembalikan paket ini ke HRD?">
                    @csrf
                    <textarea name="catatan" rows="2" required placeholder="Alasan penolakan untuk HRD" class="w-full rounded border-gray-300 text-sm"></textarea>
                    <button class="rounded-lg border border-red-300 px-4 py-2 text-sm text-red-700 hover:bg-red-50">Tolak</button>
                </form>
            </div>
        @elseif ($boleh && $paket->status === 'disetujui')
            <form method="POST" action="{{ route('hrd.persetujuan_gaji.batalkan', $paket->id) }}" class="space-y-2 rounded-xl border border-red-200 bg-white p-4 shadow-sm"
                  data-confirm="Batalkan gaji {{ $paket->namaPeriode() }}? Jurnalnya dibalik, potongan pinjaman, piutang, dan tagihan anak dikembalikan, dan paket kembali ke HRD sebagai Draf.">
                @csrf
                <p class="text-sm text-gray-600">Ada yang salah sesudah disetujui? Batalkan — jurnal dibalik (bukan disunting), paket kembali Draf untuk diproses ulang.</p>
                <textarea name="catatan" rows="2" required placeholder="Alasan pembatalan" class="w-full rounded border-gray-300 text-sm"></textarea>
                <button class="rounded-lg border border-red-300 px-4 py-2 text-sm text-red-700 hover:bg-red-50">Batalkan persetujuan</button>
            </form>
        @endif

        @if ($bayar)
            <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                <h3 class="font-semibold text-gray-900">Pembayaran gaji bersih</h3>
                <dl class="grid gap-2 sm:grid-cols-4">
                    <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Gaji bersih</dt><dd class="font-semibold tabular-nums">@rp($bayar['bersih'])</dd></div>
                    <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Sudah dibayar</dt><dd class="font-semibold tabular-nums">@rp($bayar['dibayar'])</dd></div>
                    <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Sisa</dt><dd class="font-semibold tabular-nums">@rp($bayar['sisa'])</dd></div>
                    <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Karyawan</dt><dd>{{ $bayar['orang']['lunas'] }} lunas · {{ $bayar['orang']['sebagian'] }} sebagian · {{ $bayar['orang']['belum'] }} belum</dd></div>
                </dl>
                @if ($utangJurnal === $bayar['sisa'])
                    <p class="text-xs text-green-800">Cocok: sisa Utang Gaji di jurnal sama dengan sisa gaji yang belum dibayar.</p>
                @else
                    <p class="rounded bg-red-50 px-3 py-2 text-red-800">Tidak cocok: Utang Gaji di jurnal bersisa @rp($utangJurnal), sedangkan gaji yang belum dibayar @rp($bayar['sisa']). Periksa apakah ada jurnal gaji yang dibatalkan dari luar halaman ini.</p>
                @endif
                @if ($paket->pembayaran->isEmpty())
                    <p class="text-gray-500">Menunggu HRD menyiapkan pembayaran.</p>
                @endif
            </div>

            @foreach ($paket->pembayaran as $g)
                <div class="space-y-3 rounded-xl border bg-white p-4 text-sm shadow-sm {{ $g->status === 'siap' ? 'border-amber-300' : 'border-gray-200' }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold text-gray-900">Gelombang {{ $g->gelombang }} · {{ \App\Models\Hrd\PembayaranGaji::METODE[$g->metode] }}
                            <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-normal {{ $g->status === 'siap' ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800' }}">{{ \App\Models\Hrd\PembayaranGaji::STATUS[$g->status] }}</span></h3>
                        <p>{{ $g->jumlah_orang }} orang · <b class="tabular-nums">@rp($g->total)</b></p>
                    </div>
                    <p class="text-xs text-gray-500">{{ \App\Models\Hrd\PembayaranGaji::CARA[$g->cara] }} · disiapkan {{ $g->penyiap?->nama ?? '—' }} {{ $g->disiapkan_pada?->format('d/m/Y H:i') }}</p>
                    @if ($g->cara === 'rincian' && $g->rincian)
                        <details @if ($g->status === 'siap') open @endif>
                            <summary class="cursor-pointer text-gray-700">Rincian per orang</summary>
                            <div class="mt-2 overflow-x-auto rounded-lg border border-gray-100">
                                <table class="min-w-full divide-y divide-gray-100">
                                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        <tr><th class="px-3 py-2">Nama</th>@if ($g->metode === 'transfer') <th class="px-3 py-2">Bank</th><th class="px-3 py-2">No. rekening</th><th class="px-3 py-2">Atas nama</th> @endif <th class="px-3 py-2 text-right">Nominal</th></tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50">
                                        @foreach ($g->rincian as $b)
                                            <tr><td class="px-3 py-1.5">{{ $b['nama'] }}</td>
                                                @if ($g->metode === 'transfer')
                                                    <td class="px-3 py-1.5">{{ $b['bank'] }}</td><td class="px-3 py-1.5 tabular-nums">{{ $b['no_rekening'] }}</td><td class="px-3 py-1.5">{{ $b['atas_nama'] }}</td>
                                                @endif
                                                <td class="px-3 py-1.5 text-right tabular-nums">@rp($b['nominal'])</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                        @if ($g->metode === 'transfer')
                            <a href="{{ route('hrd.persetujuan_gaji.rincian_bayar', [$paket->id, $g->id, 'format' => 'xlsx']) }}" class="inline-block rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Unduh daftar transfer (Excel)</a>
                        @else
                            <a href="{{ route('hrd.persetujuan_gaji.tanda_terima', [$paket->id, $g->id]) }}" target="_blank" class="inline-block rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Cetak tanda terima</a>
                        @endif
                    @elseif ($g->metode === 'tunai')
                        <p class="text-gray-600">Rincian per orang dan tanda terimanya ada di HRD. Serahkan uangnya sebesar total di atas.</p>
                    @else
                        <p class="text-gray-600">Rincian per orang ada di berkas transfer yang dibuat HRD; unggah berkas itu ke internet banking, lalu pastikan totalnya sama dengan angka di atas.</p>
                    @endif

                    @if ($g->status === 'siap' && $boleh)
                        @php $sendiriBayar = $g->disiapkan_oleh === auth()->user()->id_pengguna; $sumber = $rekeningBank->where('jenis_rekening', $g->jenisRekening()); @endphp
                        <form method="POST" action="{{ route('hrd.persetujuan_gaji.bayar', [$paket->id, $g->id]) }}" class="grid gap-3 border-t border-gray-100 pt-3 md:grid-cols-3"
                              data-confirm="Catat pembayaran gaji {{ $paket->namaPeriode() }} gelombang {{ $g->gelombang }} sebesar Rp {{ number_format($g->total, 0, ',', '.') }}? Jurnal D Utang Gaji / K rekening yang dipilih akan diposting.">
                            @csrf
                            <label class="text-xs text-gray-600">Dibayar dari {{ $g->metode === 'tunai' ? 'kas' : 'rekening bank' }}
                                <select name="kode_coa_bank" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-sm">
                                    <option value="">— pilih —</option>
                                    @foreach ($sumber as $rek)
                                        <option value="{{ $rek->kode_coa }}">{{ $rek->nama_rekening ?: $rek->kode_coa }}{{ $rek->nama_bank ? ' — '.$rek->nama_bank : '' }}</option>
                                    @endforeach
                                </select>
                                @if ($sumber->isEmpty())<span class="mt-1 block text-amber-700">Belum ada rekening {{ $g->metode === 'tunai' ? 'kas' : 'bank' }} yang aktif.</span>@endif</label>
                            <label class="text-xs text-gray-600">Tanggal dibayar
                                <input type="date" name="tanggal" required value="{{ now('Asia/Jakarta')->toDateString() }}" class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-sm"></label>
                            <div class="flex items-end">
                                <button @disabled($sendiriBayar) class="rounded-lg bg-green-700 px-4 py-2 font-semibold text-white hover:bg-green-800 disabled:opacity-40">Catat pembayaran</button>
                            </div>
                            @if ($sendiriBayar)<p class="text-xs text-amber-700 md:col-span-3">Anda yang menyiapkan pembayaran ini — pencatatannya harus oleh orang lain.</p>@endif
                        </form>
                    @elseif ($g->status === 'dibayar')
                        <p class="text-gray-700">Dibayar {{ $g->tanggal_bayar?->format('d/m/Y') }} dari <b>{{ $g->rekening?->nama_rekening ?? $g->kode_coa_bank }}</b>
                            oleh {{ $g->pembayar?->nama ?? '—' }}@if ($g->jurnal) · jurnal <b>{{ $g->jurnal->referensi }}</b>@endif.</p>
                        @if ($boleh)
                            <details class="border-t border-gray-100 pt-3">
                                <summary class="cursor-pointer text-red-700">Batalkan pembayaran ini</summary>
                                <form method="POST" action="{{ route('hrd.persetujuan_gaji.batal_bayar', [$paket->id, $g->id]) }}" class="mt-2 space-y-2"
                                      data-confirm="Batalkan pencatatan gelombang {{ $g->gelombang }}? Jurnalnya dibalik dan pembayaran kembali menunggu dicatat.">
                                    @csrf
                                    <textarea name="catatan" rows="2" required placeholder="Alasan pembatalan (mis. salah rekening / tanggal)" class="w-full rounded border border-gray-300 px-3 py-2 text-sm"></textarea>
                                    <button class="rounded-lg border border-red-300 px-4 py-2 text-red-700 hover:bg-red-50">Batalkan pembayaran</button>
                                </form>
                            </details>
                        @endif
                    @endif
                </div>
            @endforeach

            @if ($perOrang)
                <details class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                    <summary class="cursor-pointer font-semibold text-gray-900">Status bayar per karyawan</summary>
                    <table class="mt-2 min-w-full divide-y divide-gray-100">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr><th class="px-3 py-2">Nama</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Gelombang</th></tr></thead>
                        <tbody class="divide-y divide-gray-50">
                            @foreach ($perOrang as $o)
                                <tr><td class="px-3 py-1.5">{{ $o['nama'] }}</td>
                                    <td class="px-3 py-1.5"><x-status-gaji :status="$o['status']" />@if ($o['siap'])<span class="ml-1 text-xs text-amber-700">ada yang menunggu dicatat</span>@endif</td>
                                    <td class="px-3 py-1.5 text-gray-600">{{ implode(', ', $o['gelombang']) ?: '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @endif
        @endif
        @if ($paket->riwayat)
            <details class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                <summary class="cursor-pointer font-semibold text-gray-900">Riwayat</summary>
                <ul class="mt-2 space-y-0.5 text-gray-700">
                    @foreach (array_reverse($paket->riwayat) as $e)
                        <li>{{ \Illuminate\Support\Carbon::parse($e['waktu'])->format('d/m/Y H:i') }} — {{ $e['aksi'] }} oleh {{ $e['oleh'] ?? '—' }}{{ $e['catatan'] ? ': '.$e['catatan'] : '' }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
@endsection
