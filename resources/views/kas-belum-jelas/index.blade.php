@extends('layouts.app')

@section('title', 'Kas Masuk Belum Teridentifikasi')

@section('content')
    @php $buat = \App\Support\Akses::boleh('kas-belum-jelas', 'buat'); $ubah = \App\Support\Akses::boleh('kas-belum-jelas', 'ubah'); @endphp
    <p class="mb-4 text-sm text-gray-500">Uang yang sudah masuk rekening tetapi pemiliknya belum diketahui. Setelah jelas, buka barisnya lalu <b>Mutasikan</b> ke tagihan, Dompet Wali, infak, atau akun lain.</p>

    {{-- Pengaturan akun: selalu tersedia, dan terbuka sendiri selama akunnya belum dipilih. --}}
    <details @class(['mb-5 rounded-xl border shadow-sm', 'border-amber-300 bg-amber-50' => ! $akun, 'border-gray-200 bg-white' => $akun]) @if (! $akun || $errors->has('kode_coa')) open @endif>
        <summary class="cursor-pointer px-5 py-3 text-sm text-gray-700">
            <b class="font-semibold text-gray-900">Pengaturan akun</b>
            <span class="ml-1">{{ $akun ? 'Diposting ke '.($namaAkun ?? $akun) : 'Pilih akunnya dulu sebelum mencatat.' }}</span>
        </summary>
        <form method="POST" action="{{ route('kas_belum_jelas.akun') }}" class="border-t border-gray-100 p-5" data-confirm="Simpan akun ini? Berlaku untuk kas masuk yang dicatat sesudah ini.">
            @csrf @method('PUT')
            <p class="mb-3 text-xs text-gray-600">Saat uang dicatat, jurnalnya Debet rekening penerima dan Kredit akun ini. Pilih akun kewajiban, karena uangnya belum tentu milik yayasan. Mengganti akun tidak mengubah catatan yang sudah ada.</p>
            @if ($ubah)
                <div class="flex flex-wrap items-end gap-3"><div class="min-w-[18rem] flex-1"><x-field name="kode_coa" label="Akun Kas Masuk Belum Teridentifikasi" :options="$pilihanAkun" :value="$akun" required /></div>
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
            @else
                <p class="text-xs text-gray-500">Mengganti akun butuh hak Ubah di modul ini.</p>
            @endif
        </form>
    </details>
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
        <form method="POST" action="{{ route('kas_belum_jelas.simpan') }}" class="mb-5 rounded-xl border border-gray-200 bg-white shadow-sm" data-confirm="Catat kas masuk ini? Jurnalnya langsung terbit.">
            @csrf
            <h2 class="border-b border-gray-100 px-5 py-3 text-sm font-semibold text-gray-800">Catat kas masuk</h2>
            <div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                <div class="sm:col-span-2"><x-field name="kode_rekening" label="Masuk ke rekening" :options="$opsiRekening" :value="old('kode_rekening')" required /></div>
                <x-field name="tanggal" label="Tanggal masuk" type="date" :value="old('tanggal', now()->toDateString())" max="{{ now()->toDateString() }}" required />
                <x-field name="waktu" label="Waktu" inputmode="text" :value="old('waktu')" maxlength="40" placeholder="14:05:33" hint="Salin dari rekening koran. Boleh kosong." />
                <div class="sm:col-span-2"><x-field name="no_referensi" label="Nomor referensi" :value="old('no_referensi')" maxlength="60" hint="Nomor yang sama di rekening yang sama ditolak, supaya uangnya tidak tercatat dua kali." /></div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-gray-700">Nominal <span class="text-red-500">*</span></label>
                    <x-input-rupiah name="nominal" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" :value="old('nominal')" required />
                    @error('nominal')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2"><x-field name="deskripsi" label="Deskripsi di rekening koran" textarea :value="old('deskripsi')" maxlength="500" hint="Salin apa adanya dari mutasi bank." required /></div>
                <div class="sm:col-span-2"><x-field name="keterangan" label="Keterangan" textarea :value="old('keterangan')" maxlength="500" hint="Catatan staf, misalnya hasil penelusuran." /></div>
            </div>
            @if (session('peringatan'))
                <div class="mx-5 mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                    <b>Belum dicatat. Periksa dulu, uang ini mungkin sudah tercatat:</b>
                    <ul class="mt-1 list-disc pl-5">@foreach (session('peringatan') as $p)<li>{{ $p }}</li>@endforeach</ul>
                    <label class="mt-2 flex items-center gap-2"><input type="checkbox" name="tetap" value="1" class="rounded border-gray-300 text-brand"> Uangnya berbeda, tetap catat</label>
                </div>
            @endif
            <div class="flex justify-end border-t border-gray-100 px-5 py-3"><button class="rounded-lg bg-brand px-5 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Catat</button></div>
        </form>
    @endif
    <form method="GET" class="mb-3 flex flex-wrap items-center gap-2 text-sm">
        <input type="search" name="q" value="{{ $q }}" placeholder="Cari deskripsi, keterangan, nomor referensi…" aria-label="Cari" class="min-w-[14rem] flex-1 rounded-lg border border-gray-300 px-3 py-2">
        <select name="status" aria-label="Status" onchange="this.form.submit()" class="rounded-lg border border-gray-300 px-3 py-2">
            @foreach ($opsiStatus as $k => $t)<option value="{{ $k }}" @selected($status === $k)>{{ $t }}</option>@endforeach
        </select>
        <button class="rounded-lg border border-gray-300 px-4 py-2 hover:bg-gray-50">Cari</button>
    </form>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Masuk</th><th class="px-4 py-3">Deskripsi rekening koran</th><th class="px-4 py-3">Rekening</th><th class="px-4 py-3 text-right">Sisa</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $k)
                    @php $tua = $k->status === 'aktif' && (float) $k->sisa > 0 && $k->umur() > \App\Models\KasBelumJelas::HARI_LAMA; @endphp
                    <tr class="align-top hover:bg-gray-50">
                        <td class="whitespace-nowrap px-4 py-3">{{ $k->tanggal->format('d/m/Y') }}@if ($k->waktu)<span class="block text-xs tabular-nums text-gray-600">{{ $k->waktu }}</span>@endif<span class="block font-mono text-xs text-gray-400">{{ $k->nomor }}</span></td>
                        <td class="min-w-[12rem] max-w-md px-4 py-3"><span class="block break-words text-gray-900">{{ $k->deskripsi }}</span>
                            @if ($k->no_referensi)<span class="block break-all font-mono text-xs text-gray-500">{{ $k->no_referensi }}</span>@endif
                            @if ($k->keterangan)<span class="block break-words text-xs text-gray-500">{{ $k->keterangan }}</span>@endif
                            @foreach ($k->mutasi as $m)<span class="mt-0.5 block text-xs text-emerald-700">→ {{ $m->uraian }}, Rp {{ number_format((float) $m->nominal, 0, ',', '.') }}</span>@endforeach</td>
                        <td class="px-4 py-3 text-gray-600">{{ $k->rekening?->nama_rekening }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">@rp($k->sisa)@if ((float) $k->sisa !== (float) $k->nominal)<span class="block text-xs font-normal text-gray-500">dari @rp($k->nominal)</span>@endif</td>
                        <td class="px-4 py-3">{{ $k->keadaan() }}@if ($tua)<span class="block text-xs font-medium text-red-600">{{ $k->umur() }} hari</span>@endif</td>
                        <td class="px-4 py-3 text-right"><a href="{{ route('kas_belum_jelas.show', $k->id) }}" class="font-semibold text-brand hover:underline">{{ $ubah && $k->status === 'aktif' && (float) $k->sisa > 0 ? 'Mutasikan' : 'Lihat' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Tidak ada data.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
@endsection
