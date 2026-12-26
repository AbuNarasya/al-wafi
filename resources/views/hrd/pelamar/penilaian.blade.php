@extends('layouts.app')

@section('title', 'Penilaian Pelamar')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        <p class="text-sm text-gray-600">Pelamar pada lowongan yang ditugaskan kepada Anda. Penilai lain tidak melihat nilai Anda.</p>
        @forelse ($rows as $kelompok)
            <h2 class="font-semibold text-gray-900">{{ $kelompok->first()->lowongan->posisi }}</h2>
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Pelamar</th><th class="px-4 py-3">Pendidikan</th><th class="px-4 py-3">Tahap</th><th class="px-4 py-3">Nilai Anda</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($kelompok as $p)
                            @php $n = $p->nilai->firstWhere('tahap', $p->tahap); @endphp
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3"><a href="{{ route('hrd.nilai_pelamar.show', $p->id) }}" class="font-medium text-brand hover:underline">{{ $p->nama }}</a></td>
                                <td class="px-4 py-3 text-gray-600">{{ collect([\App\Models\Hrd\Pendidikan::JENJANG[$p->jenjang] ?? null, $p->jurusan])->filter()->join(', ') ?: '—' }}</td>
                                <td class="px-4 py-3">@include('hrd.pelamar._tahap', ['tahap' => $p->tahap])</td>
                                <td class="px-4 py-3">@if ($n)<b class="text-gray-900">{{ $n->nilai }}</b>@else<span class="text-amber-700">Belum dinilai</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <div class="rounded-xl border border-gray-200 bg-white p-10 text-center text-sm text-gray-400 shadow-sm">Belum ada pelamar yang perlu Anda nilai.</div>
        @endforelse
    </div>
@endsection
