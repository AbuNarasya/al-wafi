@extends('layouts.app')

@section('title', $p->exists ? $p->judul : 'Program Donasi Baru')

@section('content')
    @php
        $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $umum = $p->umum();
    @endphp
    <div class="mx-auto max-w-4xl">
        <a href="{{ route('program_donasi.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Program Donasi</a>

        @if (session('status'))<div class="mb-3 rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</div>@endif

        @if ($p->exists && ! $umum && $angka)
            <div class="mb-4 grid gap-3 sm:grid-cols-4">
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-500">Target</div><div class="text-lg font-semibold tabular-nums">{{ $rp($p->target) }}</div></div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-500">Terkumpul (buku besar)</div><div class="text-lg font-semibold tabular-nums text-emerald-700">{{ $rp($angka['terkumpul']) }}</div>@if ($angka['persen'] !== null)<div class="text-xs text-gray-400">{{ $angka['persen'] }}% dari target</div>@endif</div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-500">Terpakai (buku besar)</div><div class="text-lg font-semibold tabular-nums text-amber-700">{{ $rp($angka['terpakai']) }}</div></div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm"><div class="text-xs text-gray-500">Sisa dana</div><div class="text-lg font-semibold tabular-nums">{{ $rp($angka['sisa']) }}</div></div>
            </div>
            <p class="mb-4 text-xs text-gray-500">
                Dana terikat program ini: <b class="font-mono">{{ $p->kode_dana }}</b>. Donasi tunai/transfer yang diterima kantor dicatat lewat
                <b>Kas Masuk</b> (kredit akun Titipan Donasi Spesifik, pilih dana {{ $p->kode_dana }}); penggunaannya lewat <b>Kas Keluar</b>
                (debet akun yang sama, dana yang sama). Donasi dari portal tercatat otomatis.
            </p>
        @endif

        <form method="POST" enctype="multipart/form-data" action="{{ $p->exists ? route('program_donasi.update', $p->id) : route('program_donasi.store') }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf
            @if ($p->exists) @method('PUT') @endif
            <h2 class="text-base font-semibold text-gray-900">{{ $umum ? 'Donasi umum' : 'Program donasi spesifik' }}</h2>
            @if ($umum)
                <p class="text-xs text-gray-500">Donasi umum selalu terbuka, tanpa target dan tanpa laporan penggunaan. Judul, uraian, dan gambarnya boleh diubah.</p>
            @endif

            <x-field name="judul" label="Judul" :value="$p->judul" required />
            <x-field name="deskripsi" label="Uraian (tampil di portal)" :value="$p->deskripsi" textarea />
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">Gambar sampul (opsional)</label>
                @if ($p->gambar_path)
                    <img src="{{ route('program_donasi.gambar', $p->id) }}" alt="" class="mb-2 h-32 rounded-lg object-cover">
                @endif
                <input type="file" name="gambar" accept="image/jpeg,image/png,image/webp" class="text-sm">
                @error('gambar')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
            </div>

            @if ($umum)
                <input type="hidden" name="status" value="aktif">
            @else
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Target donasi</label>
                    <div class="max-w-xs"><x-input-rupiah name="target" :value="old('target', $p->target)" /></div>
                    @error('target')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="tanggal_mulai" label="Tanggal mulai (opsional)" type="date" :value="$p->tanggal_mulai?->toDateString()" />
                    <x-field name="tanggal_selesai" label="Tanggal selesai (opsional)" type="date" :value="$p->tanggal_selesai?->toDateString()" />
                </div>
                <x-field name="status" label="Status" :value="$p->status"
                         :options="['draf' => 'Draf — belum tampil di portal', 'aktif' => 'Aktif — tampil & menerima donasi', 'selesai' => 'Selesai — tampil dengan laporannya, tak menerima donasi']"
                         hint="Saat pertama kali Aktif, menu Donasi di portal wali memasang tanda lonceng." />
            @endif
            <x-field name="urutan" label="Urutan tampil" type="number" :value="$p->urutan ?? 0" />

            <div class="flex items-center justify-between border-t border-gray-100 pt-4">
                @if ($p->exists && ! $umum && \App\Support\Akses::boleh('program-donasi', 'hapus'))
                    <button form="hapus-program" class="text-sm text-red-700 hover:underline">Hapus program</button>
                @else
                    <span></span>
                @endif
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
            </div>
        </form>
        @if ($p->exists && ! $umum)
            <form id="hapus-program" method="POST" action="{{ route('program_donasi.destroy', $p->id) }}"
                  data-confirm="Hapus program donasi ini? Hanya bisa bila belum ada donasi & jurnal bertanda dananya.">
                @csrf @method('DELETE')
            </form>
        @endif

        @if ($p->exists && ! $umum)
            <div class="mt-6 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-gray-900">Kabar penggunaan (tampil di portal)</h2>
                <p class="mt-1 text-xs text-gray-500">Rincian penggunaan dana untuk wali. Jumlahnya sebaiknya sama dengan <b>Terpakai</b> di buku besar.</p>
                @if (! \App\Support\Money::eq($angka['kabar'], $angka['terpakai']))
                    <p class="mt-2 rounded bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        Jumlah kabar penggunaan {{ $rp($angka['kabar']) }} berbeda dengan terpakai di buku besar {{ $rp($angka['terpakai']) }}.
                    </p>
                @endif
                <table class="mt-3 min-w-full divide-y divide-gray-200 text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($p->kabar as $k)
                            <tr class="align-top">
                                <td class="py-2 pe-3 text-xs text-gray-500">{{ $k->tanggal->format('d/m/Y') }}</td>
                                <td class="py-2 pe-3">{{ $k->uraian }}
                                    @if ($k->foto_path)<a href="{{ route('program_donasi.kabar.foto', [$p->id, $k->id]) }}" target="_blank" class="ms-1 text-xs text-brand hover:underline">foto</a>@endif
                                </td>
                                <td class="py-2 pe-3 text-right tabular-nums">{{ $rp($k->nominal) }}</td>
                                <td class="py-2 text-right">
                                    <form method="POST" action="{{ route('program_donasi.kabar.hapus', [$p->id, $k->id]) }}" data-confirm="Hapus kabar penggunaan ini?">
                                        @csrf @method('DELETE')
                                        <button class="text-xs text-red-700 hover:underline">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="py-3 text-center text-gray-500">Belum ada kabar penggunaan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <form method="POST" enctype="multipart/form-data" action="{{ route('program_donasi.kabar.simpan', $p->id) }}" class="mt-4 grid gap-3 border-t border-gray-100 pt-4 sm:grid-cols-6">
                    @csrf
                    <div class="sm:col-span-1"><x-field name="tanggal" label="Tanggal" type="date" :value="now()->toDateString()" required /></div>
                    <div class="sm:col-span-3"><x-field name="uraian" label="Uraian" required /></div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-medium text-gray-700">Nominal</label>
                        <x-input-rupiah name="nominal" :value="old('nominal')" />
                    </div>
                    <div class="sm:col-span-4"><label class="mb-1 block text-sm font-medium text-gray-700">Foto (opsional)</label><input type="file" name="foto" accept="image/jpeg,image/png,image/webp" class="text-sm"></div>
                    <div class="flex items-end justify-end sm:col-span-2"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">+ Tambah kabar</button></div>
                </form>
            </div>
        @endif

        @if ($p->exists)
            <div class="mt-6 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-gray-900">Donasi lewat portal</h2>
                <p class="mt-1 text-xs text-gray-500">{{ $jumlahDonasi }} donasi, total {{ $rp($totalPortal) }}. Nama donatur hanya terlihat di sini — portal hanya menampilkan angka total.</p>
                <table class="mt-3 min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="text-left text-xs text-gray-500"><tr><th class="py-2">Nomor</th><th class="py-2">Tanggal</th><th class="py-2">Keluarga</th><th class="py-2">Cara</th><th class="py-2 text-right">Nominal</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($donasi as $d)
                            <tr>
                                <td class="py-2 font-mono text-xs">{{ $d->nomor }}</td>
                                <td class="py-2 text-xs">{{ $d->tanggal->format('d/m/Y') }}</td>
                                <td class="py-2">{{ $d->namaDonatur() }}</td>
                                <td class="py-2 text-xs">{{ \App\Models\Donasi::METODE[$d->metode] ?? $d->metode }}
                                    @if ($d->status !== 'terverifikasi')<span class="block {{ $d->status === 'ditolak' ? 'text-red-600' : 'text-amber-700' }}">{{ $d->status === 'ditolak' ? 'Ditolak: '.$d->alasan_tolak : 'Menunggu verifikasi' }}</span>@endif
                                    @if ($d->catatan)<span class="block text-gray-500">{{ $d->catatan }}</span>@endif
                                    @if ($d->bukti_path)<a href="{{ route('program_donasi.transfer.bukti', $d->id) }}" target="_blank" class="block text-brand hover:underline">Lihat bukti</a>@endif
                                </td>
                                <td class="py-2 text-right tabular-nums">{{ $rp($d->nominal) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-3 text-center text-gray-500">Belum ada donasi lewat portal.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
