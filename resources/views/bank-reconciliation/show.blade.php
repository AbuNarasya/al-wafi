@extends('layouts.app')

@php $draft = $data['status'] === 'draft'; $balance = (float) $data['selisih'] === 0.0;
    $ubah = $draft && \App\Support\Akses::boleh('bank-reconciliation', 'ubah');
    $isianKas = $data['isian']->where('jenis', 'kas_masuk'); $isianAdj = $data['isian']->where('jenis', 'penyesuaian');
    $eKas = $ubahIsian?->jenis === 'kas_masuk' ? $ubahIsian : null; $eAdj = $ubahIsian?->jenis === 'penyesuaian' ? $ubahIsian : null;
    $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $adaKas = \App\Support\Instans::modulHidup('kas-belum-jelas');
    $cutoff = $data['tanggal']->toDateString(); @endphp

@section('title', 'Rekonsiliasi ' . $data['nama_rekening'])

@section('content')
    <div class="mx-auto max-w-5xl" x-data x-init="const y = sessionStorage.getItem('rekon-gulir'); if (y) { sessionStorage.removeItem('rekon-gulir'); window.scrollTo(0, +y) }">
        <div class="mb-4 flex items-center justify-between">
            <a href="{{ route('bank_reconciliation.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
            <div class="flex items-center gap-2">
                <span class="rounded-full px-2 py-1 text-xs font-medium {{ $draft ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' }}">{{ ucfirst($data['status']) }}</span>
                @if ($ubah)
                    <form method="POST" action="{{ route('bank_reconciliation.muat_ulang', $data['id']) }}">
                        @csrf
                        <button class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Muat ulang</button>
                    </form>
                @endif
                @if ($draft && \App\Support\Akses::boleh('bank-reconciliation', 'hapus'))
                    <form method="POST" action="{{ route('bank_reconciliation.destroy', $data['id']) }}" onsubmit="return confirm('Hapus draf rekonsiliasi ini? Isian kas masuk dan penyesuaian di dalamnya ikut terhapus.')">
                        @csrf @method('DELETE')
                        <button class="rounded-lg border border-red-300 bg-red-50 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-100">Hapus Draft</button>
                    </form>
                @endif
            </div>
        </div>

        {{-- Ringkasan saldo --}}
        <div class="mb-4 grid gap-4 sm:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-400">Saldo Rekening Koran</div><div class="mt-1 text-lg font-semibold tabular-nums">@rp($data['saldo_bank'])</div></div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-400">Saldo Buku (GL)</div><div class="mt-1 text-lg font-semibold tabular-nums">@rp($data['saldo_buku'])</div></div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-400">Saldo Buku + Isian Draf</div><div class="mt-1 text-lg font-semibold tabular-nums">@rp($data['saldo_buku_efektif'])</div></div>
            <div class="rounded-xl border-2 p-4 shadow-sm {{ $balance ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }}">
                <div class="text-xs {{ $balance ? 'text-brand' : 'text-amber-600' }}">Selisih</div>
                <div class="mt-1 text-lg font-bold tabular-nums {{ $balance ? 'text-emerald-800' : 'text-amber-800' }}">@rp($data['selisih'])</div>
            </div>
        </div>

        <div class="mb-3 text-xs text-gray-500">Rekening: <strong>{{ $data['nama_rekening'] }}</strong> · cut-off {{ \Illuminate\Support\Carbon::parse($data['tanggal'])->format('d M Y') }} · {{ $data['jumlah_cleared'] }} item cleared</div>

        @if ($data['baris_baru'])
            <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                <b>Ada {{ $data['baris_baru'] }} transaksi baru di buku besar</b> yang dicatat sesudah draf ini dibuat. Tekan <b>Muat ulang</b> untuk mengikutkannya; centang lama tetap tersimpan.
            </div>
        @endif

        @if ($ringkasan)
            <div class="mb-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm"><div class="text-xs text-gray-500">Bukti transfer belum diverifikasi, s/d tanggal ini</div>
                    <div class="font-semibold">{{ $ringkasan['bukti'][0] }} bukti, <span class="whitespace-nowrap tabular-nums">{{ $rp($ringkasan['bukti'][1]) }}</span></div></div>
                @if ($adaKas)
                    <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm"><div class="text-xs text-gray-500">Kas belum teridentifikasi di rekening ini</div>
                        <div class="font-semibold">{{ $ringkasan['kas'][0] }} transfer, <span class="whitespace-nowrap tabular-nums">{{ $rp($ringkasan['kas'][1]) }}</span></div></div>
                    <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm"><div class="text-xs text-gray-500">VA BSI belum cair, semua rekening</div>
                        <div class="font-semibold">{{ $ringkasan['bsi'][0] }} VA, <span class="whitespace-nowrap tabular-nums">{{ $rp($ringkasan['bsi'][1]) }}</span></div></div>
                    <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm"><div class="text-xs text-gray-500">DOKU belum cair, semua rekening</div>
                        <div class="font-semibold">{{ $ringkasan['doku'][0] }} VA, <span class="whitespace-nowrap tabular-nums">{{ $rp($ringkasan['doku'][1]) }}</span></div></div>
                @endif
            </div>
        @endif

        {{-- Item transaksi --}}
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-3 py-3 text-center">Cleared</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3 text-right">Debit</th><th class="px-4 py-3 text-right">Kredit</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($data['items'] as $it)
                        <tr class="hover:bg-gray-50 {{ $it['cleared'] ? 'bg-emerald-50/40' : '' }}">
                            <td class="px-3 py-2 text-center">
                                <form method="POST" action="{{ route('bank_reconciliation.toggle', [$data['id'], $it['id']]) }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="cleared" value="0">
                                    <input type="checkbox" name="cleared" value="1" @checked($it['cleared']) @disabled(! $ubah)
                                           aria-label="Cleared" onchange="sessionStorage.setItem('rekon-gulir', window.scrollY); this.form.submit()" class="rounded border-gray-300 text-brand focus:ring-brand">
                                </form>
                            </td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($it['tanggal'])->format('d/m/Y') }}</td>
                            <td class="px-4 py-2 text-gray-600">
                                {{ $it['keterangan'] }}
                                @if ($it['is_adjustment'])<span class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-medium text-blue-700">isian rekonsiliasi</span>@endif
                                @if ($it['rincian'] !== [])
                                    <details class="mt-1 text-xs"><summary class="cursor-pointer text-brand">Lihat {{ count($it['rincian']) }} transaksi di rekening koran</summary>
                                        <table class="mt-1 w-full">@foreach ($it['rincian'] as $r)<tr><td class="py-0.5 pr-3 font-mono">{{ $r['ft'] }}</td><td class="py-0.5 pr-3">{{ $r['nama'] }}</td><td class="whitespace-nowrap py-0.5 text-right tabular-nums">{{ $rp($r['nominal']) }}</td></tr>@endforeach</table>
                                    </details>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($it['debet'])</td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($it['kredit'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Tidak ada transaksi buku besar pada rekening ini s/d tanggal cut-off.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($draft)
            {{-- Isian draf: belum berjurnal sampai Simpan & posting. --}}
            @if ($data['isian']->isNotEmpty())
                <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <h3 class="border-b border-gray-100 px-5 py-3 text-sm font-semibold text-gray-800">Isian draf <span class="font-normal text-gray-500">belum diposting, sudah dihitung di Selisih</span></h3>
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($data['isian'] as $i)
                                <tr class="align-top">
                                    <td class="whitespace-nowrap px-4 py-3">{{ $i->tanggal->format('d/m/Y') }}@if ($i->waktu)<span class="block text-xs text-gray-500">{{ $i->waktu }}</span>@endif</td>
                                    <td class="px-4 py-3">
                                        @if ($i->jenis === 'kas_masuk')
                                            <span class="block text-xs font-medium text-gray-500">Kas masuk belum dikenali</span>
                                            <span class="break-words text-gray-900">{{ $i->deskripsi }}</span>
                                            @if ($i->no_referensi)<span class="block break-all font-mono text-xs text-gray-500">{{ $i->no_referensi }}</span>@endif
                                            @if ($i->keterangan)<span class="block text-xs text-gray-500">{{ $i->keterangan }}</span>@endif
                                            @foreach ($peringatan[$i->id] ?? [] as $p)<span class="mt-1 block rounded border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-900">{{ $p }}</span>@endforeach
                                        @else
                                            <span class="block text-xs font-medium text-gray-500">Penyesuaian</span>
                                            <span class="text-gray-900">{{ $namaCoa[$i->kode_coa_lawan] ?? $i->kode_coa_lawan }}{{ $i->kode_bagian ? ', '.($bagian[$i->kode_bagian] ?? $i->kode_bagian) : '' }}</span>
                                            @if ($i->keterangan)<span class="block text-xs text-gray-500">{{ $i->keterangan }}</span>@endif
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums {{ $i->arah === 'tambah' ? 'text-emerald-700' : 'text-red-700' }}">{{ $i->arah === 'tambah' ? '+' : '−' }} @rp($i->nominal)</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        @if ($ubah)
                                            <a href="{{ route('bank_reconciliation.show', ['id' => $data['id'], 'ubah' => $i->id]) }}#{{ $i->jenis === 'kas_masuk' ? 'kas-masuk' : 'penyesuaian' }}" class="mr-3 text-brand hover:underline">Ubah</a>
                                            <form method="POST" action="{{ route('bank_reconciliation.isian.hapus', [$data['id'], $i->id]) }}" class="inline" data-confirm="Hapus isian ini dari draf?">
                                                @csrf @method('DELETE')
                                                <button class="text-red-600 hover:underline">Hapus</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($ubah)
                <div @class(['mt-4 grid gap-4', 'lg:grid-cols-2' => $adaKas])>
                    @if ($adaKas)
                        <div id="kas-masuk" class="scroll-mt-20 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <h3 class="text-sm font-semibold text-gray-800">{{ $eKas ? 'Ubah kas masuk belum dikenali' : 'Kas masuk belum dikenali' }}</h3>
                            @if (! $akunKas)
                                <p class="mt-2 text-sm text-amber-800">Pilih dulu akunnya di <a href="{{ route('kas_belum_jelas.index') }}" class="font-semibold underline">Kas Masuk Belum Teridentifikasi</a>.</p>
                            @else
                                <p class="mb-3 mt-1 text-xs text-gray-500">Saat diposting, dicatat ke {{ $namaAkunKas ?? $akunKas }} lalu siap dimutasikan di modul Kas Masuk Belum Teridentifikasi.</p>
                                <form method="POST" action="{{ route('bank_reconciliation.kas_masuk', $data['id']) }}" class="space-y-3">
                                    @csrf
                                    @if ($eKas)<input type="hidden" name="id_isian" value="{{ $eKas->id }}">@endif
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <x-field name="tanggal" label="Tanggal masuk" type="date" :value="$eKas ? $eKas->tanggal->toDateString() : $cutoff" max="{{ $cutoff }}" required />
                                        <x-field name="waktu" label="Waktu" inputmode="text" :value="$eKas?->waktu" maxlength="40" placeholder="14:05:33" hint="Salin dari rekening koran." />
                                        <x-field name="no_referensi" label="Nomor referensi" :value="$eKas?->no_referensi" maxlength="60" />
                                        <x-field name="nominal" label="Nominal" type="number" step="0.01" min="0.01" :value="$eKas?->nominal" required />
                                    </div>
                                    <x-field name="deskripsi" label="Deskripsi di rekening koran" textarea :value="$eKas?->deskripsi" maxlength="500" required />
                                    <x-field name="keterangan" label="Keterangan" :value="$eKas?->keterangan" maxlength="500" hint="Catatan staf." />
                                    <div class="flex justify-end gap-2">
                                        @if ($eKas)<a href="{{ route('bank_reconciliation.show', $data['id']) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>@endif
                                        <button class="rounded-lg bg-gray-800 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-900">{{ $eKas ? 'Simpan perubahan' : 'Simpan di draf' }}</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endif

                    @php $coaAwal = (string) old('kode_coa_lawan', $eAdj?->kode_coa_lawan ?? $pilih['akun'] ?? ''); @endphp
                    <div id="penyesuaian" class="scroll-mt-20 rounded-xl border border-gray-200 bg-white p-5 shadow-sm" x-data="{ coa: @js($coaAwal) }">
                        <h3 class="text-sm font-semibold text-gray-800">{{ $eAdj ? 'Ubah Penyesuaian' : 'Tambah Penyesuaian' }}</h3>
                        <p class="mb-3 mt-1 text-xs text-gray-500">Untuk transaksi otomatis bank. Uang keluar lainnya dicatat di Kas Keluar, lalu tekan Muat ulang.</p>
                        <div class="mb-3 flex flex-wrap gap-2">
                            @foreach ($cepat as $k => $c)
                                @if ($c['akun'])<a href="{{ route('bank_reconciliation.show', ['id' => $data['id'], 'cepat' => $k]) }}#penyesuaian" @class(['rounded-full border px-3 py-1 text-xs', 'border-brand bg-brand text-white' => $pilih && $pilih['kolom'] === $c['kolom'], 'border-gray-300 text-gray-700 hover:bg-gray-50' => ! $pilih || $pilih['kolom'] !== $c['kolom']])>{{ $c['label'] }}</a>@endif
                            @endforeach
                            @if (! collect($cepat)->whereNotNull('akun')->count())<span class="text-xs text-gray-500">Pilihan cepat diatur di halaman daftar Rekonsiliasi Bank.</span>@endif
                        </div>
                        <form method="POST" action="{{ route('bank_reconciliation.adjustment', $data['id']) }}" class="space-y-3">
                            @csrf
                            @if ($eAdj)<input type="hidden" name="id_isian" value="{{ $eAdj->id }}">@endif
                            <div @pilih="coa = $event.detail"><x-field name="kode_coa_lawan" label="Akun Lawan" :value="$coaAwal" :options="['' => '— pilih akun lawan —'] + $coaOptions" required /></div>
                            <div x-show="coa.startsWith('5')" x-cloak><x-field name="kode_bagian" label="Bagian yang menanggung" :value="$eAdj?->kode_bagian" :options="['' => '— pilih bagian —'] + $bagian" hint="Wajib untuk akun beban." /></div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-field name="tanggal_penyesuaian" label="Tanggal di rekening koran" type="date" :value="$eAdj ? $eAdj->tanggal->toDateString() : $cutoff" max="{{ $cutoff }}" required />
                                <x-field name="nominal_penyesuaian" label="Nominal" type="number" step="0.01" min="0.01" :value="$eAdj?->nominal" required />
                            </div>
                            <x-field name="arah" label="Arah" :value="$eAdj?->arah ?? $pilih['arah'] ?? 'kurang'"
                                     :options="['kurang' => 'Uang keluar dari bank (Kredit)', 'tambah' => 'Uang masuk ke bank (Debit)']" required />
                            <x-field name="keterangan_penyesuaian" label="Keterangan" :value="$eAdj?->keterangan ?? $pilih['label'] ?? null" maxlength="500" />
                            <div class="flex justify-end gap-2">
                                @if ($eAdj)<a href="{{ route('bank_reconciliation.show', $data['id']) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>@endif
                                <button class="rounded-lg bg-gray-800 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-900">{{ $eAdj ? 'Simpan perubahan' : 'Simpan di draf' }}</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="mt-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 class="mb-2 text-sm font-semibold text-gray-800">Simpan & posting</h3>
                    <p class="mb-4 text-sm text-gray-500">Aktif bila selisih nol. {{ $data['isian']->count() ? "{$isianKas->count()} kas masuk dan {$isianAdj->count()} penyesuaian diposting sekaligus, masing-masing pada tanggalnya. " : '' }}Transaksi yang sudah dicentang dikunci dan tidak dimuat lagi di rekonsiliasi berikutnya.</p>
                    <form method="POST" action="{{ route('bank_reconciliation.finalize', $data['id']) }}" data-confirm="Selesaikan rekonsiliasi dan posting {{ $data['isian']->count() }} isian? Sesudah ini rekonsiliasinya terkunci.">
                        @csrf
                        <button @disabled(! $balance || $data['baris_baru']) class="w-full rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark disabled:cursor-not-allowed disabled:opacity-50">
                            {{ $balance ? ($data['baris_baru'] ? 'Muat ulang dulu' : 'Simpan & posting') : 'Belum cocok, selisih '.$rp($data['selisih']) }}
                        </button>
                    </form>
                </div>
            @endif
        @endif
    </div>
@endsection
