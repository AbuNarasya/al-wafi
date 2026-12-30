@extends('layouts.app')

@section('title', 'Pengaturan DOKU')

@section('content')
    @php
        $bolehUbah = \App\Support\Akses::boleh('pg-doku', 'ubah');
        $lamanya = fn (int $m) => $m > 1440 && $m % 1440 === 0 ? ($m / 1440).' hari' : ($m % 60 === 0 ? ($m / 60).' jam' : ($m >= 60 ? intdiv($m, 60).' jam '.($m % 60).' menit' : $m.' menit'));
        $ya = 'rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700';
        $tidak = 'rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700';
    @endphp
    <div class="mx-auto max-w-3xl space-y-6">
        <p class="text-sm text-gray-500">
            Semua pengaturan payment gateway DOKU (Virtual Account) untuk pembayaran lewat portal wali. Kunci rahasia DOKU tetap
            tersimpan di server dan tidak tampil di sini.
        </p>

        @if ($masihRekening)
            <div class="rounded-xl bg-amber-50 px-5 py-4 text-sm text-amber-900 ring-1 ring-amber-200">
                <b>Akun penampungnya masih sebuah rekening.</b> VA tetap bisa dibayar, tetapi uang yang belum cair ikut terhitung sebagai saldo rekening itu.
                Ganti di kotak <b>Akun & batas bayar</b> dengan akun uang dalam perjalanan dari Chart of Account.
            </div>
        @endif

        {{-- Status --}}
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Status</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Kunci DOKU di server</dt>
                    <dd><span class="{{ $status['kunci'] ? $ya : $tidak }}">{{ $status['kunci'] ? 'Terpasang' : 'Belum' }}</span>
                        <span class="text-xs text-gray-500">{{ $status['produksi'] ? 'Produksi' : 'Sandbox' }}</span></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Akun siap</dt>
                    <dd><span class="{{ $status['siap'] ? $ya : $tidak }}">{{ $status['siap'] ? 'Siap' : 'Belum' }}</span></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Bayar online di portal</dt>
                    <dd><span class="{{ $status['tersedia'] ? $ya : $tidak }}">{{ $status['tersedia'] ? 'Nyala' : 'Mati' }}</span></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Batas bayar VA</dt>
                    <dd class="font-medium">{{ $lamanya($menitBerlaku) }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-gray-500">Bank VA yang ditawarkan</dt>
                    <dd class="font-medium">{{ $status['bank'] ? implode(', ', $status['bank']) : '—' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-gray-500">Notification URL (dipasang per bank di Back Office DOKU)</dt>
                    <dd class="break-all font-mono text-xs">{{ $status['notifikasi'] }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-gray-500">
                Saklar bayar online ada di <b>SETTING AWAL › Setting Umum › Metode Pembayaran Portal</b>
                @if (\App\Support\Akses::boleh('metode-pembayaran', 'lihat'))
                    (<a href="{{ route('metode_pembayaran.edit') }}" class="text-brand hover:underline">buka</a>)
                @endif.
                Pencairan dana dicatat di <b>KEUANGAN › Settlement MIT › Settlement DOKU</b>.
            </p>
        </div>

        {{-- Akun & batas bayar --}}
        <form method="POST" action="{{ route('pg_doku.simpan') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @method('PUT')
            <h2 class="text-base font-semibold text-gray-900">Akun & batas bayar</h2>
            <x-field name="kode_coa_doku" label="Akun penampung DOKU" :value="$s->kode_coa_doku"
                     :options="['' => '— ikut pengaturan server ('.$bawaanRekening.') —'] + $penampung"
                     hint="Uang VA yang sudah dibayar tetapi belum cair ke bank. Pilihannya akun di grup Money In Transit pada Chart of Account." />
            <x-field name="kode_coa_pencairan_doku" label="Rekening pencairan (kas/bank)" :value="$s->kode_coa_pencairan_doku"
                     :options="['' => '— belum dipilih —'] + $pencairan"
                     hint="Kas/rekening tempat dana VA dicairkan. Terisi otomatis di layar settlement. Kosong = mengikuti settlement terakhir." />
            <x-field name="kode_coa_titipan_biaya_va" label="Akun Titipan Biaya Admin VA" :value="$s->kode_coa_titipan_biaya_va"
                     :options="['' => '— ikut pengaturan server ('.$bawaanBiaya.') —'] + $kewajiban" />
            <x-field name="kode_coa_selisih_biaya_va" label="Akun Pendapatan Selisih Biaya Layanan" :value="$s->kode_coa_selisih_biaya_va"
                     :options="['' => '— belum dipilih —'] + $pendapatan"
                     hint="Menampung selisih biaya VA yang dipungut dari wali dengan potongan DOKU (mis. 5.500 − 4.440 = 1.060), dicatat saat VA lunas; juga koreksi bila fee di laporan settlement berbeda. Wajib dipilih supaya potongan DOKU bisa dijurnal saat lunas." />
            <div>
                <label for="menit_kedaluwarsa_va" class="mb-1 block text-sm font-medium text-gray-700">Batas bayar VA (menit)</label>
                <div class="flex flex-wrap items-center gap-2">
                    <input id="menit_kedaluwarsa_va" name="menit_kedaluwarsa_va" type="number" inputmode="numeric" data-bukan-rupiah
                           min="{{ \App\Services\PembayaranOnline\PembayaranOnline::MENIT_BATAS_MIN }}" max="{{ \App\Services\PembayaranOnline\PembayaranOnline::MENIT_BATAS_MAKS }}"
                           value="{{ old('menit_kedaluwarsa_va', $s->menit_kedaluwarsa_va) }}" placeholder="{{ $bawaanMenit }}"
                           class="w-40 rounded-lg border-gray-300 text-sm">
                    @foreach ([30 => '30 menit', 60 => '1 jam', 180 => '3 jam', 1440 => '24 jam'] as $m => $l)
                        <button type="button" onclick="document.getElementById('menit_kedaluwarsa_va').value = {{ $m }}"
                                class="rounded-full border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:bg-gray-50">{{ $l }}</button>
                    @endforeach
                </div>
                @error('menit_kedaluwarsa_va')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                <p class="mt-1 text-xs text-gray-500">
                    Lama VA bisa dibayar sejak wali membuat pesanan; lewat dari itu VA kedaluwarsa dan wali membuat pesanan baru.
                    15 menit sampai 7 hari (10.080 menit). Kosong = pengaturan server ({{ $lamanya($bawaanMenit) }}).
                    Isian "Batas Waktu" di Back Office DOKU tidak dipakai, karena batas ini dikirim bersama setiap pesanan.
                </p>
            </div>
            <p class="text-xs text-gray-500">
                Berlaku untuk VA yang terbit dan lunas <b>sesudah</b> disimpan; jurnal lama tetap di akun lamanya. Saat mengganti
                rekening, pindahkan saldo akun lama dengan <b>Pindah Buku</b>. Rekening yang dinonaktifkan membuat pilihan bayar
                online hilang dari portal sampai diganti.
            </p>
            @if ($bolehUbah)
                <div class="flex justify-end border-t border-gray-100 pt-4">
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
                </div>
            @endif
        </form>

        {{-- Potongan DOKU per transaksi VA (21 Des 2026) — lihat App\Services\PembayaranOnline\TarifPotonganDoku. --}}
        <div id="potongan-doku" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Potongan DOKU per transaksi VA</h2>
            <p class="mt-1 text-sm text-gray-500">
                Fee yang langsung dipotong DOKU setiap VA lunas (saat ini sama untuk semua bank). Dijurnal seketika saat VA lunas, jadi
                saldo akun penampung DOKU di ERP sama dengan <b>Ready to Settle</b> di dashboard DOKU. Lupa memperbarui saat DOKU mengubah tarif?
                Selisihnya dikoreksi otomatis saat mengimpor Settlement DOKU, dan Anda diberi peringatan.
            </p>
            @if ($potongan['berlaku'] === null)
                <div class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    Belum diisi: potongan DOKU baru dijurnal saat settlement diimpor, sehingga saldo akun penampung DOKU di ERP lebih besar dari saldo di DOKU sampai dana cair.
                </div>
            @else
                <div class="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-sm">Berlaku sekarang: <b>@rp($potongan['berlaku'])</b> per transaksi VA</div>
                @if (! $s->kode_coa_selisih_biaya_va)
                    <div class="mt-2 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">Akun Pendapatan Selisih Biaya Layanan belum dipilih — potongan belum bisa dijurnal saat lunas.</div>
                @endif
                @if ((float) $potongan['berlaku'] > (float) $biayaVa['berlaku'])
                    <div class="mt-2 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
                        Potongan DOKU (Rp {{ number_format((float) $potongan['berlaku'], 0, ',', '.') }}) lebih besar dari biaya VA yang dipungut dari wali
                        (Rp {{ number_format((float) $biayaVa['berlaku'], 0, ',', '.') }}) — kekurangannya ditanggung pesantren. Pertimbangkan menaikkan biaya VA.
                    </div>
                @endif
            @endif
            @foreach ($potongan['terjadwal'] as $j)
                <div class="mt-2 flex items-center justify-between gap-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    <span>Terjadwal: <b>@rp($j->potongan)</b> mulai {{ \Illuminate\Support\Carbon::parse($j->berlaku_mulai)->translatedFormat('j F Y') }}</span>
                    @if ($bolehUbah)
                        <form method="POST" action="{{ route('pg_doku.potongan.batal', $j->id) }}" data-confirm="Batalkan tarif potongan terjadwal ini?">
                            @csrf @method('DELETE')
                            <button class="text-xs font-semibold text-amber-800 underline">Batalkan</button>
                        </form>
                    @endif
                </div>
            @endforeach
            @if ($bolehUbah)
                <form method="POST" action="{{ route('pg_doku.potongan') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Potongan DOKU baru (termasuk PPN)</label>
                        <x-input-rupiah name="potongan_doku" :value="old('potongan_doku', $usulPotongan)" required placeholder="mis. 4440" />
                    </div>
                    <x-field name="potongan_mulai" label="Berlaku mulai" type="date" :value="old('potongan_mulai', now()->toDateString())" required />
                    <div class="sm:col-span-2">
                        <x-field name="catatan_potongan" label="Catatan (mis. dasar perubahan dari DOKU)" :value="old('catatan_potongan')" />
                    </div>
                    <div class="flex justify-end sm:col-span-2">
                        <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan potongan DOKU</button>
                    </div>
                </form>
            @endif
            @if ($potongan['riwayat']->isNotEmpty())
                <table class="mt-6 w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="py-2">Berlaku mulai</th><th class="py-2 text-right">Potongan</th><th class="py-2">Dicatat</th><th class="py-2">Catatan</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($potongan['riwayat'] as $r)
                            <tr>
                                <td class="py-2">{{ \Illuminate\Support\Carbon::parse($r->berlaku_mulai)->translatedFormat('j M Y H:i') }}</td>
                                <td class="py-2 text-right tabular-nums">@rp($r->potongan)</td>
                                <td class="py-2 text-gray-600">{{ $r->nama_pencatat ?? '—' }}</td>
                                <td class="py-2 text-gray-600">{{ $r->catatan ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        {{-- Biaya Virtual Account — lihat App\Services\PembayaranOnline\TarifVa. --}}
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Biaya Virtual Account</h2>
            <p class="mt-1 text-sm text-gray-500">
                Biaya layanan VA yang dipungut dari wali. Boleh berbeda dari potongan DOKU di atas; selisihnya ke Akun Pendapatan
                Selisih Biaya Layanan. VA yang sudah terbit tidak berubah.
            </p>

            <div class="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-sm">
                Berlaku sekarang: <b>@rp($biayaVa['berlaku'])</b> per VA
                @if ($biayaVa['riwayat']->isEmpty())
                    <span class="text-gray-500">— masih dari pengaturan server, belum pernah diubah di sini.</span>
                @endif
            </div>

            @foreach ($biayaVa['terjadwal'] as $j)
                <div class="mt-2 flex items-center justify-between gap-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    <span>Terjadwal: <b>@rp($j->biaya)</b> mulai {{ \Illuminate\Support\Carbon::parse($j->berlaku_mulai)->translatedFormat('j F Y') }}</span>
                    @if ($bolehUbah)
                        <form method="POST" action="{{ route('pg_doku.biaya_va.batal', $j->id) }}" data-confirm="Batalkan tarif terjadwal ini?">
                            @csrf @method('DELETE')
                            <button class="text-xs font-semibold text-amber-800 underline">Batalkan</button>
                        </form>
                    @endif
                </div>
            @endforeach

            @if ($bolehUbah)
                <form method="POST" action="{{ route('pg_doku.biaya_va') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Biaya VA baru (termasuk PPN)</label>
                        <x-input-rupiah name="biaya_va" :value="old('biaya_va')" required placeholder="mis. 4440" />
                    </div>
                    <x-field name="berlaku_mulai" label="Berlaku mulai" type="date" :value="old('berlaku_mulai', now()->toDateString())" required />
                    <div class="sm:col-span-2">
                        <x-field name="catatan_va" label="Catatan (mis. dasar perubahan dari DOKU)" :value="old('catatan_va')" />
                    </div>
                    <div class="flex justify-end sm:col-span-2">
                        <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan biaya VA</button>
                    </div>
                </form>
            @endif

            @if ($biayaVa['riwayat']->isNotEmpty())
                <table class="mt-6 w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="py-2">Berlaku mulai</th><th class="py-2 text-right">Biaya</th><th class="py-2">Dicatat</th><th class="py-2">Catatan</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($biayaVa['riwayat'] as $r)
                            <tr>
                                <td class="py-2">{{ \Illuminate\Support\Carbon::parse($r->berlaku_mulai)->translatedFormat('j M Y H:i') }}</td>
                                <td class="py-2 text-right tabular-nums">@rp($r->biaya)</td>
                                <td class="py-2 text-gray-600">{{ $r->nama_pencatat ?? '—' }}</td>
                                <td class="py-2 text-gray-600">{{ $r->catatan ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
