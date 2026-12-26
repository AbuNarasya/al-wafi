@extends('layouts.app')

@section('title', 'Izin & Cuti')

@section('content')
    <div class="space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if (! $saya && ! $semua)
            <div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Akun Anda belum ditautkan ke data karyawan, jadi belum bisa mengajukan izin. Minta HRD mengisi Akun Login di data karyawan Anda.</div>
        @elseif (\App\Support\Akses::boleh('hrd-izin', 'buat'))
            <form method="POST" action="{{ route('hrd.izin.store') }}" enctype="multipart/form-data" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm"
                  x-data="{ jenis: @js(old('jenis', 'izin')) }" data-no-confirm>
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold text-gray-900">Ajukan izin</h2>
                    @if ($cuti !== null)<p class="text-sm text-gray-600">Cuti Anda {{ $tahun }}: terpakai {{ $cuti }} dari {{ $jatah }} hari</p>@endif</div>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @if ($semua)<x-field name="kode_karyawan" label="Karyawan" :options="$karyawan" :value="$saya?->kode" required />@endif
                    <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Jenis</span><select name="jenis" x-model="jenis" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">@foreach (\App\Models\Hrd\Izin::JENIS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></label>
                    <x-field name="mulai" label="Tanggal" type="date" :value="now()->toDateString()" required />
                    <div x-show="@js(\App\Models\Hrd\Izin::SEHARIAN).includes(jenis)"><x-field name="selesai" label="Sampai (kosong = sehari)" type="date" /></div>
                    <x-field name="keterangan" label="Keterangan" maxlength="500" />
                    <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Surat (PDF atau foto, bila ada)</span><input type="file" name="berkas" accept=".pdf,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"><span class="mt-1 block text-xs text-gray-500">Paling besar {{ \App\Support\Unggahan::maksLabel() }}</span></label>
                </div>
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Ajukan</button></div>
            </form>
        @endif

        <div x-data="rowFilter" x-cloak class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <x-filter-bar placeholder="Cari nama / jenis…" />
                <div class="flex gap-3 text-sm"><a href="{{ route('hrd.izin.index', ['tahun' => $tahun - 1]) }}" class="text-brand hover:underline">&larr; {{ $tahun - 1 }}</a><b>{{ $tahun }}</b><a href="{{ route('hrd.izin.index', ['tahun' => $tahun + 1]) }}" class="text-brand hover:underline">{{ $tahun + 1 }} &rarr;</a></div>
            </div>
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr>@if ($semua)<th class="px-4 py-3">Karyawan</th>@endif<th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rows as $i)
                            <tr data-row class="align-top">
                                @if ($semua)<td class="px-4 py-3 font-medium text-gray-900">{{ $i->karyawan->nama }}</td>@endif
                                <td class="px-4 py-3">{{ \App\Models\Hrd\Izin::JENIS[$i->jenis] }}</td><td class="px-4 py-3 text-gray-600">{{ $i->rentang() }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $i->keterangan }}@if ($i->berkas)<a href="{{ route('hrd.izin.berkas', $i->id) }}" target="_blank" class="block text-brand hover:underline">Lihat surat</a>@endif</td>
                                <td class="px-4 py-3">@include('hrd.izin._status', ['status' => $i->status])<span class="block text-xs text-gray-500">{{ $i->pemutus?->nama }}{{ $i->catatan_putusan ? ': '.$i->catatan_putusan : '' }}</span></td>
                                <td class="px-4 py-3">
                                    @if ($i->status === 'diajukan' && ($semua || $i->kode_karyawan === $saya?->kode))
                                        <form method="POST" action="{{ route('hrd.izin.batal', $i->id) }}" data-confirm="Batalkan pengajuan {{ strtolower(\App\Models\Hrd\Izin::JENIS[$i->jenis]) }} {{ $i->rentang() }}?">@csrf<button class="text-red-600 hover:underline">Batalkan</button></form>
                                    @elseif ($i->status === 'disetujui' && $semua)
                                        <form method="POST" action="{{ route('hrd.izin.batal', $i->id) }}" x-data="{ buka: false }" class="flex flex-wrap gap-1">@csrf
                                            <button type="button" x-show="! buka" @click="buka = true" class="text-red-600 hover:underline">Batalkan</button>
                                            <input x-show="buka" x-cloak name="alasan" required maxlength="500" placeholder="alasan" aria-label="Alasan membatalkan" class="w-36 rounded border border-gray-300 px-2 py-1 text-xs"><button x-show="buka" x-cloak class="text-xs font-semibold text-red-700">simpan</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Belum ada izin pada {{ $tahun }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
