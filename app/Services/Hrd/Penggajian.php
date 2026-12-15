<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\Pph21Awal;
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
 * Satu slip = komponen tetap yang berlaku di AKHIR bulan + komponen tidak tetap isian HRD, lalu:
 *  - BPJS (Bpjs::untuk, akhir bulan): bagian pegawai dipotong; premi Kes/JKK/JKM yayasan menambah bruto PPh.
 *  - PPh 21: TER bulanan; di MASA TERAKHIR (Desember, atau bulan karyawan keluar) dihitung setahun dari
 *    slip-slip tahun itu (+ saldo awal di luar aplikasi), dikurangi PPh yang BENAR-BENAR sudah dipotong.
 *    Negatif = lebih dipotong → dikembalikan lewat slip (menambah gaji bersih).
 *  - Cicilan pinjaman karyawan: Σ termin yang jatuh tempo s.d. akhir bulan − sudah dibayar − sudah masuk
 *    paket lain yang belum disetujui; maks. sisa pinjaman. HRD boleh menimpa per pinjaman.
 *    (Pencatatan cicilan & jurnal terjadi saat disetujui keuangan — Fase 6b.)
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
            $komponen = KomponenGaji::all()->keyBy('kode');
            foreach ($paket->slip()->with('karyawan')->get() as $slip) {
                self::hitungSlip($slip, $komponen);
            }
            $paket->update(['dihitung_pada' => now()]);

            return $baru;
        });
    }

    /**
     * Simpan isian HRD untuk satu slip lalu hitung ulang slip itu.
     *
     * @param  array<string,int|string|null>  $tambahan  kode komponen TIDAK TETAP => nominal
     * @param  array<int|string,int|string|null>  $cicilan  id pinjaman => nominal (kosong = otomatis)
     */
    public static function simpanIsian(SlipGaji $slip, array $tambahan, array $cicilan): void
    {
        self::pastikanDraf($slip->paket);
        $tidakTetap = KomponenGaji::where('sifat', 'tidak_tetap')->pluck('kode')->flip();
        $isian = ['tambahan' => [], 'cicilan' => []];
        foreach ($tambahan as $kode => $v) {
            $n = GajiService::normal($v);
            if ($n !== null && (int) $n > 0 && isset($tidakTetap[$kode])) {
                $isian['tambahan'][$kode] = (int) $n;
            }
        }
        foreach ($cicilan as $id => $v) {
            $n = GajiService::normal($v);
            if ($n !== null) {
                $isian['cicilan'][(string) (int) $id] = (int) $n;
            }
        }
        DB::transaction(function () use ($slip, $isian) {
            $slip->isian = json_encode($isian);
            $slip->save();
            self::hitungSlip($slip->fresh('karyawan'), KomponenGaji::all()->keyBy('kode'));
        });
    }

    /** @param  Collection<string,KomponenGaji>  $komponen */
    public static function hitungSlip(SlipGaji $slip, Collection $komponen): SlipGaji
    {
        $k = $slip->karyawan;
        $periode = $slip->paket->periode;
        $akhir = $periode->copy()->endOfMonth();
        $isian = $slip->dataIsian();
        $peringatan = [];

        // ── Komponen ──────────────────────────────────────────────────────
        $baris = [];
        foreach (GajiService::berlaku($k->kode, $akhir) as $kode => $v) {
            $baris[$kode] = (int) $v['nominal'];
        }
        foreach ($isian['tambahan'] ?? [] as $kode => $n) {
            $baris[$kode] = ($baris[$kode] ?? 0) + (int) $n;
        }
        $komponenSlip = [];
        $pendapatan = $potongan = $brutoKomponen = 0;
        foreach ($baris as $kode => $n) {
            $c = $komponen[$kode] ?? null;
            if (! $c || $n === 0) {
                continue;
            }
            $komponenSlip[] = ['kode' => $kode, 'nama' => $c->nama, 'jenis' => $c->jenis, 'nominal' => $n,
                'sifat' => $c->sifat, 'kena_pph' => (bool) $c->kena_pph, 'urutan' => $c->urutan];
            if ($c->jenis === 'pendapatan') {
                $pendapatan += $n;
                $brutoKomponen += $c->kena_pph ? $n : 0;
            } else {
                $potongan += $n;
            }
        }
        usort($komponenSlip, fn ($a, $b) => [$a['jenis'] === 'potongan', $a['urutan'], $a['kode']] <=> [$b['jenis'] === 'potongan', $b['urutan'], $b['kode']]);
        if ($pendapatan === 0) {
            $peringatan[] = 'Belum ada gaji tetap yang berlaku — tetapkan di Gaji Karyawan.';
        }

        // ── BPJS ──────────────────────────────────────────────────────────
        $bpjs = Bpjs::untuk($k->kode, $akhir);
        if ($bpjs['program'] && $bpjs['dasar_upah'] === 0) {
            $peringatan[] = 'Dasar upah BPJS nol.';
        }
        if ($bpjs['tanpa_aturan']) {
            $peringatan[] = 'Belum ada aturan BPJS untuk: '.implode(', ', $bpjs['tanpa_aturan']).'.';
        }
        $bruto = $brutoKomponen + $bpjs['premi_bruto'];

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

        $bersih = $pendapatan - $potongan - $bpjs['potongan_gaji'] - $pph['pph'] - array_sum(array_column($cicilan, 'nominal'));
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
                ],
                'pph' => $pph,
                'cicilan' => $cicilan,
                'bersih' => $bersih,
                'peringatan' => $peringatan,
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
        $slip->delete();
    }

    /** @return array{pendapatan:int,potongan:int,bpjs_pegawai:int,bpjs_yayasan:int,pph:int,cicilan:int,bersih:int,peringatan:int} */
    public static function total(Collection $slip): array
    {
        $t = array_fill_keys(['pendapatan', 'potongan', 'bpjs_pegawai', 'bpjs_yayasan', 'pph', 'cicilan', 'bersih', 'peringatan'], 0);
        foreach ($slip as $s) {
            $r = $s->dataRincian();
            $t['pendapatan'] += $r['pendapatan'] ?? 0;
            $t['potongan'] += $r['potongan'] ?? 0;
            $t['bpjs_pegawai'] += $r['bpjs']['potongan_gaji'] ?? 0;
            $t['bpjs_yayasan'] += $r['bpjs']['beban_yayasan'] ?? 0;
            $t['pph'] += $r['pph']['pph'] ?? 0;
            $t['cicilan'] += array_sum(array_column($r['cicilan'] ?? [], 'nominal'));
            $t['bersih'] += $r['bersih'] ?? 0;
            $t['peringatan'] += $s->jumlah_peringatan;
        }

        return $t;
    }

    private static function pastikanDraf(PaketGaji $paket): void
    {
        if (! $paket->draf()) {
            throw new AppException(422, 'Paket gaji '.$paket->namaPeriode().' sudah '.strtolower(PaketGaji::STATUS[$paket->status] ?? $paket->status).' — tak bisa diubah.');
        }
    }
}
