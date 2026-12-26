<?php

namespace App\Services\Hrd;

use App\Models\Hrd\Jabatan;
use App\Models\Hrd\JabatanKaryawan;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\Pendidikan;
use App\Models\Hrd\TarifKomponen;
use App\Models\Karyawan;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * NILAI KOMPONEN GAJI PER KARYAWAN menurut cara hitungnya (HRD Lanjutan tahap B). Butuh brankas terbuka.
 *
 * Tiap komponen punya mode: 'otomatis' (cara hitung) atau 'manual' (nominal ketikan HRD di Gaji Karyawan).
 * Ketetapan per orang menang atas mode bawaan komponen. Nilai di sini BULAN PENUH — prorata, isian satu bulan,
 * pengalihan, dan rapel diterapkan App\Services\Hrd\Penggajian.
 *
 * Satu objek = satu kali proses: tarif yang sudah dibuka disimpan di objek ini, jangan dipakai lintas permintaan.
 */
final class HitungKomponen
{
    /** @var Collection<string,KomponenGaji> */
    public readonly Collection $komponen;

    /** @var array<string,array<string,array<string,int>>> tanggal => kode => kunci => nominal */
    private array $tarif = [];

    public function __construct()
    {
        $this->komponen = KomponenGaji::orderBy('urutan')->orderBy('kode')->get()->keyBy('kode');
    }

    /** @return array<string,array<string,int>> kode komponen => kunci => nominal yang berlaku pada tanggal itu */
    public function tarif(CarbonInterface $tgl): array
    {
        $t = $tgl->toDateString();
        if (! isset($this->tarif[$t])) {
            $this->tarif[$t] = [];
            TarifKomponen::whereDate('berlaku_mulai', '<=', $t)->orderByDesc('berlaku_mulai')->get()
                ->unique(fn ($r) => $r->kode_komponen.'|'.$r->kunci)
                ->each(function ($r) use ($t) {
                    if ($r->nominal !== null) {
                        $this->tarif[$t][$r->kode_komponen][$r->kunci] = (int) $r->nominal;
                    }
                });
        }

        return $this->tarif[$t];
    }

    /**
     * @param  array<string,string|int|float>  $satuan  kode komponen per satuan => jumlah satuan bulan itu
     * @return array{baris:array<string,array{nominal:int,mode:string,otomatis:?int,keterangan:?string,jumlah?:string,tarif?:?int,persen?:string}>,
     *   peringatan:list<string>,catatan:list<string>}
     */
    public function nilai(Karyawan $k, CarbonInterface $tgl, array $satuan = []): array
    {
        $hasil = ['baris' => [], 'peringatan' => [], 'catatan' => []];
        $ketetapan = GajiService::ketetapan($k->kode, $tgl);
        $tunda = [];
        foreach ($this->komponen as $kode => $c) {
            $r = $ketetapan[$kode] ?? null;
            if (in_array($c->cara_hitung, ['bulanan', 'absensi'], true)) {
                continue;
            }
            if ($c->cara_hitung === 'tetap') {
                if ($r && $r['nominal'] !== null) {
                    $hasil['baris'][$kode] = ['nominal' => (int) $r['nominal'], 'mode' => 'tetap', 'otomatis' => null, 'keterangan' => null];
                }

                continue;
            }
            if (! $c->aktif) {
                continue;
            }
            if ($c->cara_hitung === 'satuan') {
                $jumlah = self::jumlah($satuan[$kode] ?? null);
                if ($jumlah !== null) {
                    [$tarif, $mode] = $this->tarifSatuan($k, $c, $tgl, $r);
                    if ($tarif === null) {
                        $hasil['peringatan'][] = "Tarif \"{$c->nama}\" belum ada — isi di Komponen Gaji › Tabel tarif, atau tarif orangnya di Gaji Karyawan.";
                    }
                    $hasil['baris'][$kode] = ['nominal' => self::kali($tarif ?? 0, $jumlah), 'mode' => $mode, 'otomatis' => null,
                        'keterangan' => null, 'jumlah' => $jumlah, 'tarif' => $tarif];
                }

                continue;
            }
            if ($c->cara_hitung === 'persen') {
                $tunda[$kode] = $r;

                continue;
            }
            [$oto, $ket] = $this->dariTabel($k, $c, $tgl, $hasil);
            $this->pasang($hasil, $c, $r, $oto, $ket);
        }
        // Persentase menyusul: dasarnya nilai penuh komponen lain, termasuk yang manual.
        foreach ($tunda as $kode => $r) {
            $c = $this->komponen[$kode];
            $persen = (string) $c->persen;
            $oto = Pph21::persenDari($hasil['baris'][$c->kode_dasar]['nominal'] ?? 0, $persen);
            $this->pasang($hasil, $c, $r, $oto, str_replace('.', ',', Bpjs::persen($persen)).'% × '.($this->komponen[$c->kode_dasar]->nama ?? '?'), ['persen' => $persen]);
        }

        return $hasil;
    }

