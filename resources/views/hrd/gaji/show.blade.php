@extends('layouts.app')

@section('title', 'Gaji '.$k->nama)

@section('content')
    @php
        $tgl = fn ($t) => $t ? $t->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '—';
        $label = \App\Models\Hrd\KomponenGaji::JENIS;
    @endphp
    <div class="mx-auto max-w-4xl space-y-4">
        <a href="{{ route('hrd.gaji.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Gaji Karyawan</a>

        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-semibold text-gray-900">{{ $k->nama }} <span class="text-sm font-normal text-gray-500">· {{ $k->kode }}</span></h2>
            <p class="mt-1 text-sm text-gray-600">
                {{ $k->jabatan ?: 'Tanpa jabatan' }} · {{ $k->bagian?->nama_bagian ?? 'tanpa bagian' }}
                · golongan {{ $k->golongan ?: '—' }} · {{ \App\Models\Karyawan::STATUS_KEPEGAWAIAN[$k->status_kepegawaian] ?? 'status kepegawaian belum diisi' }}
                · PTKP {{ $k->status_ptkp ?: '—' }}
            </p>
        </div>

        {{-- Berlaku sekarang --}}
        <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
            <h3 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Gaji bulanan yang berlaku hari ini</h3>
            @if ($berlaku === [])
                <p class="px-4 py-6 text-sm text-gray-400">Belum ada gaji yang ditetapkan.</p>
            @else
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <tbody class="divide-y divide-gray-50">
                        @foreach ($berlaku as $kode => $v)
                            <tr>
                                <td class="px-4 py-2">{{ $komponenSemua[$kode]->nama ?? $kode }}</td>
                                <td class="px-4 py-2 text-xs text-gray-500">{{ $label[$komponenSemua[$kode]->jenis ?? ''] ?? '' }} · {{ $v['mode'] === 'otomatis' ? 'otomatis'.($v['keterangan'] ? ': '.$v['keterangan'] : '') : ($v['mode'] === 'manual' ? 'manual, ' : '').(isset($ketetapan[$kode]) ? 'sejak '.$ketetapan[$kode]['sejak']->format('d/m/Y') : '') }}</td>
                                <td class="px-4 py-2 text-right tabular-nums {{ ($komponenSemua[$kode]->jenis ?? '') === 'potongan' ? 'text-rose-700' : '' }}">@rp($v['nominal'])</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 text-sm">
                        <tr><td colspan="2" class="px-4 py-2 font-medium">Total pendapatan tetap</td><td class="px-4 py-2 text-right tabular-nums">@rp($rekap['pendapatan'])</td></tr>
                        <tr><td colspan="2" class="px-4 py-2 font-medium">Total potongan tetap</td><td class="px-4 py-2 text-right tabular-nums text-rose-700">@rp($rekap['potongan'])</td></tr>
                        <tr><td colspan="2" class="px-4 py-2 font-semibold">Selisih (sebelum PPh 21 &amp; BPJS)</td><td class="px-4 py-2 text-right font-semibold tabular-nums">@rp($rekap['bersih'])</td></tr>
                    </tfoot>
                </table>
            @endif
        </div>

        @if ($catatan)
            <ul class="list-disc rounded bg-sky-50 py-2 pl-8 pr-3 text-sm text-sky-800">@foreach ($catatan as $c)<li>{{ $c }}</li>@endforeach</ul>
        @endif

        {{-- Tetapkan --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-gray-900">Tetapkan / ubah gaji</h3>
            <p class="mt-1 text-sm text-gray-600">Hanya komponen yang nilainya berubah yang dicatat, mulai tanggal berlaku. Riwayat lama tidak ditimpa. Mengosongkan komponen yang sebelumnya terisi = komponen <b>dihentikan</b> sejak tanggal itu. Komponen yang punya cara hitung bisa dibiarkan <b>otomatis</b> atau diganti <b>manual</b>; manual yang dikosongkan berarti orang ini tidak mendapatkannya.</p>

            <form method="GET" action="{{ route('hrd.gaji.show', $k->kode) }}" class="mt-3 flex flex-wrap items-center gap-2 text-sm" data-no-confirm>
                <label>Isi dari templat
                    <select name="templat" class="ml-1 rounded border-gray-300 text-sm">
                        <option value="">— tanpa templat —</option>
                        @foreach ($templatList as $t)
                            <option value="{{ $t->id }}" @selected($templat?->id === $t->id)>{{ $t->nama }}{{ $t->golongan ? ' ('.$t->golongan.')' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50">Isikan</button>
                @if ($saran && ! $templat)
                    <span class="text-xs text-gray-500">Saran: <a class="text-brand underline" href="{{ route('hrd.gaji.show', [$k->kode, 'templat' => $saran->id]) }}">{{ $saran->nama }}</a> (golongan sama)</span>
                @endif
            </form>
            @if ($templat)
                <p class="mt-2 rounded bg-sky-50 px-3 py-2 text-xs text-sky-800">Terisi dari templat <b>{{ $templat->nama }}</b> — periksa, ubah bila perlu, lalu simpan. Komponen yang tak ada di templat tetap seperti sekarang.</p>
            @endif

            <form method="POST" action="{{ route('hrd.gaji.tetapkan', $k->kode) }}" class="mt-4 space-y-4"
                  data-confirm="Simpan perubahan gaji {{ $k->nama }}?">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="berlaku_mulai" label="Berlaku mulai" type="date" :value="now()->toDateString()" required />
                    <x-field name="keterangan" label="Keterangan" placeholder="mis. Kenaikan berkala 2027" />
                </div>
                <div class="divide-y divide-gray-100 rounded-lg border border-gray-200">
                    @forelse ($komponen as $c)
                        @php
                            $hitung = $c->cara_hitung !== 'tetap';
                            $modeKini = $ketetapan[$c->kode]['mode'] ?? $c->mode_bawaan;
                            $oto = $otomatis[$c->kode] ?? null;
                        @endphp
                        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2" x-data="{ mode: @js($hitung ? old('mode.'.$c->kode, $modeKini) : 'manual') }">
                            <div class="text-sm">
                                <span class="font-medium text-gray-900">{{ $c->nama }}</span>
                                <span class="ml-1 rounded-full px-2 py-0.5 text-xs {{ $c->jenis === 'pendapatan' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ $label[$c->jenis] }}</span>
                                @unless ($c->aktif)<span class="ml-1 text-xs text-gray-400">(nonaktif)</span>@endunless
                                @if ($hitung)<span class="block text-xs text-gray-500">{{ \App\Models\Hrd\KomponenGaji::CARA[$c->cara_hitung] }}{{ $c->cara_hitung === 'satuan' ? ' — isian di sini adalah tarif per '.$c->satuan : '' }}</span>@endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($hitung)
                                    <span x-show="mode === 'otomatis'" class="text-sm tabular-nums text-gray-600">@if ($oto === null)<span class="text-gray-400">{{ $c->cara_hitung === 'satuan' ? 'tarif umum belum diisi' : 'tidak ada' }}</span>@else @rp($oto) @endif</span>
                                @endif
                                <div x-show="mode === 'manual'"><x-input-rupiah name="gaji[{{ $c->kode }}]" :value="$isian[$c->kode] ?? null" lebar="w-44" placeholder="kosong = tidak ada" /></div>
                                @if ($hitung)
                                    <select name="mode[{{ $c->kode }}]" x-model="mode" class="rounded border-gray-300 text-sm" aria-label="Cara {{ $c->nama }}">
                                        <option value="otomatis">Otomatis</option><option value="manual">Manual</option>
                                    </select>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="px-3 py-4 text-sm text-gray-400">Belum ada komponen yang aktif — isi dulu di Komponen Gaji.</p>
                    @endforelse
                </div>
                <div class="flex justify-end">
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
                </div>
            </form>
        </div>

        {{-- Riwayat --}}
        <details class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <summary class="cursor-pointer font-semibold text-gray-900">Riwayat gaji ({{ $riwayat->count() }} tanggal berlaku)</summary>
            @forelse ($riwayat as $tanggal => $baris)
                <div class="mt-3">
                    <div class="text-sm font-medium text-gray-900">Berlaku mulai {{ \Illuminate\Support\Carbon::parse($tanggal)->format('d/m/Y') }}
                        <span class="font-normal text-gray-500">· {{ $baris->first()->pembuat?->nama ?? '—' }}, {{ $tgl($baris->max('updated_at')) }}</span>
                        @if ($baris->first()->keterangan)<span class="font-normal text-gray-500">· {{ $baris->first()->keterangan }}</span>@endif
                    </div>
                    <ul class="mt-1 space-y-0.5 pl-4 text-sm text-gray-700">
                        @foreach ($baris as $r)
                            <li>{{ $r->komponen?->nama ?? $r->kode_komponen }}:
                                @if ($r->mode === 'otomatis')<span class="italic text-gray-500">kembali otomatis</span>@elseif ($r->nominal === null)<span class="italic text-gray-500">dihentikan</span>@else<span class="tabular-nums">@rp($r->nominal)</span>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <p class="mt-3 text-sm text-gray-400">Belum ada riwayat.</p>
            @endforelse
        </details>
    </div>
@endsection
