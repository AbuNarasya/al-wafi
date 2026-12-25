<?php

namespace App\Http\Controllers;

use App\Models\Santri;
use App\Services\Modules\AbsensiAsramaService;
use App\Services\PortalWali\AnakBerasrama;
use App\Services\PortalWali\HistoriIse;
use App\Services\PortalWali\HistoriIseGagal;
use App\Services\PortalWali\SesiWali;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * MENU AKADEMIK PORTAL WALI dari ISE (keputusan user 14 Nov 2026): Akademik · Absensi · Prestasi · Umpan Balik Guru ·
 * Kegiatan. Dibaca langsung dari API Histori ISE, tidak disimpan. Hanya santri AKTIF milik keluarga yang masuk.
 *
 * Setiap baris ISE dirapikan di sini menjadi bentuk seragam (judul, keterangan, waktu, lencana, nilai, isi) supaya
 * satu tampilan melayani semua area. Nama yang belum dikirim ISE (mis. dormitory_name) jatuh ke "Asrama #15" dan
 * otomatis berganti nama begitu ISE menyertakannya. Laporan & umpan balik berstatus `draft` TIDAK ditampilkan.
 */
class PortalAkademikController extends Controller
{
    /** menu => [judul, ikon, warna, [tab => [label, area, saringan|null, perHalaman]]] */
    public const MENU = [
        'akademik' => ['Akademik', 'akademik', '#1d4ed8', [
            'rapor' => ['Rapor', 'sertifikat', 'rapor', 100],
            'semester' => ['Nilai semester', 'nilai-semester', null, 20],
            'penilaian' => ['Penilaian', 'penilaian', null, 20],
            'ekskul' => ['Nilai ekskul', 'ekstrakurikuler-nilai', null, 20],
        ]],
        // Absensi PER BULAN, dikelompokkan PER HARI (permintaan user 14 Nov 2026): wali memilih bulan & tahun, lalu SELURUH
        // catatan bulan itu ditampilkan (saringan tanggal ISE; semua halaman ISE diambil). Elemen ke-5 = 'bulan'.
        'absensi' => ['Absensi', 'absensi', '#15803d', [
            'harian' => ['Harian', 'harian', null, 200, 'bulan'],
            // Absensi per mata pelajaran, diisi guru (ISE 15 Nov 2026) — mode group_by=date + include_empty.
            'mapel' => ['Mapel', 'absensi-mapel', null, 31, 'bulan'],
            // Tanpa kegiatan berjenis PENILAIAN (config ise_asrama) — itu di menu Penilaian Asrama.
            'asrama' => ['Asrama', 'asrama', 'absen_asrama', 200, 'bulan'],
            'halaqah' => ['Halaqah', 'halaqah', null, 200, 'bulan'],
            'ekskul' => ['Ekskul', 'ekstrakurikuler-absen', null, 200, 'bulan'],
        ]],
        'prestasi' => ['Prestasi', 'prestasi', '#b45309', [
            'sertifikat' => ['Sertifikat & prestasi', 'sertifikat', 'prestasi', 100],
        ]],
        'umpan_balik' => ['Umpan Balik Guru', 'umpan_balik', '#7c3aed', [
            'guru' => ['Guru', 'feedback', 'final', 30],
            'musyrif' => ['Musyrif', 'laporan-asrama', 'final', 30],
        ]],
        'kegiatan' => ['Kegiatan', 'kegiatan', '#0e7490', [
            'kegiatan' => ['Kegiatan', 'event', null, 20],
        ]],
        // Penilaian asrama (permintaan user 15 Nov 2026): kebersihan, adab, kedisiplinan, ujian bahasa — dari area
        // `asrama` ISE yang jenisnya berkelompok `penilaian` (config ise_asrama). Per bulan, per hari + ringkasan.
        'penilaian_asrama' => ['Penilaian Asrama', 'penilaian', '#be185d', [
            'penilaian' => ['Penilaian', 'asrama', 'penilaian', 200, 'bulan'],
        ]],
    ];

    /** Arti kategori/jenis umpan balik dari ISE → label wali. Nilai lain ditampilkan apa adanya. */
    private const JENIS_UMPAN_BALIK = ['positive' => 'Apresiasi', 'negative' => 'Perlu perhatian', 'neutral' => 'Catatan',
        'improvement' => 'Perlu ditingkatkan', 'concern' => 'Perlu perhatian'];

    private const KATEGORI_UMPAN_BALIK = ['behavior' => 'Perilaku', 'academic' => 'Akademik', 'attendance' => 'Kehadiran',
        'discipline' => 'Kedisiplinan', 'social' => 'Sosial', 'health' => 'Kesehatan', 'general' => 'Umum',
        'participation' => 'Partisipasi', 'assignment' => 'Tugas'];

    public function akademik(Request $r): View
    {
        return $this->tampil($r, 'akademik');
    }

    public function absensi(Request $r): View
    {
        return $this->tampil($r, 'absensi');
    }

    public function prestasi(Request $r): View
    {
        return $this->tampil($r, 'prestasi');
    }

    public function umpanBalik(Request $r): View
    {
        return $this->tampil($r, 'umpan_balik');
    }

    public function kegiatan(Request $r): View
    {
        return $this->tampil($r, 'kegiatan');
    }

    public function penilaianAsrama(Request $r): View
    {
        return $this->tampil($r, 'penilaian_asrama');
    }

    /** absen | penilaian | perizinan — kelompok jenis kegiatan asrama ISE (config ise_asrama); tak terdaftar = absen. */
    public static function kelompokAsrama(array $b): string
    {
        return config('ise_asrama.kegiatan.'.(int) ($b['attendance_type_id'] ?? 0).'.1') ?? 'absen';
    }