    /** Nominal per kode saja. @return array<string,int> */
    public function nominal(Karyawan $k, CarbonInterface $tgl): array
    {
        return array_map(fn ($b) => $b['nominal'], $this->nilai($k, $tgl)['baris']);
    }

    /** Nilai menurut cara hitungnya seandainya mode orang ini otomatis — pembanding di layar Gaji Karyawan. */
    public function nilaiOtomatis(Karyawan $k, KomponenGaji $c, CarbonInterface $tgl): ?int
    {
        $buang = ['catatan' => []];

        return match ($c->cara_hitung) {
            'pendidikan', 'masa_kerja', 'jabatan' => $this->dariTabel($k, $c, $tgl, $buang)[0],
            'persen' => Pph21::persenDari($this->nominal($k, $tgl)[$c->kode_dasar] ?? 0, (string) $c->persen),
            default => null,
        };
    }

    /** Jumlah komponen "Dasar BPJS", bulan penuh. */
    public function dasarBpjs(Karyawan $k, CarbonInterface $tgl): int
    {
        return array_sum(array_filter($this->nominal($k, $tgl),
            fn ($kode) => $this->komponen[$kode]->dasar_bpjs && $this->komponen[$kode]->jenis === 'pendapatan', ARRAY_FILTER_USE_KEY));
    }

    /**
     * Tarif per satuan seseorang: tarif orang itu (manual) atau tarif umum.
     *
     * @return array{0:?int,1:string}
     */
    public function tarifSatuan(Karyawan $k, KomponenGaji $c, CarbonInterface $tgl, ?array $ketetapan = null): array
    {
        $r = $ketetapan ?? GajiService::ketetapan($k->kode, $tgl)[$c->kode] ?? null;
        if (($r['mode'] ?? $c->mode_bawaan) === 'manual') {
            return [isset($r['nominal']) ? (int) $r['nominal'] : null, 'manual'];
        }

        return [$this->tarif($tgl)[$c->kode][TarifKomponen::UMUM] ?? null, 'otomatis'];
    }

    /** @param  array{mode:string,nominal:?string}|null  $r */
    private function pasang(array &$hasil, KomponenGaji $c, ?array $r, ?int $oto, ?string $ket, array $lain = []): void
    {
        if (($r['mode'] ?? $c->mode_bawaan) === 'manual') {
            if (! $r || $r['nominal'] === null) {
                return; // manual & tak pernah diisi = tidak diberikan
            }
            $hasil['baris'][$c->kode] = ['nominal' => (int) $r['nominal'], 'mode' => 'manual', 'otomatis' => $oto ?? 0, 'keterangan' => $ket] + $lain;
        } elseif ($oto !== null) {
            $hasil['baris'][$c->kode] = ['nominal' => $oto, 'mode' => 'otomatis', 'otomatis' => $oto, 'keterangan' => $ket] + $lain;
        }
    }

