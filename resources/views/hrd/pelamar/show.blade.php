@extends('layouts.app')

@section('title', $p->nama)

@section('content')
    @php
        use App\Models\Hrd\Kontrak;
        use App\Models\Hrd\Pelamar;
        use App\Models\Hrd\PelamarBerkas;
        use App\Models\Hrd\PelamarNilai;
        use App\Models\Hrd\Penawaran;
        use App\Models\Hrd\Pendidikan;
        use App\Models\Karyawan;
        use App\Support\Akses;
        $ubah = Akses::boleh('hrd-rekrutmen', 'ubah') && ! $p->kode_karyawan;
        $kartu = 'rounded-xl border border-gray-200 bg-white p-5 shadow-sm';
        $tombol = 'rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark';
        $garis = 'rounded-lg border border-gray-300 px-3 py-1.5 text-sm hover:bg-gray-50';
        $angka = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',');
        $rp = fn ($v) => filled($v) ? 'Rp '.number_format((float) $v, 0, ',', '.') : '—';
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route('hrd.lowongan.show', $p->id_lowongan) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; {{ $p->lowongan->posisi }}</a>
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif

        <div class="{{ $kartu }} space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">{{ $p->nama }} @include('hrd.pelamar._tahap', ['tahap' => $p->tahap])</h2>
                    <p class="text-sm text-gray-500">{{ $p->nomor }} · {{ $p->sumber === 'formulir' ? 'melamar lewat formulir' : 'diketik HRD' }} {{ $p->created_at->format('d/m/Y') }}</p>
                </div>
                <div class="flex items-center gap-2">
                    @if ($ubah)<a href="{{ route('hrd.pelamar.edit', $p->id) }}" class="{{ $garis }}">Ubah data</a>@endif
                    @if (! $p->kode_karyawan && Akses::boleh('hrd-rekrutmen', 'hapus'))
                        <form method="POST" action="{{ route('hrd.pelamar.destroy', $p->id) }}" data-confirm="Hapus permanen data, berkas, dan nilai {{ $p->nama }}? Tidak bisa dikembalikan.">@csrf @method('DELETE')<button class="px-2 text-sm text-red-600 hover:underline">Hapus</button></form>
                    @endif
                </div>
            </div>
            @if ($p->kode_karyawan)
                <p class="rounded bg-emerald-50 px-3 py-2 text-sm text-emerald-800">Sudah menjadi karyawan: {{ $p->karyawan?->nama }}.
                    @if (Akses::boleh('hrd-kepegawaian'))<a href="{{ route('hrd.profil.show', $p->kode_karyawan) }}" class="font-medium underline">Buka profilnya</a>@endif</p>
            @endif
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                @foreach (['Jenis kelamin' => Karyawan::JENIS_KELAMIN[$p->jenis_kelamin] ?? null,
                    'Tempat, tanggal lahir' => collect([$p->tempat_lahir, $p->tanggal_lahir ? $p->tanggal_lahir->format('d/m/Y').' ('.$p->tanggal_lahir->age.' tahun)' : null])->filter()->join(', '),
                    'Nomor HP' => $p->no_hp, 'Email' => $p->email,
                    'Pendidikan terakhir' => collect([Pendidikan::JENJANG[$p->jenjang] ?? null, $p->jurusan, $p->institusi, $p->tahun_lulus ? 'lulus '.$p->tahun_lulus : null])->filter()->join(', '),
                    'Alamat' => $p->alamat] as $label => $nilai)
                    <div class="min-w-0"><dt class="text-xs text-gray-500">{{ $label }}</dt><dd class="break-words text-gray-900">{{ $nilai ?: '—' }}</dd></div>
                @endforeach
                @if ($p->pengalaman)<div class="sm:col-span-3"><dt class="text-xs text-gray-500">Pengalaman kerja</dt><dd class="whitespace-pre-line text-gray-900">{{ $p->pengalaman }}</dd></div>@endif
            </dl>
            @if ($h = $p->hapusPada())<p class="text-xs text-gray-500">Data ini terhapus otomatis {{ $h->format('d/m/Y') }} bila tahapnya tidak berubah dan ia tidak menjadi karyawan.</p>@endif
        </div>

        @if ($ubah)
            <form method="POST" action="{{ route('hrd.pelamar.tahap', $p->id) }}" class="{{ $kartu }} flex flex-wrap items-end gap-3" data-confirm="Pindahkan {{ $p->nama }} ke tahap yang dipilih?">
                @csrf
                <label class="text-sm"><span class="mb-1 block font-medium text-gray-700">Pindah ke tahap</span>
                    <select name="tahap" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                        @foreach (Pelamar::TAHAP as $kunci => $label)<option value="{{ $kunci }}" @selected($kunci === $p->tahap)>{{ $label }}</option>@endforeach
                    </select></label>
                <label class="min-w-48 flex-1 text-sm"><span class="mb-1 block font-medium text-gray-700">Catatan</span>
                    <input name="catatan" maxlength="1000" placeholder="boleh kosong" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></label>
                <button class="{{ $tombol }}">Pindahkan</button>
            </form>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="{{ $kartu }} space-y-3">
                <h3 class="font-semibold text-gray-900">Berkas</h3>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse ($p->berkas as $b)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <span class="min-w-0"><a href="{{ route('hrd.pelamar.berkas', [$p->id, $b->id]) }}" target="_blank" rel="noopener" class="text-brand hover:underline">{{ PelamarBerkas::JENIS[$b->jenis] }}</a>
                                <span class="block truncate text-xs text-gray-500">{{ $b->nama_asli }} · {{ \App\Support\Unggahan::ukuran($b->ukuran) }}</span></span>
                            @if ($ubah)<form method="POST" action="{{ route('hrd.pelamar.berkas.hapus', [$p->id, $b->id]) }}" data-confirm="Hapus berkas ini?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Hapus</button></form>@endif
                        </li>
                    @empty
                        <li class="py-2 text-gray-400">{{ $p->kode_karyawan ? 'Berkasnya sudah pindah ke dokumen karyawan.' : 'Belum ada berkas.' }}</li>
                    @endforelse
                </ul>
                @if ($ubah)
                    <form method="POST" action="{{ route('hrd.pelamar.unggah', $p->id) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3" data-no-confirm>
                        @csrf
                        <select name="jenis" aria-label="Jenis berkas" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">@foreach (PelamarBerkas::JENIS as $kunci => $label)<option value="{{ $kunci }}">{{ $label }}</option>@endforeach</select>
                        <input type="file" name="berkas" required accept=".pdf,.jpg,.jpeg,.png,.webp" aria-label="Berkas" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <button class="{{ $garis }}">Unggah</button>
                    </form>
                @endif
            </div>

            <div class="{{ $kartu }} space-y-3">
                <h3 class="font-semibold text-gray-900">Penilaian @if ($rerata['total'] !== null)<span class="text-sm font-normal text-gray-500">rata-rata {{ $angka($rerata['total']) }}</span>@endif</h3>
                @foreach (Pelamar::TAHAP_DINILAI as $t)
                    @if ($p->nilai->where('tahap', $t)->isNotEmpty())
                        <div class="text-sm">
                            <p class="font-medium text-gray-700">{{ Pelamar::TAHAP[$t] }}: {{ $angka($rerata['per'][$t]) }}</p>
                            <ul class="mt-1 space-y-1">
                                @foreach ($p->nilai->where('tahap', $t) as $n)
                                    <li class="text-gray-600">{{ $n->penilai?->nama ?? '—' }}: <b class="text-gray-900">{{ $n->nilai }}</b>, {{ mb_strtolower(PelamarNilai::SARAN[$n->saran]) }}@if ($n->catatan)<span class="block whitespace-pre-line text-xs text-gray-500">{{ $n->catatan }}</span>@endif</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endforeach
                @if ($p->nilai->isEmpty())<p class="text-sm text-gray-400">Belum ada penilaian. Penilai mengisinya di HRD › Rekrutmen › Penilaian Pelamar.</p>@endif
            </div>
        </div>

        @if (in_array($p->tahap, ['wawancara', 'penawaran', 'diterima'], true) || $p->penawaran)
            <div class="{{ $kartu }} space-y-4">
                <h3 class="font-semibold text-gray-900">Penawaran</h3>
                @if ($ubah)
                    <form method="POST" action="{{ route('hrd.pelamar.penawaran', $p->id) }}" class="grid items-end gap-3 text-sm sm:grid-cols-4" data-confirm="Simpan penawaran? Tahap pelamar ikut menyesuaikan jawabannya.">
                        @csrf
                        <label><span class="mb-1 block font-medium text-gray-700">Mulai kerja</span><input type="date" name="mulai_kerja" value="{{ $p->penawaran?->mulai_kerja?->format('Y-m-d') }}" class="w-full rounded-lg border border-gray-300 px-3 py-2"></label>
                        <label><span class="mb-1 block font-medium text-gray-700">Berlaku sampai</span><input type="date" name="berlaku_sampai" value="{{ $p->penawaran?->berlaku_sampai?->format('Y-m-d') }}" class="w-full rounded-lg border border-gray-300 px-3 py-2"></label>
                        <label><span class="mb-1 block font-medium text-gray-700">Jawaban</span><select name="jawaban" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2">@foreach (Penawaran::JAWABAN as $kunci => $label)<option value="{{ $kunci }}" @selected($p->penawaran?->jawaban === $kunci)>{{ $label }}</option>@endforeach</select></label>
                        <button class="{{ $tombol }}">Simpan penawaran</button>
                    </form>
                @elseif ($p->penawaran)
                    <p class="text-sm text-gray-600">{{ Penawaran::JAWABAN[$p->penawaran->jawaban] }}@if ($p->penawaran->mulai_kerja), mulai kerja {{ $p->penawaran->mulai_kerja->format('d/m/Y') }}@endif</p>
                @endif

                <div class="border-t border-gray-100 pt-4 text-sm">
                    <p class="mb-2 font-medium text-gray-700">Gaji yang ditawarkan</p>
                    @if (! $terbuka)
                        <p class="text-gray-500">Angkanya tersimpan di brankas gaji dan hanya tampil saat brankas terbuka. @if (Akses::boleh('hrd-gaji'))<a href="{{ route('hrd.brankas.index') }}" class="text-brand hover:underline">Buka brankas</a>@endif</p>
                    @elseif ($ubah)
                        <form method="POST" action="{{ route('hrd.pelamar.gaji', $p->id) }}" class="grid items-end gap-3 sm:grid-cols-4" data-no-confirm>
                            @csrf
                            <div><span class="mb-1 block text-gray-700">Gaji pokok</span><x-input-rupiah name="gaji_pokok" class="border px-3 py-2" :value="$gaji['gaji_pokok'] ?? null" placeholder="0" /></div>
                            <div><span class="mb-1 block text-gray-700">Tunjangan</span><x-input-rupiah name="tunjangan" class="border px-3 py-2" :value="$gaji['tunjangan'] ?? null" placeholder="0" /></div>
                            <label><span class="mb-1 block text-gray-700">Rincian</span><input name="catatan_gaji" maxlength="1000" value="{{ $gaji['catatan_gaji'] ?? '' }}" placeholder="mis. termasuk makan" class="w-full rounded-lg border border-gray-300 px-3 py-2"></label>
                            <button class="{{ $garis }} py-2">Simpan gaji</button>
                        </form>
                    @else
                        <p class="text-gray-600">Gaji pokok {{ $rp($gaji['gaji_pokok'] ?? null) }}, tunjangan {{ $rp($gaji['tunjangan'] ?? null) }}. {{ $gaji['catatan_gaji'] ?? '' }}</p>
                    @endif
                </div>
            </div>
        @endif

        @if ($ubah && $p->tahap === 'diterima')
            @if (Akses::boleh('karyawan', 'buat'))
                <form method="POST" action="{{ route('hrd.pelamar.karyawan', $p->id) }}" class="{{ $kartu }} space-y-4" data-confirm="Jadikan {{ $p->nama }} karyawan? Biodata, pendidikan, dan berkasnya ikut pindah.">
                    @csrf
                    <div><h3 class="font-semibold text-gray-900">Jadikan karyawan</h3>
                        <p class="text-sm text-gray-600">Biodata, pendidikan, dan berkas ikut pindah dari lamaran. Gajinya diisi HRD sesudahnya di HRD › Payroll › Gaji Karyawan.</p></div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-field name="kode" label="Kode Karyawan" required />
                        <x-field name="tanggal_masuk" label="Tanggal Masuk" type="date" :value="$p->penawaran?->mulai_kerja?->format('Y-m-d')" required />
                        <x-field name="status_kepegawaian" label="Status Kepegawaian" :options="Karyawan::STATUS_KEPEGAWAIAN" required />
                        <x-field name="kode_bagian" label="Bagian" :value="$p->lowongan->kode_bagian" :options="$bagianOptions" />
                        <x-field name="kode_unit" label="Unit" :value="$p->lowongan->kode_unit" :options="$unitOptions" />
                        <x-field name="id_jabatan" label="Jabatan" :value="$p->lowongan->id_jabatan" :options="$jabatanOptions" />
                        <x-field name="kontrak_nomor" label="Nomor Kontrak" hint="Kosongkan bila kontraknya belum ada." />
                        <x-field name="kontrak_jenis" label="Jenis Kontrak" :options="['' => '— tanpa kontrak —'] + Kontrak::JENIS" />
                        <x-field name="kontrak_selesai" label="Kontrak Selesai" type="date" />
                    </div>
                    <div class="flex justify-end"><button class="{{ $tombol }}">Jadikan karyawan</button></div>
                </form>
            @else
                <p class="{{ $kartu }} text-sm text-gray-600">Untuk menjadikannya karyawan dibutuhkan hak menambah di modul Karyawan.</p>
            @endif
        @endif

        <details class="{{ $kartu }}">
            <summary class="cursor-pointer font-semibold text-gray-900">Riwayat</summary>
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($p->riwayat as $r)
                    <li class="text-gray-600"><span class="text-gray-400">{{ $r->dibuat_pada->format('d/m/Y H:i') }}</span> · <b class="text-gray-900">{{ Pelamar::TAHAP[$r->tahap] }}</b>{{ $r->catatan ? ' · '.$r->catatan : '' }} · {{ $r->pengguna?->nama ?? 'Pelamar' }}</li>
                @endforeach
            </ul>
        </details>
    </div>
@endsection
