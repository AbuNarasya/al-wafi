@extends('layouts.app')

@section('title', 'Profil '.$k->nama)

@section('content')
    @php
        use App\Http\Controllers\Hrd\ProfilKaryawanController as P;
        use App\Models\Hrd\Dokumen;
        use App\Models\Hrd\Jabatan;
        use App\Models\Hrd\KaryawanKeluar;
        use App\Models\Hrd\Keluarga;
        use App\Models\Hrd\Kontrak;
        use App\Models\Hrd\Pendidikan;
        use App\Support\Akses;

        $boleh = fn ($aksi) => Akses::boleh('hrd-kepegawaian', $aksi);
        $tgl = fn ($t) => $t?->format('d/m/Y') ?? '—';
        $belum = ['' => '— belum diisi —'];
        $masa = fn ($r, $akhir) => $tgl($r->mulai).' – '.($r->selesai ? $tgl($r->selesai) : $akhir);
        // Tiap bagian daftar → judul kolom & isi barisnya, supaya tabelnya satu saja di bawah.
        $kolom = [
            'keluarga' => ['Hubungan', 'Nama', 'Tanggal lahir', 'Santri di sini', 'Keterangan'],
            'pendidikan' => ['Jenjang', 'Sekolah / kampus', 'Jurusan', 'Lulus', 'Diakui mulai'],
            'jabatan' => ['Jabatan', 'Jenis', 'Masa', 'No. SK', 'Status'],
            'kontrak' => ['Nomor', 'Jenis', 'Masa', 'Sisa', 'Keterangan'],
            'dokumen' => ['Jenis', 'Keterangan', 'Nama berkas', 'Ukuran', 'Diunggah'],
        ][$tab] ?? [];
        $isi = fn ($r) => match ($tab) {
            'keluarga' => [Keluarga::HUBUNGAN[$r->hubungan], $r->nama, $tgl($r->tanggal_lahir), $r->santri ? $r->santri->nama : '—', $r->keterangan ?: '—'],
            'pendidikan' => [Pendidikan::JENJANG[$r->jenjang], $r->institusi, $r->jurusan ?: '—', $r->tahun_lulus ?: '—', $r->diakui_mulai ? $tgl($r->diakui_mulai) : 'Tidak diakui'],
            'jabatan' => [$r->jabatan->nama, Jabatan::JENIS[$r->jabatan->jenis], $masa($r, 'sekarang'), $r->no_sk ?: '—',
                $r->mulai->isFuture() ? 'Belum mulai' : ($r->selesai && $r->selesai->lt(today()) ? 'Selesai' : 'Berlaku')],
            'kontrak' => [$r->nomor, Kontrak::JENIS[$r->jenis], $masa($r, 'tanpa batas'),
                $r->sisaHari() === null ? '—' : ($r->sisaHari() < 0 ? 'Sudah berakhir' : $r->sisaHari().' hari'), $r->keterangan ?: '—'],
            'dokumen' => [Dokumen::JENIS[$r->jenis], $r->keterangan ?: '—', $r->nama_asli, \App\Support\Unggahan::ukuran($r->ukuran), $tgl($r->created_at)],
        };
        $aksiForm = $ubah ? route('hrd.profil.update', [$k->kode, $tab, $ubah->id]) : ($kolom ? route('hrd.profil.store', [$k->kode, $tab]) : null);
        $kartu = 'rounded-xl border border-gray-200 bg-white p-5 shadow-sm';
        $tombol = 'rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark';
        $inputBerkas = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route($k->ruteDaftar()) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; {{ $k->status === 'aktif' ? 'Karyawan Aktif' : 'Karyawan Nonaktif' }}</a>

        <div class="{{ $kartu }} flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-gray-900">{{ $k->nama }} <span class="text-sm font-normal text-gray-500">· {{ $k->kode }}</span></h2>
                <p class="mt-1 text-sm text-gray-600">
                    {{ $k->jabatan ?: 'Tanpa jabatan' }} · {{ $k->bagian?->nama_bagian ?? 'tanpa bagian' }} · {{ $k->unitBisnis?->nama_unit ?? 'tanpa unit' }}
                    · {{ \App\Models\Karyawan::STATUS_KEPEGAWAIAN[$k->status_kepegawaian] ?? 'status kepegawaian belum diisi' }}
                    · masuk {{ $tgl($k->tanggal_masuk) }}
                    @if ($k->tanggal_keluar) · keluar {{ $tgl($k->tanggal_keluar) }} @endif
                </p>
            </div>
            <div class="flex items-center gap-3 text-sm">
                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $k->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($k->status) }}</span>
                @if (Akses::boleh('karyawan', 'ubah'))<a href="{{ route('karyawan.edit', $k->kode) }}" class="text-brand hover:underline">Ubah data dasar</a>@endif
            </div>
        </div>

        <nav class="flex gap-1 overflow-x-auto border-b border-gray-200 text-sm">
            @foreach (P::TAB as $kunci => $label)
                <a href="{{ route('hrd.profil.show', [$k->kode, 'tab' => $kunci]) }}"
                   class="whitespace-nowrap border-b-2 px-3 py-2 {{ $tab === $kunci ? 'border-brand font-semibold text-brand' : 'border-transparent text-gray-500 hover:text-gray-700' }}">{{ $label }}</a>
            @endforeach
        </nav>

        @if ($tab === 'biodata')
            <form method="POST" action="{{ route('hrd.profil.biodata', $k->kode) }}" class="{{ $kartu }} space-y-4">
                @csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="tempat_lahir" label="Tempat Lahir" :value="$biodata->tempat_lahir" />
                    <x-field name="tanggal_lahir" label="Tanggal Lahir" type="date" :value="$biodata->tanggal_lahir?->format('Y-m-d')" />
                    <x-field name="no_hp" label="Nomor HP" :value="$biodata->no_hp" />
                </div>
                <x-field name="alamat" label="Alamat" :value="$biodata->alamat" textarea />
                <h3 class="border-t border-gray-100 pt-4 font-semibold text-gray-900">Kontak darurat</h3>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-field name="darurat_nama" label="Nama" :value="$biodata->darurat_nama" />
                    <x-field name="darurat_hubungan" label="Hubungan" :value="$biodata->darurat_hubungan" placeholder="mis. Istri" />
                    <x-field name="darurat_hp" label="Nomor HP" :value="$biodata->darurat_hp" />
                </div>
                <p class="text-xs text-gray-500">NIK KTP, NPWP, dan rekening ada di <b>Ubah data dasar</b>, dan hanya tampil saat brankas gaji terbuka.</p>
                @if ($boleh('ubah'))<div class="flex justify-end"><button class="{{ $tombol }}">Simpan</button></div>@endif
            </form>
        @endif

        @if ($kolom)
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr>@foreach ($kolom as $judul)<th class="px-4 py-3">{{ $judul }}</th>@endforeach<th class="px-4 py-3 text-right">Aksi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rows as $r)
                            <tr class="{{ $ubah?->id === $r->id ? 'bg-amber-50' : 'hover:bg-gray-50' }}">
                                @foreach ($isi($r) as $i => $v)<td class="px-4 py-3 {{ $i === 0 ? 'font-medium text-gray-900' : 'text-gray-600' }}">{{ $v }}</td>@endforeach
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-2 whitespace-nowrap">
                                        @php $idBerkas = $tab === 'dokumen' ? $r->id : ($tab === 'kontrak' ? $r->id_dokumen : null); @endphp
                                        @if ($idBerkas)<a href="{{ route('hrd.dokumen.berkas', $idBerkas) }}" target="_blank" rel="noopener" class="text-brand hover:underline">Buka berkas</a>@endif
                                        @if ($tab !== 'dokumen' && $boleh('ubah'))<a href="{{ route('hrd.profil.show', [$k->kode, 'tab' => $tab, 'ubah' => $r->id]) }}#isian" class="text-brand hover:underline">Ubah</a>@endif
                                        @if ($boleh('hapus'))
                                            <form method="POST" action="{{ route('hrd.profil.destroy', [$k->kode, $tab, $r->id]) }}" data-confirm="Hapus {{ mb_strtolower(P::TAB[$tab]) }} ini? Data yang dihapus tidak bisa dikembalikan.">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($kolom) + 1 }}" class="px-4 py-8 text-center text-gray-400">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($boleh($ubah ? 'ubah' : 'buat'))
                <form id="isian" method="POST" action="{{ $aksiForm }}" enctype="multipart/form-data" class="{{ $kartu }} space-y-4">
                    @csrf @if ($ubah) @method('PUT') @endif
                    <h3 class="font-semibold text-gray-900">{{ $ubah ? 'Ubah' : 'Tambah' }} {{ mb_strtolower(P::TAB[$tab]) }}</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @if ($tab === 'keluarga')
                            <x-field name="hubungan" label="Hubungan" :value="$ubah?->hubungan" :options="Keluarga::HUBUNGAN" required />
                            <x-field name="nama" label="Nama" :value="$ubah?->nama" required />
                            <x-field name="jenis_kelamin" label="Jenis Kelamin" :value="$ubah?->jenis_kelamin" :options="$belum + \App\Models\Karyawan::JENIS_KELAMIN" />
                            <x-field name="tanggal_lahir" label="Tanggal Lahir" type="date" :value="$ubah?->tanggal_lahir?->format('Y-m-d')" />
                            {{-- Santri dipilih → isian Nama langsung sama dengan nama santrinya. --}}
                            <div x-data="{ namaSantri: @js($santriNama) }" @pilih="if (namaSantri[$event.detail]) $root.closest('form').elements.nama.value = namaSantri[$event.detail]">
                                <x-field name="id_santri" label="Santri di Sini" :value="$ubah?->id_santri" :options="$santriOptions"
                                         hint="Khusus anak yang bersekolah di sini. Isian Nama terisi sendiri. Dipakai untuk memotong tagihannya lewat gaji." />
                            </div>
                        @elseif ($tab === 'pendidikan')
                            <x-field name="jenjang" label="Jenjang" :value="$ubah?->jenjang" :options="Pendidikan::JENJANG" required />
                            <x-field name="institusi" label="Sekolah / Kampus" :value="$ubah?->institusi" required />
                            <x-field name="jurusan" label="Jurusan" :value="$ubah?->jurusan" />
                            <x-field name="tahun_lulus" label="Tahun Lulus" :value="$ubah?->tahun_lulus" />
                            <x-field name="diakui_mulai" label="Diakui Mulai" type="date" :value="$ubah?->diakui_mulai?->format('Y-m-d')"
                                     hint="Dasar tunjangan pendidikan sejak tanggal ini. Kosongkan bila ijazahnya tidak diakui." />
                        @elseif ($tab === 'jabatan')
                            <x-field name="id_jabatan" label="Jabatan" :value="$ubah?->id_jabatan" :options="$jabatanOptions" required hint="Daftarnya diatur di HRD › Pengaturan › Jabatan." />
                            <x-field name="no_sk" label="No. SK" :value="$ubah?->no_sk" />
                        @elseif ($tab === 'kontrak')
                            <x-field name="nomor" label="Nomor Kontrak" :value="$ubah?->nomor" required />
                            <x-field name="jenis" label="Jenis" :value="$ubah?->jenis" :options="Kontrak::JENIS" required />
                        @elseif ($tab === 'dokumen')
                            <x-field name="jenis" label="Jenis" :options="Dokumen::JENIS" required />
                        @endif
                        @if (in_array($tab, ['jabatan', 'kontrak'], true))
                            <x-field name="mulai" label="Mulai" type="date" :value="$ubah?->mulai?->format('Y-m-d')" required />
                            <x-field name="selesai" label="Selesai" type="date" :value="$ubah?->selesai?->format('Y-m-d')"
                                     :hint="$tab === 'jabatan' ? 'Kosongkan selama masih dipangku.' : 'Wajib, kecuali pegawai tetap.'" />
                        @endif
                        @if (in_array($tab, ['kontrak', 'dokumen'], true))
                            <div>
                                <label for="berkas" class="mb-1 block text-sm font-medium text-gray-700">Berkas @if ($tab === 'dokumen')<span class="text-red-500">*</span>@endif</label>
                                <input id="berkas" type="file" name="berkas" accept=".pdf,.jpg,.jpeg,.png,.webp" class="{{ $inputBerkas }}">
                                <p class="mt-1 text-xs text-gray-400">PDF atau gambar, maksimal {{ \App\Support\Unggahan::maksLabel() }}.{{ $ubah?->id_dokumen ? ' Berkas baru menggantikan yang lama.' : '' }}</p>
                                @error('berkas')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                            </div>
                        @endif
                    </div>
                    @if ($tab === 'dokumen')
                        <x-field name="keterangan" label="Keterangan" placeholder="mis. Ijazah S1" />
                    @else
                        <x-field name="keterangan" label="Keterangan" :value="$ubah?->keterangan" textarea />
                    @endif
                    <div class="flex items-center justify-end gap-2">
                        @if ($ubah)<a href="{{ route('hrd.profil.show', [$k->kode, 'tab' => $tab]) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batal</a>@endif
                        <button class="{{ $tombol }}">{{ $ubah ? 'Perbarui' : 'Simpan' }}</button>
                    </div>
                </form>
            @endif
        @endif

        @if ($tab === 'keluar')
            <div class="{{ $kartu }}">
                <h3 class="font-semibold text-gray-900">Yang perlu diselesaikan</h3>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-700">
                    <li>{{ $pinjaman ? "Masih ada {$pinjaman} pinjaman berjalan. Putuskan pelunasannya sebelum gaji terakhir." : 'Tidak ada pinjaman berjalan.' }}</li>
                    <li>{{ $akunAktif ? "Akun login \"{$akunAktif}\" masih aktif. Minta admin menonaktifkannya." : 'Tidak ada akun login yang aktif.' }}</li>
                    <li>{{ $jabatanBerlaku->isEmpty() ? 'Tidak ada jabatan yang masih berlaku.' : 'Jabatan masih berlaku: '.$jabatanBerlaku->pluck('jabatan.nama')->implode(', ').'. Isi tanggal selesainya di tab Jabatan.' }}</li>
                </ul>
            </div>
            <form method="POST" action="{{ route('hrd.profil.keluar', $k->kode) }}" class="{{ $kartu }} space-y-4"
                  data-confirm="Simpan catatan keluar {{ $k->nama }}? Bila tanggalnya hari ini atau sudah lewat, karyawan langsung dinonaktifkan.">
                @csrf
                <h3 class="font-semibold text-gray-900">{{ $keluar ? 'Ubah catatan keluar' : 'Catat karyawan keluar' }}</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="tanggal_keluar" label="Tanggal Keluar" type="date" :value="$k->tanggal_keluar?->format('Y-m-d')" required hint="Hari kerja terakhir." />
                    <x-field name="alasan" label="Alasan" :value="$keluar?->alasan" :options="KaryawanKeluar::ALASAN" required />
                </div>
                <x-field name="catatan" label="Catatan" :value="$keluar?->catatan" textarea />
                <div class="space-y-2 text-sm text-gray-700">
                    @foreach (KaryawanKeluar::PERIKSA as $kunci => $label)
                        <label class="flex items-center gap-2"><input type="checkbox" name="periksa[{{ $kunci }}]" value="1" @checked($errors->any() ? old("periksa.$kunci") : ($keluar?->periksa[$kunci] ?? false))> {{ $label }}</label>
                    @endforeach
                </div>
                @if ($boleh('ubah'))
                    <div class="flex items-center justify-end gap-2">
                        @if ($keluar || $k->tanggal_keluar)<button type="submit" form="batal-keluar" class="rounded-lg border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Batalkan, aktifkan kembali</button>@endif
                        <button class="{{ $tombol }}">Simpan</button>
                    </div>
                @endif
            </form>
            <form id="batal-keluar" method="POST" action="{{ route('hrd.profil.keluar.batal', $k->kode) }}" data-confirm="Batalkan catatan keluar {{ $k->nama }} dan aktifkan kembali?">@csrf @method('DELETE')</form>
        @endif
    </div>
@endsection
