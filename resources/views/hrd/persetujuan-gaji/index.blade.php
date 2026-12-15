@extends('layouts.app')

@section('title', 'Persetujuan Gaji')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        <p class="text-sm text-gray-600">
            Paket gaji bulanan yang diajukan HRD. Yang tampil hanya <b>ringkasan jurnal</b> per akun dan bagian — tanpa nama dan angka
            per orang. Persetujuan memposting jurnalnya (tanggal akhir bulan gaji); pembatalan sesudahnya = jurnal balik.
            <a href="{{ route('hrd.akun_penggajian.index') }}" class="text-brand hover:underline">Akun Penggajian →</a>
        </p>
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Periode</th><th class="px-4 py-2">Status</th><th class="px-4 py-2 text-right">Karyawan</th><th class="px-4 py-2 text-right">Total jurnal</th><th class="px-4 py-2">Diajukan</th><th class="px-4 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($paket as $p)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2 font-medium text-gray-900">{{ $p->namaPeriode() }}</td>
                            <td class="px-4 py-2">
                                <span class="rounded-full px-2 py-0.5 text-xs {{ $p->status === 'diajukan' ? 'bg-amber-100 text-amber-800' : ($p->draf() ? 'bg-gray-100 text-gray-700' : 'bg-green-100 text-green-800') }}">{{ \App\Models\Hrd\PaketGaji::STATUS[$p->status] ?? $p->status }}</span>
                                @if ($p->draf() && $p->catatan_keuangan)<span class="block text-xs text-gray-500">dikembalikan: {{ \Illuminate\Support\Str::limit($p->catatan_keuangan, 60) }}</span>@endif
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $p->ringkasan_jurnal['jumlah_slip'] ?? '—' }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">@if ($p->ringkasan_jurnal)@rp($p->ringkasan_jurnal['total_debet'])@else — @endif</td>
                            <td class="px-4 py-2 text-gray-600">{{ $p->pengaju?->nama ?? '—' }} <span class="text-xs text-gray-500">{{ $p->diajukan_pada?->format('d/m/Y H:i') }}</span></td>
                            <td class="px-4 py-2 text-right"><a href="{{ route('hrd.persetujuan_gaji.show', $p->id) }}" class="text-brand hover:underline">Buka</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Belum ada paket gaji yang diajukan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
