@extends('layouts.app')

@section('title', 'Potongan Gaji Karyawan')

@section('content')
    <div class="space-y-4">
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <p class="max-w-3xl text-sm text-gray-600">Semua potongan ini masuk sendiri ke slip setiap proses gaji sampai lunas. Jurnal dan sisanya beres saat keuangan menyetujui paket gaji.</p>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Potongan berjalan</h2>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Karyawan</th><th class="px-4 py-2">Potongan</th><th class="px-4 py-2 text-right">Setiap gajian</th><th class="px-4 py-2">Berikutnya</th><th class="px-4 py-2 text-right">Sudah dipotong</th><th class="px-4 py-2 text-right">Sisa</th><th class="px-4 py-2"></th></tr></thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($berjalan->sortBy(fn ($s) => $nama[$s['kode_karyawan']] ?? '') as $s)
                        <tr class="align-top">
                            <td class="px-4 py-2">{{ $nama[$s['kode_karyawan']] ?? '' }}</td><td class="px-4 py-2">{{ $s['nama'] }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@rp(min($s['angsuran'], $s['sisa']))</td>
                            <td class="px-4 py-2 text-gray-600">{{ $s['kali'] > 1 ? 'ke-'.\App\Services\Hrd\PotonganTerhubung::ke($s).' dari '.$s['kali'] : 'sekaligus' }}@if ($s['mulai']->format('Y-m') > now()->format('Y-m'))<span class="block text-xs">mulai {{ \App\Models\Hrd\PaketGaji::namaBulan($s['mulai']) }}</span>@endif</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@rp($s['sudah'])</td><td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@rp($s['sisa'])</td>
                            <td class="px-4 py-2">
                                @if (in_array($s['jenis'], \App\Services\Hrd\PotonganTerhubung::LAYANAN, true))
                                    <form method="POST" action="{{ route('hrd.potongan.layanan', [$s['jenis'], $s['id']]) }}" x-data="{ buka: false }" class="flex flex-wrap items-center gap-1 text-xs">
                                        @csrf
                                        <button type="button" x-show="! buka" @click="buka = true" class="text-brand hover:underline">Ubah jadi dicicil</button>
                                        <label x-show="buka" x-cloak><input name="kali" type="number" min="1" max="24" required value="{{ $s['kali'] }}" class="w-16 rounded border border-gray-300 px-2 py-1 text-xs"> kali, mulai gaji</label>
                                        <input x-show="buka" x-cloak name="mulai" type="month" required value="{{ $s['kali'] > 1 ? $s['mulai']->format('Y-m') : $bulanBerikut }}" aria-label="Mulai gaji bulan" class="rounded border border-gray-300 px-2 py-1 text-xs">
                                        <button x-show="buka" x-cloak class="font-semibold text-brand">simpan</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">Tidak ada potongan gaji yang sedang berjalan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Tagihan anak karyawan, belum diatur</h2>
            <div class="max-h-96 divide-y divide-gray-100 overflow-y-auto">
                @forelse ($belum as $t)
                    @php $ini = (int) old('id_tagihan') === $t->id; $sisa = (int) round((float) $t->sisa); @endphp
                    <details class="px-4 py-3 text-sm" @if ($ini) open @endif>
                        <summary class="cursor-pointer">
                            <span class="font-medium text-gray-900">{{ $t->santri?->nama }}</span>
                            <span class="text-gray-600">· anak {{ implode(' & ', $t->ortu) }} · {{ \App\Services\Hrd\PotonganAnak::namaTagihan($t) }} · sisa @rp($sisa)</span>
                        </summary>
                        <form method="POST" action="{{ route('hrd.potongan.store') }}" enctype="multipart/form-data" class="mt-3 space-y-4 rounded-lg bg-gray-50 p-4"
                              x-data="{ bulan: @js($ini ? (string) old('jumlah_bulan', '1') : '1') }">
                            @csrf <input type="hidden" name="id_tagihan" value="{{ $t->id }}">
                            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <label class="block"><span class="mb-1 block font-medium text-gray-700">Dipotong dari gaji</span>
                                    <select name="kode_karyawan" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                        @foreach ($t->ortu as $kode => $nama)<option value="{{ $kode }}" @selected($ini && old('kode_karyawan') === $kode)>{{ $nama }}</option>@endforeach
                                    </select></label>
                                <div><span class="mb-1 block font-medium text-gray-700">Jumlah yang dipotong</span>
                                    <x-input-rupiah name="total" class="border px-3 py-2" :value="$ini ? old('total') : (string) $sisa" required /></div>
                                <label class="block"><span class="mb-1 block font-medium text-gray-700">Berapa kali potong gaji</span>
                                    <input name="jumlah_bulan" type="number" min="1" max="24" required x-model="bulan" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                    <span class="mt-1 block text-xs text-gray-500" x-text="Number(bulan) > 1 ? 'Dicicil ' + bulan + ' kali gajian' : 'Dipotong penuh sekaligus'"></span></label>
                                <label class="block"><span class="mb-1 block font-medium text-gray-700">Mulai gaji bulan</span>
                                    <input name="mulai" type="month" required value="{{ $ini ? old('mulai') : $bulanBerikut }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                                <label class="block sm:col-span-2"><span class="mb-1 block font-medium text-gray-700">Persetujuan karyawan (PDF atau foto)</span>
                                    <input name="berkas" type="file" accept=".pdf,.jpg,.jpeg,.png" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"></label>
                                <label class="block sm:col-span-2"><span class="mb-1 block font-medium text-gray-700">Catatan</span>
                                    <input name="catatan" maxlength="500" value="{{ $ini ? old('catatan') : '' }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                            </div>
                            <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan rencana</button></div>
                        </form>
                    </details>
                @empty
                    <p class="px-4 py-6 text-center text-sm text-gray-500">Tidak ada tagihan anak karyawan yang menunggu diatur. Anak muncul di sini setelah ditautkan ke data santri di profil karyawan, tab Keluarga.</p>
                @endforelse
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Tagihan anak yang dipotong dari gaji</h2>
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500"><tr><th class="px-4 py-2">Karyawan</th><th class="px-4 py-2">Anak & tagihan</th><th class="px-4 py-2">Rencana</th><th class="px-4 py-2 text-right">Total</th><th class="px-4 py-2 text-right">Sudah dipotong</th><th class="px-4 py-2 text-right">Sisa tagihan</th><th class="px-4 py-2">Status</th></tr></thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($rows as $r)
                        @php $sudah = $terpotong[$r->id] ?? 0; $tuntas = $r->status === 'aktif' && ($sudah >= (int) round((float) $r->total) || (float) $r->tagihan?->sisa <= 0); @endphp
                        <tr class="align-top">
                            <td class="px-4 py-2">{{ $r->karyawan?->nama }}</td>
                            <td class="px-4 py-2">{{ $r->tagihan?->santri?->nama }}<span class="block text-xs text-gray-500">{{ $r->tagihan ? \App\Services\Hrd\PotonganAnak::namaTagihan($r->tagihan) : '' }}</span></td>
                            <td class="px-4 py-2 text-gray-600">{{ $r->jumlah_bulan > 1 ? $r->jumlah_bulan.' kali' : 'Sekaligus' }}, mulai {{ \App\Models\Hrd\PaketGaji::namaBulan($r->mulai) }}
                                @if ($r->dokumen)
                                    <a href="{{ route('hrd.potongan.berkas', $r->id) }}" target="_blank" class="block text-xs text-brand hover:underline">Persetujuan karyawan</a>
                                @else
                                    <form method="POST" action="{{ route('hrd.potongan.berkas.store', $r->id) }}" enctype="multipart/form-data" x-data="{ buka: false }" class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                                        @csrf
                                        <span class="text-amber-700">Persetujuan belum diunggah</span>
                                        <button type="button" x-show="! buka" @click="buka = true" class="text-brand underline">Unggah persetujuan</button>
                                        <input x-show="buka" x-cloak name="persetujuan" type="file" required accept=".pdf,.jpg,.jpeg,.png" aria-label="Persetujuan karyawan (PDF atau foto)" class="w-56 rounded border border-gray-300 bg-white px-2 py-1 text-xs">
                                        <button x-show="buka" x-cloak class="font-semibold text-brand">simpan</button>
                                    </form>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@rp($r->total)</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@rp($sudah)</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">@rp($r->tagihan?->sisa ?? 0)</td>
                            <td class="px-4 py-2">
                                {{ $tuntas ? 'Selesai' : \App\Models\Hrd\PotonganKaryawan::STATUS[$r->status] }}
                                @if ($r->alasan_berhenti)<span class="block text-xs text-gray-500">{{ $r->alasan_berhenti }}</span>@endif
                                @if ($r->status === 'aktif' && ! $tuntas)
                                    <form method="POST" action="{{ route('hrd.potongan.hentikan', $r->id) }}" x-data="{ buka: false }" class="mt-1 flex flex-wrap gap-1">
                                        @csrf
                                        <button type="button" x-show="! buka" @click="buka = true" class="text-xs text-red-700 underline">Hentikan</button>
                                        <input x-show="buka" x-cloak name="alasan" required maxlength="500" placeholder="alasan" aria-label="Alasan menghentikan" class="w-36 rounded border border-gray-300 px-2 py-1 text-xs">
                                        <button x-show="buka" x-cloak class="text-xs font-semibold text-red-700">simpan</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">Belum ada rencana potong gaji.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <form method="POST" action="{{ route('hrd.potongan.batas') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
            @csrf
            <label class="block"><span class="mb-1 block font-medium text-gray-700">Batas seluruh potongan (% dari pendapatan)</span>
                <input name="batas" type="number" min="0" max="100" required value="{{ old('batas', $batas) }}" class="w-28 rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
            <button class="rounded-lg border border-gray-300 px-4 py-2 hover:bg-gray-50">Simpan batas</button>
            <p class="basis-full text-xs text-gray-500">Slip yang potongannya melewati batas ini diberi tanda supaya sebagian bisa ditunda. Paketnya tetap bisa diajukan. 0 = tanpa batas.</p>
        </form>
    </div>
@endsection
