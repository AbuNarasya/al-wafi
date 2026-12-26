<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\AbsensiBulan;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\Pph21Awal;
use App\Models\Hrd\Rapel;
use App\Models\Hrd\RekapAbsensi;
use App\Models\Hrd\SlipGaji;
use App\Models\Karyawan;
use App\Models\PinjamanKaryawan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PROSES GAJI BULANAN (HRD Fase 6a) — paket per bulan, slip per karyawan. Semua angka terenkripsi →
 * setiap method di sini butuh brankas terbuka.
 *
 * Satu slip = nilai tiap komponen menurut cara hitungnya (HitungKomponen) di AKHIR bulan / hari terakhir bekerja,
 * diprorata bila masuk/keluar di tengah bulan, ditimpa isian manual bulan itu, + isian bulanan, pengalihan, dan
 * rapel yang diterima, lalu:
 *  - BPJS (Bpjs::untuk, akhir bulan): bagian pegawai dipotong; premi Kes/JKK/JKM yayasan menambah bruto PPh.
 *  - PPh 21: TER bulanan; di MASA TERAKHIR (Desember, atau bulan karyawan keluar) dihitung setahun dari
 *    slip-slip tahun itu (+ saldo awal di luar aplikasi), dikurangi PPh yang BENAR-BENAR sudah dipotong.
 *    Negatif = lebih dipotong → dikembalikan lewat slip (menambah gaji bersih).
 *  - Cicilan pinjaman karyawan: Σ termin yang jatuh tempo s.d. akhir bulan − sudah dibayar − sudah masuk
 *    paket lain yang belum disetujui; maks. sisa pinjaman. HRD boleh menimpa per pinjaman.
 *    (Pencatatan cicilan & jurnal terjadi saat disetujui keuangan — Fase 6b.)
 *  - Potongan terhubung (daftar ulang anak, daycare, kelebihan laundry): lihat PotonganTerhubung.
 *  - Hari hadir & potongan telat: hanya dari rekap absensi yang sudah DIKUNCI (Absensi::untukSlip).
 *
 * Slip hanya bisa diubah selama paketnya DRAF. Peringatan (PTKP kosong, bagian kosong, bersih negatif,
 * data bulan sebelumnya hilang, …) disimpan per slip dan kelak menahan pengajuan.
 */
