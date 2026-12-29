@extends('layouts.app')

@section('title', $baru ? 'Tambah Karyawan' : 'Ubah ' . $row->kode)

@section('content')
    @php
        $tgl = fn ($t) => $t ? $t->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '—';
        $kolomRahasia = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-brand focus:ring-brand';
    @endphp
    <div class="mx-auto {{ $hrd ? 'max-w-3xl' : 'max-w-lg' }} space-y-4">
        <a href="{{ route($row->ruteDaftar()) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
        @if ($hrd && ! $baru && \App\Support\Akses::boleh('hrd-kepegawaian', 'lihat'))
            <a href="{{ route('hrd.profil.show', $row->kode) }}" class="ml-4 inline-block text-sm font-medium text-brand hover:underline">Buka profil lengkap</a>
        @endif

        @if ($errors->has('rahasia'))
            <div class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first('rahasia') }}</div>
        @endif

        <form method="POST" action="{{ $baru ? route('karyawan.store') : route('karyawan.update', $row->kode) }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @unless ($baru) @method('PUT') @endunless

            @if ($hrd)<h3 class="font-semibold text-gray-900">Data dasar</h3>@endif
            <div class="grid gap-4 {{ $hrd ? 'sm:grid-cols-2' : '' }}">
                @if ($baru)
                    <x-field name="kode" label="Kode / NIK" :value="$row->kode" required placeholder="mis. K001" />
                @else
                    <div><label class="mb-1 block text-sm font-medium text-gray-700">Kode / NIK</label>
                    <div class="rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-600">{{ $row->kode }}</div></div>
                @endif

                <x-field name="nama" label="Nama" :value="$row->nama" required />
                <x-field name="jabatan" label="Jabatan" :value="$row->jabatan" :hint="$hrd ? 'Tampil di slip & daftar. Rangkap jabatan dan masa berlakunya diisi di Profil.' : null" />
                <x-field name="kode_bagian" label="Bagian" :value="$row->kode_bagian" :options="$bagianOptions"
                         hint="Menentukan bagian yang memikul beban gaji saat cicilan pinjaman dipotong dari gaji." />
                <x-field name="id_pengguna" label="Akun Login" :value="$row->id_pengguna" :options="$penggunaOptions"
                         hint="Opsional — tidak semua karyawan punya akun aplikasi." />
                <x-field name="status" label="Status" :value="$row->status ?? 'aktif'" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" required />
            </div>
            <x-field name="keterangan" label="Keterangan" :value="$row->keterangan" textarea />

            @if ($hrd)
                <h3 class="border-t border-gray-100 pt-4 font-semibold text-gray-900">Kepegawaian</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="tanggal_masuk" label="Tanggal Masuk" type="date" :value="$row->tanggal_masuk?->format('Y-m-d')" />
                    <x-field name="tanggal_keluar" label="Tanggal Keluar" type="date" :value="$row->tanggal_keluar?->format('Y-m-d')" hint="Diisi saat pegawai berhenti." />
                    <x-field name="status_kepegawaian" label="Status Kepegawaian" :value="$row->status_kepegawaian"
                             :options="['' => '— belum diisi —'] + \App\Models\Karyawan::STATUS_KEPEGAWAIAN" />
                    <x-field name="golongan" label="Golongan" :value="$row->golongan" placeholder="mis. III/a" />
                    <x-field name="kode_unit" label="Unit Bisnis" :value="$row->kode_unit" :options="$unitOptions" />
                    <x-field name="jenis_kelamin" label="Jenis Kelamin" :value="$row->jenis_kelamin"
                             :options="['' => '— belum diisi —'] + \App\Models\Karyawan::JENIS_KELAMIN" />
                    <x-field name="status_ptkp" label="Status PTKP" :value="$row->status_ptkp"
                             :options="['' => '— belum diisi —'] + array_combine(\App\Models\Karyawan::STATUS_PTKP, \App\Models\Karyawan::STATUS_PTKP)"
                             hint="Untuk PPh 21. TK = tidak kawin, K = kawin; angka = jumlah tanggungan." />
                    <div></div>
                    <x-field name="no_bpjs_kesehatan" label="No. BPJS Kesehatan" :value="$row->no_bpjs_kesehatan" inputmode="numeric" />
                    <x-field name="no_bpjs_ketenagakerjaan" label="No. BPJS Ketenagakerjaan" :value="$row->no_bpjs_ketenagakerjaan" inputmode="numeric" />
                </div>

                <h3 class="flex items-center gap-2 border-t border-gray-100 pt-4 font-semibold text-gray-900">
                    NIK KTP, NPWP &amp; Rekening Gaji
                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">rahasia · brankas</span>
                </h3>
                @if ($terbuka)
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (\App\Models\Hrd\KaryawanRahasia::KOLOM as $kolom => $label)
                            <label class="block text-sm font-medium text-gray-700">{{ $label }}
                                <input type="text" name="rahasia[{{ $kolom }}]" value="{{ $nilaiRahasia[$kolom] ?? '' }}" autocomplete="off"
                                       @if (in_array($kolom, ['nik_ktp', 'npwp', 'no_rekening'])) inputmode="numeric" data-bukan-rupiah @endif
                                       class="{{ $kolomRahasia }} @error('rahasia.'.$kolom) border-red-400 @enderror">
                                @error('rahasia.'.$kolom)<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                            </label>
                        @endforeach
                    </div>
                    <p class="text-xs text-gray-500">Tersimpan terenkripsi kunci brankas. Riwayat hanya mencatat bahwa isian ini diubah, tanpa nilainya.</p>
                    @unless ($baru)
                        @php $stEmail = \App\Services\Hrd\EmailSlip::status($row->rahasia, $nilaiRahasia['email'] ?? null); @endphp
                        <div class="flex flex-wrap items-center gap-2 rounded-lg bg-gray-50 px-3 py-2 text-sm">
                            <span class="text-gray-600">Email slip gaji:</span>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $stEmail === 'terverifikasi' ? 'bg-green-100 text-green-800' : ($stEmail === 'menunggu' ? 'bg-amber-100 text-amber-800' : 'bg-gray-200 text-gray-700') }}">{{ \App\Services\Hrd\EmailSlip::STATUS[$stEmail] }}</span>
                            @if ($stEmail === 'terverifikasi' && $row->rahasia?->email_terverifikasi_pada)
                                <span class="text-xs text-gray-500">sejak {{ $row->rahasia->email_terverifikasi_pada->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</span>
                            @endif
                            @if ($stEmail !== 'kosong' && $row->status === 'aktif')
                                <button type="submit" form="form-verifikasi-email" class="ml-auto rounded border border-gray-300 bg-white px-2 py-1 text-xs hover:bg-gray-100">
                                    {{ $stEmail === 'terverifikasi' ? 'Kirim ulang tautan (ganti sandi PDF)' : 'Kirim tautan verifikasi' }}
                                </button>
                            @endif
                        </div>
                        <p class="text-xs text-gray-500">Simpan dulu perubahan email sebelum mengirim tautan. Mengganti email membatalkan verifikasi lama.</p>
                    @endunless
                @else
                    <div class="rounded-lg bg-gray-50 px-3 py-3 text-sm text-gray-600">
                        Tersimpan terenkripsi di brankas gaji — tampil dan bisa diubah hanya saat brankas Anda terbuka.
                        @if ($pemegang && $pemegang->status === 'aktif')
                            <a href="{{ route('hrd.brankas.index', ['kembali' => '/'.request()->path()]) }}" class="font-medium text-brand underline">Buka brankas</a>
                        @endif
                    </div>
                @endif
            @endif

            <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                <a href="{{ route($row->ruteDaftar()) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">{{ $baru ? 'Simpan' : 'Perbarui' }}</button>
            </div>
        </form>
        @if ($hrd && $terbuka && ! $baru)
            <form id="form-verifikasi-email" method="POST" action="{{ route('hrd.slip_email.kirim_verifikasi', $row->kode) }}"
                  data-confirm="Kirim tautan verifikasi email slip gaji ke {{ $row->nama }}? Tautan lama yang belum dipakai menjadi tidak berlaku.">
                @csrf
            </form>
        @endif

        @if ($hrd && ! $baru)
            <details class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <summary class="cursor-pointer font-semibold text-gray-900">Riwayat perubahan ({{ $riwayat->count() }}{{ $riwayat->count() >= 50 ? '+' : '' }})</summary>
                @if ($riwayat->isEmpty())
                    <p class="mt-3 text-sm text-gray-400">Belum ada perubahan tercatat.</p>
                @else
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100 text-sm">
                            <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <tr><th class="px-2 py-2">Waktu</th><th class="px-2 py-2">Oleh</th><th class="px-2 py-2">Isian</th><th class="px-2 py-2">Sebelum</th><th class="px-2 py-2">Sesudah</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                @foreach ($riwayat as $r)
                                    <tr>
                                        <td class="whitespace-nowrap px-2 py-2 text-gray-500">{{ $tgl($r->dibuat_pada) }}</td>
                                        <td class="px-2 py-2">{{ $r->pengguna?->nama ?? '—' }} @if ($r->sumber === 'impor')<span class="text-xs text-gray-400">(impor)</span>@endif</td>
                                        <td class="px-2 py-2 font-medium">{{ \App\Services\Hrd\DataKaryawan::label($r->kolom) }}</td>
                                        @if ($r->rahasia)
                                            <td colspan="2" class="px-2 py-2 italic text-gray-400">diubah (nilai rahasia tidak dicatat){{ $r->nilai_baru ? ' — '.$r->nilai_baru : '' }}</td>
                                        @elseif ($r->kolom === '*')
                                            <td colspan="2" class="px-2 py-2 text-gray-400">—</td>
                                        @else
                                            <td class="px-2 py-2 text-gray-500">{{ \App\Services\Hrd\DataKaryawan::tampil($r->kolom, $r->nilai_lama) }}</td>
                                            <td class="px-2 py-2">{{ \App\Services\Hrd\DataKaryawan::tampil($r->kolom, $r->nilai_baru) }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </details>
        @endif
    </div>
@endsection
