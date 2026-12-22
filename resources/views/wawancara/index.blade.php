@extends('layouts.app')

@section('title', 'Wawancara Calon Santri')

@section('content')
    @php $bolehBuat = \App\Support\Akses::boleh('wawancara-ppsb', 'buat'); @endphp
    <div class="mx-auto max-w-6xl space-y-4">
        @include('wawancara._tab', ['aktif' => 'sesi'])

        <p class="max-w-4xl text-sm text-gray-500">
            Jadwalkan wawancara orang tua, wawancara calon santri, atau observasi. Pewawancara <b>tidak perlu akun ERP</b>:
            saat ia datang ke PPSB, buka sesinya, tekan <b>Tampilkan QR</b>, dan minta ia memindai dengan HP-nya. Link itu
            hanya bisa dipakai di HP tersebut, mati setelah Selesai, dan paling lama {{ \App\Services\Ppsb\Wawancara::HARI_BERLAKU }} hari
            sesudah jadwal. Hasilnya rahasia: tidak tampil di portal wali.
        </p>

        @if ($bolehBuat)
            <form method="POST" action="{{ route('wawancara.store') }}" class="grid gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-3"
                  x-data="{ pakaiNama: {{ old('pewawancara_nama') && ! old('kode_karyawan') ? 'true' : 'false' }} }">
                @csrf
                <p class="text-sm font-semibold text-gray-800 sm:col-span-2 lg:col-span-3">Sesi baru</p>
                <label class="block text-sm">
                    <span class="text-gray-700">Calon santri</span>
                    <select name="id_santri" required class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                        <option value="">— pilih —</option>
                        @foreach ($calon as $c)
                            <option value="{{ $c->id }}" @selected((int) old('id_santri', $idSantri) === $c->id)>{{ $c->nama }} ({{ $c->jenjang?->nama }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700">Template</span>
                    <select name="id_template" required class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                        <option value="">— pilih —</option>
                        @foreach ($template as $t)
                            <option value="{{ $t->id }}" @selected((int) old('id_template') === $t->id)>{{ $t->nama }}{{ $t->jenjang->isNotEmpty() ? ' — '.$t->jenjang->pluck('nama')->implode('/') : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="text-sm">
                    <span class="text-gray-700">Pewawancara</span>
                    <select name="kode_karyawan" x-show="! pakaiNama" :disabled="pakaiNama" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                        <option value="">— pilih karyawan —</option>
                        @foreach ($karyawan as $k)
                            <option value="{{ $k->kode }}" @selected(old('kode_karyawan') === $k->kode)>{{ $k->nama }}</option>
                        @endforeach
                    </select>
                    <input name="pewawancara_nama" x-show="pakaiNama" :disabled="! pakaiNama" value="{{ old('pewawancara_nama') }}" maxlength="150" placeholder="Nama pewawancara" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                    <button type="button" @click="pakaiNama = ! pakaiNama" class="mt-1 text-xs text-brand hover:underline" x-text="pakaiNama ? 'Pilih dari daftar karyawan' : 'Bukan karyawan? Tulis namanya'"></button>
                </div>
                <label class="block text-sm">
                    <span class="text-gray-700">Jadwal</span>
                    <input type="datetime-local" name="jadwal" value="{{ old('jadwal') }}" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700">Tempat</span>
                    <input name="tempat" value="{{ old('tempat') }}" maxlength="150" placeholder="mis. Ruang PPSB" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                </label>
                <div class="flex items-end">
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Buat sesi</button>
                </div>
            </form>
        @endif

        <form method="GET" class="flex flex-wrap items-center gap-2">
            @foreach (['belum' => 'Belum selesai', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan', 'semua' => 'Semua'] as $k => $label)
                <a href="{{ route('wawancara.index', ['status' => $k, 'cari' => $cari ?: null]) }}"
                   @class(['rounded-full px-3 py-1 text-sm', 'bg-brand text-white' => $status === $k, 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' => $status !== $k])>{{ $label }}</a>
            @endforeach
            <input type="hidden" name="status" value="{{ $status }}">
            <input name="cari" value="{{ $cari }}" placeholder="Cari nama calon…" class="ml-auto rounded-lg border-gray-300 py-1 text-sm focus:border-brand focus:ring-brand">
        </form>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Calon</th>
                        <th class="px-4 py-2">Template</th>
                        <th class="px-4 py-2">Pewawancara</th>
                        <th class="px-4 py-2">Jadwal</th>
                        <th class="px-4 py-2">Status</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($daftar as $s)
                        <tr>
                            <td class="px-4 py-2">{{ $s->santri?->nama }} <span class="text-xs text-gray-500">{{ $s->santri?->jenjang?->nama }}</span></td>
                            <td class="px-4 py-2 text-gray-600">{{ $s->template?->nama }}</td>
                            <td class="px-4 py-2 text-gray-600">{{ $s->pewawancara_nama }}</td>
                            <td class="px-4 py-2 text-gray-600">{{ $s->jadwal?->translatedFormat('d M Y H:i') ?? '—' }}{{ $s->tempat ? ' · '.$s->tempat : '' }}</td>
                            <td class="px-4 py-2">
                                @if ($s->status === 'selesai')
                                    <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-emerald-100 text-emerald-800' => $s->rekomendasi === 'direkomendasikan', 'bg-rose-100 text-rose-800' => $s->rekomendasi !== 'direkomendasikan'])>{{ $s->labelRekomendasi() }}</span>
                                @elseif ($s->status === 'dibatalkan')
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600">Dibatalkan</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">{{ $s->terikat_pada ? 'Sedang diisi' : 'Belum dipindai' }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right"><a href="{{ route('wawancara.show', $s) }}" class="text-xs font-semibold text-brand hover:underline">Buka</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">Belum ada sesi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $daftar->links() }}
    </div>
@endsection
