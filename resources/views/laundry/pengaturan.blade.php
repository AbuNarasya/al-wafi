@extends('layouts.app')

@section('title', 'Pengaturan Laundry')

@section('content')
    @php $ubah = \App\Support\Akses::boleh('laundry-master', 'ubah'); @endphp
    <form method="POST" action="{{ route('laundry.pengaturan.simpan') }}" class="mx-auto max-w-3xl space-y-4">
        @csrf @method('PUT')
        <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Tarif &amp; kuota</h2>
            <div class="max-w-xs">
                <label class="mb-1 block text-sm font-medium text-gray-700">Tarif kelebihan per kg <span class="text-red-500">*</span></label>
                <x-input-rupiah name="tarif_per_kg" :value="old('tarif_per_kg', $p->tarif_per_kg)" required placeholder="mis. 7000" />
            </div>
            <label class="block"><span class="mb-1 block text-sm font-medium text-gray-700">Jenis biaya penagihan (bawaan)</span>
                <select name="kode_jenis_bawaan" class="w-full rounded-lg border-gray-300 text-sm">
                    <option value="">— belum dipilih —</option>
                    @foreach ($opsiJenis as $k => $n)<option value="{{ $k }}" @selected(old('kode_jenis_bawaan', $p->kode_jenis_bawaan) === $k)>{{ $n }}</option>@endforeach
                </select>
                <span class="mt-1 block text-xs text-gray-500">Jenis biaya bertipe Lain-lain — menentukan akun pendapatan/piutang &amp; unit bisnis tagihannya.</span></label>
            <p class="text-xs text-gray-500">Kuota dihitung per <b>bulan kalender</b> dari tanggal cucian diterima; sisa kuota tidak terbawa ke bulan berikutnya.</p>
        </div>

        {{-- MATRIKS KUOTA jenjang × ikhwan/akhwat (keputusan user 3 Nov 2026, seperti matriks biaya). --}}
        <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Matriks kuota per bulan (kg) &amp; jenis biaya</h2>
            <p class="text-xs text-gray-500">Baris <b>Bawaan</b> berlaku untuk jenjang yang selnya dikosongkan. Kuota ikhwan &amp; akhwat boleh berbeda.
                Jenjang yang <b>tidak dicentang</b> tidak memakai fasilitas laundry — santrinya tidak muncul di Terima Cucian.</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead class="text-xs text-gray-500"><tr>
                        <th class="text-start font-normal">Jenjang</th><th class="w-32 text-start font-normal">Ikhwan</th>
                        <th class="w-32 text-start font-normal">Akhwat</th><th class="text-start font-normal">Jenis biaya</th></tr></thead>
                    <tbody>
                        <tr class="border-t border-gray-100 bg-gray-50">
                            <td class="py-2 ps-2 font-semibold">Bawaan <span class="text-red-500">*</span></td>
                            <td class="py-2 pe-3"><input name="kuota_ikhwan_kg" type="number" step="0.5" min="0" required value="{{ old('kuota_ikhwan_kg', (float) $p->kuota_ikhwan_kg) }}" class="w-full rounded-lg border-gray-300 text-sm"></td>
                            <td class="py-2 pe-3"><input name="kuota_akhwat_kg" type="number" step="0.5" min="0" required value="{{ old('kuota_akhwat_kg', (float) $p->kuota_akhwat_kg) }}" class="w-full rounded-lg border-gray-300 text-sm"></td>
                            <td class="py-2 text-xs text-gray-500">diatur di atas</td>
                        </tr>
                        @foreach ($jenjang as $j)
                            @php $x = $perJenjang->get($j->kode); @endphp
                            <tr class="border-t border-gray-100">
                                <td class="py-2">
                                    <label class="flex items-center gap-2" title="Tak dicentang = jenjang ini tidak memakai fasilitas laundry">
                                        <input type="hidden" name="jenjang[{{ $j->kode }}][aktif]" value="0">
                                        <input type="checkbox" name="jenjang[{{ $j->kode }}][aktif]" value="1" @checked((bool) old("jenjang.{$j->kode}.aktif", $x?->aktif ?? true)) class="rounded border-gray-300">
                                        {{ $j->nama }}
                                    </label>
                                </td>
                                @foreach (['ikhwan', 'akhwat'] as $bg)
                                    <td class="py-2 pe-3"><input name="jenjang[{{ $j->kode }}][kuota_{{ $bg }}_kg]" type="number" step="0.5" min="0"
                                               value="{{ old("jenjang.{$j->kode}.kuota_{$bg}_kg", $x?->{"kuota_{$bg}_kg"} !== null ? (float) $x->{"kuota_{$bg}_kg"} : '') }}"
                                               placeholder="{{ (float) $p->{"kuota_{$bg}_kg"} }}" class="w-full rounded-lg border-gray-300 text-sm"></td>
                                @endforeach
                                <td class="py-2"><select name="jenjang[{{ $j->kode }}][kode_jenis]" class="w-full rounded-lg border-gray-300 text-sm">
                                    <option value="">— bawaan —</option>
                                    @foreach ($opsiJenis as $k => $n)<option value="{{ $k }}" @selected(old("jenjang.{$j->kode}.kode_jenis", $x?->kode_jenis) === $k)>{{ $n }}</option>@endforeach
                                </select></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Penerbitan tagihan kelebihan</h2>
            <p class="text-sm text-gray-600">Tanggal 1 setiap bulan draf tagihan bulan lalu disusun otomatis; keuangan meninjaunya di <b>Kuota &amp; Tagihan</b>.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block"><span class="mb-1 block text-sm font-medium text-gray-700">Terbit pada tanggal</span>
                    <input name="hari_terbit" type="number" min="1" max="28" required value="{{ old('hari_terbit', $p->hari_terbit) }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
                <label class="flex items-center gap-2 pt-6 text-sm"><input type="hidden" name="terbit_otomatis" value="0">
                    <input type="checkbox" name="terbit_otomatis" value="1" @checked(old('terbit_otomatis', $p->terbit_otomatis)) class="rounded border-gray-300"> Terbitkan otomatis pada tanggal itu</label>
            </div>
            <p class="text-xs text-gray-500">Jurnal tagihan yang terbit otomatis dicatat atas nama orang yang terakhir menyimpan pengaturan ini.</p>
        </div>

        @if ($peserta !== null)
            {{-- Laundry karyawan (HRD tahap C): kelebihannya dipotong dari gaji. --}}
            <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-gray-900">Kuota &amp; tarif karyawan</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block"><span class="mb-1 block text-sm font-medium text-gray-700">Kuota per bulan (kg) <span class="text-red-500">*</span></span>
                        <input name="kuota_karyawan_kg" type="number" step="0.5" min="0" required value="{{ old('kuota_karyawan_kg', (float) $p->kuota_karyawan_kg) }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
                    <div><span class="mb-1 block text-sm font-medium text-gray-700">Tarif kelebihan per kg</span>
                        <x-input-rupiah name="tarif_karyawan_per_kg" :value="old('tarif_karyawan_per_kg', $p->tarif_karyawan_per_kg)" placeholder="sama dengan santri" /></div>
                </div>
                <p class="text-xs text-gray-500">Kelebihan karyawan tidak jadi tagihan. Saat kelebihan bulan itu diterbitkan, nominalnya diteruskan ke potongan gaji.</p>
            </div>
        @endif

        {{-- Paket 3 (3 Nov 2026): penahanan pengambilan karena tunggakan kelebihan laundry. --}}
        <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Penahanan pengambilan cucian</h2>
            <label class="block max-w-xs"><span class="mb-1 block text-sm font-medium text-gray-700">Tahan bila menunggak (periode)</span>
                <input name="tahan_setelah_periode" type="number" min="0" max="24" value="{{ old('tahan_setelah_periode', (int) ($p->tahan_setelah_periode ?? 0)) }}" class="w-full rounded-lg border-gray-300 text-sm"></label>
            <p class="text-xs text-gray-500">Santri yang tagihan kelebihan laundry-nya <b>sudah lewat jatuh tempo</b> dan belum lunas sebanyak angka ini (atau lebih) tidak bisa mengambil cucian bersih — menyetor cucian kotor tetap boleh. <b>0 = tidak ada penahanan.</b> Keadaan mendesak: pemegang hak <i>Laundry — Izin</i> bisa mengizinkan penyerahan dengan alasan.</p>
        </div>

        @if ($ubah)
            <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Simpan pengaturan</button></div>
        @endif
    </form>

    @if ($peserta !== null)
        <div id="peserta-karyawan" class="mx-auto mt-6 max-w-3xl space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Karyawan peserta laundry</h2>
                <p class="mt-1 text-xs text-gray-500">Misalnya ustadz yang tinggal di asrama. Hanya yang terdaftar di sini yang bisa dicari di Terima Cucian. Masuk laundry ikhwan atau akhwat menurut jenis kelaminnya.</p>
            </div>
            @if ($ubah)
                <form method="POST" action="{{ route('laundry.pengaturan.karyawan') }}" data-no-confirm class="grid items-start gap-3 rounded-lg bg-gray-50 p-4 text-sm sm:grid-cols-2" x-data="{ kuota: @js(old('kuota', 'bawaan')) }">
                    @csrf
                    <x-field name="kode_karyawan" label="Karyawan aktif" :options="$opsiKaryawan" required />
                    <div class="space-y-2">
                        <span class="block font-medium text-gray-700">Kuota</span>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                            <label class="flex items-center gap-2"><input type="radio" name="kuota" value="bawaan" x-model="kuota"> Bawaan</label>
                            <label class="flex items-center gap-2"><input type="radio" name="kuota" value="tanpa_batas" x-model="kuota"> Tanpa batas</label>
                            <label class="flex items-center gap-2"><input type="radio" name="kuota" value="sendiri" x-model="kuota"> Sendiri</label>
                            <input x-show="kuota === 'sendiri'" name="kuota_pribadi_kg" type="number" step="0.5" min="0" max="999" value="{{ old('kuota_pribadi_kg') }}" placeholder="kg" aria-label="Kuota sendiri (kg)" class="w-24 rounded-lg border-gray-300 text-sm">
                        </div>
                    </div>
                    <x-field name="catatan" label="Catatan" placeholder="mis. tinggal di asrama ikhwan" />
                    <div class="flex justify-end self-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Simpan peserta</button></div>
                </form>
            @endif
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr><th class="px-3 py-2">Karyawan</th><th class="px-3 py-2">Kuota</th><th class="px-3 py-2">Catatan</th><th class="px-3 py-2">Status</th><th class="px-3 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($peserta as $x)
                            <tr>
                                <td class="px-3 py-2">{{ $x->karyawan?->nama }}</td>
                                <td class="whitespace-nowrap px-3 py-2">{{ $x->tanpa_batas ? 'Tanpa batas' : ($x->kuota_kg !== null ? number_format((float) $x->kuota_kg, 1, ',', '.').' kg' : 'Bawaan') }}</td>
                                <td class="px-3 py-2 text-gray-600">{{ $x->catatan }}</td>
                                <td class="px-3 py-2">{{ $x->aktif ? 'Aktif' : 'Dihentikan' }}</td>
                                <td class="px-3 py-2 text-right">
                                    @if ($ubah && $x->aktif)
                                        <form method="POST" action="{{ route('laundry.pengaturan.karyawan.henti', $x->kode_karyawan) }}" data-confirm="Hentikan laundry {{ $x->karyawan?->nama }}? Cucian yang masih di laundry tetap bisa diambil.">
                                            @csrf @method('DELETE')
                                            <button class="text-xs font-semibold text-red-600 hover:underline">Hentikan</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-gray-400">Belum ada karyawan peserta laundry.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Kuota khusus per santri (18 Des 2026): menggantikan matriks di atas untuk santri tertentu. --}}
    <div id="kuota-khusus" class="mx-auto mt-6 max-w-3xl space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div>
            <h2 class="text-base font-semibold text-gray-900">Kuota khusus per santri</h2>
            <p class="mt-1 text-xs text-gray-500">Menggantikan matriks kuota untuk santri tertentu. <b>Tanpa batas</b> = tidak pernah ditagih kelebihan laundry, tidak mendapat kabar &quot;over kuota&quot;; berat cuciannya tetap tercatat. Tagihan yang sudah terbit tidak berubah.</p>
        </div>

        @if ($ubah)
            <form method="POST" action="{{ route('laundry.pengaturan.khusus') }}" data-no-confirm class="grid gap-3 rounded-lg bg-gray-50 p-4 text-sm sm:grid-cols-2"
                  x-data="{ opsi: @js($opsiSantri), cari: '', id: @js(old('id_santri')), buka: false, jenis: @js(old('jenis', 'tanpa_batas')),
                            get hasil() { const q = this.cari.toLowerCase().trim(); return (q ? this.opsi.filter(o => o.label.toLowerCase().includes(q)) : this.opsi).slice(0, 30) },
                            get dipilih() { return this.opsi.find(o => o.id == this.id) } }">
                @csrf
                <div class="relative sm:col-span-2">
                    <span class="mb-1 block font-medium text-gray-700">Santri aktif</span>
                    <input type="hidden" name="id_santri" :value="id">
                    <input type="text" x-model="cari" @focus="buka = true" @click.outside="buka = false" @keydown.enter.prevent="if (hasil[0]) { id = hasil[0].id; cari = hasil[0].label; buka = false }"
                           :placeholder="dipilih ? dipilih.label : 'Ketik nama, kelas, atau NIS…'" class="w-full rounded-lg border-gray-300 text-sm" aria-label="Cari santri">
                    <div x-show="buka" x-cloak class="absolute z-10 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                        <template x-for="o in hasil" :key="o.id">
                            <button type="button" @click="id = o.id; cari = o.label; buka = false" class="block w-full px-3 py-1.5 text-left hover:bg-gray-100" x-text="o.label"></button>
                        </template>
                        <p x-show="hasil.length === 0" class="px-3 py-2 text-gray-400">Tidak ada santri yang cocok.</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-end gap-4">
                    <label class="flex items-center gap-2"><input type="radio" name="jenis" value="tanpa_batas" x-model="jenis"> Tanpa batas</label>
                    <label class="flex items-center gap-2"><input type="radio" name="jenis" value="kuota" x-model="jenis"> Kuota sendiri</label>
                    <input x-show="jenis === 'kuota'" name="kuota_kg" type="number" step="0.01" min="0" max="999" value="{{ old('kuota_kg') }}" placeholder="kg" class="w-24 rounded-lg border-gray-300 text-sm">
                </div>
                <label class="block"><span class="mb-1 block font-medium text-gray-700">Alasan *</span>
                    <input name="alasan" maxlength="255" value="{{ old('alasan') }}" required placeholder="mis. anak pengurus, beasiswa" class="w-full rounded-lg border-gray-300 text-sm"></label>
                <div class="flex justify-end sm:col-span-2"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Simpan kuota khusus</button></div>
            </form>
        @endif

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr>
                    <th class="px-3 py-2">Santri</th><th class="px-3 py-2">Kuota</th><th class="px-3 py-2">Alasan</th><th class="px-3 py-2">Diubah</th>@if ($ubah)<th class="px-3 py-2"></th>@endif
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($khusus as $k)
                        <tr>
                            <td class="px-3 py-2">{{ $k->nama }} <span class="text-xs text-gray-400">{{ $k->kelas ?? $k->nis }}@if ($k->status_santri !== 'aktif') · {{ $k->status_santri }}@endif</span></td>
                            <td class="whitespace-nowrap px-3 py-2">@if ($k->tanpa_batas)<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Tanpa batas</span>@else{{ number_format((float) $k->kuota_kg, 1, ',', '.') }} kg @endif</td>
                            <td class="px-3 py-2 text-gray-600">{{ $k->alasan }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-xs text-gray-500">{{ \Illuminate\Support\Carbon::parse($k->updated_at)->format('d/m/Y') }}{{ $k->pengubah ? ' · '.$k->pengubah : '' }}</td>
                            @if ($ubah)
                                <td class="px-3 py-2 text-right">
                                    <form method="POST" action="{{ route('laundry.pengaturan.khusus.cabut', $k->id_santri) }}" data-confirm="Cabut kuota khusus {{ $k->nama }}? Santri kembali memakai kuota jenjangnya.">
                                        @csrf @method('DELETE')
                                        <button class="text-xs font-semibold text-red-600 hover:underline">Cabut</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-gray-400">Belum ada santri dengan kuota khusus — semua memakai matriks kuota.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
