@extends('layouts.app')

@section('title', $l->posisi)

@section('content')
    @php
        use App\Models\Hrd\Pelamar;
        use App\Models\Hrd\Pendidikan;
        $boleh = fn ($a) => \App\Support\Akses::boleh('hrd-rekrutmen', $a);
        $kartu = 'rounded-xl border border-gray-200 bg-white p-5 shadow-sm';
        $garis = 'rounded-lg border border-gray-300 px-3 py-1.5 text-sm hover:bg-gray-50';
        $angka = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',');
        $berjalan = $jumlah->except(['diterima', 'cadangan', 'ditolak'])->sum();
    @endphp
    <div class="space-y-4">
        <a href="{{ route('hrd.lowongan.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Lowongan</a>

        <div class="{{ $kartu }} space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <h2 class="text-lg font-semibold text-gray-900">{{ $l->posisi }} @include('hrd.lowongan._status', ['status' => $l->status])</h2>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($boleh('ubah'))
                        @if (in_array($l->status, ['draf', 'dibuka'], true))<a href="{{ route('hrd.lowongan.edit', $l->id) }}" class="{{ $garis }}">Ubah</a>@endif
                        @foreach (['draf' => ['ajukan', 'Ajukan', 'Ajukan lowongan ini untuk disetujui?'], 'diajukan' => ['tarik', 'Tarik pengajuan', 'Tarik pengajuan lowongan ini?'],
                            'dibuka' => ['tutup', 'Tutup lowongan', $berjalan ? "Tutup lowongan ini? Masih ada {$berjalan} pelamar yang belum diputuskan." : 'Tutup lowongan ini?'],
                            'ditutup' => ['buka-lagi', 'Buka lagi', 'Buka lagi lowongan ini?']] as $status => [$aksi, $label, $tanya])
                            @if ($l->status === $status)
                                <form method="POST" action="{{ route('hrd.lowongan.aksi', [$l->id, $aksi]) }}" data-confirm="{{ $tanya }}">@csrf
                                    <button class="{{ $aksi === 'ajukan' ? 'rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark' : $garis }}">{{ $label }}</button></form>
                            @endif
                        @endforeach
                    @endif
                    @if ($boleh('hapus') && $jumlah->isEmpty() && in_array($l->status, ['draf', 'ditutup'], true))
                        <form method="POST" action="{{ route('hrd.lowongan.destroy', $l->id) }}" data-confirm="Hapus lowongan {{ $l->posisi }}?">@csrf @method('DELETE')<button class="px-2 text-sm text-red-600 hover:underline">Hapus</button></form>
                    @endif
                </div>
            </div>
            @if ($l->status === 'draf' && $l->catatan_putusan)
                <p class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Dikembalikan {{ $l->pemutus?->nama }}: {{ $l->catatan_putusan }}</p>
            @endif
            @if ($l->menerima())
                <p class="break-all rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-800">Alamat formulir untuk dibagikan:
                    <a href="{{ route('karir.show', $l->token) }}" target="_blank" rel="noopener" class="font-medium underline">{{ route('karir.show', $l->token) }}</a></p>
            @endif
            <details @if (! in_array($l->status, ['dibuka', 'ditutup'], true)) open @endif>
                <summary class="cursor-pointer text-sm font-medium text-gray-700">Rincian lowongan</summary>
                <div class="mt-3">@include('hrd.lowongan._rincian')</div>
                <p class="mt-3 text-sm text-gray-600">Penilai: {{ $l->penilai->pluck('nama')->join(', ') ?: 'belum ditentukan' }}@if ($l->diputus_pada && $l->status !== 'draf') · disetujui {{ $l->pemutus?->nama }} {{ $l->diputus_pada->format('d/m/Y') }}@endif</p>
            </details>
        </div>

        @if ($jumlah->isNotEmpty() || in_array($l->status, ['dibuka', 'ditutup'], true))
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2 text-sm">
                    <a href="{{ route('hrd.lowongan.show', $l->id) }}" class="rounded-full border px-3 py-1 {{ $tahap ? 'border-gray-300 text-gray-600 hover:bg-gray-50' : 'border-brand font-semibold text-brand' }}">Semua {{ $jumlah->sum() }}</a>
                    @foreach (Pelamar::TAHAP as $kunci => $label)
                        @if ($jumlah[$kunci] ?? 0)
                            <a href="{{ route('hrd.lowongan.show', [$l->id, 'tahap' => $kunci]) }}" class="rounded-full border px-3 py-1 {{ $tahap === $kunci ? 'border-brand font-semibold text-brand' : 'border-gray-300 text-gray-600 hover:bg-gray-50' }}">{{ $label }} {{ $jumlah[$kunci] }}</a>
                        @endif
                    @endforeach
                </div>
                @if ($l->status === 'dibuka' && $boleh('buat'))<a href="{{ route('hrd.pelamar.create', $l->id) }}" class="{{ $garis }}">+ Pelamar</a>@endif
            </div>

            <form method="POST" action="{{ route('hrd.lowongan.pindah', $l->id) }}" class="space-y-3" data-confirm="Pindahkan pelamar yang dicentang?">
                @csrf
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>@if ($boleh('ubah'))<th class="px-3 py-3"><span class="sr-only">Pilih</span></th>@endif<th class="px-3 py-3">Pelamar</th><th class="px-3 py-3">Pendidikan</th><th class="px-3 py-3">Tahap</th>
                                <th class="px-3 py-3 text-right">Berkas</th><th class="px-3 py-3 text-right">Tes</th><th class="px-3 py-3 text-right">Wawancara</th><th class="px-3 py-3 text-right">Rata-rata</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($rows as $p)
                                <tr class="hover:bg-gray-50">
                                    @if ($boleh('ubah'))<td class="px-3 py-3">@if (! $p->kode_karyawan)<input type="checkbox" name="pelamar[]" value="{{ $p->id }}" aria-label="Pilih {{ $p->nama }}">@endif</td>@endif
                                    <td class="px-3 py-3"><a href="{{ route('hrd.pelamar.show', $p->id) }}" class="font-medium text-brand hover:underline">{{ $p->nama }}</a>
                                        <span class="block text-xs text-gray-500">{{ $p->nomor }} · {{ $p->created_at->format('d/m/Y') }}@if ($p->ganda) · <span class="text-amber-700">HP/email sama dengan pelamar lain</span>@endif</span></td>
                                    <td class="px-3 py-3 text-gray-600">{{ Pendidikan::JENJANG[$p->jenjang] ?? '—' }}<span class="block text-xs text-gray-500">{{ $p->institusi }}</span></td>
                                    <td class="px-3 py-3">@include('hrd.pelamar._tahap', ['tahap' => $p->tahap])</td>
                                    @foreach (Pelamar::TAHAP_DINILAI as $t)<td class="px-3 py-3 text-right tabular-nums text-gray-600">{{ $angka($p->rerata['per'][$t] ?? null) }}</td>@endforeach
                                    <td class="px-3 py-3 text-right font-semibold tabular-nums text-gray-900">{{ $angka($p->rerata['total']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">Belum ada pelamar.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($rows->isNotEmpty() && $boleh('ubah'))
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <label for="tahap-massal" class="text-gray-600">Pindahkan yang dicentang ke</label>
                        <select id="tahap-massal" name="tahap" class="rounded-lg border border-gray-300 bg-white px-3 py-2">
                            @foreach (Pelamar::TAHAP as $kunci => $label)<option value="{{ $kunci }}" @selected($kunci === 'berkas')>{{ $label }}</option>@endforeach
                        </select>
                        <button class="{{ $garis }}">Pindahkan</button>
                    </div>
                @endif
            </form>
        @endif
    </div>
@endsection
