@extends('layouts.app')

@section('title', 'Pembayaran Gaji')

@section('content')
    <div class="mx-auto max-w-5xl space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">Pembayaran Gaji</h2>
            <p class="text-sm text-gray-500">@if ($keuangan) HRD menyiapkan siapa yang dibayar per gelombang; keuangan membayar lalu mencatatnya di sini. @else Cara gaji bersih sampai ke rekening karyawan. Pilihan ini menentukan apakah keuangan melihat gaji per orang. @endif</p>
        </div>

        @if ($keuangan)
            <div class="rounded-xl border bg-white text-sm shadow-sm {{ $menunggu->isNotEmpty() ? 'border-amber-300' : 'border-gray-200' }}">
                <h3 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Menunggu dibayar</h3>
                <ul class="divide-y divide-gray-100">
                    @forelse ($menunggu as $g)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div>
                                <p><b>{{ $g->paket->namaPeriode() }}</b> · Gelombang {{ $g->gelombang }} · {{ \App\Models\Hrd\PembayaranGaji::METODE[$g->metode] }}</p>
                                <p class="text-xs text-gray-500">{{ $g->jumlah_orang }} orang · <span class="font-semibold text-gray-700">@rp($g->total)</span> · disiapkan {{ $g->penyiap?->nama ?? '—' }} {{ $g->disiapkan_pada?->format('d/m/Y H:i') }}</p>
                            </div>
                            <a href="{{ route('hrd.pembayaran_gaji.show', $g->id_paket) }}#gelombang-{{ $g->id }}" class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">Bayar</a>
                        </li>
                    @empty
                        <li class="px-4 py-5 text-gray-500">Tidak ada yang menunggu. Gelombang muncul di sini setelah HRD menyiapkannya.</li>
                    @endforelse
                </ul>
            </div>
            @if (! $brankas && $calonHrd)
                <p class="text-sm text-gray-600">Bagian HRD (menyiapkan gelombang dan cara bayar) tampil setelah brankas dibuka. <a href="{{ route('hrd.pembayaran_gaji.index', ['hrd' => 1]) }}" class="font-semibold text-brand hover:underline">Buka brankas</a></p>
            @endif
        @endif

        @if ($brankas)
        <form method="POST" action="{{ route('hrd.pembayaran_gaji.cara') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm"
              data-confirm="Simpan cara bayar gaji? Perubahan dicatat di log brankas dan berlaku untuk pembayaran yang disiapkan sesudah ini.">
            @csrf
            <h3 class="font-semibold text-gray-900">Cara bayar</h3>
            <label class="flex gap-3 rounded-lg border p-3 {{ $cara === 'rincian' ? 'border-brand bg-blue-50' : 'border-gray-200' }}">
                <input type="radio" name="cara" value="rincian" @checked($cara === 'rincian') class="mt-1">
                <span class="text-sm"><b>Cara A — rincian per orang ke bendahara.</b>
                    <span class="block text-gray-600">HRD menyerahkan daftar nama, rekening, dan nominal. Keuangan mentransfer dari daftar itu.
                        <b class="text-amber-700">Gaji per orang terbuka bagi keuangan.</b></span></span>
            </label>
            <label class="flex gap-3 rounded-lg border p-3 {{ $cara === 'berkas' ? 'border-brand bg-blue-50' : 'border-gray-200' }}">
                <input type="radio" name="cara" value="berkas" @checked($cara === 'berkas') class="mt-1">
                <span class="text-sm"><b>Cara B — berkas transfer dari HRD.</b>
                    <span class="block text-gray-600">HRD mengunduh berkas transfer (CSV) untuk diunggah ke internet banking. Keuangan hanya melihat jumlah orang dan total.
                        Format CSV masih umum (No, Nama, Bank, No Rekening, Atas Nama, Nominal, Keterangan) — belum mengikuti format unggah bank tertentu.</span></span>
            </label>
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs text-gray-500">
                    @if ($setelan)
                        Terakhir diubah {{ $setelan->pengubah?->nama ?? '—' }} {{ $setelan->updated_at?->format('d/m/Y H:i') }}.
                    @else
                        Belum dipilih — pembayaran belum bisa disiapkan.
                    @endif
                </p>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
            </div>
        </form>
        @endif

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <h3 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Paket yang sudah disetujui</h3>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Periode</th><th class="px-4 py-2">Status</th><th class="px-4 py-2 text-right">Gelombang</th><th class="px-4 py-2">Karyawan</th><th class="px-4 py-2 text-right">Sudah dibayar</th><th class="px-4 py-2 text-right">Sisa</th><th class="px-4 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($paket as ['paket' => $p, 'r' => $r])
                        <tr>
                            <td class="px-4 py-2">{{ $p->namaPeriode() }}</td>
                            <td class="px-4 py-2">
                                @if ($p->pembayaran->isEmpty())<span class="text-amber-700">Belum disiapkan</span>
                                @else {{ $p->status === 'disetujui' ? 'Siap dibayar' : \App\Models\Hrd\PaketGaji::STATUS[$p->status] }}
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $p->pembayaran->count() }}</td>
                            <td class="px-4 py-2 text-gray-600">{{ $r['orang']['lunas'] }} lunas · {{ $r['orang']['sebagian'] }} sebagian · {{ $r['orang']['belum'] }} belum</td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($r['dibayar'])</td>
                            <td class="px-4 py-2 text-right tabular-nums">@rp($r['sisa'])</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right">
                                @if ($keuangan)<a href="{{ route('hrd.pembayaran_gaji.show', $p->id) }}" class="text-brand hover:underline">Buka</a>@endif
                                @if ($brankas)<a href="{{ route('hrd.penggajian.bayar', $p->id) }}" class="ml-3 text-brand hover:underline">Siapkan</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Belum ada paket gaji yang disetujui keuangan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($brankas)
        <details class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
            <summary class="cursor-pointer font-semibold text-gray-900">Riwayat perubahan cara bayar</summary>
            <ul class="mt-2 space-y-0.5 text-gray-700">
                @forelse ($log as $l)
                    <li>{{ $l->dibuat_pada?->format('d/m/Y H:i') }} — {{ $l->pengguna?->nama ?? '—' }}: {{ $l->keterangan }}</li>
                @empty
                    <li class="text-gray-400">Belum pernah diubah.</li>
                @endforelse
            </ul>
        </details>
        @endif
    </div>
@endsection
