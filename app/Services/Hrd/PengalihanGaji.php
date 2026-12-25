<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\Pengalihan;
use App\Models\Hrd\SlipGaji;
use App\Models\Karyawan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PENGALIHAN TUNJANGAN, mis. guru pengganti (HRD Lanjutan tahap B). Total beban tetap: slip yang digantikan
 * berkurang persis sebesar yang diterima penggantinya. Komponen per satuan dinilai dengan tarif orang yang
 * DIGANTIKAN; komponen lain memakai nominal ketikan. Butuh brankas terbuka.
 */
final class PengalihanGaji
{
    /** @param array{tanggal:string,kode_komponen:string,dari:string,kepada:string,jumlah:?string,nominal:int|string|null,alasan:string} $data */
    public static function simpan(array $data, User $oleh): Pengalihan
    {
        $c = KomponenGaji::where('jenis', 'pendapatan')->where('aktif', true)->find($data['kode_komponen']);
        if (! $c) {
            throw new AppException(422, 'Pilih komponen pendapatan yang aktif.');
        }
        if ($data['dari'] === $data['kepada']) {
            throw new AppException(422, 'Penggantinya harus orang lain.');
        }
        $jumlah = $nominal = null;
        if ($c->cara_hitung === 'satuan') {
            $jumlah = HitungKomponen::jumlah($data['jumlah'] ?? null);
            if ($jumlah === null) {
                throw new AppException(422, 'Isi jumlah '.($c->satuan ?: 'satuan').' yang digantikan.');
            }
        } else {
            $nominal = GajiService::normal($data['nominal'] ?? null);
            if ((int) $nominal <= 0) {
                throw new AppException(422, "Isi nominal \"{$c->nama}\" yang dialihkan.");
            }
        }
        $tgl = Carbon::parse($data['tanggal']);

        return DB::transaction(function () use ($data, $c, $jumlah, $nominal, $tgl, $oleh) {
            $paket = self::paketTerbuka($tgl);
            $slip = $paket?->slip()->where('kode_karyawan', $data['dari'])->first();
            if ($slip) {
                self::tolakBilaLebih($slip, $c, $jumlah, $nominal, $tgl);
            }
            $p = Pengalihan::create(['tanggal' => $tgl->toDateString(), 'kode_komponen' => $c->kode, 'dari' => $data['dari'], 'kepada' => $data['kepada'],
                'jumlah' => $jumlah, 'nominal' => $nominal, 'alasan' => $data['alasan'], 'dibuat_oleh' => $oleh->id_pengguna]);
            self::hitungKeduanya($paket, $p);

            return $p;
        });
    }

    public static function hapus(Pengalihan $p): void
    {
        DB::transaction(function () use ($p) {
            $paket = self::paketTerbuka($p->tanggal);
            $p->delete();
            self::hitungKeduanya($paket, $p);
        });
    }

    /** Paket bulan itu bila sudah ada; ditolak bila sudah diajukan. */
    private static function paketTerbuka(CarbonInterface $tgl): ?PaketGaji
    {
        $paket = PaketGaji::whereDate('periode', $tgl->copy()->startOfMonth()->toDateString())->first();
        if ($paket) {
            Penggajian::pastikanDraf($paket);
        }

        return $paket;
    }

    private static function hitungKeduanya(?PaketGaji $paket, Pengalihan $p): void
    {
        if (! $paket) {
            return;
        }
        $h = new HitungKomponen;
        foreach ($paket->slip()->with(['karyawan', 'paket'])->whereIn('kode_karyawan', [$p->dari, $p->kepada])->get() as $s) {
            Penggajian::hitungSlip($s, $h);
        }
    }

