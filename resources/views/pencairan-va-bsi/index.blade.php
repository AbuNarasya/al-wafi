@extends('layouts.app')

@section('title', 'Settlement VA BSI')

@section('content')
    @php $bolehBuat = \App\Support\Akses::boleh('book-transfer', 'buat'); $lama = array_map('intval', (array) old('transaksi', [])); @endphp
    <p class="mb-4 text-sm text-gray-500">
        VA BSI yang lunas dicatat di rekening penampung. Maja mencairkannya otomatis setiap malam, satu per satu, sudah dipotong biayanya.
        Unggah rekening koran BSI untuk memindahkannya ke bank.
    </p>

    @if ($bolehBuat)
        <form method="POST" action="{{ route('pencairan_bsi.pratinjau') }}" enctype="multipart/form-data" class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf
            <h2 class="text-sm font-semibold text-gray-800">Impor rekening koran BSI</h2>
            <p class="mt-1 text-xs text-gray-500">Berkas Account Statement .xlsx dari BSI, boleh beberapa hari sekaligus. Hanya baris VA yang diambil; yang sudah dibukukan dilewati.</p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <input type="file" name="berkas" accept=".xlsx" required aria-label="Berkas rekening koran" class="min-w-0 flex-1 text-sm">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Pratinjau</button>
            </div>
            @error('berkas')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </form>
    @endif

    <form method="POST" action="{{ route('pencairan_bsi.simpan') }}" class="mb-6 rounded-xl border border-gray-200 bg-white shadow-sm"
          data-confirm="Bukukan pencairan transaksi yang dicentang?"
          x-data="{ total: @js($belum->mapWithKeys(fn ($t) => [$t->id => (float) $t->total])), pilih: @js(array_map('strval', $lama)),
                    harap: @js($harap), hari: @js($belum->mapWithKeys(fn ($t) => [$t->id => $t->dibayar_pada?->toDateString()])),
                    get mestinya() { return this.pilih.some(i => this.harap[i] == null) ? null : this.pilih.reduce((a, i) => a + this.harap[i], 0) },
                    get jumlah() { return this.pilih.reduce((a, i) => a + (this.total[i] || 0), 0) },
                    rp(n) { return 'Rp ' + n.toLocaleString('id-ID') } }">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-3">
            <h2 class="text-sm font-semibold text-gray-800">Belum cair</h2>
            <span class="text-sm text-gray-600">{{ $belum->count() }} transaksi, <b>@rp($belum->sum('total'))</b></span>
        </div>
        @if ($belum->isEmpty())
            <p class="px-5 py-6 text-center text-sm text-gray-500">Tidak ada VA BSI lunas yang menunggu pencairan.</p>
        @else
            <div class="max-h-96 overflow-auto">
                <table class="min-w-full text-sm">
                    <thead class="sticky top-0 bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-2"><input type="checkbox" aria-label="Pilih semua" class="rounded border-gray-300 text-brand"
                                :checked="pilih.length === Object.keys(total).length" @change="pilih = $event.target.checked ? Object.keys(total) : []"></th>
                            <th class="px-4 py-2">Dibayar</th><th class="px-4 py-2">Pesanan</th><th class="px-4 py-2">Keluarga</th>
                            <th class="px-4 py-2">Nomor VA</th><th class="px-4 py-2 text-right">Biaya layanan</th><th class="px-4 py-2 text-right">Total VA</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($belum as $t)
                            <tr>
                                <td class="px-4 py-2"><input type="checkbox" name="transaksi[]" value="{{ $t->id }}" x-model="pilih" aria-label="Pilih {{ $t->order_id }}" class="rounded border-gray-300 text-brand"></td>
                                <td class="whitespace-nowrap px-4 py-2">{{ $t->dibayar_pada?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $t->order_id }}</td>
                                <td class="px-4 py-2">{{ $t->wali?->nama }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $t->nomor_va }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">@rp($t->biaya)</td>
                                <td class="px-4 py-2 text-right tabular-nums">@rp($t->total)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($bolehBuat)
                <div class="space-y-4 border-t border-gray-100 p-5">
                    <h3 class="text-sm font-semibold text-gray-800">Catat manual, tanpa rekening koran</h3>
                    <label class="flex flex-wrap items-center gap-2 text-sm text-gray-600">Pilih menurut tanggal bayar
                        <select class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm" @change="if ($event.target.value) pilih = Object.keys(hari).filter(i => hari[i] === $event.target.value)">
                            <option value="">— pilih —</option>
                            @foreach ($belum->map(fn ($t) => $t->dibayar_pada?->toDateString())->filter()->unique() as $h)
                                <option value="{{ $h }}">{{ \Illuminate\Support\Carbon::parse($h)->translatedFormat('j F Y') }}</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="text-sm">Dipilih: <b x-text="pilih.length"></b> transaksi, total <b x-text="rp(jumlah)"></b><span x-show="pilih.length && mestinya !== null" x-cloak>, seharusnya masuk <b x-text="rp(mestinya ?? 0)"></b></span></p>
                    @error('transaksi')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700">Dana masuk ke bank</label>
                            <x-input-rupiah name="dana_masuk" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" :value="old('dana_masuk')" required placeholder="sesuai mutasi bank" />
                            @error('dana_masuk')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <x-field name="tanggal_cair" label="Tanggal cair" type="date" :value="old('tanggal_cair', now()->toDateString())" required />
                        <x-field name="kode_rekening_tujuan" label="Rekening bank penerima" :value="old('kode_rekening_tujuan', $bawaanTujuan)" :options="$opsiRekening" required />
                        <x-field name="catatan" label="Catatan" :value="old('catatan')" hint="Wajib bila dana masuk berbeda dari yang seharusnya." />
                    </div>
                    <div class="flex justify-end">
                        <button :disabled="pilih.length === 0" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark disabled:opacity-50">Bukukan pencairan</button>
                    </div>
                </div>
            @endif
        @endif
    </form>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Tanggal cair</th><th class="px-4 py-3">Nomor</th><th class="px-4 py-3 text-right">Transaksi</th>
                    <th class="px-4 py-3 text-right">Total VA</th><th class="px-4 py-3 text-right">Potongan</th><th class="px-4 py-3 text-right">Selisih</th>
                    <th class="px-4 py-3 text-right">Dana masuk</th><th class="px-4 py-3">Rekening</th><th class="px-4 py-3">Dicatat</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($batch as $b)
                    <tr class="hover:bg-gray-50">
                        <td class="whitespace-nowrap px-4 py-3">{{ $b->tanggal_cair->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $b->batch_id }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $b->jumlah_transaksi }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">@rp($b->total_amount)</td>
                        <td class="px-4 py-3 text-right tabular-nums">@rp($b->total_fee)</td>
                        <td class="px-4 py-3 text-right tabular-nums">@rp($b->total_selisih)</td>
                        <td class="px-4 py-3 text-right font-semibold tabular-nums">@rp($b->total_cair)</td>
                        <td class="px-4 py-3 text-gray-600">{{ $b->rekeningTujuan?->nama_rekening ?? $b->kode_rekening_tujuan }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $b->pencatat?->nama ?? '—' }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $b->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($b->status) }}</span></td>
                        <td class="px-4 py-3 text-right">
                            @if ($b->status === 'aktif' && \App\Support\Akses::boleh('book-transfer', 'hapus'))
                                <details class="text-left">
                                    <summary class="cursor-pointer text-right text-red-600 hover:underline">Void</summary>
                                    <form method="POST" action="{{ route('pencairan_bsi.void', $b->id) }}" class="mt-2 w-56 space-y-2">
                                        @csrf @method('DELETE')
                                        <input name="alasan" required maxlength="200" placeholder="Alasan void" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                        <button class="w-full rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white">Void pencairan</button>
                                    </form>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="px-4 py-6 text-center text-gray-500">Belum ada pencairan yang dibukukan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