    /** @return array{0:?int,1:?string} nominal & dasar yang dipakai */
    private function dariTabel(Karyawan $k, KomponenGaji $c, CarbonInterface $tgl, array &$hasil): array
    {
        $tabel = $this->tarif($tgl)[$c->kode] ?? [];
        if ($c->cara_hitung === 'pendidikan') {
            $j = ProfilKaryawan::pendidikanDiakui($k->kode, $tgl->toDateString());
            if ($j === null) {
                $hasil['catatan'][] = "{$c->nama}: belum ada pendidikan yang diakui di Profil.";

                return [null, null];
            }
            if (! isset($tabel[$j])) {
                $hasil['catatan'][] = "{$c->nama}: jenjang ".Pendidikan::JENJANG[$j].' tidak ada di tabel tarif.';
            }

            return [$tabel[$j] ?? null, Pendidikan::JENJANG[$j]];
        }
        if ($c->cara_hitung === 'masa_kerja') {
            if (! $k->tanggal_masuk) {
                $hasil['catatan'][] = "{$c->nama}: tanggal masuk karyawan kosong.";

                return [null, null];
            }
            $masuk = Carbon::parse($k->tanggal_masuk);
            $tahun = $masuk->gt($tgl) ? 0 : (int) $masuk->diffInYears($tgl);
            $batas = collect(array_keys($tabel))->map(fn ($b) => (int) $b)->filter(fn ($b) => $b <= $tahun)->max();

            return [$batas === null ? null : $tabel[$batas], "masa kerja {$tahun} tahun"];
        }
        // jabatan — rangkap jabatan dijumlah
        $nilai = null;
        $nama = [];
        foreach (JabatanKaryawan::where('kode_karyawan', $k->kode)->berlaku($tgl->toDateString())->with('jabatan')->get() as $j) {
            if (isset($tabel[$j->id_jabatan])) {
                $nilai += $tabel[$j->id_jabatan];
                $nama[] = $j->jabatan->nama;
            }
        }

        return [$nilai, $nama ? implode(' + ', $nama) : null];
    }

    // ── Aritmetika satuan (dua angka desimal, tanpa float) ────────────

    /** "12,5" → "12.5"; kosong / nol / bukan angka → null. */
    public static function jumlah(string|int|float|null $v): ?string
    {
        $v = str_replace(',', '.', trim((string) $v));
        if (! preg_match('/^\d{1,5}(\.\d{1,2})?$/', $v) || (float) $v <= 0) {
            return null;
        }

        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : (string) (int) $v;
    }

    public static function kali(int $tarif, string $jumlah): int
    {
        return intdiv($tarif * self::sen($jumlah) + 50, 100);
    }

    /** "12.5" → 1250 */
    public static function sen(string $jumlah): int
    {
        [$u, $d] = array_pad(explode('.', $jumlah), 2, '');

        return (int) $u * 100 + (int) str_pad(substr($d, 0, 2), 2, '0');
    }

    public static function dariSen(int $sen): string
    {
        return rtrim(rtrim(sprintf('%d.%02d', intdiv($sen, 100), $sen % 100), '0'), '.');
    }

    /** @return array<string,string> kunci => label baris tabel tarif */
    public static function kunciTabel(KomponenGaji $c): array
    {
        return match ($c->cara_hitung) {
            'pendidikan' => Pendidikan::JENJANG,
            'jabatan' => Jabatan::orderByDesc('aktif')->orderBy('jenis')->orderBy('urutan')->orderBy('nama')->get()
                ->mapWithKeys(fn ($j) => [(string) $j->id => $j->nama.' ('.strtolower(Jabatan::JENIS[$j->jenis]).')'.($j->aktif ? '' : ' — nonaktif')])->all(),
            'satuan' => [TarifKomponen::UMUM => 'Tarif umum per '.($c->satuan ?: 'satuan')],
            default => [],
        };
    }
}
