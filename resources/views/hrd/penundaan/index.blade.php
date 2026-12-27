@extends('layouts.app')

@section('title', 'Penundaan Potong Gaji')

@section('content')
    @php $w = ['diajukan' => 'bg-amber-100 text-amber-800', 'disetujui' => 'bg-emerald-100 text-emerald-700', 'ditolak' => 'bg-red-100 text-red-700', 'batal' => 'bg-gray-100 text-gray-600']; @endphp
    <div class="space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if (! $semua && ! $tertaut)
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Akun Anda belum ditautkan ke data karyawan, jadi belum bisa mengajukan penundaan. Minta HRD mengisi Akun Login di data karyawan Anda.</div>
        @elseif (\App\Support\Akses::boleh('hrd-penundaan', 'buat'))
            <form method="POST" action="{{ route('hrd.penundaan.store') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                @csrf
                <div><h2 class="font-semibold text-gray-900">Ajukan penundaan</h2>
                    <p class="text-sm text-gray-600">Potongan yang ditunda tidak dipotong bulan itu dan pelunasannya mundur satu bulan. Bulan berikutnya dipotong seperti biasa, tidak dobel.</p></div>
                @if ($opsi)
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2"><x-field name="kunci" label="Potongan" :options="$opsi" required /></div>
                        <x-field name="bulan" label="Gaji bulan" type="month" :value="$bulanBerikut" required />
                        <div class="sm:col-span-3"><x-field name="alasan" label="Alasan" maxlength="500" required /></div>
                    </div>
                    <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Ajukan</button></div>
                @else
                    <p class="text-sm text-gray-500">Tidak ada potongan gaji yang sedang berjalan.</p>
                @endif
            </form>
        @endif

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr>@if ($semua)<th class="px-4 py-3">Karyawan</th>@endif<th class="px-4 py-3">Potongan</th><th class="px-4 py-3">Gaji Bulan</th><th class="px-4 py-3">Alasan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $p)
                        <tr class="align-top">
                            @if ($semua)<td class="px-4 py-3 font-medium text-gray-900">{{ $p->karyawan?->nama }}</td>@endif
                            <td class="px-4 py-3">{{ $p->nama }}</td><td class="whitespace-nowrap px-4 py-3">{{ $p->namaBulan() }}</td><td class="px-4 py-3 text-gray-600">{{ $p->alasan }}</td>
                            <td class="px-4 py-3"><span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs {{ $w[$p->status] }}">{{ \App\Models\Hrd\PenundaanPotongan::STATUS[$p->status] }}</span>
                                @if ($p->pemutus)<span class="block text-xs text-gray-500">{{ $p->pemutus->nama }}{{ $p->catatan_putusan ? ': '.$p->catatan_putusan : '' }}</span>@endif</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-3">
                                    @if ($p->status === 'diajukan' && \App\Services\Hrd\TundaPotongan::bolehMemutus($p, auth()->user()))
                                        <form method="POST" action="{{ route('hrd.penundaan.putuskan', $p->id) }}" x-data="{ tolak: false }" class="flex flex-wrap items-center gap-2">
                                            @csrf
                                            <button x-show="! tolak" name="putusan" value="setuju" class="rounded-lg bg-green-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-green-800">Setujui</button>
                                            <button type="button" x-show="! tolak" @click="tolak = true" class="text-xs text-red-700 hover:underline">Tolak</button>
                                            <input x-show="tolak" x-cloak name="catatan" :required="tolak" maxlength="500" placeholder="alasan menolak" aria-label="Alasan menolak" class="w-40 rounded border border-gray-300 px-2 py-1 text-xs">
                                            <button x-show="tolak" x-cloak name="putusan" value="tolak" class="text-xs font-semibold text-red-700">Simpan penolakan</button>
                                        </form>
                                    @endif
                                    @if (\App\Support\Akses::boleh('hrd-penundaan', 'buat') && ($p->status === 'diajukan' || ($p->status === 'disetujui' && $semua)))
                                        <form method="POST" action="{{ route('hrd.penundaan.batal', $p->id) }}" data-confirm="Batalkan penundaan {{ $p->nama }} untuk gaji {{ $p->namaBulan() }}?">@csrf<button class="text-xs text-red-600 hover:underline">Batalkan</button></form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Belum ada pengajuan penundaan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links() }}
    </div>
@endsection
