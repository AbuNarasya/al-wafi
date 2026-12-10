@extends('layouts.app')

@section('title', 'Kartu Santri')

@section('content')
    @php
        $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $samar = fn ($uid) => strlen($uid) > 4 ? str_repeat('•', min(6, strlen($uid) - 4)).substr($uid, -4) : $uid;
        $bolehPasang = \App\Support\Akses::boleh('kartu-santri', 'buat');
        $bolehUbah = \App\Support\Akses::boleh('kartu-santri', 'ubah');
        $bolehHapus = \App\Support\Akses::boleh('kartu-santri', 'hapus');
        $tanyaHapus = fn ($nama) => "Hapus pendaftaran kartu {$nama}? Kartu ini tak bisa dipakai lagi oleh {$nama} dan boleh dipasang ke santri lain. Riwayat transaksinya (bila ada) tetap tercatat atas nama {$nama}.";
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex gap-1 border-b border-gray-200 text-sm">
            <a href="{{ route('kartu_santri.index') }}" class="-mb-px border-b-2 px-3 py-2 {{ $tab === 'santri' ? 'border-brand font-semibold text-brand' : 'border-transparent text-gray-500' }}">Santri aktif</a>
            <a href="{{ route('kartu_santri.index', ['tab' => 'diblokir']) }}" class="-mb-px border-b-2 px-3 py-2 {{ $tab === 'diblokir' ? 'border-brand font-semibold text-brand' : 'border-transparent text-gray-500' }}">Kartu diblokir</a>
            <a href="{{ route('kartu_santri.index', ['tab' => 'penangguhan']) }}" class="-mb-px border-b-2 px-3 py-2 {{ $tab === 'penangguhan' ? 'border-brand font-semibold text-brand' : 'border-transparent text-gray-500' }}">Penangguhan
                @if ($ringkas['ditangguhkan'])<span class="ml-1 rounded-full bg-amber-100 px-1.5 text-xs font-semibold text-amber-800">{{ $ringkas['ditangguhkan'] }}</span>@endif</a>
        </div>
        <div class="text-sm text-gray-600">{{ $ringkas['berkartu'] }} dari {{ $ringkas['aktif'] }} santri aktif sudah berkartu · batas bawaan {{ $rp($batasBawaan) }}/hari
            {{-- Kiriman nomor kartu ke ISE (10 Des 2026). --}}
            <div class="text-xs text-gray-500">Kirim kartu ke ISE: <b>{{ ['mati' => 'mati', 'uji' => 'uji (santri UJI…)', 'semua' => 'menyala'][$iseMode] }}</b>{{ $iseMode !== 'mati' && $iseCoba ? ' · mode coba (ISE tak menulis)' : '' }}
                @if ($iseHitung['gagal'] ?? 0)<a href="{{ route('kartu_santri.index', ['ise' => 'gagal']) }}" class="ms-1 font-semibold text-red-600 hover:underline">{{ $iseHitung['gagal'] }} gagal</a>@endif
                @if ($iseHitung['menunggu'] ?? 0)<a href="{{ route('kartu_santri.index', ['ise' => 'menunggu']) }}" class="ms-1 font-semibold text-amber-700 hover:underline">{{ $iseHitung['menunggu'] }} menunggu</a>@endif
            </div>
        </div>
    </div>

    @if ($tab === 'santri')
        {{-- Saringan & urutan (9 Des 2026): dropdown langsung menyaring; kelas mengikuti jenjang terpilih. --}}
        <form method="GET" class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama / NIS…" class="rounded-lg border-gray-300 text-sm">
            <select name="jenjang" onchange="this.form.kelas.value = ''; this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Jenjang">
                <option value="">Semua jenjang</option>
                @foreach ($pilihanJenjang as $kode => $nama)<option value="{{ $kode }}" @selected($saring['jenjang'] === $kode)>{{ $nama }}</option>@endforeach
            </select>
            <select name="kelas" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Kelas">
                <option value="">Semua kelas</option>
                @foreach ($pilihanKelas as $k)<option value="{{ $k->id }}" @selected($saring['kelas'] === (string) $k->id)>{{ $saring['jenjang'] === '' ? $k->jenjang?->nama.' · ' : '' }}{{ $k->nama }}</option>@endforeach
                <option value="tanpa" @selected($saring['kelas'] === 'tanpa')>Belum ada kelas</option>
            </select>
            <select name="kartu" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Kartu">
                <option value="">Semua kartu</option>
                <option value="ada" @selected($saring['kartu'] === 'ada')>Sudah berkartu</option>
                <option value="belum" @selected($saring['kartu'] === 'belum')>Belum berkartu</option>
                <option value="ditangguhkan" @selected($saring['kartu'] === 'ditangguhkan')>Sedang ditangguhkan</option>
            </select>
            <select name="pin" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="PIN belanja">
                <option value="">PIN: semua</option>
                <option value="ada" @selected($saring['pin'] === 'ada')>PIN terpasang</option>
                <option value="belum" @selected($saring['pin'] === 'belum')>PIN belum</option>
            </select>
            @if ($iseMode !== 'mati' || $saring['ise'] !== '')
                <select name="ise" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Kiriman ISE">
                    <option value="">ISE: semua</option>
                    <option value="gagal" @selected($saring['ise'] === 'gagal')>ISE: gagal dikirim</option>
                    <option value="menunggu" @selected($saring['ise'] === 'menunggu')>ISE: menunggu</option>
                </select>
            @endif
            <select name="urut" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Urutan">
                <option value="nama" @selected($saring['urut'] === 'nama')>Urut: nama</option>
                <option value="nis" @selected($saring['urut'] === 'nis')>Urut: NIS</option>
                <option value="kelas" @selected($saring['urut'] === 'kelas')>Urut: jenjang &amp; kelas</option>
            </select>
            <button class="rounded-lg bg-brand px-3 py-1.5 font-semibold text-white">Cari</button>
            @if ($q !== '' || $saring['jenjang'] !== '' || $saring['kelas'] !== '' || $saring['kartu'] !== '' || $saring['pin'] !== '' || $saring['urut'] !== 'nama' || $saring['ise'] !== '')
                <a href="{{ route('kartu_santri.index') }}" class="px-1 text-gray-500 hover:text-red-600">Hapus saringan</a>
            @endif
            <span class="ms-auto text-xs text-gray-500">{{ $santri->total() }} santri cocok</span>
        </form>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Santri</th><th class="px-4 py-2">Kartu</th><th class="px-4 py-2 text-right">Batas harian</th><th class="px-4 py-2">PIN belanja</th><th class="px-4 py-2 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($santri as $s)
                        @php $tg = $tangguh[$s->id] ?? null; @endphp
                        <tr x-data="{ buka: false, tangguh: false }">
                            <td class="px-4 py-2">{{ $s->nama }}<div class="text-xs text-gray-500">{{ $s->nis }} · {{ $s->jenjang?->nama }}{{ $s->kelas ? ' · '.$s->kelas->nama : '' }}</div></td>
                            <td class="px-4 py-2 font-mono text-xs">
                                @if ($s->kartuAktif)
                                    <span class="rounded bg-emerald-100 px-1.5 py-0.5 text-emerald-700">{{ $samar($s->kartuAktif->uid) }}</span>
                                @else
                                    <span class="text-gray-400">belum ada</span>
                                @endif
                                @if ($tg)
                                    <a href="{{ route('kartu_santri.index', ['tab' => 'penangguhan', 'q' => $s->nis ?: $s->nama]) }}" title="{{ $tg->alasan }}"
                                       class="mt-1 block font-sans text-[11px] font-semibold text-amber-700 hover:underline">⏸ Ditangguhkan s.d. {{ $tg->sampai->format('d/m H.i') }}</a>
                                @endif
                                @php $ki = $kiriman[$s->id] ?? null; @endphp
                                @if ($ki)
                                    <span title="{{ $ki->pesan }}" @class(['mt-1 block font-sans text-[11px] font-medium',
                                        'text-emerald-700' => $ki->status === 'terkirim', 'text-sky-700' => $ki->status === 'pratinjau',
                                        'text-amber-700' => $ki->status === 'menunggu', 'text-red-600' => $ki->status === 'gagal', 'text-gray-400' => $ki->status === 'dilewati'])>
                                        ISE: {{ \App\Models\KirimanKartuIse::STATUS[$ki->status] ?? $ki->status }}{{ $ki->dikirim_pada && in_array($ki->status, ['terkirim', 'pratinjau'], true) ? ' '.$ki->dikirim_pada->timezone('Asia/Jakarta')->format('d/m H.i') : '' }}</span>
                                    @if (in_array($ki->status, ['gagal', 'menunggu', 'dilewati', 'pratinjau'], true) && $ki->pesan)
                                        <span class="block max-w-xs whitespace-normal font-sans text-[11px] text-gray-500">{{ $ki->pesan }}</span>
                                    @endif
                                @endif
                                @if ($bolehUbah && $s->kartuAktif && \App\Services\Ise\KirimKartuIse::cakup($s))
                                    <form method="POST" action="{{ route('kartu_santri.kirim_ise', $s->id) }}" class="mt-1 font-sans">
                                        @csrf <button class="text-[11px] font-medium text-brand hover:underline">{{ $ki ? 'Kirim ulang ke ISE' : 'Kirim ke ISE' }}</button>
                                    </form>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ $s->dompet?->batas_harian !== null ? $rp($s->dompet->batas_harian) : $rp($batasBawaan) }}
                                @if ($s->dompet?->batas_harian === null)<div class="text-[11px] text-gray-400">bawaan</div>@endif
                            </td>
                            <td class="px-4 py-2">{!! isset($punyaPin[$s->id]) ? '<span class="text-emerald-700">terpasang</span>' : '<span class="text-gray-400">belum (dipasang wali)</span>' !!}</td>
                            <td class="px-4 py-2 text-right">
                                <div class="flex items-center justify-end gap-3">
                                    @if ($bolehPasang)
                                        <button type="button" @click="buka = !buka; $nextTick(() => $refs.uid?.focus())" class="text-xs font-medium text-brand hover:underline">{{ $s->kartuAktif ? 'Ganti kartu' : 'Pasang kartu' }}</button>
                                    @endif
                                    @if ($bolehUbah && $s->kartuAktif)
                                        <form method="POST" action="{{ route('kartu_santri.blokir', $s->kartuAktif->id) }}" onsubmit="return confirm('Blokir kartu {{ addslashes($s->nama) }}?')">
                                            @csrf <input type="hidden" name="alasan" value="Diblokir staf">
                                            <button class="text-xs font-medium text-red-600 hover:underline">Blokir</button>
                                        </form>
                                    @endif
                                    @if ($bolehHapus && $s->kartuAktif)
                                        <form method="POST" action="{{ route('kartu_santri.hapus', $s->kartuAktif->id) }}" data-confirm="{{ $tanyaHapus($s->nama) }}">
                                            @csrf @method('DELETE')
                                            <button class="text-xs font-medium text-gray-500 hover:text-red-600 hover:underline">Hapus pendaftaran</button>
                                        </form>
                                    @endif
                                    @if ($bolehUbah && ! $tg)
                                        <button type="button" @click="tangguh = !tangguh" class="text-xs font-medium text-amber-700 hover:underline">Tangguhkan</button>
                                    @endif
                                </div>
                                @if ($bolehUbah && ! $tg)
                                    <form x-show="tangguh" x-cloak method="POST" action="{{ route('kartu_santri.tangguhkan') }}" class="mt-2 flex flex-wrap items-center justify-end gap-2"
                                          data-confirm="Tangguhkan kartu {{ $s->nama }}? Selama masa itu kartunya ditolak untuk pemakaian yang dicentang di tab Penangguhan.">
                                        @csrf <input type="hidden" name="id_santri" value="{{ $s->id }}">
                                        @include('kartu-santri._lama-tangguh', ['bawaan' => $aturTangguh['durasi_bawaan_jam']])
                                        <input type="text" name="alasan" required maxlength="500" placeholder="Alasan…" class="w-44 rounded border-gray-300 py-1 text-xs">
                                        <button class="rounded bg-amber-600 px-3 py-1 text-xs font-semibold text-white">Tangguhkan</button>
                                    </form>
                                @endif
                                {{-- Pembaca RFID USB mengetik UID lalu Enter — formulirnya langsung terkirim. --}}
                                <form x-show="buka" x-cloak method="POST" action="{{ route('kartu_santri.pasang') }}" class="mt-2 flex justify-end gap-2">
                                    @csrf <input type="hidden" name="id_santri" value="{{ $s->id }}">
                                    <input x-ref="uid" type="text" name="uid" required autocomplete="off" placeholder="Tempelkan kartu…" class="w-44 rounded border-gray-300 font-mono text-sm">
                                    <button class="rounded bg-brand px-3 py-1 text-xs font-semibold text-white">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">Tidak ada santri aktif yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $santri->links() }}</div>
        <p class="mt-2 text-xs text-gray-500">Banyak kartu sekaligus: <b>Impor Data Awal → Kartu Santri (RFID)</b>. Batas harian & PIN belanja diatur wali dari portal.</p>
    @elseif ($tab === 'penangguhan')
        @php
            $label = \App\Services\Modules\PenangguhanKartuService::PEMAKAIAN;
            $luar = \App\Services\Modules\PenangguhanKartuService::PEMAKAIAN_LUAR;
        @endphp
        {{-- Pengaturan: pemakaian yang ditolak & lama bawaan (dipakai juga untuk laporan spam dari ISE). --}}
        <details class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <summary class="cursor-pointer text-sm font-semibold text-gray-800">Pengaturan penangguhan
                <span class="font-normal text-gray-500">· ditolak untuk: {{ collect($aturTangguh['blokir'])->map(fn ($k) => \App\Services\Modules\PenangguhanKartuService::labelKecil($k))->join(', ') ?: 'tidak ada' }}
                    · lama bawaan {{ $aturTangguh['durasi_bawaan_jam'] }} jam</span></summary>
            <form method="POST" action="{{ route('kartu_santri.penangguhan_pengaturan') }}" class="mt-3 space-y-3 text-sm">
                @csrf
                <fieldset @disabled(! $bolehUbah)>
                    <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Kartu yang ditangguhkan DITOLAK untuk:</p>
                    <div class="grid gap-1 sm:grid-cols-2">
                        @foreach ($label as $kode => $nama)
                            <label class="flex items-center gap-2">
                                <input type="checkbox" name="blokir[]" value="{{ $kode }}" @checked(in_array($kode, $aturTangguh['blokir'], true))>
                                {{ $nama }}
                                @if (in_array($kode, $luar, true))<span class="text-xs text-gray-400">(berlaku bila ISE membaca status penangguhan dari ERP)</span>@endif
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Yang tidak dicentang tetap dilayani; petugas melihat keterangan kuning bahwa kartu sedang ditangguhkan.</p>
                    <label class="mt-3 flex flex-wrap items-center gap-2">Lama bawaan
                        <input type="number" name="durasi_bawaan_jam" min="1" max="{{ \App\Services\Modules\PenangguhanKartuService::MAKS_JAM }}" value="{{ $aturTangguh['durasi_bawaan_jam'] }}" class="w-24 rounded-lg border-gray-300 text-sm"> jam
                        <span class="text-xs text-gray-500">— dipakai untuk laporan spam dari ISE dan sebagai pilihan awal saat staf menangguhkan.</span>
                    </label>
                    <p class="mt-2 rounded-lg bg-gray-50 p-2 text-xs text-gray-600">Aturan spam di ISE: {{ \App\Services\Modules\PenangguhanKartuService::ATURAN_SPAM_ISE }}. Aturan ini dijalankan ISE; perubahannya diminta ke tim IT ISE.</p>
                    @if ($bolehUbah)<button class="mt-3 rounded-lg bg-brand px-4 py-1.5 text-sm font-semibold text-white">Simpan pengaturan</button>@endif
                </fieldset>
            </form>
        </details>

        <form method="GET" class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            <input type="hidden" name="tab" value="penangguhan">
            <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama / NIS…" class="rounded-lg border-gray-300 text-sm">
            <select name="keadaan" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm">
                <option value="berlaku" @selected($hanyaBerlaku)>Sedang berlaku</option>
                <option value="semua" @selected(! $hanyaBerlaku)>Semua (riwayat)</option>
            </select>
            <button class="rounded-lg bg-brand px-3 py-1.5 font-semibold text-white">Cari</button>
            <span class="text-xs text-gray-500">Menangguhkan santri baru: tab <b>Santri aktif</b> → <b>Tangguhkan</b>.</span>
        </form>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Santri</th><th class="px-4 py-2">Masa</th><th class="px-4 py-2">Alasan</th><th class="px-4 py-2">Keadaan</th><th class="px-4 py-2 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($penangguhan as $p)
                        @php $keadaan = $p->keadaan(); $kali = (int) ($kaliTangguh[$p->id_santri] ?? 1); @endphp
                        <tr x-data="{ panel: '' }">
                            <td class="px-4 py-2">{{ $p->santri?->nama }}
                                <div class="text-xs text-gray-500">{{ $p->santri?->nis }}@if ($kali > 1) · <span class="font-semibold text-red-600">{{ $kali }}× ditangguhkan</span>@endif</div></td>
                            <td class="px-4 py-2 text-xs">{{ $p->mulai->format('d/m/Y H.i') }} → <b>{{ $p->sampai->format('d/m/Y H.i') }}</b>
                                <div class="text-gray-500">{{ $p->sumber === 'ise' ? 'laporan ISE' : 'staf: '.($p->pencatat?->nama ?? '—') }}</div></td>
                            <td class="px-4 py-2 text-xs text-gray-600">{{ $p->alasan }}
                                @if ($p->dicabut_pada)<div class="text-gray-500">Dicabut {{ $p->dicabut_pada->format('d/m H.i') }} oleh {{ $p->pencabut?->nama ?? '—' }}: {{ $p->alasan_cabut }}</div>@endif</td>
                            <td class="px-4 py-2 text-xs">
                                <span class="rounded-full px-2 py-0.5 font-semibold {{ $keadaan === 'berlaku' ? 'bg-amber-100 text-amber-800' : ($keadaan === 'dicabut' ? 'bg-gray-100 text-gray-600' : 'bg-emerald-100 text-emerald-700') }}">{{ ['berlaku' => 'Berlaku', 'selesai' => 'Selesai', 'dicabut' => 'Dicabut'][$keadaan] }}</span>
                            </td>
                            <td class="px-4 py-2 text-right">
                                @if ($bolehUbah && $keadaan === 'berlaku')
                                    <div class="flex items-center justify-end gap-3">
                                        <button type="button" @click="panel = panel === 'ubah' ? '' : 'ubah'" class="text-xs font-medium text-brand hover:underline">Ubah lama</button>
                                        <button type="button" @click="panel = panel === 'cabut' ? '' : 'cabut'" class="text-xs font-medium text-red-600 hover:underline">Cabut</button>
                                    </div>
                                    <form x-show="panel === 'ubah'" x-cloak method="POST" action="{{ route('kartu_santri.penangguhan_ubah', $p->id) }}" class="mt-2 flex flex-wrap items-center justify-end gap-2">
                                        @csrf <span class="text-xs text-gray-500">Lama total sejak {{ $p->mulai->format('d/m H.i') }}:</span>
                                        @include('kartu-santri._lama-tangguh', ['bawaan' => $aturTangguh['durasi_bawaan_jam']])
                                        <input type="text" name="alasan" required maxlength="500" placeholder="Alasan perubahan…" class="w-40 rounded border-gray-300 py-1 text-xs">
                                        <button class="rounded bg-brand px-3 py-1 text-xs font-semibold text-white">Simpan</button>
                                    </form>
                                    <form x-show="panel === 'cabut'" x-cloak method="POST" action="{{ route('kartu_santri.penangguhan_cabut', $p->id) }}" class="mt-2 flex justify-end gap-2">
                                        @csrf <input type="text" name="alasan" required maxlength="500" placeholder="Alasan pencabutan…" class="w-48 rounded border-gray-300 py-1 text-xs">
                                        <button class="rounded bg-red-600 px-3 py-1 text-xs font-semibold text-white">Cabut sekarang</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">{{ $hanyaBerlaku ? 'Tidak ada kartu yang sedang ditangguhkan.' : 'Belum ada riwayat penangguhan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $penangguhan->links() }}</div>
        <p class="mt-2 text-xs text-gray-500">Penangguhan melekat pada santri (ganti kartu tidak menghapusnya) dan berakhir otomatis pada waktunya.</p>
    @else
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">Santri</th><th class="px-4 py-2">Kartu</th><th class="px-4 py-2">Diblokir</th><th class="px-4 py-2">Alasan</th><th class="px-4 py-2 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($diblokir as $k)
                        <tr>
                            <td class="px-4 py-2">{{ $k->santri?->nama }}</td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $samar($k->uid) }}</td>
                            <td class="px-4 py-2 text-xs">{{ $k->diblokir_pada?->format('d/m/Y H:i') }} · {{ $k->diblokir_oleh_wali ? 'oleh wali' : 'oleh staf' }}</td>
                            <td class="px-4 py-2 text-xs text-gray-600">{{ $k->alasan_blokir }}</td>
                            <td class="px-4 py-2 text-right">
                                <div class="flex items-center justify-end gap-3">
                                    @if ($bolehUbah && $k->alasan_blokir !== 'Diganti kartu baru')
                                        <form method="POST" action="{{ route('kartu_santri.buka', $k->id) }}" onsubmit="return confirm('Kartu sudah ditemukan & boleh dipakai lagi?')">
                                            @csrf <button class="text-xs font-medium text-brand hover:underline">Buka blokir</button>
                                        </form>
                                    @endif
                                    @if ($bolehHapus)
                                        <form method="POST" action="{{ route('kartu_santri.hapus', $k->id) }}" data-confirm="{{ $tanyaHapus($k->santri?->nama) }}">
                                            @csrf @method('DELETE')
                                            <button class="text-xs font-medium text-gray-500 hover:text-red-600 hover:underline">Hapus pendaftaran</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">Tidak ada kartu yang diblokir.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $diblokir->links() }}</div>
    @endif
@endsection
