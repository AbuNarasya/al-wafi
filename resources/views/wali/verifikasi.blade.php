@extends('layouts.app')

@section('title', 'Verifikasi Data Wali')

@section('content')
    @php
        $bolehUbah = \App\Support\Akses::boleh('wali', 'ubah');
        $bolehKirim = $bolehUbah && $aktif;
        $label = ['tanpa_link' => 'Belum ada link'] + \App\Models\VerifikasiWali::STATUS;
        $warna = [
            'tanpa_link' => 'bg-gray-100 text-gray-600', 'belum_mulai' => 'bg-sky-100 text-sky-700',
            'dibuat' => 'bg-amber-100 text-amber-700', 'terkirim' => 'bg-blue-100 text-blue-700',
            'dibuka' => 'bg-indigo-100 text-indigo-700', 'selesai' => 'bg-emerald-100 text-emerald-700',
            'kedaluwarsa' => 'bg-red-100 text-red-700',
        ];
        $selesai = $hitung['selesai'] ?? 0;
        $persen = $total > 0 ? round($selesai / $total * 100) : 0;
        $tgl = fn ($d) => $d?->locale('id')->translatedFormat('j M Y');
        // Saringan kelas & tanggal ikut terbawa di setiap tautan status (kosong = tak dikirim).
        $adaTanggal = $dari !== null || $sampai !== null;
        $namaTanggal = \App\Http\Controllers\WaliVerifikasiController::JENIS_TANGGAL;
        $paramTanggal = $adaTanggal ? ['tanggal' => $jenisTanggal, 'dari' => $dari, 'sampai' => $sampai] : [];
        $denganKelas = fn (array $p = []) => array_filter($p + ['kelas' => $kelas, 'jenjang' => $jenjang] + $paramTanggal, fn ($v) => $v !== '' && $v !== null);
        $kelasDipilih = $kelas !== '' ? $rekapKelas->firstWhere('kunci', $kelas) : null;
        $urutKelas = $rekapKelas->sortBy([['urut', 'asc']])->groupBy(fn ($r) => $r['jenjang'] !== '' ? $r['jenjang'] : 'Lainnya');
    @endphp

    <div x-data="{ mulai: @js(now()->format('Y-m-d')) }">
    <a href="{{ route('wali.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Wali / Keluarga</a>

    <p class="mb-4 max-w-3xl text-sm text-gray-500">
        Kirim link unik ke tiap keluarga lewat WhatsApp. Wali membuka link, memeriksa &amp; membetulkan data keluarga
        dan santrinya, lalu membuktikan email aktifnya dengan kode — email itu langsung menjadi akun Portal Wali.
        Link berlaku <b>{{ \App\Services\PortalWali\LinkVerifikasi::HARI }} hari</b> sejak tanggal mulai yang dipilih.
        Yang dihitung hanya keluarga dengan anak aktif atau masih dalam proses PSB.
    </p>

    {{-- SAKLAR kampanye (permintaan user 14 Okt 2026): ditutup staf sendiri bila tuntas lebih
         cepat dari masa berlaku link. Mati ≠ dicabut — menyalakannya lagi menghidupkan link lama. --}}
    <div @class(['mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 shadow-sm',
                 'border-emerald-200 bg-emerald-50' => $aktif, 'border-amber-200 bg-amber-50' => ! $aktif])>
        <div class="text-sm">
            <p @class(['font-semibold', 'text-emerald-800' => $aktif, 'text-amber-900' => ! $aktif])>
                Verifikasi data: {{ $aktif ? 'AKTIF' : 'NONAKTIF' }}
            </p>
            <p @class(['text-xs', 'text-emerald-700' => $aktif, 'text-amber-800' => ! $aktif])>
                {{ $aktif ? 'Wali bisa membuka link yang masih dalam masa berlaku.' : 'Link & jalur cadangan tak bisa dibuka wali; link baru tak bisa dibuat. Link lama tidak dicabut.' }}
                @if ($saklar?->updated_at)
                    · diubah {{ \Illuminate\Support\Carbon::parse($saklar->updated_at)->locale('id')->translatedFormat('j M Y H:i') }}
                @endif
            </p>
        </div>
        @if ($bolehUbah)
            <form method="POST" action="{{ route('wali.verifikasi.saklar') }}"
                  data-confirm="{{ $aktif ? 'Nonaktifkan verifikasi data? Wali tak bisa membuka link sampai diaktifkan lagi.' : 'Aktifkan verifikasi data? Link yang masih dalam masa berlaku bisa dibuka wali lagi.' }}">
                @csrf
                <input type="hidden" name="aktif" value="{{ $aktif ? 0 : 1 }}">
                <button @class(['rounded-lg px-4 py-2 text-sm font-semibold',
                                'border border-amber-300 bg-white text-amber-800 hover:bg-amber-50' => $aktif,
                                'bg-emerald-600 text-white hover:bg-emerald-700' => ! $aktif])>
                    {{ $aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                </button>
            </form>
        @endif
    </div>

    {{-- Ringkasan --}}
    <div class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <div class="text-xs text-gray-500">Selesai diverifikasi</div>
                <div class="text-2xl font-semibold text-gray-900">{{ number_format($selesai, 0, ',', '.') }}
                    <span class="text-base font-normal text-gray-500">dari {{ number_format($total, 0, ',', '.') }} keluarga ({{ $persen }}%)</span></div>
                @if ($kelasDipilih)
                    <div class="mt-0.5 text-xs text-gray-500">
                        Keluarga dengan anak di <b class="text-gray-700">{{ $kelasDipilih['nama'] }}</b>@if ($kelasDipilih['jenjang'] !== '') · {{ $kelasDipilih['jenjang'] }}@endif
                        <a href="{{ route('wali.verifikasi', $denganKelas(['status' => $status, 'kelas' => ''])) }}" class="ml-1 text-brand hover:underline">semua kelas</a>
                    </div>
                @endif
            </div>
        </div>
        <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-emerald-500" style="width: {{ $persen }}%"></div></div>
        <div class="mt-3 flex flex-wrap gap-2 text-xs">
            {{-- inline-flex items-center: di layar sentuh tautan dipaksa ≥44px (app.css) — tulisannya tetap di tengah. --}}
            <a href="{{ route('wali.verifikasi', $denganKelas()) }}" @class(['inline-flex items-center rounded-full px-2.5 py-1', 'bg-gray-800 text-white' => $status === '', 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $status !== ''])>Semua · {{ $totalTanggal }}</a>
            @foreach ($label as $kode => $teks)
                @if (($hitungTanggal[$kode] ?? 0) > 0)
                    <a href="{{ route('wali.verifikasi', $denganKelas(['status' => $kode])) }}"
                       @class(['inline-flex items-center rounded-full px-2.5 py-1', 'ring-2 ring-gray-800' => $status === $kode, $warna[$kode]])>{{ $teks }} · {{ $hitungTanggal[$kode] }}</a>
                @endif
            @endforeach
        </div>
        @if ($adaTanggal)
            <p class="mt-2 text-xs text-gray-500">Angka di tombol status mengikuti saringan tanggal; persen selesai di atas tetap dari seluruh keluarga.</p>
        @endif
    </div>

    {{-- Rekap per kelas (8 Des 2026) — dihitung per SANTRI, urut dari persen selesai terendah. --}}
    @if ($rekapKelas->isNotEmpty())
        {{-- Terlipat bawaan (permintaan user 9 Des 2026): tabelnya panjang & mengganggu saat mencari. --}}
        <details class="mb-4 rounded-xl border border-gray-200 bg-white shadow-sm">
            <summary class="cursor-pointer select-none px-4 py-3 text-sm font-semibold text-gray-800">
                Rekap per kelas
                <span class="font-normal text-gray-500">· {{ $rekapKelas->count() }} kelas, dihitung per santri — paling tertinggal di atas · klik untuk membuka</span>
            </summary>
            <div class="max-h-96 overflow-y-auto border-t border-gray-100">
                <table class="min-w-full text-sm">
                    <thead class="sticky top-0 bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-2">Kelas</th>
                            <th class="px-3 py-2 text-right">Santri</th>
                            <th class="px-3 py-2 text-right">Selesai</th>
                            <th class="px-3 py-2 text-right">Dibuka, belum selesai</th>
                            <th class="px-3 py-2 text-right">Belum dibuka</th>
                            <th class="px-4 py-2">% selesai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($rekapKelas as $r)
                            <tr @class(['bg-blue-50' => $kelas === $r['kunci'], 'hover:bg-gray-50' => $kelas !== $r['kunci']])>
                                <td class="px-4 py-2">
                                    <a href="{{ route('wali.verifikasi', array_filter(['kelas' => $r['kunci'], 'jenjang' => $jenjang])) }}" class="font-medium text-brand hover:underline">{{ $r['nama'] }}</a>
                                    @if ($r['jenjang'] !== '')<span class="text-xs text-gray-400"> · {{ $r['jenjang'] }}</span>@endif
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ $r['santri'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-emerald-700">{{ $r['selesai'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-indigo-700">{{ $r['dibuka'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-700">{{ $r['belum'] }}</td>
                                <td class="px-4 py-2">
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 w-24 overflow-hidden rounded-full bg-gray-100">
                                            <div @class(['h-full rounded-full', 'bg-red-400' => $r['persen'] < 50, 'bg-amber-400' => $r['persen'] >= 50 && $r['persen'] < 80, 'bg-emerald-500' => $r['persen'] >= 80])
                                                 style="width: {{ $r['persen'] }}%"></div>
                                        </div>
                                        <span class="w-10 text-right text-xs tabular-nums text-gray-700">{{ $r['persen'] }}%</span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    {{-- Buat link massal --}}
    @if ($bolehKirim)
        <form method="POST" action="{{ route('wali.verifikasi.massal') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm"
              data-confirm="Buat link verifikasi untuk semua keluarga yang belum punya link berlaku?">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Mulai berlaku</label>
                <input type="date" name="mulai" x-model="mulai" required class="rounded-lg border-gray-300 text-sm">
            </div>
            <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Buat link untuk semua yang belum punya</button>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="ulang" value="1" class="rounded border-gray-300 text-brand focus:ring-brand">
                Termasuk keluarga yang sudah selesai (verifikasi ulang)
            </label>
            <p class="w-full text-xs text-gray-500 sm:w-auto sm:flex-1">Link yang sudah ada &amp; masih berlaku tidak disentuh. Tanggal ini juga dipakai tombol "Buat link" per keluarga di bawah.</p>
        </form>
    @endif

    {{-- Kartu QR massal (21 Des 2026) — mengikuti saringan jenjang & kelas yang sedang dipilih. --}}
    @if ($bolehKirim)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
            <p class="text-gray-600">Cetak kartu QR link verifikasi untuk keluarga yang link-nya masih berlaku
                {{ $kelas !== '' || $jenjang !== '' ? '(sesuai saringan jenjang/kelas yang dipilih)' : '(semua jenjang & kelas)' }} — bagikan lewat wali kelas, dalam amplop, hanya kepada wali yang bersangkutan.</p>
            <a href="{{ route('wali.verifikasi.cetak_qr', array_filter(['jenjang' => $jenjang, 'kelas' => $kelas])) }}" target="_blank" rel="noopener"
               class="rounded-lg border border-brand px-3 py-1.5 text-sm font-semibold text-brand hover:bg-blue-50">Cetak kartu QR</a>
        </div>
    @endif

    {{-- Akhiri kampanye — tetap tersedia saat saklar mati: justru saat itu link yang tersebar perlu dipastikan mati. --}}
    @if ($bolehUbah && (($hitung['dibuat'] ?? 0) + ($hitung['terkirim'] ?? 0) + ($hitung['dibuka'] ?? 0) + ($hitung['belum_mulai'] ?? 0)) > 0)
        <form method="POST" action="{{ route('wali.verifikasi.akhiri') }}" class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-red-100 bg-white p-4 shadow-sm"
              data-confirm="Akhiri verifikasi? Semua link yang belum selesai dicabut dan tak bisa dibuka lagi, termasuk yang sudah terkirim lewat WhatsApp.">
            @csrf
            <p class="text-sm text-gray-600">Kampanye selesai? Cabut sekaligus semua link yang belum diselesaikan wali.</p>
            <button class="rounded-lg border border-red-200 px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50">Akhiri verifikasi</button>
        </form>
    @endif

    {{-- Saringan --}}
    <form method="GET" class="mb-3 flex flex-wrap gap-2">
        @if ($status !== '')<input type="hidden" name="status" value="{{ $status }}">@endif
        {{-- Ganti jenjang = saringan kelas dikosongkan (kelasnya belum tentu ada di jenjang baru). --}}
        <select name="jenjang" onchange="this.form.kelas.value = ''; this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Saring jenjang">
            <option value="">Semua jenjang</option>
            @foreach ($daftarJenjang as $kode => $nama)
                <option value="{{ $kode }}" @selected($jenjang === (string) $kode)>{{ $nama }}</option>
            @endforeach
        </select>
        <select name="kelas" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Saring kelas">
            <option value="">Semua kelas</option>
            @foreach ($urutKelas as $namaJenjang => $daftar)
                <optgroup label="{{ $namaJenjang }}">
                    @foreach ($daftar as $r)
                        <option value="{{ $r['kunci'] }}" @selected($kelas === $r['kunci'])>{{ $r['nama'] }} ({{ $r['selesai'] }}/{{ $r['santri'] }})</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <input type="search" name="q" value="{{ $q }}" placeholder="Cari nama santri, ayah, ibu, wali, atau NIS…" class="w-full max-w-sm rounded-lg border-gray-300 text-sm">
        <button class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Cari</button>
        {{-- Saringan tanggal (25 Des 2026): satu jenis tanggal, rentangnya boleh diisi salah satu ujung saja. --}}
        <div class="flex w-full flex-wrap items-center gap-2 text-sm text-gray-600">
            <select name="tanggal" class="rounded-lg border-gray-300 text-sm" aria-label="Jenis tanggal">
                @foreach ($namaTanggal as $kode => $teks)
                    <option value="{{ $kode }}" @selected($jenisTanggal === $kode)>{{ $teks }}</option>
                @endforeach
            </select>
            <label class="flex items-center gap-2">dari <input type="date" name="dari" value="{{ $dari }}" class="rounded-lg border-gray-300 text-sm"></label>
            <label class="flex items-center gap-2">s.d. <input type="date" name="sampai" value="{{ $sampai }}" class="rounded-lg border-gray-300 text-sm"></label>
            <button class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Terapkan</button>
            @if ($adaTanggal)
                <a href="{{ route('wali.verifikasi', array_filter(['status' => $status, 'kelas' => $kelas, 'jenjang' => $jenjang, 'q' => $q], fn ($v) => $v !== '')) }}"
                   class="inline-flex items-center text-brand hover:underline">Hapus tanggal</a>
            @endif
            <span class="text-xs text-gray-500">{{ number_format($rows->total(), 0, ',', '.') }} keluarga</span>
        </div>
    </form>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3">Keluarga</th><th class="px-4 py-3">Santri</th><th class="px-4 py-3">Status</th>@if ($bolehUbah)<th class="px-4 py-3 text-right">Aksi</th>@endif</tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $r)
                    @php $w = $r['wali']; $v = $r['link']; @endphp
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-900">{{ $w->nama }}</div>
                            <div class="text-xs text-gray-500">{{ $w->telepon ?: 'tanpa nomor HP' }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            @foreach ($w->santri as $s)
                                @php $diKelasIni = $kelas !== '' && $kelas === (string) ($s->id_kelas ?? \App\Http\Controllers\WaliVerifikasiController::TANPA_KELAS); @endphp
                                <div>{{ $s->nama }}@if ($s->nis)<span class="text-xs text-gray-400"> · {{ $s->nis }}</span>@endif
                                    <span @class(['text-xs', 'font-semibold text-brand' => $diKelasIni, 'text-gray-400' => ! $diKelasIni])>· {{ $s->kelas?->nama ?? 'belum ada kelas' }}</span></div>
                            @endforeach
                        </td>
                        <td class="px-4 py-3">
                            <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs {{ $warna[$r['status']] }}">{{ $label[$r['status']] }}</span>
                            @if ($v)
                                <div class="mt-1 text-[11px] text-gray-500">
                                    @if ($r['status'] === 'selesai')
                                        oleh {{ \App\Models\Wali::PERAN[$v->selesai_peran] ?? $v->selesai_peran }} · {{ $tgl($v->selesai_pada) }}
                                        <span class="block break-all">{{ $v->selesai_email }}</span>
                                    @else
                                        {{ $tgl($v->berlaku_mulai) }} – {{ $tgl($v->berlaku_sampai->copy()->subDay()) }}
                                        @if ($v->dibuka_terakhir)<span class="block">dibuka {{ $v->dibuka_terakhir->locale('id')->diffForHumans() }}</span>@endif
                                    @endif
                                </div>
                            @endif
                            {{-- Tanggal yang sedang disaring ditampilkan; "selesai" sudah punya barisnya sendiri. --}}
                            @if ($adaTanggal && $jenisTanggal !== 'selesai')
                                <div class="mt-0.5 text-[11px] font-medium text-gray-700">{{ $namaTanggal[$jenisTanggal] }}: {{ $tgl(\App\Http\Controllers\WaliVerifikasiController::tanggalBaris($r, $jenisTanggal)) }}</div>
                            @endif
                            @if ($r['pernah_selesai'] && $r['status'] !== 'selesai')
                                <div class="mt-0.5 text-[11px] text-emerald-700">pernah selesai {{ $tgl($r['pernah_selesai']) }}</div>
                            @endif
                        </td>
                        @if ($bolehUbah)
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                    @if ($v && ! in_array($r['status'], ['selesai', 'kedaluwarsa'], true))
                                        @if (! $aktif)
                                            {{-- Nonaktif: kirim & salin disembunyikan — link tak bisa dibuka wali. --}}
                                        @elseif ($r['wa'])
                                            <a href="{{ route('wali.verifikasi.wa', $v->id) }}" target="_blank" rel="noopener"
                                               class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-700">Kirim WA</a>
                                        @else
                                            <span class="text-xs text-red-600">Nomor HP tak sah</span>
                                        @endif
                                        @if ($aktif)
                                            {{-- Menyalin PESAN LENGKAP (sama dengan tombol Kirim WA), bukan link
                                                 telanjang — staf tinggal menempelkannya di WhatsApp. --}}
                                            <button type="button" x-data="{ ok: false }" title="Salin pesan WhatsApp beserta link-nya"
                                                    @click="navigator.clipboard.writeText(@js(\App\Services\PortalWali\LinkVerifikasi::pesanWa($v))); ok = true; setTimeout(() => ok = false, 1500)"
                                                    class="rounded-lg border border-gray-300 px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50" x-text="ok ? 'Tersalin' : 'Salin pesan'">Salin pesan</button>
                                        @endif
                                        @if ($aktif)
                                            <a href="{{ route('wali.verifikasi.qr', $v->id) }}" target="_blank" rel="noopener" title="Tampilkan QR link verifikasi keluarga ini (bisa dicetak)"
                                               class="rounded-lg border border-gray-300 px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50">QR</a>
                                        @endif
                                        <form method="POST" action="{{ route('wali.verifikasi.cabut', $v->id) }}" class="inline"
                                              data-confirm="Cabut link verifikasi keluarga {{ $w->nama }}? Link yang sudah terkirim tak bisa dibuka lagi.">
                                            @csrf
                                            <button class="rounded-lg border border-red-200 px-2.5 py-1 text-xs text-red-600 hover:bg-red-50">Cabut</button>
                                        </form>
                                    @elseif ($aktif && $r['status'] === 'selesai')
                                        {{-- Data perlu diperbarui lagi: link baru, link selesai ditutup. Riwayat
                                             selesainya tetap ada ("pernah selesai"), akun portalnya tetap berlaku. --}}
                                        <form method="POST" action="{{ route('wali.verifikasi.buat', $w->id) }}" class="inline"
                                              data-confirm="Verifikasi ulang keluarga {{ $w->nama }}? Link baru dibuat; mereka tetap bisa masuk portal seperti biasa.">
                                            @csrf
                                            <input type="hidden" name="mulai" :value="mulai">
                                            <button class="rounded-lg border border-brand px-2.5 py-1 text-xs font-semibold text-brand hover:bg-blue-50">Verifikasi ulang</button>
                                        </form>
                                    @elseif ($aktif)
                                        <form method="POST" action="{{ route('wali.verifikasi.buat', $w->id) }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="mulai" :value="mulai">
                                            <button class="rounded-lg bg-brand px-2.5 py-1 text-xs font-semibold text-white hover:bg-brand-dark">{{ $v ? 'Buat link baru' : 'Buat link' }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $bolehUbah ? 4 : 3 }}" class="px-4 py-8 text-center text-gray-400">Tidak ada keluarga yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>
    </div>
@endsection
