@extends('layouts.app')

@section('title', "Kas Masuk {$kas->nomor}")

@section('content')
    @php
        $u = auth()->user();
        $rupiah = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $adaSisa = $kas->status === 'aktif' && (float) $kas->sisa > 0;
        $bisa = $adaSisa && ($u->tim_keuangan || $u->is_admin) && \App\Support\Akses::boleh('kas-belum-jelas', 'ubah');
        $bisaVoid = ($u->tim_keuangan || $u->is_admin) && \App\Support\Akses::boleh('kas-belum-jelas', 'hapus');
        $tujuanAwal = old('tujuan', $cari !== '' ? 'tagihan' : ($bukti->isNotEmpty() ? 'bukti' : 'tagihan'));
        $pilihan = ['bukti' => 'Bukti dari wali', 'tagihan' => 'Tagihan santri', 'dompet' => 'Dompet Wali', 'donasi' => 'Program Donasi', 'akun' => 'Infak, pendapatan, atau akun lain', 'kembali' => 'Kembalikan ke pengirim'];
        if ($bukti->isEmpty()) { unset($pilihan['bukti']); }
    @endphp
    <a href="{{ route('kas_belum_jelas.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>

    <div class="mb-5 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="break-words text-base font-semibold text-gray-900">{{ $kas->deskripsi }}</h2>
                @if ($kas->keterangan)<p class="mt-1 break-words text-sm text-gray-600">{{ $kas->keterangan }}</p>@endif
                <p class="mt-1 text-xs text-gray-500">Masuk {{ $kas->waktuMasuk() }} ke {{ $kas->rekening?->nama_rekening }}{{ $kas->no_referensi ? ", nomor referensi {$kas->no_referensi}" : '' }}. Dicatat {{ $kas->pencatat?->nama ?? '—' }}, {{ $kas->created_at->format('d/m/Y H:i') }}.</p>
                @if ($kas->status === 'void')<p class="mt-1 text-sm text-red-700">Void: {{ $kas->alasan_void }}</p>@endif
            </div>
            <div class="text-right"><div class="text-xs text-gray-500">Sisa dari {{ $rupiah($kas->nominal) }}</div><div class="text-xl font-semibold tabular-nums">{{ $rupiah($kas->sisa) }}</div></div>
        </div>
    </div>

    @if ($bisa)
        <div class="mb-5 rounded-xl border border-gray-200 bg-white shadow-sm" x-data="{ tujuan: @js($tujuanAwal) }">
            <div class="border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-800">Mutasikan ke</h2>
                <div class="mt-2 flex flex-wrap gap-2 text-sm">
                    @foreach ($pilihan as $k => $t)
                        <button type="button" @click="tujuan = '{{ $k }}'" :class="tujuan === '{{ $k }}' ? 'bg-brand text-white' : 'bg-white text-gray-600 border-gray-300'" class="rounded-full border px-3 py-1">{{ $t }}</button>
                    @endforeach
                </div>
            </div>

            <div class="p-5" x-show="tujuan === 'tagihan' || tujuan === 'dompet'" x-cloak>
                <form method="GET" class="flex flex-wrap items-center gap-2 text-sm">
                    <input type="search" name="cari" value="{{ $cari }}" minlength="3" required placeholder="Nama santri, orang tua, NIS, atau nomor pendaftaran" aria-label="Cari keluarga" class="min-w-[16rem] flex-1 rounded-lg border border-gray-300 px-3 py-2">
                    <button class="rounded-lg border border-gray-300 px-4 py-2 hover:bg-gray-50">Cari</button>
                </form>
                @if ($cari !== '' && $keluarga->isEmpty())<p class="mt-3 text-sm text-gray-500">Tidak ada keluarga yang cocok dengan "{{ $cari }}".</p>@endif
            </div>

            <form method="POST" action="{{ route('kas_belum_jelas.mutasikan', $kas->id) }}" class="space-y-4 px-5 pb-5" data-confirm="Mutasikan uang ini? Jurnalnya langsung terbit.">
                @csrf
                <input type="hidden" name="tujuan" :value="tujuan">

                @if ($bukti->isNotEmpty())
                    <div x-show="tujuan === 'bukti'" class="space-y-2 pt-5">
                        <p class="text-xs text-gray-500">Bukti ini menunggu verifikasi dan kemungkinan uang yang sama. Memilihnya berarti buktinya diverifikasi dengan uang ini, jadi tidak tercatat dua kali. Lihat buktinya dulu.</p>
                        @foreach ($bukti as $a)
                            <label class="flex flex-wrap items-start gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                                <input type="radio" name="bukti" value="{{ $a['kunci'] }}" @checked(old('bukti') === $a['kunci']) class="mt-1 text-brand">
                                <span class="min-w-0 flex-1"><b>{{ $a['nomor'] }}</b>, {{ $a['label'] }}<span class="block text-xs text-gray-500">{{ \Illuminate\Support\Carbon::parse($a['tanggal'])->format('d/m/Y') }}{{ $a['skor'] ? ', nama cocok' : ', nama berbeda' }}. <a href="{{ $a['url'] }}" target="_blank" class="text-brand hover:underline">Lihat bukti</a></span></span>
                                <span class="font-semibold tabular-nums">{{ $rupiah($a['jumlah']) }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div x-show="tujuan === 'tagihan'" x-cloak class="space-y-3">
                    @foreach ($keluarga as $f)
                        @foreach ($f['wali'] ? $f['wali']->santri : [$f['santri']] as $s)
                            <div>
                                <p class="text-sm font-medium text-gray-800">{{ $s->nama }} <span class="text-xs font-normal text-gray-500">{{ $s->nis ?: $s->no_pendaftaran }}{{ $f['wali'] ? ", wali {$f['wali']->nama}" : '' }}</span></p>
                                @forelse ($s->tagihan as $t)
                                    <label class="mt-1 flex flex-wrap items-center gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                                        <input type="radio" name="id_tagihan" value="{{ $t->id }}" @checked((int) old('id_tagihan') === $t->id) class="text-brand">
                                        <span class="min-w-0 flex-1">{{ $t->jenis?->nama }}<span class="text-xs text-gray-500"> {{ $t->periode ?: ($t->keterangan ?: $t->tahun_ajaran) }}</span></span>
                                        <span class="tabular-nums">sisa {{ $rupiah($t->sisa) }}</span>
                                    </label>
                                @empty
                                    <p class="text-xs text-gray-400">Tidak ada tagihan terbuka.</p>
                                @endforelse
                            </div>
                        @endforeach
                    @endforeach
                </div>

                <div x-show="tujuan === 'dompet'" x-cloak class="space-y-2">
                    @foreach ($keluarga->whereNotNull('wali') as $f)
                        <label class="flex flex-wrap items-center gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                            <input type="radio" name="id_wali" value="{{ $f['wali']->id }}" @checked((int) old('id_wali') === $f['wali']->id) class="text-brand">
                            <span class="min-w-0 flex-1">{{ $f['wali']->nama }}<span class="block text-xs text-gray-500">{{ $f['wali']->santri->pluck('nama')->implode(', ') }}</span></span>
                            <span class="text-gray-600">saldo {{ $rupiah($f['saldo'] ?? 0) }}</span>
                        </label>
                    @endforeach
                </div>

                <div x-show="tujuan === 'donasi'" x-cloak class="pt-1"><x-field name="id_program" label="Program donasi" :options="$program" :value="old('id_program')" hint="Untuk infak dan sedekah umum tanpa program, pakai pilihan Infak, pendapatan, atau akun lain." /></div>

                <div x-show="tujuan === 'akun'" x-cloak class="grid gap-4 pt-1 sm:grid-cols-2">
                    <x-field name="kode_coa" label="Akun" :options="$opsiAkun" :value="old('kode_coa')" hint="Uang SPP dan tagihan santri lainnya dimutasikan ke tagihannya, supaya santrinya tidak tetap terlihat menunggak." />
                    <x-field name="kode_unit" label="Unit bisnis" :options="['' => '— tanpa unit —'] + $opsiUnit" :value="old('kode_unit')" />
                </div>

                <div x-show="tujuan === 'kembali'" x-cloak class="pt-1"><x-field name="kode_rekening" label="Dikembalikan dari rekening" :options="$opsiRekening" :value="old('kode_rekening', $kas->kode_rekening)" hint="Catat setelah uangnya benar-benar ditransfer balik. Saldo bank berkurang." /></div>

                <div class="grid gap-4 border-t border-gray-100 pt-4 sm:grid-cols-3">
                    <div x-show="tujuan !== 'bukti'">
                        <label class="mb-1 block text-sm font-medium text-gray-700">Nominal</label>
                        <x-input-rupiah name="nominal" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" :value="old('nominal', $kas->sisa)" />
                        <p class="mt-1 text-xs text-gray-400">Kurangi bila uangnya dibagi ke beberapa tujuan.</p>
                        @error('nominal')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <x-field name="tanggal" label="Tanggal mutasi" type="date" :value="old('tanggal', now()->toDateString())" />
                    <x-field name="catatan" label="Catatan" :value="old('catatan')" maxlength="200" />
                </div>
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-5 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Mutasikan</button></div>
            </form>
        </div>
    @endif

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <h2 class="border-b border-gray-100 px-5 py-3 text-sm font-semibold text-gray-800">Riwayat mutasi</h2>
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Nomor</th><th class="px-4 py-3">Tujuan</th><th class="px-4 py-3 text-right">Nominal</th><th class="px-4 py-3">Oleh</th><th class="px-4 py-3">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($kas->mutasi as $m)
                    <tr class="align-top">
                        <td class="whitespace-nowrap px-4 py-3">{{ $m->tanggal->format('d/m/Y') }}</td><td class="px-4 py-3 font-mono text-xs">{{ $m->nomor }}</td>
                        <td class="px-4 py-3">{{ $m->uraian }}<span class="block text-xs text-gray-500">{{ \App\Models\MutasiKasBelumJelas::TUJUAN[$m->tujuan] }}{{ $m->catatan ? ", {$m->catatan}" : '' }}</span></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $rupiah($m->nominal) }}</td><td class="px-4 py-3 text-gray-600">{{ $m->pencatat?->nama }}</td>
                        <td class="px-4 py-3">
                            @if ($m->status === 'void')
                                <span class="text-gray-500">Dibatalkan</span><span class="block text-xs text-red-700">{{ $m->alasan_void }}</span>
                            @elseif ($bisaVoid)
                                <details><summary class="cursor-pointer text-red-600 hover:underline">Batalkan</summary>
                                    <form method="POST" action="{{ route('kas_belum_jelas.mutasi.void', [$kas->id, $m->id]) }}" data-confirm="Batalkan mutasi {{ $m->nomor }}? Uangnya kembali ke daftar belum teridentifikasi." class="mt-2 w-56 space-y-2">
                                        @csrf @method('DELETE')
                                        <input name="alasan" required maxlength="200" placeholder="Alasan" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                        <button class="w-full rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white">Batalkan mutasi</button>
                                    </form></details>
                            @else
                                Aktif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Belum dimutasikan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($bisaVoid && $kas->status === 'aktif' && (float) $kas->sisa === (float) $kas->nominal)
        <details class="mt-5 text-sm"><summary class="cursor-pointer text-red-600 hover:underline">Void pencatatan ini</summary>
            <form method="POST" action="{{ route('kas_belum_jelas.void', $kas->id) }}" data-confirm="Void {{ $kas->nomor }}? Saldo bank di ERP berkurang lagi." class="mt-2 flex max-w-lg flex-wrap gap-2">
                @csrf @method('DELETE')
                <input name="alasan" required maxlength="200" placeholder="Alasan, misalnya salah catat" class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2">
                <button class="rounded-lg bg-red-600 px-4 py-2 font-semibold text-white">Void</button>
            </form></details>
    @endif
@endsection
