@extends('layouts.app')

@section('title', 'Rekonsiliasi Rekening Koran')

@section('content')
    <p class="mb-4 text-sm text-gray-500">
        Unggah rekening koran sekali saja. ERP mencocokkannya dengan transaksi yang sudah dicatat dan memberi rekomendasi untuk sisanya.
        Tidak ada yang dibukukan sebelum Anda memeriksanya dan menekan Proses.
    </p>

    @if (\App\Support\Akses::boleh('rekening-koran', 'buat'))
        <form method="POST" action="{{ route('rekening_koran.unggah') }}" enctype="multipart/form-data" data-no-confirm class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf
            <h2 class="text-sm font-semibold text-gray-800">Unggah rekening koran</h2>
            <p class="mt-1 text-xs text-gray-500">Account Statement BSI berformat .xlsx. Rekeningnya dikenali dari nomor di dalam berkas. Unduh dengan rentang kemarin sampai hari ini, supaya transfer larut malam tidak terlewat; tanggal yang bertumpuk tidak tercatat dua kali.</p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <input type="file" name="berkas" accept=".xlsx" required aria-label="Berkas rekening koran" class="min-w-0 flex-1 text-sm">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Unggah dan cocokkan</button>
            </div>
            @error('berkas')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </form>
    @endif

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Rekening</th><th class="px-4 py-3 text-right">Mutasi</th><th class="px-4 py-3 text-right">Saldo bank</th>
                    <th class="px-4 py-3">Belum diproses</th><th class="px-4 py-3">Diunggah</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $k)
                    <tr class="hover:bg-gray-50">
                        <td class="whitespace-nowrap px-4 py-3 font-medium text-gray-900">{{ $k->dari->format('d/m/Y') }}{{ $k->dari->eq($k->sampai) ? '' : ' – '.$k->sampai->format('d/m/Y') }}</td>
                        <td class="px-4 py-3">{{ $k->rekening?->nama_rekening }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $jumlah[$k->id] }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">@if ($k->saldo_akhir !== null) @rp($k->saldo_akhir) @else — @endif</td>
                        <td class="px-4 py-3">
                            @if ($menunggu[$k->id])
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">{{ $menunggu[$k->id] }} baris</span>
                            @else
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">Selesai</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $k->pengunggah?->nama ?? '—' }}<span class="block text-xs text-gray-400">{{ $k->updated_at->format('d/m/Y H:i') }}</span></td>
                        <td class="px-4 py-3 text-right"><a href="{{ route('rekening_koran.show', $k->id) }}" class="font-semibold text-brand hover:underline">Buka</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada rekening koran yang diunggah.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
@endsection
