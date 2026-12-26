<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\AbsensiBulan;
use App\Models\Hrd\AturanAbsen;
use App\Models\Hrd\HariLibur;
use App\Models\Hrd\Izin;
use App\Models\Hrd\KoreksiAbsen;
use App\Models\Hrd\NomorAbsen;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\PolaKerja;
use App\Models\Hrd\RekapAbsensi;
use App\Models\Karyawan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * REKAP ABSENSI KARYAWAN (HRD Lanjutan tahap E). Tanpa brankas: tak ada angka gaji di sini.
 *
 * Status tiap hari ditentukan berurutan: koreksi petugas → hari libur → izin yang disetujui → tak wajib absen →
 * tap mesin → belum/tanpa keterangan. Selama bulannya terbuka rekap SELALU dihitung ulang dari sumbernya; saat dikunci
 * hasilnya disalin ke `hrd_rekap_absensi`, dan hanya salinan itulah yang dibaca slip gaji.
 *
 * Sif malam (jam pulang ≤ jam masuk) berakhir keesokan harinya: tap pagi sampai BATAS_PULANG sesudah jam pulang
 * dihitung milik hari sebelumnya.
 */
final class Absensi
{
    public const KUNCI_AWAL = 'absensi_tanggal_awal';

    public const KUNCI_BATASI = 'absensi_batasi';

    public const STATUS = ['hadir' => 'Hadir', 'dinas' => 'Dinas luar', 'sakit' => 'Sakit', 'izin' => 'Izin', 'cuti' => 'Cuti',
        'alpa' => 'Tanpa keterangan', 'libur' => 'Libur', 'belum' => 'Belum ada data'];

    public const STATUS_KOREKSI = ['hadir', 'dinas', 'sakit', 'izin', 'cuti', 'alpa', 'libur'];

    private const JUMLAH = ['hari_kerja', 'hadir', 'dinas', 'sakit', 'izin', 'cuti', 'alpa', 'telat_kali', 'telat_menit', 'pulang_cepat_kali', 'tap_kurang'];

    /** Dua tap berjarak kurang dari ini dianggap satu kali tap (menit). */
    private const TAP_KEMBAR = 5;

    /** Sif malam: tap paling lambat sekian menit sesudah jam pulang masih milik hari kemarin. */
    private const BATAS_PULANG = 240;

    // ── Periode ───────────────────────────────────────────────────────

    /** Tanggal awal periode absensi (1 = bulan kalender; 21 = tanggal 21 bulan lalu s.d. tanggal 20). */
    public static function tanggalAwal(): int
    {
        return min(28, max(1, (int) (PengaturanHrd::nilai(self::KUNCI_AWAL) ?? 1)));
    }

    public static function batasi(): bool
    {
        return PengaturanHrd::nilai(self::KUNCI_BATASI) !== '0';
    }

    /** @return array{0:Carbon,1:Carbon} hari pertama & terakhir absensi untuk gaji bulan itu */
    public static function rentang(CarbonInterface $periode): array
    {
        $awal = Carbon::parse($periode->format('Y-m-01'));
        if ($b = AbsensiBulan::find($awal->toDateString())) {
            return [$b->mulai->copy(), $b->selesai->copy()];
        }
        $t = self::tanggalAwal();
        [$mulai, $selesai] = $t === 1 ? [$awal->copy(), $awal->copy()->endOfMonth()->startOfDay()]
            : [$awal->copy()->subMonth()->day($t), $awal->copy()->day($t - 1)];
        // Setelan tanggal awal yang diganti tak boleh membuat hari terlewat atau terhitung dua kali.
        $lalu = AbsensiBulan::find($awal->copy()->subMonth()->toDateString());
        if ($lalu && $lalu->selesai->lt($selesai)) {
            $mulai = $lalu->selesai->copy()->addDay();
        }

        return [$mulai, $selesai];
    }

    public static function terkunci(CarbonInterface $periode): bool
    {
        return AbsensiBulan::whereKey($periode->format('Y-m-01'))->exists();
    }

