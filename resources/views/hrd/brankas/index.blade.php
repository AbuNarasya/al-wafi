@extends('layouts.app')

@section('title', 'Brankas Gaji')

@section('content')
@php
    $user = auth()->user();
    $tgl = fn ($t) => $t ? $t->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '—';
    $kolomSandi = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';
@endphp
<div class="mx-auto max-w-4xl space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-xl font-semibold text-gray-900">Brankas Gaji</h2>
            <p class="mt-1 text-sm text-gray-600">
                Data gaji per orang, nomor rekening, dan NPWP tersimpan <b>terenkripsi</b>. Hanya pemegang kunci yang
                membuka brankas dengan <b>sandi brankas</b> (terpisah dari sandi login) yang bisa membacanya —
                administrator dan tim IT tidak, kecuali mendapat izin pemeliharaan berwaktu dari anggota HRD.
            </p>
        </div>
        @if ($ada)
            @if ($terbuka)
                <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Terbuka</span>
            @else
                <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">Terkunci</span>
            @endif
        @endif
    </div>

    @if ($errors->any())
        <div class="rounded border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800">
            @foreach ($errors->all() as $e)
                <div>{{ $e }}</div>
            @endforeach
        </div>
    @endif

    @if (! $ada)
        {{-- ── Belum disiapkan ── --}}
        @if ($hakEksplisit)
            <form method="POST" action="{{ route('hrd.brankas.siapkan') }}" data-confirm="Siapkan brankas sekarang? Kode cadangan akan tampil SATU KALI di layar berikutnya — siapkan printer atau kertas." class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                @csrf
                <h3 class="font-semibold text-gray-900">Siapkan brankas (sekali saja)</h3>
                <p class="text-sm text-gray-600">
                    Anda akan menjadi anggota pertama. Sistem juga membuat <b>kode cadangan</b> yang ditampilkan
                    <b>satu kali</b> — cetak dan simpan dalam amplop tersegel. Bila semua sandi brankas hilang dan kode
                    cadangan juga hilang, data gaji <b>tidak bisa dipulihkan siapa pun</b>.
                </p>
                <label class="block text-sm font-medium text-gray-700">Sandi brankas Anda (min. {{ $sandiMin }} karakter)
                    <input type="password" name="sandi" required minlength="{{ $sandiMin }}" autocomplete="new-password" class="{{ $kolomSandi }}">
                </label>
                <label class="block text-sm font-medium text-gray-700">Ulangi sandi brankas
                    <input type="password" name="sandi_confirmation" required autocomplete="new-password" class="{{ $kolomSandi }}">
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="paham" value="1" class="mt-1 rounded border-gray-300">
                    Saya siap mencetak/menyalin kode cadangan sekarang dan menyimpannya di amplop tersegel.
                </label>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Siapkan brankas</button>
            </form>
        @else
            <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 shadow-sm">
                Brankas belum disiapkan. Penyiapan dilakukan oleh pengguna HRD yang diberi hak <b>Brankas &amp; Data Gaji</b>.
            </div>
        @endif
    @else
        {{-- ── Pegangan saya ── --}}
        @if (! $pegangan)
            @if ($hakEksplisit)
                <form method="POST" action="{{ route('hrd.brankas.daftar') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    @csrf
                    <h3 class="font-semibold text-gray-900">Daftar sebagai anggota HRD</h3>
                    <p class="text-sm text-gray-600">Setel sandi brankas Anda sendiri. Brankas bisa Anda buka setelah salah satu anggota HRD menyetujui.</p>
                    <label class="block text-sm font-medium text-gray-700">Sandi brankas (min. {{ $sandiMin }} karakter)
                        <input type="password" name="sandi" required minlength="{{ $sandiMin }}" autocomplete="new-password" class="{{ $kolomSandi }}">
                    </label>
                    <label class="block text-sm font-medium text-gray-700">Ulangi sandi brankas
                        <input type="password" name="sandi_confirmation" required autocomplete="new-password" class="{{ $kolomSandi }}">
                    </label>
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Kirim pendaftaran</button>
                </form>
            @elseif ($user->is_admin)
                <form method="POST" action="{{ route('hrd.brankas.pemeliharaan') }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    @csrf
                    <h3 class="font-semibold text-gray-900">Ajukan izin pemeliharaan (tim IT)</h3>
                    <p class="text-sm text-gray-600">
                        Tanpa izin, administrator hanya melihat struktur — isi data gaji tetap terenkripsi. Izin berlaku sejak
                        disetujui anggota HRD, paling lama {{ $jamMaks }} jam, lalu berakhir sendiri. Semua tercatat di log.
                    </p>
                    <label class="block text-sm font-medium text-gray-700">Alasan / pekerjaan yang akan dilakukan
                        <textarea name="alasan" rows="2" required minlength="10" maxlength="500" class="{{ $kolomSandi }}">{{ old('alasan') }}</textarea>
                    </label>
                    <label class="block text-sm font-medium text-gray-700">Lama izin
                        <select name="lama_jam" class="{{ $kolomSandi }}">
                            @for ($j = 1; $j <= $jamMaks; $j++)
                                <option value="{{ $j }}" @selected((int) old('lama_jam', 2) === $j)>{{ $j }} jam</option>
                            @endfor
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-gray-700">Sandi brankas untuk izin ini (min. {{ $sandiMin }} karakter)
                        <input type="password" name="sandi" required minlength="{{ $sandiMin }}" autocomplete="new-password" class="{{ $kolomSandi }}">
                    </label>
                    <label class="block text-sm font-medium text-gray-700">Ulangi sandi
                        <input type="password" name="sandi_confirmation" required autocomplete="new-password" class="{{ $kolomSandi }}">
                    </label>
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Ajukan izin</button>
                </form>
            @endif
        @elseif ($pegangan->status === 'menunggu')
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                @if ($pegangan->jenis === 'pemeliharaan')
                    Permintaan izin pemeliharaan Anda ({{ $pegangan->lama_jam }} jam) menunggu persetujuan anggota HRD.
                @else
                    Pendaftaran Anda sebagai anggota menunggu persetujuan anggota HRD.
                @endif
                Diajukan {{ $tgl($pegangan->created_at) }}.
            </div>
        @elseif (! $terbuka)
            <form method="POST" action="{{ route('hrd.brankas.buka') }}" data-no-confirm class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                @csrf
                <h3 class="font-semibold text-gray-900">Buka brankas</h3>
                @if ($pegangan->jenis === 'pemeliharaan')
                    <p class="text-sm text-amber-700">Izin pemeliharaan berlaku sampai {{ $tgl($pegangan->berlaku_sampai) }}.</p>
                @endif
                <label class="block text-sm font-medium text-gray-700">Sandi brankas
                    <input type="password" name="sandi" required autocomplete="current-password" autofocus class="{{ $kolomSandi }}">
                </label>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Buka</button>
            </form>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                <div>
                    Brankas terbuka untuk sesi ini. Terkunci otomatis setelah {{ $menitDiam }} menit tidak dipakai atau saat Anda keluar.
                    @if ($pegangan->jenis === 'pemeliharaan')
                        <br>Izin pemeliharaan berakhir {{ $tgl($pegangan->berlaku_sampai) }}.
                    @endif
                </div>
                <form method="POST" action="{{ route('hrd.brankas.kunci') }}" data-no-confirm>
                    @csrf
                    <button class="rounded-lg bg-gray-800 px-4 py-2 text-sm font-semibold text-white">Kunci sekarang</button>
                </form>
            </div>
        @endif

        @if ($pegangan && $pegangan->status === 'aktif')
            <details class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm" @if ($errors->has('sandi_lama')) open @endif>
                <summary class="cursor-pointer font-semibold text-gray-900">Ganti sandi brankas</summary>
                <form method="POST" action="{{ route('hrd.brankas.ganti_sandi') }}" class="mt-3 space-y-3">
                    @csrf
                    <label class="block text-sm font-medium text-gray-700">Sandi brankas lama
                        <input type="password" name="sandi_lama" required autocomplete="current-password" class="{{ $kolomSandi }}">
                    </label>
                    <label class="block text-sm font-medium text-gray-700">Sandi baru (min. {{ $sandiMin }} karakter)
                        <input type="password" name="sandi" required minlength="{{ $sandiMin }}" autocomplete="new-password" class="{{ $kolomSandi }}">
                    </label>
                    <label class="block text-sm font-medium text-gray-700">Ulangi sandi baru
                        <input type="password" name="sandi_confirmation" required autocomplete="new-password" class="{{ $kolomSandi }}">
                    </label>
                    <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Ganti sandi</button>
                </form>
            </details>
        @endif

        @if ($anggota)
            <details class="rounded-xl border border-amber-200 bg-white p-4 shadow-sm" @if ($errors->has('paham')) open @endif>
                <summary class="cursor-pointer font-semibold text-gray-900">Ganti kode cadangan / ganti kunci data</summary>
                <div class="mt-3 grid gap-4 md:grid-cols-2">
                    <form method="POST" action="{{ route('hrd.brankas.ganti_cadangan') }}" class="space-y-3 rounded-lg border border-gray-200 p-3"
                          data-confirm="Buat kode cadangan baru? Kode di amplop lama langsung tidak berlaku, dan kode baru tampil SATU KALI.">
                        @csrf
                        <h4 class="font-medium text-gray-900">Ganti kode cadangan</h4>
                        <p class="text-xs text-gray-600">Bila amplop pernah dibuka atau kodenya diragukan. Kode lama langsung tak berlaku; data tidak berubah.</p>
                        <label class="block text-sm font-medium text-gray-700">Sandi brankas Anda
                            <input type="password" name="sandi" required autocomplete="current-password" class="{{ $kolomSandi }}">
                        </label>
                        <label class="flex items-start gap-2 text-sm text-gray-700"><input type="checkbox" name="paham" value="1" class="mt-1"> Saya siap mencetak/menyalin kode baru.</label>
                        <button class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white">Buat kode cadangan baru</button>
                    </form>
                    <form method="POST" action="{{ route('hrd.brankas.rotasi') }}" class="space-y-3 rounded-lg border border-red-200 p-3"
                          data-confirm="Ganti KUNCI DATA sekarang? Semua data rahasia dienkripsi ulang, kode cadangan diganti, dan anggota lain harus membuka brankas lagi.">
                        @csrf
                        <h4 class="font-medium text-gray-900">Ganti kunci data (rotasi)</h4>
                        <p class="text-xs text-gray-600">Untuk dugaan kebocoran serius. Semua data rahasia dienkripsi ulang dengan kunci baru; sandi lama, kode cadangan lama, dan cadangan database lama tak lagi bisa membuka data sekarang. Kode cadangan baru tampil sesudahnya.</p>
                        <label class="block text-sm font-medium text-gray-700">Sandi brankas Anda
                            <input type="password" name="sandi" required autocomplete="current-password" class="{{ $kolomSandi }}">
                        </label>
                        <label class="flex items-start gap-2 text-sm text-gray-700"><input type="checkbox" name="paham" value="1" class="mt-1"> Saya paham akibatnya dan siap menyimpan kode cadangan baru.</label>
                        <button class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white">Ganti kunci data</button>
                    </form>
                </div>
            </details>
        @endif

        @if ($hakEksplisit)
            <p class="text-xs text-gray-500">
                Semua sandi brankas anggota hilang?
                <a href="{{ route('hrd.brankas.pulihkan.form') }}" class="font-medium text-brand underline">Pulihkan dengan kunci cadangan</a>.
            </p>
        @endif

        {{-- ── Panel anggota (brankas terbuka) ── --}}
        @if ($anggota)
            <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
                <h3 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Pemegang kunci</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                            <tr>
                                <th class="px-4 py-2">Nama</th>
                                <th class="px-4 py-2">Jenis</th>
                                <th class="px-4 py-2">Status</th>
                                <th class="px-4 py-2">Keterangan</th>
                                <th class="px-4 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($daftarPemegang as $p)
                                <tr>
                                    <td class="px-4 py-2 font-medium text-gray-900">{{ $p->pengguna?->nama ?? '—' }}</td>
                                    <td class="px-4 py-2">{{ $p->jenis === 'pemeliharaan' ? 'Pemeliharaan IT' : 'Anggota HRD' }}</td>
                                    <td class="px-4 py-2">{{ \App\Models\Hrd\PemegangKunci::STATUS[$p->status] ?? $p->status }}</td>
                                    <td class="px-4 py-2 text-xs text-gray-600">
                                        @if ($p->jenis === 'pemeliharaan')
                                            {{ $p->lama_jam }} jam — {{ $p->alasan }}
                                            @if ($p->berlaku_sampai) <br>sampai {{ $tgl($p->berlaku_sampai) }} @endif
                                        @endif
                                        @if ($p->pemutus)
                                            <br>diputus {{ $p->pemutus->nama }}, {{ $tgl($p->diputus_pada) }}
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2 text-right">
                                        @if ($p->status === 'menunggu' && (int) $p->id_pengguna !== (int) $user->id_pengguna)
                                            <form method="POST" action="{{ route('hrd.brankas.setujui', $p->id) }}" class="inline"
                                                  data-confirm="{{ $p->jenis === 'pemeliharaan' ? 'Izinkan '.($p->pengguna?->nama).' membaca data gaji selama '.$p->lama_jam.' jam?' : 'Jadikan '.($p->pengguna?->nama).' anggota pemegang kunci brankas gaji?' }}">
                                                @csrf
                                                <button class="rounded bg-emerald-600 px-3 py-1 text-xs font-semibold text-white">Setujui</button>
                                            </form>
                                            <form method="POST" action="{{ route('hrd.brankas.tolak', $p->id) }}" class="inline">
                                                @csrf
                                                <button class="rounded border border-gray-300 px-3 py-1 text-xs font-semibold text-gray-700">Tolak</button>
                                            </form>
                                        @elseif ($p->status === 'aktif')
                                            <form method="POST" action="{{ route('hrd.brankas.cabut', $p->id) }}" class="inline"
                                                  data-confirm="Cabut pegangan kunci {{ $p->pengguna?->nama }}? Ia tak bisa lagi membuka brankas.">
                                                @csrf
                                                <button class="rounded border border-red-300 px-3 py-1 text-xs font-semibold text-red-700">Cabut</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
                <h3 class="border-b border-gray-100 px-4 py-3 font-semibold text-gray-900">Log akses (100 terakhir)</h3>
                <div class="max-h-96 overflow-y-auto">
                    <table class="min-w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($log as $l)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-2 text-xs text-gray-500">{{ $tgl($l->dibuat_pada) }}</td>
                                    <td class="px-4 py-2">{{ $l->pengguna?->nama ?? '—' }}</td>
                                    <td class="px-4 py-2 {{ in_array($l->kejadian, ['sandi_salah', 'cadangan_salah', 'pulih_cadangan']) ? 'font-semibold text-red-700' : '' }}">
                                        {{ \App\Models\Hrd\LogAkses::KEJADIAN[$l->kejadian] ?? $l->kejadian }}
                                        @if ($l->keterangan) <span class="text-xs text-gray-500">— {{ $l->keterangan }}</span> @endif
                                    </td>
                                    <td class="px-4 py-2 text-xs text-gray-400">{{ $l->alamat_ip }}</td>
                                </tr>
                            @empty
                                <tr><td class="px-4 py-3 text-gray-500">Belum ada catatan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</div>
@endsection
