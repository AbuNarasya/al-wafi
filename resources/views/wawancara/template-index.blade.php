@extends('layouts.app')

@section('title', 'Template Wawancara')

@section('content')
    <div class="mx-auto max-w-5xl">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-3xl text-sm text-gray-500">
                Daftar pertanyaan wawancara orang tua, wawancara calon santri, dan observasi. Template dipakai saat PPSB
                membuat sesi di <b>PPSB › Proses Seleksi › Wawancara</b>. Template yang sudah dipakai sesi tak bisa diubah
                (supaya hasil lama tetap cocok dengan pertanyaannya) — gunakan <b>Duplikat</b> lalu ubah salinannya.
            </p>
            @if (\App\Support\Akses::boleh('template-wawancara', 'buat'))
                <a href="{{ route('template_wawancara.create') }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">+ Template Baru</a>
            @endif
        </div>

        {{-- Saklar wawancara wajib (22 Des 2026). --}}
        <div @class(['mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 text-sm',
                     'border-emerald-300 bg-emerald-50 text-emerald-900' => $wajib, 'border-gray-200 bg-white text-gray-700' => ! $wajib])>
            <div class="max-w-3xl">
                <p class="font-semibold">Wawancara: {{ $wajib ? 'WAJIB sebelum Selesai Seleksi' : 'tidak menghalangi seleksi' }}</p>
                <p class="mt-0.5">Bila wajib, <b>Selesai Seleksi</b> di detail calon baru bisa ditekan setelah calon punya minimal satu sesi
                    wawancara berstatus <b>Selesai</b> (sesi yang dibatalkan tidak dihitung).</p>
            </div>
            @if (\App\Support\Akses::boleh('template-wawancara', 'ubah'))
                <form method="POST" action="{{ route('template_wawancara.saklar_wajib') }}" data-no-confirm>
                    @csrf @method('PUT')
                    <input type="hidden" name="wajib" value="{{ $wajib ? 0 : 1 }}">
                    <button class="rounded-lg border border-current px-3 py-1.5 text-sm font-semibold">{{ $wajib ? 'Jadikan tidak wajib' : 'Jadikan wajib' }}</button>
                </form>
            @endif
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Nama</th>
                        <th class="px-4 py-2">Jenis</th>
                        <th class="px-4 py-2">Jenjang</th>
                        <th class="px-4 py-2 text-right">Dipakai</th>
                        <th class="px-4 py-2">Status</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($daftar as $t)
                        <tr>
                            <td class="px-4 py-2"><a href="{{ route('template_wawancara.show', $t) }}" class="font-medium text-brand hover:underline">{{ $t->nama }}</a></td>
                            <td class="px-4 py-2 text-gray-600">{{ $t->labelJenis() }}</td>
                            <td class="px-4 py-2 text-gray-600">{{ $t->jenjang->pluck('nama')->implode(', ') ?: 'Semua jenjang' }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-gray-600">{{ $t->sesi_count }} sesi</td>
                            <td class="px-4 py-2">
                                @if ($t->aktif)
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Aktif</span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right whitespace-nowrap">
                                <a href="{{ route('template_wawancara.show', $t) }}" class="text-xs font-semibold text-brand hover:underline">Lihat</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">Belum ada template.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