final class Penggajian
{
    public static function buatPaket(string $bulan, ?User $oleh): PaketGaji
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $bulan, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            throw new AppException(422, 'Periode harus berbentuk tahun-bulan.');
        }
        $periode = Carbon::create((int) $m[1], (int) $m[2], 1)->startOfDay();
        if (PaketGaji::whereDate('periode', $periode->toDateString())->exists()) {
            throw new AppException(422, 'Paket gaji periode itu sudah ada.');
        }

        return DB::transaction(function () use ($periode, $oleh) {
            $paket = PaketGaji::create(['periode' => $periode->toDateString(), 'status' => 'draf', 'dibuat_oleh' => $oleh?->id_pengguna]);
            self::hitungUlang($paket);

            return $paket->refresh();
        });
    }

    /** Karyawan yang digaji pada bulan itu: sudah masuk, dan masih aktif atau keluar di bulan itu. */
    public static function karyawanLayak(CarbonInterface $periode): Collection
    {
        $awal = $periode->copy()->startOfMonth()->toDateString();
        $akhir = $periode->copy()->endOfMonth()->toDateString();

        return Karyawan::query()
            ->where(fn ($q) => $q->whereNull('tanggal_masuk')->orWhereDate('tanggal_masuk', '<=', $akhir))
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->where('status', 'aktif')->where(fn ($t) => $t->whereNull('tanggal_keluar')->orWhereDate('tanggal_keluar', '>=', $awal)))
                ->orWhere(fn ($b) => $b->whereDate('tanggal_keluar', '>=', $awal)->whereDate('tanggal_keluar', '<=', $akhir)))
            ->orderBy('nama')->get();
    }

    /** Tambahkan karyawan layak yang belum punya slip, lalu hitung ulang semua slip. @return int jumlah slip baru */
    public static function hitungUlang(PaketGaji $paket): int
    {
        self::pastikanDraf($paket);

        return DB::transaction(function () use ($paket) {
            $ada = $paket->slip()->pluck('kode_karyawan')->flip();
            $baru = 0;
            foreach (self::karyawanLayak($paket->periode) as $k) {
                if (! isset($ada[$k->kode])) {
                    $paket->slip()->create(['kode_karyawan' => $k->kode]);
                    $baru++;
                }
            }
            $h = new HitungKomponen;
            RapelGaji::cari($paket, $h);
            foreach ($paket->slip()->with(['karyawan', 'paket'])->get() as $slip) {
                self::hitungSlip($slip, $h);
            }
            $paket->update(['dihitung_pada' => now()]);

            return $baru;
        });
    }

    /**
     * Simpan isian HRD untuk satu slip lalu hitung ulang slip itu.
     *
     * @param  array<string,int|string|null>  $tambahan  kode komponen isian BULANAN => nominal
     * @param  array<int|string,int|string|null>  $cicilan  id pinjaman => nominal (kosong = otomatis)
     * @param  array<string,string|null>  $satuan  kode komponen per satuan => jumlah satuan
     * @param  array<string,int|string|null>  $timpa  kode komponen terhitung => nominal khusus bulan ini (kosong = otomatis)
     * @param  array<string,int|string|null>  $terhubung  kunci potongan terhubung => nominal (kosong = otomatis, 0 = tunda)
     * @param  array{alasan?:?string,program?:array<string,array{yayasan?:int|string|null,pegawai?:int|string|null}>}  $bpjs
     */
    public static function simpanIsian(SlipGaji $slip, array $tambahan, array $cicilan, array $satuan = [], array $timpa = [], array $bpjs = [], array $terhubung = []): void
    {
        self::pastikanDraf($slip->paket);
        $h = new HitungKomponen;
        $cara = fn (string $kode) => $h->komponen[$kode]->cara_hitung ?? null;
        $isian = ['tambahan' => [], 'cicilan' => [], 'satuan' => [], 'timpa' => []];
        foreach ($tambahan as $kode => $v) {
            $n = GajiService::normal($v);
            if ($n !== null && (int) $n > 0 && $cara($kode) === 'bulanan') {
                $isian['tambahan'][$kode] = (int) $n;
            }
        }
        foreach ($cicilan as $id => $v) {
            $n = GajiService::normal($v);
            if ($n !== null) {
                $isian['cicilan'][(string) (int) $id] = (int) $n;
            }
        }
        foreach ($terhubung as $kunci => $v) {
            $n = GajiService::normal($v);
            if ($n !== null && preg_match('/^[a-z_]+-\d+$/', (string) $kunci)) {
                $isian['terhubung'][$kunci] = (int) $n;
            }
        }
        foreach ($satuan as $kode => $v) {
            if ($cara($kode) === 'satuan' && ($j = HitungKomponen::jumlah($v)) !== null) {
                $isian['satuan'][$kode] = $j;
            }
        }
        foreach ($timpa as $kode => $v) {
            $n = GajiService::normal($v);
            if ($n !== null && $cara($kode) !== null && $cara($kode) !== 'bulanan') {
                $isian['timpa'][$kode] = (int) $n;
            }
        }
        foreach ($bpjs['program'] ?? [] as $p => $v) {
            $y = GajiService::normal($v['yayasan'] ?? null);
            $g = GajiService::normal($v['pegawai'] ?? null);
            if ($y === null && $g === null) {
                continue;
            }
            if ($y === null || $g === null) {
                throw new AppException(422, 'BPJS manual: isi bagian yayasan dan bagian pegawai (0 bila tidak ada).');
            }
            $isian['bpjs']['program'][$p] = ['yayasan' => (int) $y, 'pegawai' => (int) $g];
        }
        if (isset($isian['bpjs'])) {
            if (blank($bpjs['alasan'] ?? null)) {
                throw new AppException(422, 'BPJS manual wajib disertai alasan.');
            }
            $isian['bpjs']['alasan'] = trim($bpjs['alasan']);
        }
        self::simpanDanHitung($slip, $isian, $h);
    }

    /**
     * Isi satu komponen (isian bulanan / per satuan) untuk banyak slip sekaligus. Kosong = dihapus.
     *
     * @param  array<int|string,string|null>  $nilai  id slip => nominal atau jumlah satuan
     * @return int jumlah slip yang berubah
     */
    public static function isiMassal(PaketGaji $paket, string $kode, array $nilai): int
    {
        self::pastikanDraf($paket);
        $h = new HitungKomponen;
        $cara = $h->komponen[$kode]->cara_hitung ?? null;
        if (! in_array($cara, ['bulanan', 'satuan'], true)) {
            throw new AppException(422, 'Pilih komponen isian bulanan atau per satuan.');
        }
        $wadah = $cara === 'satuan' ? 'satuan' : 'tambahan';

        return DB::transaction(function () use ($paket, $kode, $nilai, $h, $cara, $wadah) {
            $n = 0;
            foreach ($paket->slip()->whereIn('id', array_map('intval', array_keys($nilai)))->get() as $s) {
                $v = $nilai[$s->id] ?? null;
                $baru = $cara === 'satuan' ? HitungKomponen::jumlah($v) : ((int) GajiService::normal($v) ?: null);
                $isian = $s->dataIsian();
                if (($isian[$wadah][$kode] ?? null) === $baru) {
                    continue;
                }
                unset($isian[$wadah][$kode]);
                if ($baru !== null) {
                    $isian[$wadah][$kode] = $baru;
                }
                self::simpanDanHitung($s, $isian, $h);
                $n++;
            }

            return $n;
        });
    }

    private static function simpanDanHitung(SlipGaji $slip, array $isian, HitungKomponen $h): void
    {
        DB::transaction(function () use ($slip, $isian, $h) {
            $slip->isian = json_encode($isian);
            $slip->save();
            self::hitungSlip($slip->fresh(['karyawan', 'paket']), $h);
        });
    }

    /** Tanggal acuan nilai komponen: akhir bulan, atau hari terakhir bekerja bila keluar di bulan itu. */
    public static function tanggalDasar(Karyawan $k, CarbonInterface $periode): CarbonInterface
    {
        $akhir = $periode->copy()->endOfMonth()->startOfDay();
        $keluar = $k->tanggal_keluar ? Carbon::parse($k->tanggal_keluar)->startOfDay() : null;

        return $keluar && $keluar->lt($akhir) && $keluar->gte($periode->copy()->startOfMonth()) ? $keluar : $akhir;
    }

    /**
     * Bentuk satu baris komponen di slip. `nama` = nama komponen (dipakai jurnal yang TERBUKA bagi keuangan);
     * `label` boleh memuat nama orang, jadi hanya untuk slip.
     *
     * @return array<string,mixed>
     */
    public static function barisSlip(KomponenGaji $c, int $nominal, array $lain = []): array
    {
        return $lain + ['kode' => $c->kode, 'nama' => $c->nama, 'label' => $c->nama, 'jenis' => $c->jenis, 'nominal' => $nominal, 'sifat' => $c->sifat,
            'cara' => $c->cara_hitung, 'kena_pph' => (bool) $c->kena_pph, 'urutan' => $c->urutan, 'asal' => 'komponen', 'mode' => 'otomatis',
            'otomatis' => null, 'keterangan' => null];
    }

    /**
     * Baris komponen milik karyawan itu sendiri (tanpa pengalihan & rapel), dikunci kode.
     *
     * @return array{baris:array<string,array<string,mixed>>,peringatan:list<string>,catatan:list<string>}
     */
    private static function barisKomponen(Karyawan $k, CarbonInterface $periode, array $isian, HitungKomponen $h): array
    {
        $n = $h->nilai($k, self::tanggalDasar($k, $periode), $isian['satuan'] ?? []);
        $baris = [];
        foreach ($n['baris'] as $kode => $b) {
            $c = $h->komponen[$kode];
            if ($c->cara_hitung === 'satuan') {
                $b['keterangan'] = str_replace('.', ',', $b['jumlah']).' '.($c->satuan ?: 'satuan').' × Rp '.number_format((int) $b['tarif'], 0, ',', '.');
            } elseif ($c->prorata && ($p = Prorata::untuk($k, $periode, $c->dasar_prorata))) {
                $b['prorata'] = $p + ['penuh' => $b['nominal']];
                $b['nominal'] = Prorata::terapkan($b['nominal'], $p);
                $b['otomatis'] = $b['otomatis'] === null ? null : Prorata::terapkan($b['otomatis'], $p);
            }
            $baris[$kode] = self::barisSlip($c, $b['nominal'], $b);
        }
        foreach ($isian['tambahan'] ?? [] as $kode => $v) {
            $c = $h->komponen[$kode] ?? null;
            if ($c && $c->cara_hitung === 'bulanan') {
                $baris[$kode] = self::barisSlip($c, (int) $v);
            }
        }
        foreach ($isian['timpa'] ?? [] as $kode => $v) {
            $c = $h->komponen[$kode] ?? null;
            if ($c && $c->cara_hitung !== 'bulanan') {
                $asal = $baris[$kode] ?? null;
                $baris[$kode] = ['nominal' => (int) $v, 'mode' => 'timpa', 'otomatis' => $asal['nominal'] ?? 0] + ($asal ?? self::barisSlip($c, 0));
            }
        }

        return ['baris' => $baris, 'peringatan' => $n['peringatan'], 'catatan' => $n['catatan']];
    }

    /** Komponen per satuan yang jumlahnya diambil dari hari hadir. @return array<string,string> */
    private static function satuanAbsensi(Karyawan $k, CarbonInterface $periode, ?RekapAbsensi $rekap, HitungKomponen $h): array
    {
        $hasil = [];
        foreach ($rekap ? $h->komponen->where('dari_absensi', true)->where('aktif', true) : [] as $kode => $c) {
            [$tarif, $mode] = $h->tarifSatuan($k, $c, self::tanggalDasar($k, $periode));
            $hadir = HitungKomponen::jumlah(Absensi::hariHadir($rekap));
            // Mode manual tanpa tarif = orang ini memang tidak mendapat tunjangannya.
            if ($hadir !== null && ! ($tarif === null && $mode === 'manual')) {
                $hasil[$kode] = $hadir;
            }
        }

        return $hasil;
    }

    /**
     * Tambahkan baris potongan absensi, dan tahan slip bila absensinya dibutuhkan tetapi belum dikunci.
     *
     * @param  array<string,array<string,mixed>>  $baris
     * @param  array<string,string>  $diketik  jumlah satuan yang diketik HRD (menang atas rekap)
     */
    private static function potonganAbsensi(array &$baris, array &$peringatan, array &$catatan, Karyawan $k, CarbonInterface $periode, ?RekapAbsensi $rekap, array $isian, array $diketik, HitungKomponen $h): void
    {
        $timpa = $isian['timpa'] ?? [];
        $hadir = $h->komponen->where('dari_absensi', true)->where('aktif', true);
        $potong = $h->komponen->where('cara_hitung', 'absensi')->where('aktif', true)->reject(fn ($c, $kode) => array_key_exists($kode, $timpa));
        if (! $rekap) {
            $perlu = $potong->merge($hadir->reject(fn ($c, $kode) => isset($diketik[$kode]) || array_key_exists($kode, $timpa)));
            if ($perlu->isNotEmpty()) {
                $peringatan[] = Absensi::terkunci($periode) ? 'Rekap absensi bulan ini tidak memuat karyawan ini. Buka lalu kunci lagi absensinya, atau ketik manual: '.$perlu->pluck('nama')->implode(', ').'.'
                    : 'Absensi bulan ini belum dikunci. Kunci di Absensi Karyawan, atau ketik manual: '.$perlu->pluck('nama')->implode(', ').'.';
            }

            return;
        }
        foreach ($hadir as $kode => $c) {
            if (isset($diketik[$kode]) && $diketik[$kode] !== (string) Absensi::hariHadir($rekap)) {
                $catatan[] = "{$c->nama}: jumlahnya diketik, sedangkan rekap absensi mencatat ".Absensi::hariHadir($rekap).' hari.';
            }
        }
        $sampai = AbsensiBulan::whereKey($periode->toDateString())->value('selesai');
        if ($hadir->isNotEmpty() && $k->tanggal_keluar && $sampai && $k->tanggal_keluar->gt($sampai) && $k->tanggal_keluar->isSameMonth($periode)) {
            $catatan[] = 'Karyawan keluar '.$k->tanggal_keluar->format('d/m').', sedangkan absensi hanya sampai '.Carbon::parse($sampai)->format('d/m').'. Tambahkan sendiri hari hadir sesudahnya.';
        }
        foreach ($potong as $kode => $c) {
            $sebulan = $sehari = null;
            if ($d = $h->komponen[$c->kode_dasar] ?? null) {
                $sebulan = $baris[$d->kode]['nominal'] ?? 0;
                $sehari = $d->cara_hitung === 'satuan' ? (int) ($h->tarifSatuan($k, $d, self::tanggalDasar($k, $periode))[0] ?? 0)
                    : intdiv($sebulan, max(1, (int) $rekap->jumlah['hari_kerja']));
            }
            $p = Absensi::potongan($rekap, $sebulan, $sehari);
            if ($p['butuh_dasar']) {
                $peringatan[] = "{$c->nama}: aturan persen butuh komponen tunjangan kehadiran. Pilih di Komponen Gaji.";
            }
            if ($p['nominal'] > 0) {
                $baris[$kode] = self::barisSlip($c, $p['nominal'], ['keterangan' => $p['keterangan']]);
            }
        }
    }

    public static function hitungSlip(SlipGaji $slip, HitungKomponen $h): SlipGaji
    {
        $k = $slip->karyawan;
        $periode = $slip->paket->periode;
        $akhir = $periode->copy()->endOfMonth();
        $isian = $slip->dataIsian();

        // ── Komponen ──────────────────────────────────────────────────────
        $rekap = Absensi::untukSlip($k->kode, $periode);
        $diketik = $isian['satuan'] ?? [];
        $isian['satuan'] = $diketik + self::satuanAbsensi($k, $periode, $rekap, $h);
        ['baris' => $dasar, 'peringatan' => $peringatan, 'catatan' => $catatan] = self::barisKomponen($k, $periode, $isian, $h);
        self::potonganAbsensi($dasar, $peringatan, $catatan, $k, $periode, $rekap, $isian, $diketik, $h);
        $semua = array_merge(array_values($dasar), PengalihanGaji::baris($slip, $h, $dasar, $isian['satuan'] ?? [], $peringatan), RapelGaji::baris($slip, $h));
        // Baris nol hanya disimpan bila manual menimpa angka otomatis — supaya terlihat bahwa tunjangannya sengaja ditiadakan.
        $komponenSlip = array_values(array_filter($semua, fn ($b) => $b['nominal'] !== 0 || in_array($b['mode'], ['manual', 'timpa'], true)));
        $pendapatan = $potongan = $brutoKomponen = 0;
        foreach ($komponenSlip as $b) {
            $tanda = $b['jenis'] === 'pendapatan' ? 1 : -1;
            $tanda > 0 ? $pendapatan += $b['nominal'] : $potongan += $b['nominal'];
            // Potongan bertanda "Kena PPh 21" mengurangi penghasilan kena pajak.
            $brutoKomponen += $b['kena_pph'] ? $tanda * $b['nominal'] : 0;
        }
        $asal = ['komponen' => 0, 'alih' => 1, 'rapel' => 2];
        usort($komponenSlip, fn ($a, $b) => [$a['jenis'] === 'potongan', $asal[$a['asal']] === 2, $a['urutan'], $a['kode'], $asal[$a['asal']]]
            <=> [$b['jenis'] === 'potongan', $asal[$b['asal']] === 2, $b['urutan'], $b['kode'], $asal[$b['asal']]]);
        if ($pendapatan === 0) {
            $peringatan[] = 'Belum ada gaji tetap yang berlaku — tetapkan di Gaji Karyawan.';
        }

        // ── BPJS ──────────────────────────────────────────────────────────
        $bpjs = Bpjs::untuk($k->kode, $akhir, $h, self::tanggalDasar($k, $periode));
        $bpjsManual = $isian['bpjs']['program'] ?? [];
        $bpjs = $bpjsManual ? Bpjs::timpa($bpjs, $bpjsManual) : $bpjs;
        if (array_diff_key($bpjs['program'], $bpjsManual) && $bpjs['dasar_upah'] === 0) {
            $peringatan[] = 'Dasar upah BPJS nol.';
        }
        if ($bpjs['tanpa_aturan']) {
            $peringatan[] = 'Belum ada aturan BPJS untuk: '.implode(', ', $bpjs['tanpa_aturan']).'.';
        }
        $bruto = max(0, $brutoKomponen + $bpjs['premi_bruto']);

        // ── PPh 21 ────────────────────────────────────────────────────────
        $status = $k->status_ptkp;
        $masaTerakhir = $periode->month === 12
            || ($k->tanggal_keluar && Carbon::parse($k->tanggal_keluar)->format('Y-m') === $periode->format('Y-m'));
        $pph = ['bruto' => $bruto, 'pph' => 0, 'masa_terakhir' => $masaTerakhir];
        if (! $status) {
            $peringatan[] = 'Status PTKP kosong — PPh 21 tidak dihitung. Isi di data karyawan.';
        } else {
            try {
                $aturan = Pph21::aturan($akhir);
                if (! $masaTerakhir) {
                    $b = Pph21::bulanan($bruto, $status, $aturan);
                    $pph += ['kategori' => $b['kategori'], 'tarif' => $b['tarif']];
                    $pph['pph'] = $b['pph'];
                } else {
                    $lalu = self::tahunBerjalan($slip, $k);
                    $pph['akhir'] = Pph21::masaTerakhir($lalu['bruto'] + $bruto, $lalu['bulan'] + 1, $status, $aturan,
                        $lalu['iuran'] + $bpjs['pengurang_neto'], 0, $lalu['pph']);
                    $pph['pph'] = $pph['akhir']['pph_akhir'];
                    $peringatan = array_merge($peringatan, $lalu['peringatan']);
                }
            } catch (AppException $e) {
                $peringatan[] = $e->getMessage();
            }
        }

        // ── Cicilan pinjaman ──────────────────────────────────────────────
        $cicilan = self::cicilan($slip, $k->kode, $akhir, $isian['cicilan'] ?? []);

        // ── Daftar ulang anak, daycare, laundry ───────────────────────────
        $terhubung = PotonganTerhubung::untuk($slip, $k->kode, $akhir, $isian['terhubung'] ?? []);

        $bersih = $pendapatan - $potongan - $bpjs['potongan_gaji'] - $pph['pph'] - array_sum(array_column($cicilan, 'nominal'))
            - array_sum(array_column($terhubung, 'nominal'));
        // Batas potongan hanya mengingatkan (boleh dilanjutkan); gaji bersih negatif di bawah tetap menahan pengajuan.
        $persenPotongan = $pendapatan > 0 ? (int) ceil(($pendapatan - $bersih) * 100 / $pendapatan) : 0;
        $batas = PotonganTerhubung::batas();
        $lewatBatas = $batas > 0 && ($pendapatan - $bersih) * 100 > $batas * $pendapatan;
        if ($lewatBatas) {
            $catatan[] = "Potongan {$persenPotongan}% dari pendapatan, melewati batas {$batas}%. Isi cicilan atau potongan dengan nominal lebih kecil (0 = tunda), sisanya ditagih bulan depan.";
        }
        if ($bersih < 0) {
            $peringatan[] = 'Gaji bersih negatif — kurangi cicilan atau potongan.';
        }
        if (! $k->kode_bagian) {
            $peringatan[] = 'Bagian kosong — beban gaji tak bisa dijurnal. Isi di data karyawan.';
        }

        $slip->fill([
            'status_ptkp' => $status,
            'kode_bagian' => $k->kode_bagian,
            'kode_unit' => $k->kode_unit,
            'masa_terakhir' => $masaTerakhir,
            'jumlah_peringatan' => count($peringatan),
            'rincian' => json_encode([
                'komponen' => $komponenSlip,
                'pendapatan' => $pendapatan,
                'potongan' => $potongan,
                'bpjs' => [
                    'dasar_upah' => $bpjs['dasar_upah'],
                    'program' => $bpjs['program'],
                    'premi_bruto' => $bpjs['premi_bruto'],
                    'pengurang_neto' => $bpjs['pengurang_neto'],
                    'potongan_gaji' => $bpjs['potongan_gaji'],
                    'beban_yayasan' => $bpjs['beban_yayasan'],
                    'alasan_manual' => $isian['bpjs']['alasan'] ?? null,
                ],
                'pph' => $pph,
                'cicilan' => $cicilan,
                'terhubung' => $terhubung,
                'lewat_batas' => $lewatBatas,
                'bersih' => $bersih,
                'peringatan' => $peringatan,
                'catatan' => $catatan,
            ]),
        ])->save();

        return $slip;
    }

    /**
     * Bruto, PPh, iuran pensiun pegawai & jumlah bulan tahun berjalan SEBELUM periode slip: slip paket
     * bulan-bulan lalu + saldo awal di luar aplikasi.
     *
     * @return array{bruto:int,pph:int,iuran:int,bulan:int,peringatan:list<string>}
     */
    private static function tahunBerjalan(SlipGaji $slip, Karyawan $k): array
    {
        $periode = $slip->paket->periode;
        $hasil = ['bruto' => 0, 'pph' => 0, 'iuran' => 0, 'bulan' => 0, 'peringatan' => []];
        $bulanAda = [];
        $lain = SlipGaji::query()->where('kode_karyawan', $k->kode)->where('hrd_slip_gaji.id', '!=', $slip->id)
            ->join('hrd_paket_gaji as p', 'p.id', '=', 'hrd_slip_gaji.id_paket')
            ->whereYear('p.periode', $periode->year)->whereDate('p.periode', '<', $periode->toDateString())
            ->select('hrd_slip_gaji.*', 'p.periode as periode_paket')->get();
        foreach ($lain as $s) {
            $r = $s->dataRincian();
            $hasil['bruto'] += (int) ($r['pph']['bruto'] ?? 0);
            $hasil['pph'] += (int) ($r['pph']['pph'] ?? 0);
            $hasil['iuran'] += (int) ($r['bpjs']['pengurang_neto'] ?? 0);
            $hasil['bulan']++;
            $bulanAda[Carbon::parse($s->periode_paket)->month] = true;
        }
        $awal = Pph21Awal::where('kode_karyawan', $k->kode)->where('tahun', $periode->year)->first();
        if ($awal) {
            $hasil['bruto'] += (int) $awal->bruto;
            $hasil['pph'] += (int) $awal->pph;
            $hasil['iuran'] += (int) $awal->iuran_pensiun;
            $hasil['bulan'] += $awal->jumlah_bulan;
        }

        $mulai = 1;
        if ($k->tanggal_masuk && Carbon::parse($k->tanggal_masuk)->year === $periode->year) {
            $mulai = Carbon::parse($k->tanggal_masuk)->month;
        }
        $seharusnya = max(0, $periode->month - $mulai);
        if ($hasil['bulan'] < $seharusnya) {
            $hasil['peringatan'][] = "Masa terakhir: baru {$hasil['bulan']} dari {$seharusnya} bulan sebelumnya yang tercatat"
                .' — isi Saldo Awal PPh 21 untuk bulan yang diproses di luar aplikasi.';
        }

        return $hasil;
    }

    /**
     * @param  array<string,int>  $timpa  id pinjaman => nominal isian HRD
     * @return list<array{id:int,nomor:string,sisa:int,otomatis:int,nominal:int,ditimpa:bool}>
     */
    private static function cicilan(SlipGaji $slip, string $kodeKaryawan, CarbonInterface $akhir, array $timpa): array
    {
        $hasil = [];
        $pinjaman = PinjamanKaryawan::with('termin')->where('kode_karyawan', $kodeKaryawan)->where('status', 'aktif')->orderBy('tanggal')->get();
        if ($pinjaman->isEmpty()) {
            return [];
        }
        // Cicilan yang sudah dimasukkan paket lain yang belum disetujui (belum tercatat sebagai pembayaran).
        $tertahan = [];
        $lain = SlipGaji::where('kode_karyawan', $kodeKaryawan)->where('hrd_slip_gaji.id', '!=', $slip->id)
            ->whereHas('paket', fn ($q) => $q->whereIn('status', ['draf', 'diajukan']))->get();
        foreach ($lain as $s) {
            foreach ($s->dataRincian()['cicilan'] ?? [] as $c) {
                $tertahan[$c['id']] = ($tertahan[$c['id']] ?? 0) + (int) $c['nominal'];
            }
        }

        foreach ($pinjaman as $p) {
            $rupiah = fn ($v) => (int) round((float) $v);
            $sisa = max(0, $rupiah($p->sisa) - ($tertahan[$p->id] ?? 0));
            $jatuh = $p->termin->filter(fn ($t) => $t->jatuh_tempo && Carbon::parse($t->jatuh_tempo)->lte($akhir))
                ->sum(fn ($t) => $rupiah($t->nominal));
            $otomatis = min($sisa, max(0, $jatuh - $rupiah($p->terbayar) - ($tertahan[$p->id] ?? 0)));
            $ditimpa = array_key_exists((string) $p->id, $timpa);
            $nominal = $ditimpa ? min($sisa, (int) $timpa[(string) $p->id]) : $otomatis;
            $hasil[] = ['id' => $p->id, 'nomor' => $p->nomor, 'sisa' => $sisa, 'otomatis' => $otomatis, 'nominal' => $nominal, 'ditimpa' => $ditimpa];
        }

        return $hasil;
    }

    public static function hapusPaket(PaketGaji $paket): void
    {
        self::pastikanDraf($paket);
        $paket->delete();
    }

    public static function keluarkanSlip(SlipGaji $slip): void
    {
        self::pastikanDraf($slip->paket);
        DB::transaction(function () use ($slip) {
            // Rapelnya ikut dilepas; bila tidak, bulan depan dikira sudah dibayar.
            Rapel::where('id_paket', $slip->id_paket)->where('kode_karyawan', $slip->kode_karyawan)->delete();
            $slip->delete();
        });
    }

    /**
     * Baris slip yang nominalnya diketik manual (ketetapan per orang, timpaan bulan ini, BPJS manual) untuk ditinjau.
     *
     * @return list<array{slip:SlipGaji,nama:string,nominal:int,otomatis:int,sebab:string}>
     */
    public static function daftarManual(Collection $slip): array
    {
        $hasil = [];
        foreach ($slip as $s) {
            $r = $s->dataRincian();
            foreach ($r['komponen'] ?? [] as $b) {
                if (isset($b['otomatis']) && in_array($b['mode'] ?? '', ['manual', 'timpa'], true)) {
                    $hasil[] = ['slip' => $s, 'nama' => $b['nama'], 'nominal' => $b['nominal'], 'otomatis' => $b['otomatis'],
                        'sebab' => $b['mode'] === 'timpa' ? 'Khusus bulan ini' : 'Ketetapan di Gaji Karyawan'];
                }
            }
            foreach ($r['bpjs']['program'] ?? [] as $p => $b) {
                if (! empty($b['manual'])) {
                    $hasil[] = ['slip' => $s, 'nama' => 'Iuran '.(\App\Models\Hrd\AturanBpjs::PROGRAM[$p] ?? $p).' (pegawai)', 'nominal' => $b['pegawai'],
                        'otomatis' => $b['otomatis']['pegawai'], 'sebab' => 'Khusus bulan ini: '.($r['bpjs']['alasan_manual'] ?? '')];
                }
            }
        }

        return $hasil;
    }

    /** @return array{pendapatan:int,potongan:int,bpjs_pegawai:int,bpjs_yayasan:int,pph:int,cicilan:int,terhubung:int,bersih:int,peringatan:int,lewat_batas:int} */
    public static function total(Collection $slip): array
    {
        $t = array_fill_keys(['pendapatan', 'potongan', 'bpjs_pegawai', 'bpjs_yayasan', 'pph', 'cicilan', 'terhubung', 'bersih', 'peringatan', 'lewat_batas'], 0);
        foreach ($slip as $s) {
            $r = $s->dataRincian();
            $t['pendapatan'] += $r['pendapatan'] ?? 0;
            $t['potongan'] += $r['potongan'] ?? 0;
            $t['bpjs_pegawai'] += $r['bpjs']['potongan_gaji'] ?? 0;
            $t['bpjs_yayasan'] += $r['bpjs']['beban_yayasan'] ?? 0;
            $t['pph'] += $r['pph']['pph'] ?? 0;
            $t['cicilan'] += array_sum(array_column($r['cicilan'] ?? [], 'nominal'));
            $t['terhubung'] += array_sum(array_column($r['terhubung'] ?? [], 'nominal'));
            $t['bersih'] += $r['bersih'] ?? 0;
            $t['lewat_batas'] += (int) ! empty($r['lewat_batas']);
            $t['peringatan'] += $s->jumlah_peringatan;
        }

        return $t;
    }

    public static function pastikanDraf(PaketGaji $paket): void
    {
        if (! $paket->draf()) {
            throw new AppException(422, 'Paket gaji '.$paket->namaPeriode().' sudah '.strtolower(PaketGaji::STATUS[$paket->status] ?? $paket->status).' — tak bisa diubah.');
        }
    }
}
