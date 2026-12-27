@extends('layouts.app')

@section('title', 'Pembayaran Gaji '.$paket->namaPeriode())

{{-- Sisi KEUANGAN pembayaran gaji: gelombang yang disiapkan HRD, dicatat di sini. Tanpa brankas. --}}
@section('content')
    @php $boleh = \App\Support\Akses::boleh('hrd-persetujuan-gaji', 'ubah'); @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route('hrd.pembayaran_gaji.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Pembayaran Gaji</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-gray-900">Pembayaran Gaji {{ $paket->namaPeriode() }}
                <span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-700">{{ \App\Models\Hrd\PaketGaji::STATUS[$paket->status] }}</span></h2>
            <a href="{{ route('hrd.persetujuan_gaji.show', $paket->id) }}" class="text-sm text-brand hover:underline">Lihat jurnal paketnya</a>
        </div>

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
            @if ($bayar['sisa'] > $bayar['disiapkan'] && ! $pilihan['orang'])
                <p class="rounded bg-amber-50 px-3 py-2 text-amber-800">{{ $pilihan['cara'] === 'rincian' ? 'Menunggu HRD menyerahkan daftar gaji. Sesudah itu Anda bisa memilih siapa yang dibayar.' : 'Menunggu HRD memilih cara bayar gaji.' }}</p>
            @endif
        </div>

        @foreach ($paket->pembayaran as $g)
            <div id="gelombang-{{ $g->id }}" class="scroll-mt-20 space-y-3 rounded-xl border bg-white p-4 text-sm shadow-sm {{ $g->status === 'siap' ? 'border-amber-300' : 'border-gray-200' }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold text-gray-900">Gelombang {{ $g->gelombang }} · {{ \App\Models\Hrd\PembayaranGaji::METODE[$g->metode] }}
                        <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-normal {{ $g->status === 'dibayar' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' }}">{{ \App\Models\Hrd\PembayaranGaji::STATUS[$g->status] }}</span></h3>
                    <p>{{ $g->jumlah_orang }} orang @if ($g->status !== 'diminta')· <b class="tabular-nums">@rp($g->total)</b>@endif</p>
                </div>
                <p class="text-xs text-gray-500">{{ \App\Models\Hrd\PembayaranGaji::CARA[$g->cara] }} @if ($g->dipilih_oleh)· dipilih {{ $g->pemilih?->nama ?? '—' }} {{ $g->created_at?->format('d/m/Y H:i') }}@endif @if ($g->penyiap)· {{ $g->cara === 'rincian' && $g->dipilih_oleh ? 'daftar dari' : 'disiapkan' }} {{ $g->penyiap->nama }}@endif</p>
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
                @elseif ($g->status === 'diminta')
                    <p class="text-gray-600">Menunggu HRD menghitung nominal dan menyiapkan gelombang ini. Tombol Catat pembayaran muncul sesudahnya.</p>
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
                        @if ($sendiriBayar)<p class="text-xs text-amber-700 md:col-span-3">Anda yang menyiapkan atau menyerahkan daftarnya — pencatatannya harus oleh orang lain.</p>@endif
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
                @if ($boleh && $g->bisaDibatalkanKeuangan())
                    <form method="POST" action="{{ route('hrd.pembayaran_gaji.batal_pilih', [$paket->id, $g->id]) }}" data-confirm="Batalkan gelombang {{ $g->gelombang }}? Lakukan ini hanya bila uangnya belum ditransfer.">
                        @csrf <button class="rounded-lg border border-red-300 px-3 py-1.5 text-red-700 hover:bg-red-50">Batalkan gelombang ini</button>
                    </form>
                @endif
            </div>
        @endforeach

        @if ($pilihan['orang'])
            @include('hrd.pembayaran-gaji._pilih', ['orang' => $pilihan['orang'], 'rupiah' => $pilihan['cara'] === 'rincian'])
        @elseif ($perOrang)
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
    </div>
@endsection
