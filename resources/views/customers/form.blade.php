@extends('layouts.app')

@php $baru = ! $customer->exists; @endphp

@section('title', $baru ? 'Tambah Customer' : 'Ubah Customer ' . $customer->kode_customer)

@section('content')
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('customers.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
        <form method="POST" action="{{ $baru ? route('customers.store') : route('customers.update', $customer) }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @unless ($baru) @method('PUT') @endunless

            <div class="grid gap-4 sm:grid-cols-2">
                @if ($baru)
                    <x-field name="kode_customer" label="Kode Customer" :value="$customer->kode_customer" required />
                @else
                    <div><label class="mb-1 block text-sm font-medium text-gray-700">Kode Customer</label>
                    <div class="rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-600">{{ $customer->kode_customer }}</div></div>
                @endif
                <x-field name="nama_customer" label="Nama Customer" :value="$customer->nama_customer" required />
            </div>

            <x-field name="kode_jenis_customer" label="Jenis Customer" :value="$customer->kode_jenis_customer" :options="$jenisOptions" required />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="kode_coa_pendapatan" label="Akun Pendapatan" :value="$customer->kode_coa_pendapatan" :options="$coaOptions" />
                <x-field name="kode_coa_piutang" label="Akun Piutang" :value="$customer->kode_coa_piutang" :options="$coaOptions" />
            </div>

            <x-field name="alamat" label="Alamat" :value="$customer->alamat" textarea />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="telepon" label="Telepon" :value="$customer->telepon" />
                <x-field name="email" label="Email" type="email" :value="$customer->email" />
            </div>

            <x-field name="status" label="Status" :value="$customer->status ?? 'aktif'"
                     :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" />

            @if (\App\Support\Instans::modulHidup('pos'))
                {{-- Kasir Wafi Mart (3 Des 2026): belanja tempo & kartu saldo karyawan. --}}
                <input type="hidden" name="isian_kasir" value="1">
                <div class="space-y-3 rounded-lg border border-amber-200 bg-amber-50/50 p-4">
                    <label class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                        <input type="hidden" name="boleh_tempo" value="0">
                        <input type="checkbox" name="boleh_tempo" value="1" @checked(old('boleh_tempo', $customer->boleh_tempo)) class="rounded border-gray-300"> Boleh belanja tempo (ditagih bulanan)
                    </label>
                    <div class="max-w-xs">
                        <label class="mb-1 block text-xs text-gray-600">Batas piutang tempo (kosong = tanpa batas)</label>
                        <x-input-rupiah name="batas_tempo" :value="old('batas_tempo', $customer->batas_tempo)" />
                    </div>
                    <p class="text-xs text-gray-500">Piutangnya memakai <b>Akun Piutang</b> di atas, atau Akun Piutang Tempo di Pengaturan Perusahaan bila kosong.</p>
                </div>

                <div class="space-y-3 rounded-lg border border-sky-200 bg-sky-50/50 p-4">
                    <div class="text-sm font-semibold text-gray-800">Kartu saldo (mis. karyawan)</div>
                    @unless ($baru)
                        <div class="text-sm">Saldo sekarang: <b class="tabular-nums">Rp {{ number_format((float) $customer->saldo, 0, ',', '.') }}</b>
                            <span class="text-xs text-gray-500">— diisi lewat top-up tunai di layar kasir.</span></div>
                    @endunless
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs text-gray-600">Nomor kartu (tempelkan kartu ke pembaca)</label>
                            <input type="text" name="uid_kartu" value="{{ old('uid_kartu', $customer->uid_kartu) }}" autocomplete="off"
                                   onkeydown="if (event.key === 'Enter') event.preventDefault()" class="w-full rounded-lg border-gray-300 font-mono text-sm">
                            @error('uid_kartu')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-gray-600">Batas belanja harian (kosong = tanpa batas)</label>
                            <x-input-rupiah name="batas_harian" :value="old('batas_harian', $customer->batas_harian)" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-gray-600">PIN baru 6 digit {{ $customer->pin_hash ? '(PIN sudah terpasang — isi untuk mengganti)' : '(belum ada PIN)' }}</label>
                            <input type="password" name="pin" inputmode="numeric" maxlength="6" autocomplete="new-password" class="w-full rounded-lg border-gray-300 text-sm tracking-widest">
                            @error('pin')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                            @if ($customer->pin_hash)
                                <label class="mt-1 flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="hapus_pin" value="1" class="rounded border-gray-300"> Hapus PIN</label>
                            @endif
                        </div>
                        <label class="flex items-center gap-2 self-end text-sm text-gray-700">
                            <input type="hidden" name="kartu_diblokir" value="0">
                            <input type="checkbox" name="kartu_diblokir" value="1" @checked(old('kartu_diblokir', $customer->kartu_diblokir)) class="rounded border-gray-300"> Blokir kartu (hilang)
                        </label>
                    </div>
                    <p class="text-xs text-gray-500">PIN diminta saat belanja melewati batas harian. Kartu santri tidak boleh didaftarkan di sini.</p>
                </div>
            @endif

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route('customers.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $baru ? 'Simpan' : 'Perbarui' }}</button>
            </div>
        </form>
    </div>
@endsection
