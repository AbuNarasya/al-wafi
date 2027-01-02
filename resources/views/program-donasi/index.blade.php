@extends('layouts.app')

@section('title', 'Program Donasi')

@section('content')
    @php
        $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $bolehUbah = \App\Support\Akses::boleh('program-donasi', 'ubah');
    @endphp
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-gray-900">Program Donasi</h1>
            <p class="mt-1 max-w-2xl text-sm text-gray-500">
                Tampil di menu <b>Donasi</b> portal wali. Donasi umum selalu terbuka; program spesifik punya target,
                pencapaian, dan laporan penggunaan. Angka pencapaian &amp; penggunaan dibaca dari buku besar.
            </p>
        </div>
        @if (\App\Support\Akses::boleh('program-donasi', 'buat'))
            <a href="{{ route('program_donasi.create') }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Program Donasi</a>
        @endif
    </div>

    @if (session('status'))<div class="mb-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</div>@endif

    @if (! $s?->kode_coa_donasi_umum || ! $s?->kode_coa_donasi_spesifik)
        <div class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            Akun donasi belum lengkap — wali belum bisa berdonasi ke program yang akunnya kosong. Pilih di <b>Pengaturan akun</b> di bawah.
        </div>
    @endif

    @if ($menunggu->isNotEmpty())
        @php $bolehVerif = $bolehUbah && (auth()->user()->tim_keuangan || auth()->user()->is_admin); @endphp
        <div class="mb-4 rounded-xl border border-amber-200 bg-white shadow-sm">
            <div class="border-b border-amber-100 bg-amber-50 px-4 py-3">
                <h2 class="text-sm font-semibold text-amber-900">Donasi transfer menunggu verifikasi ({{ $menunggu->count() }})</h2>
                <p class="text-xs text-amber-800">Belum dihitung dan belum dijurnal. Cocokkan bukti dengan mutasi rekening sebelum memverifikasi.</p>
            </div>
            <div class="overflow-x-auto pb-2">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="text-left text-xs text-gray-500"><tr>
                        <th class="px-4 py-2">Nomor</th><th class="px-4 py-2">Tanggal transfer</th><th class="px-4 py-2">Donatur</th><th class="px-4 py-2">Program</th>
                        <th class="px-4 py-2">Rekening tujuan</th><th class="px-4 py-2 text-right">Nominal</th><th class="px-4 py-2">Aksi</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($menunggu as $d)
                            <tr class="align-top">
                                <td class="px-4 py-2 font-mono text-xs">{{ $d->nomor }}</td>
                                <td class="px-4 py-2">{{ $d->tanggal->format('d/m/Y') }} @if ($d->catatan)<span class="block text-xs text-gray-500">{{ $d->catatan }}</span>@endif</td>
                                <td class="px-4 py-2">{{ $d->namaDonatur() }}</td>
                                <td class="px-4 py-2">{{ $d->program->judul }}</td>
                                <td class="px-4 py-2 text-xs">{{ $d->rekening?->nama_rekening }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right font-semibold tabular-nums">{{ $rp($d->nominal) }}</td>
                                <td class="px-4 py-2 text-xs">
                                    <div class="flex flex-wrap items-center gap-3" x-data="{ tolak: false }">
                                        <a href="{{ route('program_donasi.transfer.bukti', $d->id) }}" target="_blank" class="text-brand hover:underline">Lihat bukti</a>
                                        @if ($bolehVerif)
                                            <form method="POST" action="{{ route('program_donasi.transfer.verifikasi', $d->id) }}" onsubmit="return confirm('Verifikasi donasi {{ $d->nomor }}? Pastikan dananya sudah masuk.')">@csrf<button class="font-semibold text-emerald-700 hover:underline">Verifikasi</button></form>
                                            <button type="button" @click="tolak = ! tolak" class="text-red-600 hover:underline">Tolak</button>
                                            <form x-show="tolak" x-cloak method="POST" action="{{ route('program_donasi.transfer.tolak', $d->id) }}" class="flex w-full gap-2">
                                                @csrf<input type="text" name="alasan" required maxlength="255" placeholder="Alasan (dibaca wali)" class="w-full min-w-[12rem] rounded border-gray-300 text-sm">
                                                <button class="shrink-0 rounded bg-red-600 px-3 py-1.5 font-semibold text-white">Tolak</button>
                                            </form>
                                        @else
                                            <span class="text-gray-400">menunggu keuangan</span>
                                        @endif
                                    </div>
                                    @if ($bolehVerif)
                                        @include('kas-belum-jelas._kembaran', ['kunci' => "Donasi:{$d->id}"])
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">Program</th><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Periode</th>
                    <th class="px-4 py-3 text-right">Target</th><th class="px-4 py-3 text-right">Terkumpul</th>
                    <th class="px-4 py-3 text-right">Terpakai</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($program as $p)
                    @php $a = $angka[$p->id] ?? null; @endphp
                    <tr class="align-top hover:bg-gray-50">
                        <td class="min-w-[14rem] px-4 py-3">
                            <div class="font-medium text-gray-900">{{ $p->judul }}</div>
                            <div class="text-xs text-gray-500">{{ $jumlahDonasi[$p->id] ?? 0 }} donasi lewat portal @if ($p->kode_dana)· dana {{ $p->kode_dana }}@endif</div>
                        </td>
                        <td class="px-4 py-3">
                            @if ($p->umum())
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">Umum</span>
                            @else
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">Spesifik</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            @if ($p->umum())
                                Selalu terbuka
                            @else
                                {{ $p->tanggal_mulai?->format('d/m/Y') ?? '—' }} s.d. {{ $p->tanggal_selesai?->format('d/m/Y') ?? '—' }}
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $p->umum() ? '—' : $rp($p->target) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            @if ($p->umum())
                                {{ $rp($totalUmum) }} <div class="text-[11px] text-gray-400">dari portal</div>
                            @else
                                {{ $rp($a['terkumpul'] ?? 0) }} @if (($a['persen'] ?? null) !== null)<div class="text-[11px] text-gray-400">{{ $a['persen'] }}%</div>@endif
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $p->umum() ? '—' : $rp($a['terpakai'] ?? 0) }}</td>
                        <td class="px-4 py-3">
                            @if ($p->status === 'aktif')
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">Aktif</span>
                            @elseif ($p->status === 'draf')
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Draf</span>
                            @else
                                <span class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-700">Selesai</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if ($bolehUbah)
                                <a href="{{ route('program_donasi.edit', $p->id) }}" class="text-brand hover:underline">Buka</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">Belum ada program donasi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('program_donasi.akun') }}" class="mt-6 max-w-2xl space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        @csrf @method('PUT')
        <h2 class="text-base font-semibold text-gray-900">Pengaturan akun</h2>
        <x-field name="kode_coa_donasi_umum" label="Akun donasi umum (Infaq dan Sedekah)" :value="$s?->kode_coa_donasi_umum"
                 :options="['' => '— belum dipilih —'] + $akunPendapatan"
                 hint="Donasi umum dari portal: D rekening penerima (VA / transfer) atau Titipan Dompet Wali, K akun ini." />
        <x-field name="kode_coa_donasi_spesifik" label="Akun donasi spesifik (Titipan Donasi Spesifik)" :value="$s?->kode_coa_donasi_spesifik"
                 :options="['' => '— belum dipilih —'] + $akunKewajiban"
                 hint="Donasi program spesifik dikredit ke akun titipan ini dengan tanda dana programnya. Penggunaannya dicatat lewat Kas Keluar: debet akun titipan ini dan pilih dana program yang sama." />
        @if ($bolehUbah)
            <div class="flex justify-end border-t border-gray-100 pt-4">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan akun</button>
            </div>
        @endif
    </form>
@endsection
