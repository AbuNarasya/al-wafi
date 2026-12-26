@extends('layouts.app')

@section('title', 'Persetujuan Lowongan')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @forelse ($rows as $l)
            <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div>
                    <h2 class="font-semibold text-gray-900">{{ $l->posisi }}</h2>
                    <p class="text-sm text-gray-500">Diajukan {{ $l->pengaju?->nama ?? '—' }} · {{ $l->diajukan_pada->format('d/m/Y H:i') }}</p>
                </div>
                @include('hrd.lowongan._rincian')
                @if ($l->diajukan_oleh === auth()->id())
                    <p class="text-sm text-gray-500">Anda yang mengajukan, jadi harus diputuskan orang lain.</p>
                @elseif (\App\Support\Akses::boleh('hrd-setuju-lowongan', 'ubah'))
                    <form method="POST" action="{{ route('hrd.setuju_lowongan.putuskan', $l->id) }}" class="flex flex-wrap items-end gap-2 border-t border-gray-100 pt-4" data-confirm="Simpan keputusan untuk lowongan {{ $l->posisi }}?">
                        @csrf
                        <label class="min-w-0 flex-1 text-sm"><span class="mb-1 block text-gray-700">Catatan (wajib bila dikembalikan)</span>
                            <input name="catatan" maxlength="1000" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                        <button name="putusan" value="tolak" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Kembalikan</button>
                        <button name="putusan" value="setuju" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Setujui</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="rounded-xl border border-gray-200 bg-white p-10 text-center text-sm text-gray-400 shadow-sm">Tidak ada lowongan yang menunggu persetujuan.</div>
        @endforelse

        @if ($riwayat->isNotEmpty())
            <h3 class="pt-2 font-semibold text-gray-900">Keputusan terakhir</h3>
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Posisi</th><th class="px-4 py-3">Diajukan</th><th class="px-4 py-3">Diputuskan</th><th class="px-4 py-3">Status sekarang</th><th class="px-4 py-3">Catatan</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($riwayat as $r)
                            <tr><td class="px-4 py-3 font-medium text-gray-900">{{ $r->posisi }}</td><td class="px-4 py-3 text-gray-600">{{ $r->pengaju?->nama ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $r->pemutus?->nama ?? '—' }}, {{ $r->diputus_pada->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">@include('hrd.lowongan._status', ['status' => $r->status])</td><td class="px-4 py-3 text-gray-600">{{ $r->catatan_putusan ?: '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