    /** Hanya bisa diperiksa bila isian orang yang digantikan sudah ada; selebihnya dijaga peringatan slip. */
    private static function tolakBilaLebih(SlipGaji $slip, KomponenGaji $c, ?string $jumlah, ?string $nominal, CarbonInterface $tgl): void
    {
        $sudah = Pengalihan::bulan($tgl)->where('dari', $slip->kode_karyawan)->where('kode_komponen', $c->kode)->get();
        if ($jumlah !== null) {
            $punya = HitungKomponen::jumlah($slip->dataIsian()['satuan'][$c->kode] ?? null);
            $total = HitungKomponen::sen($jumlah) + $sudah->sum(fn ($p) => HitungKomponen::sen((string) $p->jumlah));
            if ($punya !== null && $total > HitungKomponen::sen($punya)) {
                throw new AppException(422, 'Melebihi jumlah '.($c->satuan ?: 'satuan')." {$slip->karyawan->nama} bulan itu: tercatat ".str_replace('.', ',', $punya)
                    .', dialihkan '.str_replace('.', ',', HitungKomponen::dariSen($total)).'.');
            }

            return;
        }
        $punya = collect($slip->dataRincian()['komponen'] ?? [])->first(fn ($b) => $b['kode'] === $c->kode && ($b['asal'] ?? 'komponen') === 'komponen')['nominal'] ?? 0;
        if ((int) $nominal + $sudah->sum(fn ($p) => (int) $p->nominal) > $punya) {
            throw new AppException(422, "Melebihi \"{$c->nama}\" {$slip->karyawan->nama} bulan itu.");
        }
    }

    /**
     * Baris slip akibat pengalihan: minus bagi yang digantikan, plus bagi pengganti.
     *
     * @param  array<string,array<string,mixed>>  $dasar  baris komponen slip ini, dikunci kode
     * @param  list<string>  $peringatan
     * @return list<array<string,mixed>>
     */
    public static function baris(SlipGaji $slip, HitungKomponen $h, array $dasar, array $isianSatuan, array &$peringatan): array
    {
        $periode = $slip->paket->periode;
        $kode = $slip->kode_karyawan;
        $semua = Pengalihan::bulan($periode)->where(fn ($q) => $q->where('dari', $kode)->orWhere('kepada', $kode))
            ->with(['asal', 'penerima'])->orderBy('tanggal')->orderBy('id')->get();
        if ($semua->isEmpty()) {
            return [];
        }
        $adaSlip = SlipGaji::where('id_paket', $slip->id_paket)->whereIn('kode_karyawan', $semua->pluck('dari')->merge($semua->pluck('kepada')))
            ->pluck('kode_karyawan')->flip();
        $hasil = [];
        $keluar = [];
        foreach ($semua as $p) {
            $c = $h->komponen[$p->kode_komponen] ?? null;
            if (! $c) {
                continue;
            }
            $minus = $p->dari === $kode;
            $lawan = $minus ? $p->penerima : $p->asal;
            if (! isset($adaSlip[$lawan->kode])) {
                $peringatan[] = "Pengalihan \"{$c->nama}\" {$p->tanggal->format('d/m')}: {$lawan->nama} tidak ada di paket ini.";
            }
            $jumlah = $p->jumlah === null ? null : HitungKomponen::jumlah($p->jumlah);
            if ($jumlah !== null) {
                [$tarif] = $h->tarifSatuan($p->asal, $c, Penggajian::tanggalDasar($p->asal, $periode));
                if ($tarif === null) {
                    $peringatan[] = "Pengalihan \"{$c->nama}\": tarif {$p->asal->nama} belum ada.";
                }
                $n = HitungKomponen::kali($tarif ?? 0, $jumlah);
            } else {
                $n = (int) $p->nominal;
            }
            if ($minus) {
                $keluar[$c->kode] ??= ['sen' => 0, 'nominal' => 0];
                $keluar[$c->kode]['sen'] += $jumlah === null ? 0 : HitungKomponen::sen($jumlah);
                $keluar[$c->kode]['nominal'] += $n;
            }
            $hasil[] = Penggajian::barisSlip($c, $minus ? -$n : $n, [
                'asal' => 'alih', 'jumlah' => $jumlah,
                'label' => $c->nama.($minus ? ' dialihkan ke ' : ' menggantikan ').$lawan->nama,
                'keterangan' => $p->tanggal->format('d/m').($jumlah !== null ? ' · '.str_replace('.', ',', $jumlah).' '.($c->satuan ?: 'satuan') : ''),
            ]);
        }
        foreach ($keluar as $kodeK => $x) {
            $c = $h->komponen[$kodeK];
            $lebih = $c->cara_hitung === 'satuan'
                ? $x['sen'] > HitungKomponen::sen(HitungKomponen::jumlah($isianSatuan[$kodeK] ?? null) ?? '0')
                : $x['nominal'] > ($dasar[$kodeK]['nominal'] ?? 0);
            if ($lebih) {
                $peringatan[] = "\"{$c->nama}\" yang dialihkan melebihi yang dimiliki bulan ini — periksa isian bulan ini atau catatan pengalihannya.";
            }
        }

        return $hasil;
    }
}
