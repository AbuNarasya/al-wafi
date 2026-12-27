{{--
  Keuangan memilih siapa dan berapa yang dibayar di gelombang berikutnya.
    $orang : BayarGaji::pilihan()['orang'] · $rupiah : true = cara A (nominal), false = cara B (persen, tanpa angka gaji)
--}}
@php
    $data = collect($orang)->filter(fn ($o) => $o['sisa'] > 0)
        ->map(fn ($o) => $rupiah ? ['bersih' => $o['bersih'], 'sisa' => $o['sisa'], 'rekening' => $o['rekening']] : ['bersih' => 100, 'sisa' => $o['sisa'], 'rekening' => true]);
    $bisa = $boleh && $data->isNotEmpty();
@endphp
<div x-data="rowFilter" x-cloak class="space-y-3">
    <div x-data="susunBayar(@js($data))" class="space-y-3">
        <div>
            <h3 class="font-semibold text-gray-900">Pilih siapa yang dibayar</h3>
            <p class="text-sm text-gray-600">@if ($rupiah) Centang yang didahulukan dan isi nominalnya. Sisanya bisa dibayar di gelombang berikutnya.
                @else Centang yang didahulukan dan isi persennya dari gaji bersih. HRD menghitung nominal dan membuat berkas transfernya. @endif</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-filter-bar placeholder="Cari nama / bagian…" />
            @if ($bisa)<button type="button" @click="pilihTampak(true)" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm hover:bg-gray-50 md:hidden">Centang semua yang tampil</button>@endif
        </div>
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-3 py-3">@if ($bisa)<input type="checkbox" aria-label="Pilih semua yang tampil" @change="pilihTampak($event.target.checked)" class="rounded border-gray-300">@endif</th>
                        <th class="px-3 py-3">Nama</th><th class="px-3 py-3">Status</th>
                        @if ($rupiah)<th class="hidden px-3 py-3 text-right md:table-cell">Gaji bersih</th>@endif
                        <th class="px-3 py-3 text-right">{{ $rupiah ? 'Sisa' : 'Belum dipilih' }}</th>
                        <th class="px-3 py-3 text-right">Dibayar sekarang</th>
                    </tr>
                    <tr class="bg-white"><x-fcol type="blank" /><x-fcol :col="1" placeholder="Nama / bagian" class="min-w-32" /><x-fcol :col="2" type="select" class="min-w-28" />@if ($rupiah) <x-fcol type="blank" class="hidden md:table-cell" />@endif <x-fcol type="blank" /><x-fcol type="blank" /></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($orang as $id => $o)
                        <tr data-row data-slip="{{ $id }}" class="hover:bg-gray-50">
                            <td class="px-3 py-2">@if ($bisa && $o['sisa'] > 0)<input type="checkbox" aria-label="Bayar {{ $o['nama'] }}" x-model="pilih[{{ $id }}]" class="rounded border-gray-300">@endif</td>
                            <td class="px-3 py-2">{{ $o['nama'] }}<span class="block text-xs text-gray-500">{{ $o['bagian'] }}</span>
                                @if ($rupiah && ! $o['rekening'] && $o['sisa'] > 0)<span class="block text-xs text-amber-700">rekening belum lengkap, hanya bisa tunai</span>@endif</td>
                            <td class="px-3 py-2"><x-status-gaji :status="$o['status']" /></td>
                            @if ($rupiah)
                                <td class="hidden px-3 py-2 text-right tabular-nums md:table-cell">@rp($o['bersih'])</td>
                                <td class="px-3 py-2 text-right tabular-nums"><span class="font-semibold">@rp($o['sisa'])</span>
                                    @if ($o['dibayar'])<span class="block text-xs text-gray-500">sudah dibayar @rp($o['dibayar'])</span>@endif
                                    @if ($o['disiapkan'])<span class="block text-xs text-amber-700">menunggu dicatat @rp($o['disiapkan'])</span>@endif</td>
                            @else
                                <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ $o['status'] === 'nihil' ? '—' : $o['sisa'].'%' }}</td>
                            @endif
                            <td class="px-3 py-2 text-right">@if ($bisa && $o['sisa'] > 0)
                                <span class="inline-flex items-center gap-1">
                                    <input type="text" inputmode="numeric" autocomplete="off" aria-label="Dibayar sekarang untuk {{ $o['nama'] }}" :value="fmtRupiah(nominal[{{ $id }}])" @input="nominal[{{ $id }}] = ketikRupiah($event); pilih[{{ $id }}] = true; isian = 'ketik'"
                                           class="{{ $rupiah ? 'w-32' : 'w-20' }} rounded border px-3 py-1.5 text-right text-sm tabular-nums" :class="salah({{ $id }}) ? 'border-red-500 text-red-700' : 'border-gray-300'">@if (! $rupiah) %@endif
                                </span>
                            @endif</td>
                        </tr>
                    @endforeach
                    <tr data-empty style="display:none"><td colspan="6" class="px-4 py-6 text-center text-gray-400">Tidak ada karyawan yang cocok.</td></tr>
                </tbody>
            </table>
        </div>

        @if ($bisa)
            <form method="POST" action="{{ route('hrd.pembayaran_gaji.pilih', $paket->id) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm"
                  data-confirm="{{ $rupiah ? 'Buat gelombang pembayaran ini? Sesudah ditransfer, catat pembayarannya di halaman ini juga.' : 'Kirim pilihan ini ke HRD? HRD akan menghitung nominal dan membuat berkas transfernya.' }}">
                @csrf
                <input type="hidden" name="pilihan" :value="kiriman()">
                <div class="space-y-3">
                    <p class="text-gray-600">Isi nominal yang dicentang dengan salah satu tombol, atau ketik sendiri di kolom Dibayar sekarang.</p>
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                        <button type="button" @click="isiPersen(null)" :class="isian === 'sisa' ? 'bg-brand text-white' : 'bg-white text-brand hover:bg-blue-50'" class="w-48 cursor-pointer rounded-lg border-2 border-brand px-4 py-2 text-center font-semibold shadow-sm">Seluruh sisanya</button>
                        <p x-show="isian === 'sisa'" class="text-green-700">
                            <span x-show="! terpilih().length" class="text-sm text-gray-500">Centang dulu karyawannya di tabel.</span>
                            <span x-show="terpilih().length">@if ($rupiah)<b class="text-2xl tabular-nums">Rp <span x-text="fmtRupiah(total()) || '0'"></span></b> @endif <span class="{{ $rupiah ? 'text-sm' : 'text-2xl font-bold' }}"><span x-text="terpilih().length"></span> orang</span></span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                        <div class="flex items-center gap-2">
                            <button type="button" @click="isiPersen(persen)" :class="isian === 'persen' ? 'bg-brand text-white' : 'bg-white text-brand hover:bg-blue-50'" class="w-48 cursor-pointer rounded-lg border-2 border-brand px-4 py-2 text-center font-semibold shadow-sm">% dari gaji bersih</button>
                            <input type="number" min="1" max="100" x-model="persen" @input="isian === 'persen' && isiPersen($event.target.value)" @keydown.enter.prevent="isiPersen(persen)" aria-label="Persen dari gaji bersih" class="w-20 rounded border border-gray-300 px-3 py-2 text-right"> %
                        </div>
                        <p x-show="isian === 'persen'" class="text-green-700">
                            <span x-show="! terpilih().length" class="text-sm text-gray-500">Centang dulu karyawannya di tabel.</span>
                            <span x-show="terpilih().length">@if ($rupiah)<b class="text-2xl tabular-nums">Rp <span x-text="fmtRupiah(total()) || '0'"></span></b> @endif <span class="{{ $rupiah ? 'text-sm' : 'text-2xl font-bold' }}"><span x-text="terpilih().length"></span> orang</span></span>
                            <span x-show="terpilih().length" class="mt-0.5 block text-sm text-gray-700">Belum dibayar<span x-show="terpilih().length > 1"> (rata-rata)</span>: <b x-text="sisaPersen(false)"></b> · sesudah gelombang ini <b x-text="sisaPersen(true)"></b></span>
                        </p>
                    </div>
                    <div x-show="isian === 'ketik'" class="flex flex-wrap items-center gap-x-6 gap-y-2">
                        <span class="w-48 text-center text-gray-600">Diketik sendiri</span>
                        <p x-show="isian === 'ketik'" class="text-green-700">
                            <span x-show="! terpilih().length" class="text-sm text-gray-500">Centang dulu karyawannya di tabel.</span>
                            <span x-show="terpilih().length">@if ($rupiah)<b class="text-2xl tabular-nums">Rp <span x-text="fmtRupiah(total()) || '0'"></span></b> @endif <span class="{{ $rupiah ? 'text-sm' : 'text-2xl font-bold' }}"><span x-text="terpilih().length"></span> orang</span></span>
                        </p>
                    </div>
                </div>
                <p x-show="metode === 'transfer' && tanpaRekening()" class="rounded bg-amber-50 px-3 py-2 text-amber-800"><span x-text="tanpaRekening()"></span> orang yang dicentang rekeningnya belum lengkap. Lepas centangnya, bayar tunai, atau minta HRD melengkapi.</p>
                @if (! $rupiah)<p x-show="terpilih().length > 0 && terpilih().length < 3" class="rounded bg-amber-50 px-3 py-2 text-amber-800">Gelombang berisi satu atau dua orang membuat gaji mereka mudah ditebak dari totalnya. Gabungkan dengan karyawan lain bila memungkinkan.</p>@endif
                <div class="flex flex-wrap items-center gap-x-8 gap-y-3 border-t border-gray-100 pt-3">
                    <div class="flex flex-wrap items-center gap-4">
                        <span class="text-gray-600">Dibayar lewat:</span>
                        @foreach (\App\Models\Hrd\PembayaranGaji::METODE as $k => $label)
                            <label class="flex items-center gap-2"><input type="radio" name="metode" value="{{ $k }}" x-model="metode"> {{ $label }}</label>
                        @endforeach
                    </div>
                    <button :disabled="! bolehKirim()" class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark disabled:opacity-40">{{ $rupiah ? 'Buat gelombang' : 'Kirim ke HRD' }}</button>
                </div>
            </form>
        @endif
    </div>
</div>
