@extends('layouts.app')

@section('title', 'Pengaturan VA BSI')

@section('content')
    @php
        $bolehUbah = \App\Support\Akses::boleh('pg-bsi', 'ubah');
        $ya = 'rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700';
        $tidak = 'rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700';
        $isian = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';
    @endphp
    <div class="mx-auto max-w-3xl space-y-6">
        <p class="text-sm text-gray-500">
            Virtual Account BSI langsung (host-to-host) lewat Maja, berdampingan dengan DOKU. Kunci rahasianya tersimpan di server dan
            tidak tampil di sini.
        </p>

        @if ($masihRekening)
            <div class="rounded-xl bg-amber-50 px-5 py-4 text-sm text-amber-900 ring-1 ring-amber-200">
                <b>Akun penampungnya masih sebuah rekening.</b> VA tetap bisa dibayar, tetapi uang yang belum cair ikut terhitung sebagai saldo rekening itu.
                Ganti di kotak <b>Akun & batas bayar</b> dengan akun uang dalam perjalanan dari Chart of Account.
            </div>
        @endif

        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Status</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Kunci Maja di server</dt>
                    <dd><span class="{{ $kunci ? $ya : $tidak }}">{{ $kunci ? 'Terpasang' : 'Belum' }}</span>
                        @if ($kunci)<span class="text-xs text-gray-500">{{ $produksi ? 'Produksi' : 'Sandbox' }}</span>@endif</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Tampil untuk wali</dt>
                    <dd><span class="{{ $saklar && ! $kurang ? $ya : $tidak }}">{{ $saklar && ! $kurang ? 'Ya' : 'Tidak' }}</span></dd></div>
                <div class="sm:col-span-2"><dt class="text-gray-500">Alamat notifikasi (diberikan ke Maja)</dt>
                    <dd class="break-all font-mono text-xs">{{ route('bsi.notifikasi') }}</dd></div>
            </dl>
            @if ($kurang)
                <div class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    Belum bisa dipakai. Yang masih kurang: <b>{{ implode(', ', $kurang) }}</b>.
                </div>
            @endif
            <p class="mt-3 text-xs text-gray-500">
                Saklar VA BSI ada di <b>SETTING AWAL › Setting Umum › Metode Pembayaran Portal</b>
                @if (\App\Support\Akses::boleh('metode-pembayaran', 'lihat'))
                    (<a href="{{ route('metode_pembayaran.edit') }}" class="text-brand hover:underline">buka</a>),
                @endif
                sekarang <b>{{ $saklar ? 'nyala' : 'mati' }}</b>. Dana yang sudah cair ke bank dicatat di <b>KEUANGAN › Settlement MIT › Settlement VA BSI</b>.
            </p>
        </div>

        <form method="POST" action="{{ route('pg_bsi.simpan') }}" class="space-y-6 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @method('PUT')

            <section class="space-y-4">
                <h2 class="text-base font-semibold text-gray-900">Akun & batas bayar</h2>
                <x-field name="kode_coa_penampung" label="Akun penampung VA BSI" :value="$p->kode_coa_penampung"
                         :options="['' => '— belum dipilih —'] + $penampung"
                         hint="Uang VA yang sudah dibayar tetapi belum cair ke bank. Pilihannya akun di grup Money In Transit pada Chart of Account." />
                <x-field name="kode_coa_pencairan" label="Rekening pencairan (kas/bank)" :value="$p->kode_coa_pencairan"
                         :options="['' => '— belum dipilih —'] + $pencairan"
                         hint="Kas/rekening tempat dana VA dicairkan. Terisi otomatis di layar settlement. Kosong = mengikuti settlement terakhir." />
                <x-field name="kode_coa_titipan_biaya" label="Akun Titipan Biaya Admin VA" :value="$p->kode_coa_titipan_biaya"
                         :options="['' => '— sama dengan DOKU —'] + $kewajiban" />
                <x-field name="kode_coa_selisih" label="Akun Pendapatan Selisih Biaya Layanan" :value="$p->kode_coa_selisih"
                         :options="['' => '— sama dengan DOKU —'] + $pendapatan"
                         hint="Menampung selisih biaya yang dipungut dari wali dengan potongan bank, dicatat saat pencairan." />
                <div>
                    <div>
                        <label for="menit_kedaluwarsa" class="mb-1 block text-sm font-medium text-gray-700">Batas bayar VA (menit)</label>
                        <input id="menit_kedaluwarsa" name="menit_kedaluwarsa" type="number" inputmode="numeric" data-bukan-rupiah placeholder="1440"
                               value="{{ old('menit_kedaluwarsa', $p->menit_kedaluwarsa) }}" class="{{ $isian }}">
                        @error('menit_kedaluwarsa')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-gray-500">15 menit sampai 7 hari. Kosong = 24 jam.</p>
                    </div>
                </div>
            </section>

            <section class="space-y-4 border-t border-gray-100 pt-5">
                <div>
                    <h2 class="text-base font-semibold text-gray-900">Nomor VA</h2>
                    <p class="mt-1 text-xs text-gray-500">Satu keluarga satu nomor yang tetap: awalan + nomor keluarga + satu angka pemeriksa. Satu nomor hanya memuat satu pembayaran aktif. Mengubah awalan atau panjang hanya berlaku untuk keluarga yang belum punya nomor.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach ([['awalan_va', 'Awalan nomor', 'Dikirim ke Maja. Boleh kosong.'],
                        ['panjang_va', 'Panjang nomor', 'Jumlah angka, termasuk awalan.'],
                        ['awalan_tampil', 'Kode di depan nomor', 'Kode institusi BPI, 4 angka. Dipakai juga untuk nomor transfer dari bank lain.']] as [$nama, $label, $ket])
                        <div>
                            <label for="{{ $nama }}" class="mb-1 block text-sm font-medium text-gray-700">{{ $label }}</label>
                            <input id="{{ $nama }}" name="{{ $nama }}" type="text" inputmode="numeric" data-bukan-rupiah value="{{ old($nama, $p->{$nama}) }}" class="{{ $isian }}">
                            @error($nama)<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                            <p class="mt-1 text-xs text-gray-500">{{ $ket }}</p>
                        </div>
                    @endforeach
                </div>
                <div>
                    <label for="petunjuk_bayar" class="mb-1 block text-sm font-medium text-gray-700">Petunjuk bayar untuk wali</label>
                    <textarea id="petunjuk_bayar" name="petunjuk_bayar" rows="6" maxlength="2000" class="{{ $isian }}"
                              placeholder="Langkah membayar di BYOND / BSI Mobile, ATM BSI, dan bank lain">{{ old('petunjuk_bayar', $p->petunjuk_bayar) }}</textarea>
                    @error('petunjuk_bayar')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-gray-500">Tampil di bawah nomor VA. Tulis sesudah langkahnya dicoba sendiri di aplikasi bank.</p>
                </div>
            </section>

            <p class="text-xs text-gray-500">Berlaku untuk VA yang terbit <b>sesudah</b> disimpan. Pembayaran yang sudah dibukukan tetap di akun lamanya.</p>
            @if ($bolehUbah)
                <div class="flex justify-end border-t border-gray-100 pt-4">
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
                </div>
            @endif
        </form>

        @include('payment-gateway._tarif-bsi', ['jenis' => 'biaya', 'tarif' => $tarif['biaya'], 'judul' => 'Biaya Virtual Account BSI',
            'ket' => 'Biaya admin yang ditambahkan ke tagihan wali. Isi 0 bila gratis. Boleh berbeda dari potongan Maja; selisihnya ke Akun Pendapatan Selisih Biaya Layanan. VA yang sudah terbit tidak berubah.'])

        @if ($tarif['potongan']['berlaku'] !== null && (float) $tarif['potongan']['berlaku'] > (float) $tarif['biaya']['berlaku'])
            <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
                Potongan Maja lebih besar dari biaya yang dipungut dari wali. Kekurangannya ditanggung pesantren.
            </div>
        @endif

        @include('payment-gateway._tarif-bsi', ['jenis' => 'potongan', 'tarif' => $tarif['potongan'], 'judul' => 'Potongan Maja per transaksi',
            'ket' => 'Yang dipotong Maja saat dana dicairkan ke bank. Dipakai sebagai pembanding di Settlement VA BSI, supaya dana yang kurang langsung terlihat. Yang dijurnal tetap potongan nyata.'])
    </div>
@endsection
