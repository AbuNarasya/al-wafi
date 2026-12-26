<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\Rapel;
use App\Models\Hrd\SlipGaji;
use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * RAPEL — selisih gaji bulan-bulan lalu yang dibayar di paket berjalan (HRD Lanjutan tahap B). Butuh brankas terbuka.
 *
 * Otomatis: komponen PENDAPATAN di slip yang sudah disetujui dihitung ulang dengan data terkini (gaji/tarif/pendidikan/
 * jabatan yang tanggal berlakunya mundur). Selisihnya DIUSULKAN; HRD menerima atau menolak. Paket lama tak pernah diubah.
 * Tidak ikut dibandingkan: isian bulanan, komponen yang bulan itu ditimpa manual di slip, komponen yang cara hitungnya
 * sudah diganti, dan komponen nonaktif — semuanya bukan akibat tanggal berlaku mundur.
 * Persentase & hari prorata memakai angka yang tersimpan di slip lama, supaya mengganti setelan tak melahirkan rapel.
 */
final class RapelGaji
{
    public const BULAN_MUNDUR = 12;

    /** Susun ulang usulan otomatis paket draf ini. Usulan yang sudah diputus tak disentuh. @return int jumlah usulan */
    public static function cari(PaketGaji $paket, HitungKomponen $h): int
    {
        Rapel::where('id_paket', $paket->id)->where('jenis', 'otomatis')->where('status', 'usulan')->delete();
        $lama = PaketGaji::whereIn('status', LaporanGaji::FINAL)->whereDate('periode', '<', $paket->periode->toDateString())
            ->whereDate('periode', '>=', $paket->periode->copy()->subMonths(self::BULAN_MUNDUR)->toDateString())->orderBy('periode')->get();
        if ($lama->isEmpty()) {
            return 0;
        }
        $kode = $paket->slip()->pluck('kode_karyawan')->all();
        $putusan = Rapel::whereIn('kode_karyawan', $kode)->whereIn('status', ['diterima', 'ditolak'])->get()
            ->groupBy(fn ($r) => $r->kode_karyawan.'|'.$r->kode_komponen.'|'.$r->bulan->toDateString());
        $n = 0;
        foreach ($lama as $p) {
            foreach ($p->slip()->with('karyawan')->whereIn('kode_karyawan', $kode)->get() as $s) {
                $s->setRelation('paket', $p);
                foreach (self::selisih($s, $h) as $komponen => $beda) {
                    $sudah = $putusan[$s->kode_karyawan.'|'.$komponen.'|'.$p->periode->toDateString()] ?? collect();
                    $beda -= $sudah->where('status', 'diterima')->sum(fn ($r) => (int) $r->nominal);
                    if ($beda === 0 || $sudah->contains(fn ($r) => $r->status === 'ditolak' && (int) $r->nominal === $beda)) {
                        continue;
                    }
                    Rapel::create(['id_paket' => $paket->id, 'kode_karyawan' => $s->kode_karyawan, 'kode_komponen' => $komponen,
                        'bulan' => $p->periode->toDateString(), 'jenis' => 'otomatis', 'status' => 'usulan', 'nominal' => $beda]);
                    $n++;
                }
            }
        }

        return $n;
    }

    /** @return array<string,int> kode komponen => (seharusnya − yang tercatat di slip lama) */
    private static function selisih(SlipGaji $s, HitungKomponen $h): array
    {
        $k = $s->karyawan;
        $periode = $s->paket->periode;
        $lama = $keluar = [];
        foreach ($s->dataRincian()['komponen'] ?? [] as $b) {
            $asal = $b['asal'] ?? 'komponen';
            if ($asal === 'komponen') {
                $lama[$b['kode']] = $b;
            } elseif ($asal === 'alih' && $b['nominal'] < 0 && $b['jumlah'] !== null) {
                $keluar[$b['kode']] = ($keluar[$b['kode']] ?? 0) + HitungKomponen::sen($b['jumlah']);
            }
        }
        // Jumlah satuan dibaca dari slip lamanya (bisa berasal dari isian atau rekap absensi); yang dirapel hanya tarifnya.
        $satuan = array_filter(array_map(fn ($b) => $b['jumlah'] ?? null, $lama)) + ($s->dataIsian()['satuan'] ?? []);
        $kini = $h->nilai($k, Penggajian::tanggalDasar($k, $periode), $satuan)['baris'];
        $hasil = [];
        foreach (array_keys($lama + $kini) as $kode) {
            $c = $h->komponen[$kode] ?? null;
            $l = $lama[$kode] ?? null;
            if (! $c || ! $c->aktif || $c->jenis !== 'pendapatan' || $c->cara_hitung === 'bulanan' || ($l['mode'] ?? '') === 'timpa'
                || ($l && ($l['cara'] ?? 'tetap') !== $c->cara_hitung) || ($c->cara_hitung === 'persen' && ! $l)) {
                continue;
            }
            $baru = $kini[$kode]['nominal'] ?? 0;
            $tercatat = (int) ($l['nominal'] ?? 0);
            if ($c->cara_hitung === 'satuan') {
                // Jam yang dialihkan sudah menjadi milik pengganti → hanya jam yang tersisa yang dirapel.
                $sisa = max(0, HitungKomponen::sen($kini[$kode]['jumlah'] ?? $l['jumlah'] ?? '0') - ($keluar[$kode] ?? 0));
                $baru = HitungKomponen::kali((int) ($kini[$kode]['tarif'] ?? 0), HitungKomponen::dariSen($sisa));
                $tercatat = HitungKomponen::kali((int) ($l['tarif'] ?? 0), HitungKomponen::dariSen($sisa));
            } elseif ($c->cara_hitung === 'persen' && ($kini[$kode]['mode'] ?? '') === 'otomatis' && isset($l['persen'])) {
                $baru = Pph21::persenDari($kini[$c->kode_dasar]['nominal'] ?? 0, $l['persen']);
            }
            if ($c->cara_hitung !== 'satuan') {
                $pro = $l ? ($l['prorata'] ?? null) : ($c->prorata ? Prorata::untuk($k, $periode, $c->dasar_prorata) : null);
                $baru = $pro ? Prorata::terapkan($baru, $pro) : $baru;
            }
            if ($baru !== $tercatat) {
                $hasil[$kode] = $baru - $tercatat;
            }
        }

        return $hasil;
    }

