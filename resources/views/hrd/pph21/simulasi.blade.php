@extends('layouts.app')

@section('title', 'Simulasi PPh 21')

@section('content')
    @php
        $persen = fn ($p) => str_replace('.', ',', (string) $p).'%';
        $gaji = $isian['gaji'] ?? [];
        $statusAwal = $isian['status_ptkp'] ?? ($k?->status_ptkp ?: 'TK/0');
        $mulai = (int) ($isian['bulan_mulai'] ?? 1);
        $akhir = (int) ($isian['bulan_akhir'] ?? 12);
        $masaTerakhir = $isian ? (bool) ($isian['masa_terakhir'] ?? false) : true;
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <p class="text-sm text-gray-600">
            Hitung PPh 21 pegawai tetap selama satu tahun — untuk mencocokkan dengan hitungan manual HRD / keuangan.
            <b>Tidak menyimpan apa pun.</b> Penghasilan tetap diambil dari Gaji Karyawan (komponen pendapatan yang kena PPh 21,
            nilai yang berlaku di akhir tiap bulan); sisanya diisi di bawah. Iuran BPJS akan terisi otomatis setelah modul BPJS selesai.
        </p>

        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        @if ($galat)<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $galat }}</div>@endif

        <form method="GET" action="{{ route('hrd.pph21.form') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm" data-no-confirm>
            <label class="block">Karyawan
                <select name="karyawan" class="mt-1 block w-72 rounded border-gray-300 text-sm" required>
                    <option value="">— pilih —</option>
                    @foreach ($karyawan as $o)
                        <option value="{{ $o->kode }}" @selected($k?->kode === $o->kode)>{{ $o->nama }} ({{ $o->kode }})</option>
                    @endforeach
                </select>
            </label>
            <label class="block">Tahun pajak
                <input type="number" name="tahun" value="{{ $tahun }}" min="2024" max="2100" class="mt-1 block w-28 rounded border-gray-300 text-sm">
            </label>
            <button class="rounded-lg border border-gray-300 px-3 py-2 hover:bg-gray-50">Muat</button>
        </form>

        @if ($k)
            <form method="POST" action="{{ route('hrd.pph21.hitung') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm" data-no-confirm>
                @csrf
                <input type="hidden" name="karyawan" value="{{ $k->kode }}">
                <input type="hidden" name="tahun" value="{{ $tahun }}">
                <h2 class="font-semibold text-gray-900">{{ $k->nama }} · tahun pajak {{ $tahun }}</h2>

                <div class="grid gap-4 text-sm sm:grid-cols-4">
                    <label class="block">Status PTKP (awal tahun)
                        <select name="status_ptkp" class="mt-1 block w-full rounded border-gray-300 text-sm">
                            @foreach (\App\Services\Hrd\Pph21::KATEGORI as $s => $kat)
                                <option value="{{ $s }}" @selected($statusAwal === $s)>{{ $s }} — kategori {{ $kat }}</option>
                            @endforeach
                        </select>
                        @unless ($k->status_ptkp)<span class="text-xs text-amber-700">Status PTKP karyawan belum diisi — dianggap TK/0.</span>@endunless
                    </label>
                    <label class="block">Mulai bekerja bulan
                        <select name="bulan_mulai" class="mt-1 block w-full rounded border-gray-300 text-sm">
                            @foreach ($bulanNama as $n => $nama)<option value="{{ $n }}" @selected($mulai === $n)>{{ $nama }}</option>@endforeach
                        </select>
                    </label>
                    <label class="block">Sampai bulan
                        <select name="bulan_akhir" class="mt-1 block w-full rounded border-gray-300 text-sm">
                            @foreach ($bulanNama as $n => $nama)<option value="{{ $n }}" @selected($akhir === $n)>{{ $nama }}</option>@endforeach
                        </select>
                    </label>
                    <label class="flex items-start gap-2 pt-6">
                        <input type="hidden" name="masa_terakhir" value="0">
                        <input type="checkbox" name="masa_terakhir" value="1" @checked($masaTerakhir) class="mt-0.5 rounded border-gray-300">
                        <span>Bulan terakhir = masa pajak terakhir <span class="block text-xs text-gray-500">(Desember, atau bulan berhenti bekerja)</span></span>
                    </label>
                </div>

                <div class="grid gap-4 text-sm sm:grid-cols-3">
                    <div><span class="block">Premi dibayar yayasan / bulan</span><span class="block text-xs text-gray-500">JKK, JKM, dll. — menambah bruto</span>
                        <x-input-rupiah name="gaji[premi]" :value="$gaji['premi'] ?? null" lebar="w-full" placeholder="0" /></div>
                    <div><span class="block">Iuran pensiun/JHT/JP pegawai / bulan</span><span class="block text-xs text-gray-500">mengurangi neto di masa terakhir</span>
                        <x-input-rupiah name="gaji[iuran]" :value="$gaji['iuran'] ?? null" lebar="w-full" placeholder="0" /></div>
                    <div><span class="block">Zakat lewat yayasan / bulan</span><span class="block text-xs text-gray-500">zakat ke BAZNAS/LAZ resmi</span>
                        <x-input-rupiah name="gaji[zakat]" :value="$gaji['zakat'] ?? null" lebar="w-full" placeholder="0" /></div>
                </div>

                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-3 py-2">Bulan</th><th class="px-3 py-2 text-right">Penghasilan tetap</th><th class="px-3 py-2">Tidak tetap (lembur, THR, bonus…)</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach ($bulanNama as $n => $nama)
                            <tr>
                                <td class="px-3 py-1.5">{{ $nama }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">@rp($tetap[$n] ?? 0)</td>
                                <td class="px-3 py-1.5"><x-input-rupiah name="gaji[tambahan][{{ $n }}]" :value="$gaji['tambahan'][$n] ?? null" lebar="w-44" placeholder="0" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="flex justify-end">
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Hitung</button>
                </div>
            </form>
        @endif

        @if ($hasil)
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold text-gray-900">PPh 21 tiap masa pajak (tarif efektif bulanan)</h3>
                <p class="mt-1 text-xs text-gray-500">Aturan berlaku mulai {{ $hasil['aturan']->berlaku_mulai->format('d/m/Y') }}.</p>
                <table class="mt-2 min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="text-left text-xs text-gray-500"><tr><th class="py-1">Bulan</th><th class="py-1 text-right">Bruto</th><th class="py-1 text-center">Kategori</th><th class="py-1 text-right">TER</th><th class="py-1 text-right">PPh 21</th></tr></thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach ($hasil['bulanan'] as $n => $b)
                            <tr><td class="py-1">{{ $bulanNama[$n] }}</td><td class="py-1 text-right tabular-nums">@rp($b['bruto'])</td><td class="py-1 text-center">{{ $b['kategori'] }}</td><td class="py-1 text-right tabular-nums">{{ $persen($b['tarif']) }}</td><td class="py-1 text-right tabular-nums">@rp($b['pph'])</td></tr>
                        @endforeach
                        @if ($a = $hasil['akhir'])
                            <tr class="bg-gray-50"><td class="py-1">{{ $bulanNama[$a['bulan']] }}</td><td class="py-1 text-right tabular-nums">@rp($a['bruto'])</td><td class="py-1 text-center" colspan="2">masa terakhir ↓</td><td class="py-1 text-right font-semibold tabular-nums">@rp($a['pph_akhir'])</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @if ($a = $hasil['akhir'])
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 class="font-semibold text-gray-900">Masa pajak terakhir — {{ $bulanNama[$a['bulan']] }} {{ $tahun }}</h3>
                    <table class="mt-3 w-full max-w-xl text-sm">
                        <tbody class="divide-y divide-gray-50">
                            <tr><td class="py-1">Penghasilan bruto {{ $a['jumlah_bulan'] }} bulan</td><td class="py-1 text-right tabular-nums">@rp($a['bruto_setahun'])</td></tr>
                            <tr><td class="py-1 pl-4 text-gray-600">− Biaya jabatan <span class="text-xs">({{ $persen($hasil['aturan']->biaya_jabatan_persen + 0) }}, maks. @rp($a['biaya_jabatan_maks']))</span></td><td class="py-1 text-right tabular-nums">@rp($a['biaya_jabatan'])</td></tr>
                            <tr><td class="py-1 pl-4 text-gray-600">− Iuran pensiun / JHT / JP pegawai</td><td class="py-1 text-right tabular-nums">@rp($a['iuran_pensiun'])</td></tr>
                            <tr><td class="py-1 pl-4 text-gray-600">− Zakat lewat pemberi kerja</td><td class="py-1 text-right tabular-nums">@rp($a['zakat'])</td></tr>
                            <tr class="font-medium"><td class="py-1">Penghasilan neto</td><td class="py-1 text-right tabular-nums">@rp($a['neto'])</td></tr>
                            <tr><td class="py-1 pl-4 text-gray-600">− PTKP ({{ $isian['status_ptkp'] }})</td><td class="py-1 text-right tabular-nums">@rp($a['ptkp'])</td></tr>
                            <tr class="font-medium"><td class="py-1">Penghasilan kena pajak <span class="text-xs font-normal text-gray-500">(dibulatkan ke bawah ribuan)</span></td><td class="py-1 text-right tabular-nums">@rp($a['pkp'])</td></tr>
                            @foreach ($a['lapisan'] as $l)
                                <tr><td class="py-1 pl-4 text-gray-600">{{ $persen($l['tarif']) }} × @rp($l['dasar'])</td><td class="py-1 text-right tabular-nums">@rp($l['pajak'])</td></tr>
                            @endforeach
                            <tr class="font-medium"><td class="py-1">PPh 21 terutang setahun</td><td class="py-1 text-right tabular-nums">@rp($a['pph_setahun'])</td></tr>
                            <tr><td class="py-1 pl-4 text-gray-600">− Sudah dipotong di masa sebelumnya</td><td class="py-1 text-right tabular-nums">@rp($a['pph_sebelumnya'])</td></tr>
                            <tr class="text-base font-semibold {{ $a['pph_akhir'] < 0 ? 'text-emerald-700' : '' }}">
                                <td class="py-2">{{ $a['pph_akhir'] < 0 ? 'Lebih dipotong — dikembalikan ke pegawai' : 'PPh 21 dipotong masa terakhir' }}</td>
                                <td class="py-2 text-right tabular-nums">@rp(abs($a['pph_akhir']))</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>
@endsection
