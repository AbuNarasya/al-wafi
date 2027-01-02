@extends('layouts.app')

@section('title', 'Kas Masuk Belum Teridentifikasi')

@section('content')
    @php $buat = \App\Support\Akses::boleh('kas-belum-jelas', 'buat'); $ubah = \App\Support\Akses::boleh('kas-belum-jelas', 'ubah'); @endphp
    <p class="mb-4 text-sm text-gray-500">Uang yang sudah masuk rekening tetapi pemiliknya belum diketahui. Setelah jelas, buka barisnya lalu <b>Mutasikan</b> ke tagihan, Dompet Wali, infak, atau akun lain.</p>

    @if (! $akun || $errors->has('kode_coa'))
        <form method="POST" action="{{ route('kas_belum_jelas.akun') }}" class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-5">
            @csrf @method('PUT')
            <h2 class="text-sm font-semibold text-amber-900">Pilih akun penampungnya dulu</h2>
            <p class="mb-3 text-xs text-amber-800">Akun kewajiban, misalnya "Kas Masuk Belum Teridentifikasi". Jangan akun pendapatan, karena uangnya belum tentu milik yayasan.</p>
            @if ($ubah)
                <div class="flex flex-wrap items-end gap-3"><div class="min-w-[18rem] flex-1"><x-field name="kode_coa" label="Akun penampung" :options="$pilihanAkun" required /></div>
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Simpan</button></div>
            @endif
        </form>
    @endif
    @if ($selisihBuku !== null)
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            Saldo akun {{ $pilihanAkun[$akun] ?? $akun }} berbeda Rp {{ number_format((float) $selisihBuku, 0, ',', '.') }} dari daftar ini. Kemungkinan ada jurnal yang langsung memakai akun itu, di luar layar ini.
        </div>
    @endif

    <div class="mb-5 grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-500">Belum selesai</div><div class="text-lg font-semibold">{{ $jumlah }} transfer</div></div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-500">Sisa yang belum bertuan</div><div class="text-lg font-semibold tabular-nums">@rp($sisa)</div></div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-500">Lebih dari {{ \App\Models\KasBelumJelas::HARI_LAMA }} hari</div><div @class(['text-lg font-semibold', 'text-red-700' => $lama])>{{ $lama }} transfer</div></div>
    </div>

    @if ($buat && $akun)
        <details class="mb-5 rounded-xl border border-gray-200 bg-white shadow-sm" @if ($errors->any()) open @endif>
            <summary class="cursor-pointer px-5 py-3 text-sm font-semibold text-gray-800">Catat manual, tanpa rekening koran</summary>
            <form method="POST" action="{{ route('kas_belum_jelas.simpan') }}" class="grid gap-4 border-t border-gray-100 p-5 sm:grid-cols-2" data-confirm="Catat kas masuk ini? Jurnalnya langsung terbit.">
                @csrf
                <x-field name="kode_rekening" label="Masuk ke rekening" :options="$opsiRekening" :value="old('kode_rekening')" required />
                <x-field name="tanggal" label="Tanggal masuk" type="date" :value="old('tanggal', now()->toDateString())" required />
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Nominal <span class="text-red-500">*</span></label>
                    <x-input-rupiah name="nominal" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" :value="old('nominal')" required />
                    @error('nominal')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <x-field name="pengirim" label="Nama pengirim" :value="old('pengirim')" />
                <div class="sm:col-span-2"><x-field name="keterangan" label="Deskripsi di mutasi bank" :value="old('keterangan')" /></div>
                <div class="flex justify-end sm:col-span-2"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Catat</button></div>
            </form>
        </details>
    @endif

    <form method="GET" class="mb-3 flex flex-wrap items-center gap-2 text-sm">
        <input type="search" name="q" value="{{ $q }}" placeholder="Cari pengirim, deskripsi, nomor FT…" aria-label="Cari" class="min-w-[14rem] flex-1 rounded-lg border border-gray-300 px-3 py-2">
        <select name="status" aria-label="Status" onchange="this.form.submit()" class="rounded-lg border border-gray-300 px-3 py-2">
            @foreach ($opsiStatus as $k => $t)<option value="{{ $k }}" @selected($status === $k)>{{ $t }}</option>@endforeach
        </select>
        <button class="rounded-lg border border-gray-300 px-4 py-2 hover:bg-gray-50">Cari</button>
    </form>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Masuk</th><th class="px-4 py-3">Pengirim &amp; deskripsi</th><th class="px-4 py-3">Rekening</th><th class="px-4 py-3 text-right">Nominal</th><th class="px-4 py-3 text-right">Sisa</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $k)
                    @php $tua = $k->status === 'aktif' && (float) $k->sisa > 0 && $k->umur() > \App\Models\KasBelumJelas::HARI_LAMA; @endphp
                    <tr class="align-top hover:bg-gray-50">
                        <td class="whitespace-nowrap px-4 py-3">{{ $k->tanggal->format('d/m/Y') }}<span class="block font-mono text-xs text-gray-400">{{ $k->nomor }}</span></td>
                        <td class="min-w-[16rem] max-w-md px-4 py-3"><b class="font-medium text-gray-900">{{ $k->pengirim ?? 'Tanpa nama' }}</b><span class="block break-words text-xs text-gray-500">{{ $k->keterangan }}</span>
                            @foreach ($k->mutasi as $m)<span class="mt-0.5 block text-xs text-emerald-700">→ {{ $m->uraian }}, Rp {{ number_format((float) $m->nominal, 0, ',', '.') }}</span>@endforeach</td>
                        <td class="px-4 py-3 text-gray-600">{{ $k->rekening?->nama_rekening }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">@rp($k->nominal)</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">@rp($k->sisa)</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $k->keadaan() }}@if ($tua)<span class="block text-xs font-medium text-red-600">{{ $k->umur() }} hari</span>@endif</td>
                        <td class="px-4 py-3 text-right"><a href="{{ route('kas_belum_jelas.show', $k->id) }}" class="font-semibold text-brand hover:underline">{{ $ubah && $k->status === 'aktif' && (float) $k->sisa > 0 ? 'Mutasikan' : 'Lihat' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Tidak ada data.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
@endsection
