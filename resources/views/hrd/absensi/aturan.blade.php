@extends('layouts.app')

@section('title', 'Aturan Absensi')

@section('content')
    @php $ubah = \App\Support\Akses::boleh('hrd-komponen-gaji', 'ubah'); $A = \App\Models\Hrd\AturanAbsen::class; @endphp
    <div class="mx-auto max-w-4xl space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <div class="space-y-1 rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-700 shadow-sm">
            <p>@if ($potongan)Potongan masuk ke slip sebagai <b>{{ $potongan->nama }}</b>.@else<span class="text-amber-700">Potongan belum masuk ke slip. Tambahkan komponen berjenis Potongan dengan cara hitung "{{ \App\Models\Hrd\KomponenGaji::CARA['absensi'] }}" di <a href="{{ route('hrd.komponen.create') }}" class="font-semibold underline">Komponen Gaji</a>.</span>@endif</p>
            <p>@if ($hadir->isNotEmpty())Jumlah hari hadir dipakai oleh <b>{{ $hadir->implode(', ') }}</b>.@else Belum ada tunjangan yang jumlahnya mengikuti hari hadir.@endif</p>
            <p>Jam masuk dan pulang diatur di <a href="{{ route('hrd.pola_kerja.index') }}" class="text-brand hover:underline">Pola Kerja &amp; Hari Libur</a>. Hari yang jamnya kosong tidak dinilai telat.</p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-4 py-3"><h2 class="font-semibold text-gray-900">Potongan per kejadian</h2>
                <p class="text-xs text-gray-500">Yang berlaku hanya tingkat tertinggi yang terlewati. Contoh: "lebih dari 10 menit" berarti telat 1–10 menit masih ditoleransi.</p></div>
            <ul class="divide-y divide-gray-50 text-sm">
                @forelse ($aturan->flatten(1) as $a)
                    <li class="flex items-center justify-between gap-3 px-4 py-2"><span>{{ $a->label() }}</span>
                        <span class="flex items-center gap-4"><b class="tabular-nums">@if ($a->cara === 'persen'){{ rtrim(rtrim(str_replace('.', ',', (string) $a->nilai), '0'), ',') }}% <span class="font-normal text-gray-500">tunjangan sehari</span>@else @rp($a->nilai) @endif</b>
                            @if ($ubah)<form method="POST" action="{{ route('hrd.aturan_absensi.destroy', $a->id) }}" data-confirm="Hapus aturan {{ $a->label() }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>@endif</span></li>
                @empty
                    <li class="px-4 py-6 text-center text-gray-500">Belum ada aturan, jadi belum ada yang dipotong.</li>
                @endforelse
            </ul>
            @if ($ubah)
                <form method="POST" action="{{ route('hrd.aturan_absensi.store') }}" class="flex flex-wrap items-end gap-3 border-t border-gray-100 p-4 text-sm" x-data="{ jenis: @js(old('jenis', 'telat')) }" data-no-confirm>
                    @csrf
                    <label><span class="mb-1 block text-gray-700">Kejadian</span><select name="jenis" x-model="jenis" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">@foreach ($A::JENIS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></label>
                    <label x-show="@js($A::BERMENIT).includes(jenis)"><span class="mb-1 block text-gray-700">Lebih dari (menit)</span><input type="number" name="lebih_dari" min="0" max="1440" value="{{ old('lebih_dari', 10) }}" class="w-28 rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                    <label><span class="mb-1 block text-gray-700">Dipotong</span><input name="nilai" inputmode="decimal" required value="{{ old('nilai') }}" placeholder="mis. 10000" class="w-32 rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                    <label><span class="mb-1 block text-gray-700">Satuan</span><select name="cara" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">@foreach ($A::CARA as $v => $l)<option value="{{ $v }}" @selected(old('cara') === $v)>{{ $l }}</option>@endforeach</select></label>
                    <button class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">Simpan aturan</button>
                    <p class="w-full text-xs text-gray-500">Kejadian dan menit yang sama menggantikan aturan lamanya.</p>
                </form>
            @endif
        </div>

        <form method="POST" action="{{ route('hrd.aturan_absensi.setelan') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
            @csrf
            <h2 class="font-semibold text-gray-900">Setelan</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="awal" label="Periode absensi mulai tanggal" type="number" min="1" max="28" :value="$awal" required hint="1 = tanggal 1 sampai akhir bulan. 21 = tanggal 21 bulan lalu sampai tanggal 20 bulan ini." />
                <x-field name="cuti" label="Jatah cuti per tahun (hari kerja)" type="number" min="0" max="60" :value="$cuti" required hint="Hanya ditampilkan ke atasan sebagai pertimbangan, tidak menahan pengajuan." />
            </div>
            <label class="flex items-start gap-2"><input type="checkbox" name="batasi" value="1" class="mt-0.5" @checked($batasi)> Potongan sebulan paling banyak sebesar tunjangan kehadiran bulan itu</label>
            @if ($ubah)<div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">Simpan setelan</button></div>@endif
        </form>
    </div>
@endsection
