@extends('layouts.app')

@section('title', 'Persetujuan Izin')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if ($tanpaBagian)<div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Akun Anda belum punya bagian, jadi tidak ada karyawan yang bisa diputuskan. Minta admin mengisi bagian di data pengguna.</div>@endif
        @forelse ($rows as $i)
            <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
                <div><h2 class="font-semibold text-gray-900">{{ $i->karyawan->nama }} <span class="font-normal text-gray-500">· {{ $i->karyawan->bagian?->nama_bagian ?? 'tanpa bagian' }}</span></h2>
                    <p class="text-gray-700">{{ \App\Models\Hrd\Izin::JENIS[$i->jenis] }}, {{ $i->rentang() }}</p>
                    @if ($i->keterangan)<p class="text-gray-600">{{ $i->keterangan }}</p>@endif
                    @if ($i->berkas)<a href="{{ route('hrd.izin.berkas', $i->id) }}" target="_blank" class="text-brand hover:underline">Lihat surat</a>@endif
                    @if (isset($cuti[$i->id]))<p class="{{ $cuti[$i->id] >= $jatah ? 'text-amber-700' : 'text-gray-500' }}">Cuti yang sudah disetujui tahun ini: {{ $cuti[$i->id] }} dari {{ $jatah }} hari.</p>@endif
                    <p class="text-xs text-gray-500">Diajukan {{ $i->pembuat?->nama ?? '—' }}, {{ $i->created_at->format('d/m/Y H:i') }}</p></div>
                @if (\App\Support\Akses::boleh('hrd-setuju-izin', 'ubah'))
                    <form method="POST" action="{{ route('hrd.setuju_izin.putuskan', $i->id) }}" class="flex flex-wrap items-end gap-2 border-t border-gray-100 pt-3" data-confirm="Simpan keputusan izin {{ $i->karyawan->nama }}?">
                        @csrf
                        <label class="min-w-0 flex-1"><span class="mb-1 block text-gray-700">Catatan (wajib bila ditolak)</span><input name="catatan" maxlength="500" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                        <button name="putusan" value="tolak" class="rounded-lg border border-gray-300 px-4 py-2 hover:bg-gray-50">Tolak</button>
                        <button name="putusan" value="setuju" class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">Setujui</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="rounded-xl border border-gray-200 bg-white p-10 text-center text-sm text-gray-500 shadow-sm">Tidak ada izin yang menunggu keputusan Anda.</div>
        @endforelse
        @if ($riwayat->isNotEmpty())
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Keputusan terakhir</h2>
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Karyawan</th><th class="px-4 py-2">Izin</th><th class="px-4 py-2">Status</th><th class="px-4 py-2">Diputus</th></tr></thead>
                    <tbody class="divide-y divide-gray-50">@foreach ($riwayat as $i)<tr><td class="px-4 py-2">{{ $i->karyawan->nama }}</td><td class="px-4 py-2 text-gray-600">{{ \App\Models\Hrd\Izin::JENIS[$i->jenis] }}, {{ $i->rentang() }}</td><td class="px-4 py-2">@include('hrd.izin._status', ['status' => $i->status])</td><td class="px-4 py-2 text-gray-600">{{ $i->pemutus?->nama ?? '—' }}, {{ $i->diputus_pada->format('d/m/Y') }}{{ $i->catatan_putusan ? ': '.$i->catatan_putusan : '' }}</td></tr>@endforeach</tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
