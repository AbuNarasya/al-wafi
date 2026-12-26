@extends('layouts.app')

@section('title', 'Impor Mesin Absensi')

@section('content')
    <div class="space-y-4">
        @include('hrd.absensi._tab')
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if ($tertahan)<div class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Berkas {{ $tertahan }} belum selesai diimpor. <a href="{{ route('hrd.absensi.periksa') }}" class="font-semibold underline">Lanjutkan</a></div>@endif

        <form method="POST" action="{{ route('hrd.absensi.unggah') }}" enctype="multipart/form-data" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm" data-no-confirm>
            @csrf
            <p class="text-sm text-gray-600">Unggah berkas ekspor dari mesin absensi (CSV, TXT, DAT, atau XLSX). Boleh berupa daftar tap maupun rekap harian. Berkas .xls lama disimpan ulang dulu sebagai .xlsx di Excel.</p>
            <div class="grid gap-4 sm:grid-cols-3">
                @if ($mesin->isNotEmpty())<x-field name="id_mesin" label="Mesin" :options="$mesin->pluck('nama', 'id')->all()" :value="$mesin->count() === 1 ? $mesin->first()->id : null" />@endif
                <x-field name="mesin_baru" :label="$mesin->isEmpty() ? 'Nama mesin' : 'Atau mesin baru'" placeholder="mis. Kantor putra" :required="$mesin->isEmpty()" />
                <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Berkas <span class="text-red-500">*</span></span>
                    <input type="file" name="berkas" required accept=".csv,.txt,.dat,.xls,.xlsx" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"></label>
            </div>
            <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Periksa berkas</button></div>
        </form>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Impor terakhir</h2>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Berkas</th><th class="px-4 py-2">Mesin</th><th class="px-4 py-2">Tanggal</th><th class="px-4 py-2 text-right">Tap</th><th class="px-4 py-2">Diimpor</th><th class="px-4 py-2"></th></tr></thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($riwayat as $i)
                        <tr><td class="break-all px-4 py-2">{{ $i->nama_berkas }}</td><td class="px-4 py-2 text-gray-600">{{ $i->mesin->nama }}</td><td class="px-4 py-2 text-gray-600">{{ $i->dari->format('d/m/Y') }} s.d. {{ $i->sampai->format('d/m/Y') }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($i->jumlah, 0, ',', '.') }}</td><td class="px-4 py-2 text-gray-600">{{ $i->pembuat?->nama ?? '—' }}, {{ $i->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-2 text-right">@if (\App\Support\Akses::boleh('hrd-absensi', 'hapus'))<form method="POST" action="{{ route('hrd.absensi.impor.hapus', $i->id) }}" data-confirm="Hapus impor {{ $i->nama_berkas }} beserta {{ number_format($i->jumlah, 0, ',', '.') }} tap-nya?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>@endif</td></tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Belum ada berkas yang diimpor.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