    /** @param list<int> $id */
    public static function putuskan(PaketGaji $paket, array $id, string $status, User $oleh): int
    {
        Penggajian::pastikanDraf($paket);

        return DB::transaction(function () use ($paket, $id, $status, $oleh) {
            $rows = Rapel::where('id_paket', $paket->id)->where('jenis', 'otomatis')->whereIn('id', $id)->get();
            foreach ($rows as $r) {
                $r->update(['status' => $status, 'diputus_oleh' => $status === 'usulan' ? null : $oleh->id_pengguna]);
            }
            self::hitung($paket, $rows->pluck('kode_karyawan')->unique()->all());

            return $rows->count();
        });
    }

    /** @param array{kode_karyawan:string,kode_komponen:string,bulan:string,arah:string,nominal:int|string,alasan:string} $data */
    public static function tambahManual(PaketGaji $paket, array $data, User $oleh): Rapel
    {
        Penggajian::pastikanDraf($paket);
        $bulan = Carbon::parse($data['bulan'].'-01');
        if (! $bulan->lt($paket->periode)) {
            throw new AppException(422, 'Bulan yang dirapel harus sebelum '.$paket->namaPeriode().'.');
        }
        if (! KomponenGaji::where('jenis', 'pendapatan')->whereKey($data['kode_komponen'])->exists()) {
            throw new AppException(422, 'Rapel hanya untuk komponen pendapatan.');
        }
        if (! $paket->slip()->where('kode_karyawan', $data['kode_karyawan'])->exists()) {
            throw new AppException(422, (Karyawan::find($data['kode_karyawan'])?->nama ?? 'Karyawan itu').' tidak ada di paket ini.');
        }
        $n = (int) GajiService::normal($data['nominal']);
        if ($n <= 0) {
            throw new AppException(422, 'Nominal rapel harus lebih dari nol.');
        }

        return DB::transaction(function () use ($paket, $data, $bulan, $n, $oleh) {
            $r = Rapel::create(['id_paket' => $paket->id, 'kode_karyawan' => $data['kode_karyawan'], 'kode_komponen' => $data['kode_komponen'],
                'bulan' => $bulan->toDateString(), 'jenis' => 'manual', 'status' => 'diterima',
                'nominal' => $data['arah'] === 'lebih' ? -$n : $n, 'alasan' => $data['alasan'], 'diputus_oleh' => $oleh->id_pengguna]);
            // Rapel manual bisa menutup selisih yang sedang diusulkan → usulan orang itu disusun ulang.
            self::cari($paket, new HitungKomponen);
            self::hitung($paket, [$data['kode_karyawan']]);

            return $r;
        });
    }

    public static function hapusManual(PaketGaji $paket, Rapel $r): void
    {
        Penggajian::pastikanDraf($paket);
        DB::transaction(function () use ($paket, $r) {
            $r->delete();
            self::cari($paket, new HitungKomponen);
            self::hitung($paket, [$r->kode_karyawan]);
        });
    }

    /** @return list<array<string,mixed>> baris slip dari rapel yang diterima */
    public static function baris(SlipGaji $slip, HitungKomponen $h): array
    {
        return Rapel::where('id_paket', $slip->id_paket)->where('kode_karyawan', $slip->kode_karyawan)->where('status', 'diterima')
            ->orderBy('bulan')->orderBy('kode_komponen')->get()
            ->filter(fn ($r) => isset($h->komponen[$r->kode_komponen]))
            ->map(fn ($r) => Penggajian::barisSlip($h->komponen[$r->kode_komponen], (int) $r->nominal, [
                'asal' => 'rapel', 'label' => ((int) $r->nominal < 0 ? 'Koreksi ' : 'Rapel ').$h->komponen[$r->kode_komponen]->nama,
                'keterangan' => 'untuk '.PaketGaji::namaBulan($r->bulan),
            ]))->values()->all();
    }

    /** @param list<string> $kode */
    private static function hitung(PaketGaji $paket, array $kode): void
    {
        $h = new HitungKomponen;
        foreach ($paket->slip()->with(['karyawan', 'paket'])->whereIn('kode_karyawan', $kode)->get() as $s) {
            Penggajian::hitungSlip($s, $h);
        }
    }
}
