@extends('layouts.app')

@section('title', 'Proses Gaji')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        <p class="text-sm text-gray-600">
            Satu paket gaji per bulan. Paket dibuat sebagai <b>Draf</b>: semua karyawan yang digaji bulan itu mendapat slip, dihitung
            dari gaji tetap yang berlaku di akhir bulan, BPJS, PPh 21, dan semua potongan yang disepakati (pinjaman, tagihan anak, daycare, laundry, piutang lain). Komponen tidak tetap
            (lembur, insentif) diisi per slip.
        </p>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('hrd.penggajian.store') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm"
              data-confirm="Buat paket gaji untuk bulan ini?">
            @csrf
            <label class="text-sm"><span class="block font-medium text-gray-700">Bulan</span>
                <input type="month" name="periode" value="{{ old('periode', $usulan) }}" required class="rounded border-gray-300 text-sm"></label>
            <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Buat paket gaji</button>
            <a href="{{ route('hrd.penggajian.saldo_awal') }}" class="ml-auto text-sm text-brand hover:underline">Saldo awal PPh 21 →</a>
        </form>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Periode</th><th class="px-4 py-2">Status</th><th class="px-4 py-2 text-right">Slip</th><th class="px-4 py-2">Dihitung</th><th class="px-4 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($paket as $p)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2 font-medium text-gray-900">{{ $p->namaPeriode() }}</td>
                            <td class="px-4 py-2"><span class="rounded-full px-2 py-0.5 text-xs {{ $p->draf() ? 'bg-gray-100 text-gray-700' : 'bg-green-100 text-green-800' }}">{{ \App\Models\Hrd\PaketGaji::STATUS[$p->status] ?? $p->status }}</span></td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $p->slip_count }}</td>
                            <td class="px-4 py-2 text-gray-600">{{ $p->dihitung_pada?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="px-4 py-2 text-right"><a href="{{ route('hrd.penggajian.show', $p->id) }}" class="text-brand hover:underline">Buka</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada paket gaji.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
