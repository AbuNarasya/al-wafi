{{-- Tab "Lunas / Belum lunas" di Kuota & Tagihan (31 Des 2026; status bayar 1 Jan 2027): tagihan pindahan (saldo awal) + tagihan kelebihan yang terbit dari ERP. --}}
@php $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.'); [$sudah, $belum] = $rows->partition(fn ($r) => $r->status === 'lunas'); @endphp
<form method="GET" class="flex flex-wrap items-end gap-2 text-sm">
    <input type="hidden" name="tampil" value="tunggakan">
    <label><span class="block text-xs text-gray-500">Nama / NIS</span>
        <input type="search" name="q" value="{{ $f['q'] }}" class="rounded-lg border-gray-300 text-sm"></label>
    <label><span class="block text-xs text-gray-500">Bagian</span>
        <select name="bagian" class="rounded-lg border-gray-300 text-sm">
            <option value="">Ikhwan &amp; Akhwat</option>
            @foreach (\App\Support\BagianLaundry::BAGIAN as $k => $b)<option value="{{ $k }}" @selected($f['bagian'] === $k)>{{ $b['label'] }}</option>@endforeach
        </select></label>
    <label><span class="block text-xs text-gray-500">Jenjang</span>
        <select name="jenjang" class="rounded-lg border-gray-300 text-sm">
            <option value="">Semua</option>
            @foreach ($opsiJenjang as $k => $n)<option value="{{ $k }}" @selected($f['jenjang'] === (string) $k)>{{ $n }}</option>@endforeach
        </select></label>
    <label><span class="block text-xs text-gray-500">Status</span>
        <select name="status" class="rounded-lg border-gray-300 text-sm">
            <option value="">Semua</option><option value="belum" @selected($f['status'] === 'belum')>Belum lunas</option><option value="lunas" @selected($f['status'] === 'lunas')>Lunas</option>
        </select></label>
    <button class="rounded-lg bg-brand px-4 py-2 font-semibold text-white shadow-sm hover:bg-brand-dark">Tampilkan</button>
</form>

<div class="mt-3 overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
    <p class="border-b border-gray-100 px-4 py-2 text-sm text-gray-600">{{ $rows->count() }} tagihan · {{ $rows->unique('id_santri')->count() }} santri ·
        <b class="text-emerald-700">{{ $sudah->count() }} lunas</b> ({{ $rp($sudah->sum('nominal')) }}) ·
        <b class="text-red-700">{{ $belum->count() }} belum lunas</b> (sisa {{ $rp($belum->sum('sisa')) }})</p>
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-xs text-gray-500">
            <tr><th class="px-3 py-2 text-start">Santri</th><th class="px-3 py-2 text-start">Status</th><th class="px-3 py-2 text-start">Keterangan</th><th class="px-3 py-2 text-end">Tagihan</th>
                <th class="px-3 py-2 text-end">Sisa</th><th class="px-3 py-2 text-start">Jatuh tempo</th><th class="px-3 py-2 text-start">Asal</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($rows as $r)
                <tr>
                    <td class="px-3 py-2">{{ $r->nama }} <span class="text-xs text-gray-400">{{ $r->kelas ?? $r->nis }}</span></td>
                    <td class="px-3 py-2">@include('laundry._status-bayar', ['status' => $r->status, 'sisa' => $r->sisa])</td>
                    <td class="px-3 py-2 text-gray-600">{{ $r->keterangan }}</td>
                    <td class="whitespace-nowrap px-3 py-2 text-end tabular-nums">{{ $rp($r->nominal) }}</td>
                    <td class="whitespace-nowrap px-3 py-2 text-end font-semibold tabular-nums">{{ (float) $r->sisa > 0 ? $rp($r->sisa) : '—' }}</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $r->jatuh_tempo ? \Illuminate\Support\Carbon::parse($r->jatuh_tempo)->format('d/m/Y') : '—' }}</td>
                    <td class="px-3 py-2"><span @class(['rounded px-1.5 py-0.5 text-[11px]', 'bg-amber-100 text-amber-800' => $r->saldo_awal, 'bg-gray-100 text-gray-700' => ! $r->saldo_awal])>{{ $r->saldo_awal ? 'Pindahan' : 'Terbit di ERP' }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-3 py-6 text-center text-gray-400">Tidak ada tagihan laundry untuk saringan ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<p class="mt-2 text-xs text-gray-500">Tunggakan <b>Pindahan</b> berasal dari catatan sebelum ERP dipakai dan tidak ikut menahan pengambilan cucian.</p>