    /**
     * PDF rapor/sertifikat dari ISE, diteruskan ERP (kunci baca tak pernah ke browser). Hanya untuk anak AKTIF keluarga
     * yang masuk; ISE sendiri juga menolak id milik santri lain. Dibuka di tab baru (inline).
     */
    public function berkas(Request $r, int $id): \Symfony\Component\HttpFoundation\Response
    {
        $wali = SesiWali::wali();
        abort_unless(HistoriIse::aktifUntuk($wali), 404);
        $santri = Santri::where('id_wali', $wali->id)->where('status', 'aktif')->findOrFail((int) $r->query('anak'));
        try {
            $berkas = (new HistoriIse)->berkas($santri, $id);
        } catch (HistoriIseGagal $e) {
            Log::warning('Berkas ISE gagal diambil', ['id' => $id, 'santri' => $santri->id, 'pesan' => $e->getMessage()]);

            return back()->with('error', __('Data dari sistem sekolah sedang tidak bisa dimuat.').' '.__('Silakan coba lagi beberapa saat lagi.'));
        }
        abort_if($berkas === null, 404);
        $nama = preg_replace('/[^\w .()-]+/u', '_', $berkas['nama']) ?: "berkas-{$id}.pdf";

        return response($berkas['isi'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nama.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function tampil(Request $r, string $menu): View
    {
        $wali = SesiWali::wali();
        abort_unless(HistoriIse::aktifUntuk($wali), 404);

        [$judul, $ikon, $warna, $tabs] = self::MENU[$menu];

        // Penjaga kepemilikan: hanya anak AKTIF keluarga ini; id dari alamat hanya memilih di antara mereka.
        $anak = Santri::where('id_wali', $wali->id)->where('status', 'aktif')->orderBy('nama')->get(['id', 'nama', 'nis', 'id_wali', 'status', 'kode_jenjang']);
        // Menu asrama (Kegiatan, Penilaian Asrama) hanya untuk anak di jenjang berasrama — bukan SDTQ (user 17 Des 2026).
        if (in_array($menu, AnakBerasrama::MENU, true)) {
            $anak = AnakBerasrama::saring($anak, $menu);
        }
        $pilih = $anak->firstWhere('id', (int) $r->query('anak')) ?? $anak->first();
        // Absensi tetap untuk semua anak, tetapi tab Asrama hanya bila anak yang dipilih berasrama.
        if ($menu === 'absensi' && $pilih && ! AnakBerasrama::boleh($pilih, 'kehadiran')) {
            unset($tabs['asrama']);
        }

        $tab = array_key_exists((string) $r->query('tab'), $tabs) ? (string) $r->query('tab') : array_key_first($tabs);
        [, $area, $saringan, $per] = $tabs[$tab];
        $kelompok = $tabs[$tab][4] ?? null;
        $halaman = max(1, (int) $r->query('hal', 1));

        $hasil = null;
        $kamar = null;
        $hari = null;
        // Bulan dari ?bulan=YYYY-MM (tautan panah) atau dari dua pilihan ?bln=&thn= (formulir).
        $kodeBulan = (string) $r->query('bulan') ?: ($r->filled(['bln', 'thn']) ? sprintf('%04d-%02d', (int) $r->query('thn'), (int) $r->query('bln')) : '');
        $bulan = $kelompok === 'bulan' ? $this->bulanDipilih($kodeBulan) : null;
        $gagal = false;
        if ($pilih) {
            $svc = new HistoriIse;
            try {
                if ($bulan && $area === 'absensi-mapel') {
                    $hasil = $this->mapelSebulan($svc, $pilih, $bulan['awal'], $bulan['akhir']);
                } elseif ($bulan) {
                    $hasil = $this->sebulan($svc, $pilih, $area, $per, $bulan['awal'], $bulan['akhir']);
                } else {
                    $hasil = $svc->daftar($pilih, $area, $saringan ? 1 : $halaman, $per);
                }
                $hasil['baris'] = $this->rapikan($area, $this->saring($hasil['baris'], $saringan), $pilih);
                if ($saringan) {
                    $hasil['halaman'] = $hasil['halaman_akhir'] = 1;
                }
                // SARINGAN jenis kehadiran (user 15 Nov 2026): kegiatan (asrama, penilaian) & status (harian, asrama).
                // Pilihan disusun dari catatan bulan itu SEBELUM disaring, supaya daftar pilihannya tetap lengkap.
                if ($bulan) {
                    $filter = ['keg' => (string) $r->query('keg'), 'st' => (string) $r->query('st')];
                    $pilihanFilter = [
                        'kegiatan' => in_array($tab, ['asrama', 'penilaian', 'mapel'], true)
                            ? collect($hasil['baris'])->pluck('judul')->unique()->sort()->values()->all() : [],
                        'status' => in_array($tab, ['harian', 'asrama', 'mapel'], true)
                            ? collect($hasil['baris'])->pluck('lencana')->flatten(1)->pluck(1)->unique()
                                ->filter(fn ($k) => isset(AbsensiAsramaService::LABEL_KATEGORI[$k]) && $k !== 'lainnya')
                                ->sortBy(fn ($k) => array_search($k, array_keys(AbsensiAsramaService::LABEL_KATEGORI), true))
                                ->mapWithKeys(fn ($k) => [$k => __(AbsensiAsramaService::LABEL_KATEGORI[$k])])->all() : [],
                    ];
                    if ($filter['keg'] !== '' && in_array($filter['keg'], $pilihanFilter['kegiatan'], true)) {
                        $hasil['baris'] = array_values(array_filter($hasil['baris'], fn ($b) => $b['judul'] === $filter['keg']));
                    } else {
                        $filter['keg'] = '';
                    }
                    if ($filter['st'] !== '' && isset($pilihanFilter['status'][$filter['st']])) {
                        $hasil['baris'] = array_values(array_filter($hasil['baris'],
                            fn ($b) => in_array($filter['st'], array_column($b['lencana'], 1), true)));
                    } else {
                        $filter['st'] = '';
                    }
                }
                $menyaring = isset($filter) && ($filter['keg'] !== '' || $filter['st'] !== '');
                if ($kelompok) {
                    $hari = $this->perHari($hasil['baris']);
                    // Harian & Asrama: SETIAP tanggal bulan itu tampil; yang tanpa catatan diberi keterangan (user 14 Nov 2026).
                    // Saat disaring, hanya hari yang punya catatan cocok.
                    if ($bulan && ! $menyaring && in_array($tab, ['harian', 'asrama'], true)) {
                        $hari = $this->lengkapiHari($hari, $pilih, $tab === 'harian' ? 'sekolah' : 'asrama', $bulan['awal'], $bulan['akhir']);
                    }
                    // Mapel: hari LIBUR (Kalender Libur, cakupan sekolah) yang jadwalnya belum diisi guru = "Hari Libur".
                    if ($bulan && ! $menyaring && $tab === 'mapel') {
                        $hari = $this->liburMapel($hari, $pilih, $bulan['awal'], $bulan['akhir']);
                    }
                }
                if ($tab === 'asrama') {
                    $kamar = $this->kamar($svc->daftar($pilih, 'mutasi-asrama', 1, 10)['baris']);
                }
                if ($tab === 'penilaian') {
                    $ringkasan = $this->ringkasPenilaian($hasil['baris']);
                }
            } catch (HistoriIseGagal $e) {
                Log::warning('Histori ISE gagal dibaca', ['area' => $area, 'santri' => $pilih->id, 'pesan' => $e->getMessage()]);
                $gagal = true;
            }
        }

        $ringkasan ??= null;
        $filter ??= ['keg' => '', 'st' => ''];
        $pilihanFilter ??= ['kegiatan' => [], 'status' => []];

        return view('portal.akademik', compact('menu', 'judul', 'ikon', 'warna', 'tabs', 'tab', 'anak', 'pilih', 'hasil', 'kamar', 'gagal', 'hari', 'bulan',
            'ringkasan', 'filter', 'pilihanFilter'));
    }

    /**
     * Ringkasan sebulan per kegiatan penilaian: berapa kali tiap nilai, urut nilai terbaik dulu.
     *
     * @return list<array{kegiatan:string, nilai:list<array{0:string,1:string,2:int}>}>
     */
    private function ringkasPenilaian(array $baris): array
    {
        $kelompok = [];
        foreach ($baris as $b) {
            [$label, $warna] = $b['lencana'][0] ?? [__('Belum dinilai'), 'lainnya'];
            $kelompok[$b['judul']][$label] ??= [$label, $warna, 0];
            $kelompok[$b['judul']][$label][2]++;
        }
        ksort($kelompok);

        $peringkat = ['hadir' => 0, 'izin' => 1, 'terlambat' => 2, 'tidak_hadir' => 3];

        return array_map(fn ($k, $v) => ['kegiatan' => $k, 'nilai' => collect($v)
            ->sortBy(fn ($n) => sprintf('%d-%s', $peringkat[$n[1]] ?? 9, $n[0]))->values()->all()], array_keys($kelompok), $kelompok);
    }

    /**
     * Tanggal TANPA catatan absen diberi keterangan (keputusan user 14 Nov 2026), urutan kekuatan:
     *  1. Hari libur — Kalender Libur (per jenjang & cakupan); untuk absen SEKOLAH, Sabtu–Ahad otomatis libur.
     *  2. Izin — Perizinan Insidental yang disetujui ERP meliputi tanggal itu (nama jenis izinnya).
     *  3. Sakit — kunjungan Klinik ERP hari itu yang berujung istirahat/dirawat/dirujuk/dijemput.
     *  4. Selain itu "Tidak ada data absen & keterangan" (sebab tak tercatat di mana pun — mis. bolos belum bisa dibedakan).
     * Hari ini ikut hanya bila sudah ada catatannya (pagi hari belum tentu sudah absen).
     */
    private function lengkapiHari(array $hari, Santri $santri, string $cakupan, Carbon $awal, Carbon $akhir): array
    {
        $kemarin = now('Asia/Jakarta')->startOfDay()->subDay();
        $sampai = $akhir->lt($kemarin) ? $akhir->copy() : $kemarin;
        $ada = collect($hari)->keyBy(fn ($h) => $h['tanggal']?->format('Y-m-d'));
        if ($sampai->lt($awal)) {
            return $hari;
        }

        $libur = \App\Models\KalenderLibur::query()->berlaku($santri->kode_jenjang, $cakupan, $awal->format('Y-m-d'), $sampai->format('Y-m-d'))->get();
        $izin = \App\Models\Perizinan::with('tipe:kode,nama')->where('id_santri', $santri->id)->whereIn('status', ['disetujui', 'keluar', 'kembali'])
            ->whereRaw('coalesce(keluar_pada, rencana_keluar) <= ?', [$sampai->copy()->endOfDay()])
            ->whereRaw('coalesce(kembali_pada, rencana_kembali) >= ?', [$awal])->get();
        $klinik = \App\Models\KunjunganKlinik::where('id_santri', $santri->id)
            ->whereIn('tindak_lanjut', ['istirahat_asrama', 'dirawat', 'dirujuk', 'dijemput'])
            ->where('datang_pada', '<=', $sampai->copy()->endOfDay())
            ->whereRaw('coalesce(selesai_pada, datang_pada) >= ?', [$awal])->get();

        for ($t = $awal->copy(); $t->lte($sampai); $t->addDay()) {
            $kunci = $t->format('Y-m-d');
            if ($ada->has($kunci)) {
                continue;
            }
            $ujung = $t->copy()->endOfDay();
            $l = $libur->first(fn ($x) => $x->mulai->format('Y-m-d') <= $kunci && $x->selesai->format('Y-m-d') >= $kunci);
            $z = $izin->first(fn ($x) => ($x->keluar_pada ?? $x->rencana_keluar)->lte($ujung) && ($x->kembali_pada ?? $x->rencana_kembali)->gte($t));
            $k = $klinik->first(fn ($x) => $x->datang_pada->lte($ujung) && ($x->selesai_pada ?? $x->datang_pada)->gte($t));
            $keterangan = match (true) {
                $l !== null => [__('Hari Libur').' — '.$l->nama, 'libur'],
                $cakupan === 'sekolah' && $t->isWeekend() => [__('Hari Libur'), 'libur'],
                $z !== null => [__('Izin').': '.($z->tipe?->nama ?? $z->kode_tipe), 'izin'],
                $k !== null => [__('Sakit').' — '.__(\App\Models\KunjunganKlinik::TINDAK_LANJUT[$k->tindak_lanjut] ?? $k->tindak_lanjut), 'uzur'],
                default => [__('Tidak ada data absen & keterangan'), 'kosong'],
            };
            $ada->put($kunci, ['tanggal' => $t->copy(), 'baris' => [], 'keterangan_hari' => $keterangan]);
        }

        return $ada->sortKeysDesc()->values()->all();
    }

    /**
     * Absensi MAPEL sebulan (ISE 15 Nov 2026): group_by=date + include_empty=true (jadwal yang belum diisi guru ikut,
     * berstatus unmarked), maks 31 hari — date_to inklusif. Diratakan jadi satu baris per mapel per tanggal.
     * Tanggal SESUDAH hari ini dibuang (ISE juga mengirim jadwal yang belum lewat).
     */
    private function mapelSebulan(HistoriIse $svc, Santri $santri, Carbon $awal, Carbon $akhir): array
    {
        $hasil = $svc->daftar($santri, 'absensi-mapel', 1, 31, $awal->format('Y-m-d'), $akhir->format('Y-m-d'),
            ['group_by' => 'date', 'include_empty' => 'true']);
        $hariIni = now('Asia/Jakarta')->format('Y-m-d');
        $baris = [];
        foreach ($hasil['baris'] as $hari) {
            $tgl = substr((string) ($hari['tanggal'] ?? ''), 0, 10);
            if ($tgl === '' || $tgl > $hariIni) {
                continue;
            }
            foreach ((array) ($hari['mapel'] ?? []) as $m) {
                if (is_array($m)) {
                    $baris[] = $m + ['attendance_date' => $tgl];
                }
            }
        }
        $hasil['baris'] = $baris;
        $hasil['halaman'] = $hasil['halaman_akhir'] = 1;

        return $hasil;
    }

    /** Status absensi mapel → [label, kategori]. unmarked = guru belum mengisi — BUKAN alpa (pesan ISE). */
    private function lencanaMapel(string $status, ?string $tiba): array
    {
        return match ($status) {
            'present' => [__('Hadir'), 'hadir'],
            'late' => [__('Terlambat').(filled($tiba) ? ' · '.__('tiba :jam', ['jam' => $this->jamPendek($tiba)]) : ''), 'terlambat'],
            'excused' => [__('Izin/Sakit'), 'izin'],
            'absent' => [__('Alpa'), 'tidak_hadir'],
            default => [__('Belum ada absen mapel'), 'lainnya'],
        };
    }

    /** Hari libur sekolah (Kalender Libur) yang jadwal mapelnya belum diisi sama sekali → kartu "Hari Libur". */
    private function liburMapel(array $hari, Santri $santri, Carbon $awal, Carbon $akhir): array
    {
        $libur = \App\Models\KalenderLibur::query()->berlaku($santri->kode_jenjang, 'sekolah', $awal->format('Y-m-d'), $akhir->format('Y-m-d'))->get();
        if ($libur->isEmpty()) {
            return $hari;
        }

        return array_map(function (array $h) use ($libur) {
            $kunci = $h['tanggal']?->format('Y-m-d');
            $l = $kunci ? $libur->first(fn ($x) => $x->mulai->format('Y-m-d') <= $kunci && $x->selesai->format('Y-m-d') >= $kunci) : null;
            $semuaKosong = collect($h['baris'])->every(fn ($b) => ($b['lencana'][0][1] ?? null) === 'lainnya');
            if ($l && $semuaKosong) {
                $h['baris'] = [];
                $h['keterangan_hari'] = [__('Hari Libur').' — '.$l->nama, 'libur'];
            }

            return $h;
        }, $hari);
    }

    /** Batas paling awal yang bisa dipilih wali (data ISE paling tua yang diketahui: 2025). */
    private const BULAN_PALING_AWAL = '2025-01';

    /**
     * ?bulan=YYYY-MM → rentang bulan itu. Bawaan & batas atas = bulan berjalan; tak boleh sebelum BULAN_PALING_AWAL.
     *
     * @return array{kode:string, awal:Carbon, akhir:Carbon, sebelum:?string, sesudah:?string, tahun:list<int>}
     */
    private function bulanDipilih(string $kode): array
    {
        $kini = now('Asia/Jakarta')->startOfMonth();
        $paling = Carbon::createFromFormat('Y-m-d', self::BULAN_PALING_AWAL.'-01', 'Asia/Jakarta')->startOfMonth();
        $awal = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $kode)
            ? Carbon::createFromFormat('Y-m-d', $kode.'-01', 'Asia/Jakarta')->startOfMonth() : $kini->copy();
        $awal = $awal->gt($kini) ? $kini->copy() : ($awal->lt($paling) ? $paling->copy() : $awal);

        return [
            'kode' => $awal->format('Y-m'), 'awal' => $awal, 'akhir' => $awal->copy()->endOfMonth()->startOfDay(),
            'sebelum' => $awal->gt($paling) ? $awal->copy()->subMonth()->format('Y-m') : null,
            'sesudah' => $awal->lt($kini) ? $awal->copy()->addMonth()->format('Y-m') : null,
            'tahun' => range((int) $kini->format('Y'), (int) $paling->format('Y')),
        ];
    }

    /**
     * SELURUH catatan satu bulan: semua halaman ISE dalam rentang itu (paling banyak 10 × $per, pengaman).
     * date_to ISE ternyata TIDAK menyertakan tanggal itu sendiri (diukur 15 Nov 2026: 6→6 Nov = 0 catatan, 6→7 Nov =
     * 11 catatan tgl 6) — jadi diminta s.d. HARI SESUDAHNYA, lalu disaring sendiri ke dalam bulan ini.
     */
    private function sebulan(HistoriIse $svc, Santri $santri, string $area, int $per, Carbon $awal, Carbon $akhir): array
    {
        $dari = $awal->format('Y-m-d');
        $sampai = $akhir->copy()->addDay()->format('Y-m-d');
        $hasil = $svc->daftar($santri, $area, 1, $per, $dari, $sampai);
        for ($h = 2; $hasil['dikenal'] && $h <= min(10, $hasil['halaman_akhir']); $h++) {
            $hasil['baris'] = [...$hasil['baris'], ...$svc->daftar($santri, $area, $h, $per, $dari, $sampai)['baris']];
        }
        $batas = $akhir->format('Y-m-d');
        $hasil['baris'] = array_values(array_filter($hasil['baris'], function (array $b) use ($dari, $batas) {
            $tgl = substr((string) ($b['date'] ?? $b['attendance_date'] ?? $b['check_in_at'] ?? ''), 0, 10);

            return $tgl === '' || ($tgl >= $dari && $tgl <= $batas);
        }));
        $hasil['halaman'] = $hasil['halaman_akhir'] = 1;

        return $hasil;
    }

    /**
     * Kelompok per tanggal (terbaru dulu); di dalam satu hari berurutan menurut jam.
     *
     * @return list<array{tanggal: Carbon, baris: list<array>}>
     */
    private function perHari(array $baris): array
    {
        $kelompok = [];
        foreach ($baris as $b) {
            $kunci = $b['waktu']?->format('Y-m-d') ?? '0000-00-00';
            $kelompok[$kunci] ??= ['tanggal' => $b['waktu']?->copy()->startOfDay(), 'baris' => []];
            $kelompok[$kunci]['baris'][] = $b;
        }
        krsort($kelompok);
        foreach ($kelompok as &$k) {
            // Urut menurut jam kegiatan bila ada (asrama), selain itu jam catatan.
            usort($k['baris'], fn ($a, $b) => (($a['urut'] ?? $a['waktu'])?->timestamp ?? 0) <=> (($b['urut'] ?? $b['waktu'])?->timestamp ?? 0));
        }

        return array_values($kelompok);
    }

    /** @param list<array> $baris */
    private function saring(array $baris, ?string $saringan): array
    {
        $rapor = fn (array $b) => str_starts_with(mb_strtolower(trim((string) ($b['type_name'] ?? ''))), 'rapor');

        return array_values(match ($saringan) {
            'rapor' => array_filter($baris, $rapor),
            'prestasi' => array_filter($baris, fn ($b) => ! $rapor($b)),
            // Laporan musyrif & umpan balik guru yang masih draf belum untuk wali.
            'final' => array_filter($baris, fn ($b) => mb_strtolower((string) ($b['status'] ?? '')) !== 'draft'),
            'absen_asrama' => array_filter($baris, fn ($b) => self::kelompokAsrama($b) !== 'penilaian'),
            'penilaian' => array_filter($baris, fn ($b) => self::kelompokAsrama($b) === 'penilaian'),
            default => $baris,
        });
    }

    /**
     * Bentuk seragam untuk tampilan.
     *
     * @return list<array{judul:string, keterangan:?string, waktu:?Carbon, hanya_tanggal:bool, lencana:list<array{0:string,1:string}>, nilai:?string, isi:?string}>
     */
    private function rapikan(string $area, array $baris, Santri $santri): array
    {
        $hasil = array_map(fn (array $b) => match ($area) {
            'harian' => [
                'judul' => __('Kehadiran sekolah'), 'keterangan' => null,
                'waktu' => $this->waktu($b['date'] ?? null), 'hanya_tanggal' => true,
                'lencana' => array_values(array_filter([
                    $this->lencana($b['morning_status'] ?? null, __('Pagi'), $b['morning_scanned_at'] ?? null),
                    $this->lencana($b['evening_status'] ?? null, __('Sore'), $b['evening_scanned_at'] ?? null),
                ])),
                'nilai' => null, 'isi' => null,
            ],
            'asrama' => self::kelompokAsrama($b) === 'penilaian' ? [
                // PENILAIAN: nilai apa adanya (A–D / predikat ujian) dengan warna tingkatnya — BUKAN kehadiran.
                'judul' => $this->namaKegiatan($b),
                'keterangan' => $this->nama($b, 'dormitory_name', 'dormitory_id', __('Asrama')),
                'waktu' => $this->waktu($this->gabung($b['attendance_date'] ?? null, $b['attendance_time'] ?? null)),
                'hanya_tanggal' => true,
                'lencana' => array_values(array_filter([$this->lencanaNilai($b['status_raw'] ?? $b['status'] ?? null)])), 'nilai' => null, 'isi' => null,
            ] : [
                'judul' => $this->namaKegiatan($b),
                'keterangan' => $this->nama($b, 'dormitory_name', 'dormitory_id', __('Asrama')),
                // attendance_time = jam PENCATATAN (input musyrif sering sekaligus malam hari) → tak ditampilkan sebagai jam
                // kegiatan. Yang ditampilkan: jam JADWAL kegiatan (attendance_type_time, ISE 15 Nov 2026); untuk absen kartu
                // RFID juga jam tempel kartunya. `method` dari ISE; cadangan: catatan "Terminal: …".
                'waktu' => $this->waktu($this->gabung($b['attendance_date'] ?? null, $b['attendance_time'] ?? null)),
                'hanya_tanggal' => true,
                'jam' => $this->jamPendek($b['attendance_type_time'] ?? null),
                'sumber' => $this->metode($b) === 'rfid' ? __('Kartu RFID') : __('Dicatat musyrif'),
                // Jam tap kartu = created_at (saat catatan DIBUAT oleh terminal), BUKAN attendance_time yang ikut berubah saat
                // musyrif menyunting (contoh: tap 03:54 → attendance_time 15:00). Hanya untuk absen kartu RFID (user 15 Nov 2026).
                'jam_kartu' => $this->metode($b) === 'rfid' ? $this->jamPendek(substr((string) ($b['created_at'] ?? ''), 11)) : null,
                'urut' => $this->waktu($this->gabung($b['attendance_date'] ?? null, $b['attendance_type_time'] ?? $b['attendance_time'] ?? null)),
                'lencana' => array_values(array_filter([self::kelompokAsrama($b) === 'perizinan'
                    ? $this->lencanaNetral($b['status_raw'] ?? $b['status'] ?? null)
                    : $this->lencanaRinci($b['status'] ?? null, $b['status_raw'] ?? null)])), 'nilai' => null, 'isi' => null,
            ],
            // Satu mapel pada satu tanggal (sudah diratakan oleh mapelSebulan). Jam = jadwal pelajaran, bukan created_at.
            'absensi-mapel' => [
                'judul' => (string) ($b['subject_name'] ?? $b['subject']['name'] ?? __('Mata pelajaran')),
                'keterangan' => null,
                'sumber' => implode(' · ', array_filter([
                    filled($b['schedule_start_time'] ?? null) ? $this->jamPendek($b['schedule_start_time']).'–'.$this->jamPendek($b['schedule_end_time'] ?? null) : null,
                    $b['teacher_name'] ?? $b['teacher']['name'] ?? null,
                ])) ?: null,
                'waktu' => $this->waktu($b['attendance_date'] ?? null), 'hanya_tanggal' => true,
                'urut' => $this->waktu($this->gabung($b['attendance_date'] ?? null, $b['schedule_start_time'] ?? null)),
                'lencana' => [$this->lencanaMapel((string) ($b['status'] ?? ''), $b['check_in_time'] ?? null)],
                'nilai' => null, 'isi' => $this->teks($b['notes'] ?? null),
            ],
            'ekstrakurikuler-absen' => [
                'judul' => $this->nama($b, 'extracurricular_name', 'extracurricular_id', __('Ekskul')), 'keterangan' => null,
                'waktu' => $this->waktu($this->gabung($b['attendance_date'] ?? null, $b['check_in_time'] ?? null)), 'hanya_tanggal' => false,
                'lencana' => array_values(array_filter([$this->lencana($b['status'] ?? null)])), 'nilai' => null, 'isi' => null,
            ],
            'ekstrakurikuler-nilai' => [
                'judul' => $this->nama($b, 'extracurricular_name', 'extracurricular_id', __('Ekskul')),
                'keterangan' => $this->nama($b, 'assessment_type_name', 'assessment_type_id', __('Penilaian')),
                'waktu' => $this->waktu($b['assessment_date'] ?? null), 'hanya_tanggal' => true, 'lencana' => [],
                'nilai' => $this->skor($b['score'] ?? null, $b['max_score'] ?? null), 'isi' => $this->teks($b['notes'] ?? null),
            ],
            'sertifikat' => [
                'judul' => (string) ($b['type_name'] ?? __('Sertifikat')), 'keterangan' => null,
                'waktu' => $this->waktu($b['issued_at'] ?? null), 'hanya_tanggal' => true, 'lencana' => [], 'nilai' => null, 'isi' => null,
                // PDF diambil lewat ERP (kunci baca tak pernah ke browser) — PortalAkademikController::berkas.
                'berkas' => filled($b['id'] ?? null) && (filled($b['file_url'] ?? null) || filled($b['file_path'] ?? null))
                    ? route('portal.berkas_sekolah', ['id' => $b['id'], 'anak' => $santri->id]) : null,
            ],
            'feedback' => [
                'judul' => (string) ($b['title'] ?? __('Umpan balik')),
                'keterangan' => implode(' · ', array_filter([
                    filled($b['teacher_name'] ?? null) ? (string) $b['teacher_name'] : null,
                    filled($b['category'] ?? null) ? __(self::KATEGORI_UMPAN_BALIK[$b['category']] ?? ucfirst((string) $b['category'])) : null,
                ])) ?: null,
                'waktu' => $this->waktu($b['created_at'] ?? null), 'hanya_tanggal' => true,
                'lencana' => filled($b['type'] ?? null) ? [[__(self::JENIS_UMPAN_BALIK[$b['type']] ?? ucfirst((string) $b['type'])),
                    match ($b['type']) { 'positive' => 'hadir', 'negative', 'concern', 'improvement' => 'terlambat', default => 'lainnya' }]] : [],
                'nilai' => null, 'isi' => $this->teks($b['content'] ?? null),
            ],
            'laporan-asrama' => [
                'judul' => __('Laporan asrama').(filled($b['semester'] ?? null) ? ' — '.$b['semester'] : ''),
                'keterangan' => $this->periode($b['date_from'] ?? null, $b['date_to'] ?? null),
                'waktu' => $this->waktu($b['report_date'] ?? null), 'hanya_tanggal' => true,
                'lencana' => filled($b['overall_grade_en'] ?? null) || filled($b['overall_grade_ar'] ?? null)
                    ? [[(string) (app()->getLocale() === 'ar' ? ($b['overall_grade_ar'] ?? $b['overall_grade_en']) : ($b['overall_grade_en'] ?? $b['overall_grade_ar'])), 'hadir']] : [],
                'nilai' => $this->skor($b['average_score'] ?? null, null), 'isi' => null,
            ],
            'event' => [
                'judul' => $this->nama($b, 'event_name', 'event_id', __('Kegiatan')),
                'keterangan' => filled($b['location'] ?? null) ? (string) $b['location'] : null,
                'waktu' => $this->waktu($b['check_in_at'] ?? $b['created_at'] ?? null), 'hanya_tanggal' => false,
                'lencana' => array_values(array_filter([$this->lencana($b['status'] ?? null)])), 'nilai' => null, 'isi' => null,
            ],
            // nilai-semester, penilaian, halaqah: belum ada contoh isi dari ISE (kosong pada santri yang dicoba) — bentuk umum.
            default => [
                'judul' => (string) ($b['subject_name'] ?? $b['subject'] ?? $b['name'] ?? $b['title'] ?? $b['halaqah_name'] ?? __('Catatan')),
                'keterangan' => filled($b['semester'] ?? null) ? (string) $b['semester'] : null,
                'waktu' => $this->waktu($b['attendance_date'] ?? $b['date'] ?? $b['assessment_date'] ?? $b['created_at'] ?? null),
                'hanya_tanggal' => true,
                'lencana' => array_values(array_filter([$this->lencana($b['status'] ?? null)])),
                'nilai' => $this->skor($b['final_score'] ?? $b['score'] ?? $b['grade'] ?? null, $b['max_score'] ?? null),
                'isi' => $this->teks($b['notes'] ?? $b['description'] ?? null),
            ],
        }, $baris);

        return $area === 'asrama' ? $this->terapkanIzin($hasil, $santri) : $hasil;
    }

    /** Tidak hadir di dalam Perizinan Insidental yang disetujui ERP → tampil "Izin" (sama seperti menu Kehadiran lama). */
    private function terapkanIzin(array $hasil, Santri $santri): array
    {
        $waktu = array_values(array_filter(array_column($hasil, 'waktu')));
        if ($waktu === []) {
            return $hasil;
        }
        $izin = AbsensiAsramaService::izinDalam($santri->id, min($waktu)->copy()->timezone(config('app.timezone')), max($waktu)->copy()->timezone(config('app.timezone')));
        if ($izin->isEmpty()) {
            return $hasil;
        }

        return array_map(function (array $h) use ($izin) {
            if (! $h['waktu'] || ($h['lencana'][0][1] ?? null) !== 'tidak_hadir') {
                return $h;
            }
            $dalam = $izin->contains(fn ($z) => ($z->keluar_pada ?? $z->rencana_keluar)->lte($h['waktu'])
                && ($z->kembali_pada ?? $z->rencana_kembali)->gte($h['waktu']));
            if ($dalam) {
                $h['lencana'][0] = [__('Izin'), 'izin'];
            }

            return $h;
        }, $hasil);
    }

    /** Kamar sekarang = riwayat mutasi tanpa tanggal selesai. */
    private function kamar(array $mutasi): ?array
    {
        $riwayat = array_map(fn (array $m) => [
            'nama' => $this->nama($m, 'dormitory_name', 'dormitory_id', __('Asrama')),
            'mulai' => $this->waktu($m['start_date'] ?? null), 'selesai' => $this->waktu($m['end_date'] ?? null),
        ], $mutasi);
        if ($riwayat === []) {
            return null;
        }
        $kini = collect($riwayat)->first(fn ($k) => $k['selesai'] === null);

        return ['kini' => $kini, 'riwayat' => $riwayat];
    }

    /** [label, kategori] untuk status absen; kategori memakai pemetaan status ISE yang sama dengan menu Kehadiran lama. */
    private function lencana(?string $status, ?string $awalan = null, ?string $jam = null): ?array
    {
        if (! filled($status)) {
            return null;
        }
        $kategori = AbsensiAsramaService::kategori($status);
        $label = $kategori === 'lainnya' ? ucfirst((string) $status) : __(AbsensiAsramaService::LABEL_KATEGORI[$kategori]);
        $jamTeks = filled($jam) ? ' '.rescue(fn () => Carbon::parse($jam, 'Asia/Jakarta')->format('H:i'), '', false) : '';

        return [trim(($awalan ? $awalan.': ' : '').$label.$jamTeks), $kategori];
    }

    /**
     * Lencana absen asrama dengan status RINCI ISE (status_raw: "Setelah Adzan", "Masbuq", "Tidak Jama'ah", "Haid", …):
     * kategori dari status rinci bila dikenali, label "Terlambat · Masbuq". Haid tetap tampil "Uzur" saja.
     */
    private function lencanaRinci(?string $status, ?string $rinci): ?array
    {
        $dasar = $this->lencana($status);
        if (! filled($rinci)) {
            return $dasar;
        }
        $kecil = mb_strtolower(trim($rinci));
        // Sebagian status rinci dipetakan ISE ke enum yang keliru ("Tidak Hadir" → excused) — kategori ditetapkan di sini.
        $kategori = config('ise_asrama.kategori_tambahan.'.$kecil) ?? AbsensiAsramaService::kategori($rinci);
        $kategori = $kategori === 'lainnya' ? ($dasar[1] ?? 'lainnya') : $kategori;
        $label = __(AbsensiAsramaService::LABEL_KATEGORI[$kategori] ?? 'Lainnya');
        $rinciId = $this->terjemahStatus($rinci);
        $umum = ['present', 'absent', 'late', 'excused', 'hadir', 'tidak hadir', 'terlambat', 'izin'];
        if ($kategori !== 'uzur' && ! in_array($kecil, $umum, true) && mb_strtolower($rinciId) !== mb_strtolower($label)) {
            $label .= ' · '.$rinciId;
        }

        return [$label, $kategori];
    }

    /**
     * Nilai PENILAIAN asrama → [label, warna]. Warna dari tingkat nilainya (A hijau · B biru · C kuning · D merah;
     * ujian Mumtaz…Rasib), BUKAN dari enum kehadiran ISE yang keliru untuk jenis ini.
     */
    private function lencanaNilai(?string $nilai): ?array
    {
        if (! filled($nilai)) {
            return null;
        }
        $teks = trim($nilai);
        $ujian = ['excellent' => ['Mumtaz', 'hadir'], 'very good' => ['Jayyid Jiddan', 'izin'], 'good' => ['Jayyid', 'izin'],
            'passable' => ['Maqbul', 'terlambat'], 'failed' => ['Rasib', 'tidak_hadir']];
        foreach ($ujian as $kunci => [$nama, $warna]) {
            if (preg_match('/\b'.preg_quote($kunci, '/').'\b\s*\(([^)]*)\)/i', $teks, $m)) {
                return [__($nama).' ('.str_replace('-', '–', $m[1]).')', $warna];
            }
        }
        if (preg_match('/^([A-D])\b/i', $teks, $m)) {
            return [$teks, ['A' => 'hadir', 'B' => 'izin', 'C' => 'terlambat', 'D' => 'tidak_hadir'][strtoupper($m[1])]];
        }

        return [$this->terjemahStatus($teks), $this->lencana($teks)[1] ?? 'lainnya'];
    }

    /** Kunjungan/kepulangan: label apa adanya (diterjemahkan), warna netral — enum ISE-nya tak bermakna kehadiran. */
    private function lencanaNetral(?string $status): ?array
    {
        return filled($status) ? [$this->terjemahStatus($status), 'lainnya'] : null;
    }

    private function terjemahStatus(string $status): string
    {
        $id = config('ise_asrama.status.'.mb_strtolower(trim($status)));

        return $id !== null ? __($id) : trim($status);
    }

    /** Nama kegiatan asrama berbahasa Indonesia (config ise_asrama); jenis tak terdaftar = nama asli ISE. */
    private function namaKegiatan(array $b): string
    {
        $nama = config('ise_asrama.kegiatan.'.(int) ($b['attendance_type_id'] ?? 0).'.0');

        return $nama !== null ? __($nama) : $this->nama($b, 'attendance_type_name', 'attendance_type_id', __('Sesi'));
    }

    /** rfid | manual — kolom `method` ISE; cadangan dari catatan "Terminal: …". */
    private function metode(array $b): string
    {
        if (in_array($b['method'] ?? null, ['rfid', 'manual'], true)) {
            return $b['method'];
        }

        return str_starts_with(trim((string) ($b['notes'] ?? '')), 'Terminal') ? 'rfid' : 'manual';
    }

    private function jamPendek(?string $jam): ?string
    {
        return filled($jam) && preg_match('/^(\d{1,2}):(\d{2})/', trim($jam), $m) ? sprintf('%02d:%s', $m[1], $m[2]) : null;
    }

    private function nama(array $b, string $kolomNama, string $kolomId, string $jenis): string
    {
        if (filled($b[$kolomNama] ?? null)) {
            return (string) $b[$kolomNama];
        }

        return filled($b[$kolomId] ?? null) ? $jenis.' #'.$b[$kolomId] : $jenis;
    }

    private function gabung(?string $tanggal, ?string $jam): ?string
    {
        return filled($tanggal) ? substr($tanggal, 0, 10).(filled($jam) ? ' '.$jam : '') : null;
    }

    /** Waktu ISE tersimpan sebagai waktu lokal (WIB) tanpa zona. */
    private function waktu(mixed $nilai): ?Carbon
    {
        return filled($nilai) ? rescue(fn () => Carbon::parse((string) $nilai, 'Asia/Jakarta'), null, false) : null;
    }

    private function periode(?string $dari, ?string $sampai): ?string
    {
        $a = $this->waktu($dari);
        $b = $this->waktu($sampai);

        return $a && $b ? $a->translatedFormat('j M Y').' – '.$b->translatedFormat('j M Y') : null;
    }

    private function skor(mixed $nilai, mixed $maks): ?string
    {
        if (! filled($nilai)) {
            return null;
        }
        $f = fn ($v) => is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',') : (string) $v;

        return $f($nilai).(filled($maks) ? ' / '.$f($maks) : '');
    }

    private function teks(mixed $nilai): ?string
    {
        return filled($nilai) ? trim((string) $nilai) : null;
    }
}