    /** Dipanggil di dalam gembok(): menolak perubahan yang menyentuh hari yang sudah dikunci. */
    public static function pastikanTerbuka(string $dari, string $sampai): void
    {
        $b = AbsensiBulan::whereDate('mulai', '<=', $sampai)->whereDate('selesai', '>=', $dari)->orderBy('mulai')->first();
        if ($b) {
            throw new AppException(422, 'Absensi '.PaketGaji::namaBulan($b->periode)." ({$b->mulai->format('d/m')}–{$b->selesai->format('d/m')}) sudah dikunci.");
        }
    }

    /** Semua perubahan absensi antre pada satu gembok, supaya penguncian tak pernah menyalin data setengah jadi. */
    public static function gembok(callable $f): mixed
    {
        return DB::transaction(function () use ($f) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('hrd-absensi')]);

            return $f();
        });
    }

    // ── Hitungan ──────────────────────────────────────────────────────

    /**
     * Rekap langsung dari sumbernya (tap, izin, koreksi), tak peduli terkunci atau tidak.
     *
     * @return array<string,array{karyawan:Karyawan,jumlah:array<string,int>,pelanggaran:list<array<string,mixed>>,hari:array<string,array<string,mixed>>,tap:int,tanpa_nomor:bool}>
     */
    public static function hitung(CarbonInterface $periode, ?Collection $karyawan = null): array
    {
        [$mulai, $selesai] = self::rentang($periode);
        $karyawan ??= Penggajian::karyawanLayak($periode);
        $kode = $karyawan->pluck('kode')->all();
        $pola = PolaKerja::all()->keyBy('id');
        $bawaan = $pola->firstWhere('bawaan', true);
        $libur = HariLibur::whereDate('mulai', '<=', $selesai->toDateString())->whereDate('selesai', '>=', $mulai->toDateString())->get();
        $izin = Izin::where('status', 'disetujui')->whereIn('kode_karyawan', $kode)->whereDate('mulai', '<=', $selesai->toDateString())
            ->whereDate('selesai', '>=', $mulai->toDateString())->orderBy('id')->get()->groupBy('kode_karyawan');
        $koreksi = KoreksiAbsen::whereIn('kode_karyawan', $kode)->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])->get()
            ->groupBy('kode_karyawan')->map(fn ($g) => $g->keyBy(fn ($k) => $k->tanggal->toDateString()));
        $tap = DB::table('hrd_tap_absen')->whereIn('kode_karyawan', $kode)
            ->where('waktu', '>=', $mulai->toDateString())->where('waktu', '<', $selesai->copy()->addDays(2)->toDateString())
            ->distinct()->orderBy('kode_karyawan')->orderBy('waktu')->get(['kode_karyawan', 'waktu'])->groupBy('kode_karyawan');
        $bernomor = NomorAbsen::whereIn('kode_karyawan', $kode)->pluck('kode_karyawan')->flip();
        $aturan = AturanAbsen::orderByDesc('lebih_dari')->get()->groupBy('jenis');
        $hariIni = Carbon::today();

        $hasil = [];
        foreach ($karyawan as $k) {
            $p = $pola[$k->id_pola_kerja] ?? $bawaan;
            $punya = self::bagiTap($tap[$k->kode] ?? collect(), $p);
            $dari = $k->tanggal_masuk ? $k->tanggal_masuk->max($mulai)->copy() : $mulai->copy();
            $sampai = $k->tanggal_keluar ? $k->tanggal_keluar->min($selesai)->copy() : $selesai->copy();
            $r = ['karyawan' => $k, 'jumlah' => array_fill_keys(self::JUMLAH, 0), 'pelanggaran' => [], 'hari' => [], 'tap' => 0, 'tanpa_nomor' => false];
            for ($t = $dari; $t->lte($sampai); $t->addDay()) {
                $tgl = $t->toDateString();
                $h = self::hari($t, $k, $p, $punya[$tgl] ?? [], $izin[$k->kode] ?? collect(), $koreksi[$k->kode][$tgl] ?? null, $libur, $hariIni);
                $r['hari'][$tgl] = $h;
                $r['tap'] += $h['tap'];
                self::jumlahkan($r, $h, $aturan);
            }
            $r['pelanggaran'] = array_values($r['pelanggaran']);
            $r['tanpa_nomor'] = ! $k->bebas_absen && $r['tap'] === 0 && ! isset($bernomor[$k->kode]) && $r['jumlah']['alpa'] > 0;
            $hasil[$k->kode] = $r;
        }

        return $hasil;
    }

    /** Rekap untuk layar: salinan bila sudah dikunci, hitungan langsung bila belum. Bentuknya sama dengan hitung(). */
    public static function rekap(CarbonInterface $periode): array
    {
        if (! self::terkunci($periode)) {
            return self::hitung($periode);
        }
        $rows = RekapAbsensi::whereDate('periode', $periode->format('Y-m-01'))->get();
        $karyawan = Karyawan::with('bagian')->whereIn('kode', $rows->pluck('kode_karyawan'))->get()->keyBy('kode');

        return $rows->sortBy(fn ($r) => $karyawan[$r->kode_karyawan]->nama)->mapWithKeys(fn ($r) => [$r->kode_karyawan => [
            'karyawan' => $karyawan[$r->kode_karyawan], 'jumlah' => $r->jumlah, 'pelanggaran' => $r->pelanggaran, 'hari' => $r->hari,
            'tap' => 0, 'tanpa_nomor' => false]])->all();
    }

    /** @return array<string,list<Carbon>> tanggal kerja => tap berurutan */
    private static function bagiTap(Collection $tap, ?PolaKerja $p): array
    {
        $hasil = [];
        foreach ($tap as $x) {
            $w = Carbon::parse($x->waktu);
            $kemarin = $w->copy()->subDay()->startOfDay();
            $j = self::jadwal($p, $kemarin);
            $milik = $j && $j[1]->gt($kemarin->copy()->endOfDay()) && $w->lte($j[1]->copy()->addMinutes(self::BATAS_PULANG)) ? $kemarin : $w;
            $hasil[$milik->toDateString()][] = $w;
        }

        return $hasil;
    }

    /** Jam masuk & pulang pola pada tanggal itu; null bila bukan hari kerja atau jamnya belum diisi. @return array{0:Carbon,1:Carbon}|null */
    private static function jadwal(?PolaKerja $p, CarbonInterface $t): ?array
    {
        $jam = $p?->jam[$t->isoWeekday()] ?? null;
        if (! $jam || ! in_array($t->isoWeekday(), $p->hari, true)) {
            return null;
        }
        $masuk = Carbon::parse($t->toDateString().' '.$jam[0]);
        $pulang = Carbon::parse($t->toDateString().' '.$jam[1]);

        return [$masuk, $pulang->lte($masuk) ? $pulang->addDay() : $pulang];
    }

    /** @param list<Carbon> $tap */
    private static function hari(CarbonInterface $t, Karyawan $k, ?PolaKerja $p, array $tap, Collection $izin, ?KoreksiAbsen $kor, Collection $libur, Carbon $hariIni): array
    {
        $liburNama = $libur->first(fn ($l) => $l->mulai->lte($t) && $l->selesai->gte($t))?->nama;
        $kerja = $liburNama === null && in_array($t->isoWeekday(), $p?->hari ?? [1, 2, 3, 4, 5], true);
        $jadwal = $kerja ? self::jadwal($p, $t) : null;
        $h = ['status' => 'libur', 'kerja' => $kerja, 'jadwal' => $jadwal ? [$jadwal[0]->format('H:i'), $jadwal[1]->format('H:i')] : null, 'masuk' => null, 'pulang' => null,
            'telat' => 0, 'pulang_cepat' => 0, 'kurang' => false, 'ket' => $liburNama, 'koreksi' => null, 'tap' => count($tap)];
        [$masuk, $pulang] = self::masukPulang($tap, $jadwal);

        if ($kor) {
            // Jam pada koreksi menggantikan tap; kosong berarti hadir tanpa penilaian telat.
            $masuk = $kor->masuk ? Carbon::parse($t->toDateString().' '.$kor->masuk) : null;
            $pulang = $kor->pulang ? Carbon::parse($t->toDateString().' '.$kor->pulang) : null;
            if ($pulang && $jadwal && $jadwal[1]->isSameDay($t->copy()->addDay()) && $pulang->lt($jadwal[0])) {
                $pulang->addDay();
            }
            $h = ['status' => $kor->status, 'ket' => $kor->alasan, 'koreksi' => $kor->id] + $h;
            $hadir = $kor->status === 'hadir';

            return $hadir ? self::nilaiJam($h, $masuk, $pulang, $jadwal, false, false) : $h;
        }
        if (! $kerja) {
            return ['masuk' => $masuk?->format('H:i'), 'pulang' => $pulang?->format('H:i')] + $h;
        }
        $berlaku = $izin->filter(fn ($i) => $i->mulai->lte($t) && $i->selesai->gte($t));
        if ($penuh = $berlaku->first(fn ($i) => in_array($i->jenis, Izin::SEHARIAN, true))) {
            return ['status' => $penuh->jenis, 'ket' => $penuh->keterangan, 'masuk' => $masuk?->format('H:i'), 'pulang' => $pulang?->format('H:i')] + $h;
        }
        if ($k->bebas_absen) {
            return ['status' => $t->gt($hariIni) ? 'belum' : 'hadir', 'ket' => 'Tidak wajib absen'] + $h;
        }
        if ($tap === []) {
            return ['status' => $t->gte($hariIni) ? 'belum' : 'alpa'] + $h;
        }
        $h = ['status' => 'hadir', 'kurang' => $t->lt($hariIni) && (! $masuk || ! $pulang),
            'ket' => $berlaku->map(fn ($i) => Izin::JENIS[$i->jenis])->implode(', ') ?: null] + $h;

        return self::nilaiJam($h, $masuk, $pulang, $jadwal, $berlaku->contains('jenis', 'datang_telat'), $berlaku->contains('jenis', 'pulang_cepat'));
    }

    private static function nilaiJam(array $h, ?Carbon $masuk, ?Carbon $pulang, ?array $jadwal, bool $izinTelat, bool $izinPulang): array
    {
        $menit = fn (Carbon $dari, Carbon $sampai) => $sampai->gt($dari) ? (int) $dari->diffInMinutes($sampai) : 0;

        return ['masuk' => $masuk?->format('H:i'), 'pulang' => $pulang?->format('H:i'),
            'telat' => $masuk && $jadwal && ! $izinTelat ? $menit($jadwal[0], $masuk) : 0,
            'pulang_cepat' => $pulang && $jadwal && ! $izinPulang ? $menit($pulang->copy()->startOfMinute(), $jadwal[1]) : 0] + $h;
    }

    /** Tap pertama = masuk, terakhir = pulang. Bila hanya sekali, dianggap yang terdekat dengan jadwalnya. @param list<Carbon> $tap */
    private static function masukPulang(array $tap, ?array $jadwal): array
    {
        if ($tap === []) {
            return [null, null];
        }
        [$a, $z] = [$tap[0], end($tap)];
        if ($a->diffInMinutes($z) >= self::TAP_KEMBAR) {
            return [$a, $z];
        }
        $dekatPulang = $jadwal && abs($a->diffInMinutes($jadwal[1])) < abs($a->diffInMinutes($jadwal[0]));

        return $dekatPulang ? [null, $z] : [$a, null];
    }

    private static function jumlahkan(array &$r, array $h, Collection $aturan): void
    {
        $j = &$r['jumlah'];
        $j['hari_kerja'] += (int) $h['kerja'];
        if (isset($j[$h['status']])) {
            $j[$h['status']]++;
        }
        $j['telat_kali'] += (int) ($h['telat'] > 0);
        $j['telat_menit'] += $h['telat'];
        $j['pulang_cepat_kali'] += (int) ($h['pulang_cepat'] > 0);
        $j['tap_kurang'] += (int) $h['kurang'];
        foreach (['telat' => $h['telat'], 'pulang_cepat' => $h['pulang_cepat'], 'tap_kurang' => $h['kurang'] ? 1 : 0, 'alpa' => $h['status'] === 'alpa' ? 1 : 0] as $jenis => $n) {
            // Aturan sudah terurut dari menit terbesar: yang pertama terlewati adalah tingkat tertingginya.
            $a = $n > 0 ? ($aturan[$jenis] ?? collect())->first(fn ($a) => $n > $a->lebih_dari) : null;
            if ($a) {
                $r['pelanggaran'][$a->id] ??= ['jenis' => $jenis, 'label' => $a->label(), 'cara' => $a->cara, 'nilai' => (string) $a->nilai, 'kali' => 0];
                $r['pelanggaran'][$a->id]['kali']++;
            }
        }
    }

    // ── Koreksi & kunci ───────────────────────────────────────────────

    /** @param array{status:string,masuk:?string,pulang:?string,alasan:string} $d */
    public static function koreksi(Karyawan $k, string $tanggal, array $d, User $oleh): void
    {
        self::tolakSendiri($k, $oleh);
        if ($tanggal > Carbon::today()->toDateString()) {
            throw new AppException(422, 'Hari yang belum tiba tidak bisa dikoreksi. Pakai Izin & Cuti untuk ketidakhadiran yang direncanakan.');
        }
        self::gembok(function () use ($k, $tanggal, $d, $oleh) {
            self::pastikanTerbuka($tanggal, $tanggal);
            $jam = $d['status'] === 'hadir';
            KoreksiAbsen::updateOrCreate(['kode_karyawan' => $k->kode, 'tanggal' => $tanggal], ['status' => $d['status'],
                'masuk' => $jam ? ($d['masuk'] ?? null) : null, 'pulang' => $jam ? ($d['pulang'] ?? null) : null, 'alasan' => $d['alasan'], 'dibuat_oleh' => $oleh->id_pengguna]);
        });
    }

    public static function hapusKoreksi(KoreksiAbsen $x, User $oleh): void
    {
        self::tolakSendiri(Karyawan::findOrFail($x->kode_karyawan), $oleh);
        self::gembok(function () use ($x) {
            self::pastikanTerbuka($x->tanggal->toDateString(), $x->tanggal->toDateString());
            $x->delete();
        });
    }

    private static function tolakSendiri(Karyawan $k, User $oleh): void
    {
        if ($k->id_pengguna && $k->id_pengguna === $oleh->id_pengguna) {
            throw new AppException(422, 'Absensi Anda sendiri harus dikoreksi petugas lain.');
        }
    }

    public static function kunci(CarbonInterface $periode, User $oleh): void
    {
        self::gembok(function () use ($periode, $oleh) {
            $p = $periode->format('Y-m-01');
            if (self::terkunci($periode)) {
                throw new AppException(422, 'Absensi '.PaketGaji::namaBulan($periode).' sudah dikunci.');
            }
            [$mulai, $selesai] = self::rentang($periode);
            if ($selesai->gte(Carbon::today())) {
                throw new AppException(422, 'Periode absensinya baru selesai '.$selesai->format('d/m/Y').'. Kunci mulai keesokan harinya.');
            }
            $rekap = self::hitung($periode);
            if (array_sum(array_column($rekap, 'tap')) === 0) {
                throw new AppException(422, 'Belum ada data mesin absensi untuk periode ini. Impor berkasnya dulu.');
            }
            $tanpa = array_values(array_map(fn ($r) => $r['karyawan']->nama, array_filter($rekap, fn ($r) => $r['tanpa_nomor'])));
            if ($tanpa) {
                throw new AppException(422, count($tanpa).' karyawan belum punya nomor mesin: '.implode(', ', array_slice($tanpa, 0, 5)).(count($tanpa) > 5 ? ', …' : '')
                    .'. Isi nomornya atau tandai tidak wajib absen di Nomor Mesin.');
            }
            AbsensiBulan::create(['periode' => $p, 'mulai' => $mulai->toDateString(), 'selesai' => $selesai->toDateString(), 'batasi' => self::batasi(),
                'dikunci_oleh' => $oleh->id_pengguna, 'dikunci_pada' => now()]);
            foreach (array_chunk($rekap, 200, true) as $bagian) {
                RekapAbsensi::insert(array_map(fn ($kode, $r) => ['periode' => $p, 'kode_karyawan' => $kode, 'jumlah' => json_encode($r['jumlah']),
                    'pelanggaran' => json_encode($r['pelanggaran']), 'hari' => json_encode($r['hari'])], array_keys($bagian), $bagian));
            }
        });
    }

    /** Periode absensi terakhir yang sudah selesai, sudah ada tap-nya, tetapi belum dikunci (untuk Tugas Saya). */
    public static function perluDikunci(): bool
    {
        $periode = Carbon::today()->startOfMonth();
        if (self::rentang($periode)[1]->gte(Carbon::today())) {
            $periode->subMonth();
        }
        if (self::terkunci($periode)) {
            return false;
        }
        [$mulai, $selesai] = self::rentang($periode);

        return DB::table('hrd_tap_absen')->where('waktu', '>=', $mulai->toDateString())->where('waktu', '<', $selesai->copy()->addDay()->toDateString())->exists();
    }

    /** Paket gaji bulan itu yang sudah diajukan atau disetujui → absensinya tak bisa dibuka lagi. */
    public static function terpakai(CarbonInterface $periode): bool
    {
        return PaketGaji::whereDate('periode', $periode->format('Y-m-01'))->where('status', '!=', 'draf')->exists();
    }

    public static function buka(CarbonInterface $periode): void
    {
        self::gembok(function () use ($periode) {
            if (self::terpakai($periode)) {
                throw new AppException(422, 'Paket gaji '.PaketGaji::namaBulan($periode).' sudah diajukan atau disetujui, jadi absensinya tidak bisa dibuka lagi.');
            }
            AbsensiBulan::whereKey($periode->format('Y-m-01'))->delete();
        });
    }

    // ── Untuk slip gaji ───────────────────────────────────────────────

    public static function untukSlip(string $kode, CarbonInterface $periode): ?RekapAbsensi
    {
        return RekapAbsensi::whereDate('periode', $periode->format('Y-m-01'))->where('kode_karyawan', $kode)->first();
    }

    /** Hari yang dihitung untuk tunjangan kehadiran: hadir + dinas luar. */
    public static function hariHadir(RekapAbsensi $r): int
    {
        return (int) $r->jumlah['hadir'] + (int) $r->jumlah['dinas'];
    }

    /**
     * Nominal potongan dari pelanggaran yang terkunci.
     *
     * @param  int|null  $sebulan  tunjangan kehadiran bulan itu (null = tak ada komponen dasarnya)
     * @param  int|null  $sehari  tunjangan kehadiran sehari
     * @return array{nominal:int,keterangan:?string,butuh_dasar:bool}
     */
    public static function potongan(RekapAbsensi $r, ?int $sebulan, ?int $sehari): array
    {
        $n = 0;
        $ket = [];
        $butuh = false;
        foreach ($r->pelanggaran as $x) {
            if ($x['cara'] === 'persen' && $sehari === null) {
                $butuh = true;

                continue;
            }
            $n += $x['kali'] * ($x['cara'] === 'persen' ? Pph21::persenDari($sehari, (string) $x['nilai']) : (int) $x['nilai']);
            $ket[] = $x['label'].' '.$x['kali'].'×';
        }
        if ($sebulan !== null && $n > $sebulan && AbsensiBulan::whereKey($r->periode->toDateString())->value('batasi')) {
            $n = max(0, $sebulan);
            $ket[] = 'dibatasi sebesar tunjangan kehadiran';
        }

        return ['nominal' => $n, 'keterangan' => $ket ? implode(', ', $ket) : null, 'butuh_dasar' => $butuh];
    }
}
