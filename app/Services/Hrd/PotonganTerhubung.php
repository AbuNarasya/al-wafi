<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\Daycare;
use App\Models\Hrd\DaycareBulan;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\PotonganKaryawan;
use App\Models\Hrd\PotonganTercatat;
use App\Models\Hrd\SlipGaji;
use App\Models\PembayaranSantri;
use App\Models\TagihanLaundry;
use App\Models\User;
use App\Services\Modules\PembayaranSantriService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * POTONGAN GAJI YANG TERHUBUNG KE MODUL LAIN (HRD Lanjutan tahap C).
 *
 *  - daftar_ulang : rencana potong gaji atas tagihan daftar ulang anak karyawan. Saat disetujui, tagihannya berkurang
 *                   sebagai pembayaran santri "Potong gaji" (jurnalnya jurnal gaji, tak ada jurnal kedua).
 *  - daycare      : isian petugas pada bulan yang sudah DIKUNCI.
 *  - laundry      : kelebihan kuota karyawan pada bulan yang tagihannya sudah TERBIT.
 *
 * Yang sudah dipotong = `hrd_potongan_tercatat` (diisi saat disetujui, dihapus saat dibatalkan). Yang ditunda (diisi 0
 * atau kurang) otomatis ditawarkan lagi di paket berikutnya karena masih tersisa.
 */
final class PotonganTerhubung
{
    public const JENIS = ['daftar_ulang' => 'Daftar ulang anak karyawan', 'daycare' => 'Daycare', 'laundry' => 'Kelebihan laundry'];

    public const KUNCI_BATAS = 'batas_potongan_persen';

    public const BATAS_BAWAAN = 50;

    /** Batas jumlah potongan terhadap pendapatan (persen). 0 = tanpa batas. */
    public static function batas(): int
    {
        return (int) (PengaturanHrd::nilai(self::KUNCI_BATAS) ?? self::BATAS_BAWAAN);
    }

    /**
     * Potongan yang bisa masuk slip ini. `kunci` = jenis-idSumber, dipakai isian HRD untuk menimpa nominalnya.
     *
     * @param  array<string,int>  $timpa  kunci => nominal isian HRD
     * @return list<array{kunci:string,jenis:string,id:int,nama:string,sisa:int,otomatis:int,nominal:int,ditimpa:bool}>
     */
    public static function untuk(SlipGaji $slip, string $kode, CarbonInterface $akhir, array $timpa): array
    {
        $sumber = array_merge(self::daftarUlang($kode, $akhir), self::daycare($kode, $akhir), self::laundry($kode, $akhir));
        if ($sumber === []) {
            return [];
        }
        // Sudah dimasukkan paket lain yang belum disetujui (belum tercatat sebagai potongan).
        $tertahan = [];
        $lain = SlipGaji::where('kode_karyawan', $kode)->where('hrd_slip_gaji.id', '!=', $slip->id)
            ->whereHas('paket', fn ($q) => $q->whereIn('status', ['draf', 'diajukan']))->get();
        foreach ($lain as $s) {
            foreach ($s->dataRincian()['terhubung'] ?? [] as $t) {
                $tertahan[$t['kunci']] = ($tertahan[$t['kunci']] ?? 0) + (int) $t['nominal'];
            }
        }

        $hasil = [];
        foreach ($sumber as $s) {
            $kunci = $s['jenis'].'-'.$s['id'];
            $tahan = $tertahan[$kunci] ?? 0;
            $sisa = max(0, $s['sisa'] - $tahan);
            if ($sisa === 0) {
                continue;
            }
            $otomatis = min($sisa, max(0, $s['jatuh'] - $tahan));
            $ditimpa = array_key_exists($kunci, $timpa);
            $hasil[] = ['kunci' => $kunci, 'jenis' => $s['jenis'], 'id' => $s['id'], 'nama' => $s['nama'], 'sisa' => $sisa, 'otomatis' => $otomatis,
                'nominal' => $ditimpa ? min($sisa, (int) $timpa[$kunci]) : $otomatis, 'ditimpa' => $ditimpa];
        }

        return $hasil;
    }

    /** @return list<array{jenis:string,id:int,nama:string,sisa:int,jatuh:int}> */
    private static function daftarUlang(string $kode, CarbonInterface $akhir): array
    {
        $rencana = PotonganKaryawan::with(['tagihan.jenis', 'tagihan.santri'])->where('kode_karyawan', $kode)->where('status', 'aktif')
            ->whereDate('mulai', '<=', $akhir->toDateString())->orderBy('id')->get();
        if ($rencana->isEmpty()) {
            return [];
        }
        $terpotong = PotonganTercatat::terpotong('daftar_ulang', $rencana->pluck('id'));
        $hasil = [];
        foreach ($rencana as $r) {
            if (! $r->tagihan?->berlaku()) {
                continue;
            }
            $sudah = $terpotong[$r->id] ?? 0;
            $hasil[] = ['jenis' => 'daftar_ulang', 'id' => $r->id,
                'nama' => ($r->tagihan->jenis?->nama ?? 'Daftar ulang').' '.$r->tagihan->santri?->nama,
                // Wali boleh saja membayar lewat jalan lain → yang dipotong tak pernah melebihi sisa tagihannya.
                'sisa' => max(0, min(self::rupiah($r->total) - $sudah, self::ruang($r))),
                'jatuh' => self::jatuhTempo($r, $akhir) - $sudah];
        }

        return $hasil;
    }

    /** Σ cicilan rencana yang seharusnya sudah dipotong s.d. akhir bulan itu. */
    public static function jatuhTempo(PotonganKaryawan $r, CarbonInterface $akhir): int
    {
        $ke = ($akhir->year - $r->mulai->year) * 12 + $akhir->month - $r->mulai->month + 1;
        $total = self::rupiah($r->total);

        return $ke <= 0 ? 0 : min($total, (int) ceil($total / max(1, $r->jumlah_bulan)) * $ke);
    }

    /** Sisa tagihan yang belum dijanjikan setoran wali (menunggu verifikasi). */
    private static function ruang(PotonganKaryawan $r): int
    {
        return self::rupiah(app(PembayaranSantriService::class)->ruangBayar($r->tagihan));
    }

    private static function daycare(string $kode, CarbonInterface $akhir): array
    {
        $baris = Daycare::where('kode_karyawan', $kode)->whereDate('periode', '<=', $akhir->toDateString())
            ->whereIn('periode', DaycareBulan::query()->select('periode'))->orderBy('periode')->orderBy('id')->get();
        $terpotong = PotonganTercatat::terpotong('daycare', $baris->pluck('id'));

        return $baris->map(fn ($d) => ['jenis' => 'daycare', 'id' => $d->id, 'nama' => "Daycare {$d->nama_anak}, ".PaketGaji::namaBulan($d->periode),
            'sisa' => $n = self::rupiah($d->nominal) - ($terpotong[$d->id] ?? 0), 'jatuh' => $n])->all();
    }

    private static function laundry(string $kode, CarbonInterface $akhir): array
    {
        $baris = TagihanLaundry::where('kode_karyawan', $kode)->where('status', 'terbit')->where('periode', '<=', $akhir->format('Y-m'))
            ->orderBy('periode')->get();
        $terpotong = PotonganTercatat::terpotong('laundry', $baris->pluck('id'));

        return $baris->map(fn ($t) => ['jenis' => 'laundry', 'id' => $t->id, 'nama' => 'Kelebihan laundry '.PaketGaji::namaBulan(Carbon::parse($t->periode.'-01')),
            'sisa' => $n = self::rupiah($t->nominal) - ($terpotong[$t->id] ?? 0), 'jatuh' => $n])->all();
    }

    /**
     * Akun & unit yang dikredit untuk satu potongan. Daftar ulang mengikuti jenis biaya tagihannya (piutang bila sudah
     * diakrualkan, selain itu pendapatan); daycare & laundry dari HRD › Payroll › Akun Penggajian.
     *
     * @param  array{jenis:string,id:int}  $t
     * @return array{0:string,1:?string}
     */
    public static function akun(array $t): array
    {
        if ($t['jenis'] === 'daftar_ulang') {
            $tagihan = PotonganKaryawan::with('tagihan.jenis')->findOrFail($t['id'])->tagihan;

            return [app(PembayaranSantriService::class)->akunKreditTagihan($tagihan), $tagihan->jenis->kode_unit];
        }
        $kunci = 'pendapatan_'.$t['jenis'];
        $kode = AkunPenggajian::peta()[$kunci];
        if (! $kode) {
            throw new AppException(422, 'Akun "'.AkunPenggajian::KUNCI[$kunci][0].'" belum diisi, padahal ada karyawan yang dipotong. Minta keuangan mengisinya di HRD › Payroll › Akun Penggajian.');
        }

        return [$kode, null];
    }

    /** Dipanggil dari JurnalGaji::setujui, di dalam transaksinya. Data yang berubah sejak diajukan → ditolak. */
    public static function catat(PaketGaji $paket, array $daftar, string $tanggal, int $idJurnal, string $akunUtangGaji, User $oleh): void
    {
        $ulang = ' Tolak paket agar HRD menghitung ulang.';
        foreach ($daftar as $t) {
            $nilai = match ($t['jenis']) {
                'daftar_ulang' => PotonganKaryawan::whereKey($t['id'])->where('status', 'aktif')->lockForUpdate()->value('total'),
                'daycare' => Daycare::whereKey($t['id'])->whereIn('periode', DaycareBulan::query()->select('periode'))->lockForUpdate()->value('nominal'),
                'laundry' => TagihanLaundry::whereKey($t['id'])->where('status', 'terbit')->lockForUpdate()->value('nominal'),
            };
            if ($nilai === null || self::rupiah($nilai) - (PotonganTercatat::terpotong($t['jenis'], [$t['id']])[$t['id']] ?? 0) < $t['nominal']) {
                throw new AppException(422, 'Data potongan "'.self::JENIS[$t['jenis']].'" berubah sejak paket diajukan.'.$ulang);
            }
            if ($t['jenis'] === 'daftar_ulang') {
                if (self::akun($t)[0] !== $t['kode_coa']) {
                    throw new AppException(422, 'Status akrual tagihan daftar ulang berubah sejak paket diajukan.'.$ulang);
                }
                app(PembayaranSantriService::class)->catatPotongGaji(PotonganKaryawan::findOrFail($t['id'])->id_tagihan, $tanggal, $t['nominal'],
                    $idJurnal, $paket->id, $akunUtangGaji, 'Potong gaji '.$paket->namaPeriode(), $oleh->id_pengguna);
            }
            PotonganTercatat::create(['id_paket' => $paket->id, 'jenis' => $t['jenis'], 'id_sumber' => $t['id'], 'nominal' => $t['nominal']]);
        }
    }

    public static function batalkan(PaketGaji $paket): void
    {
        app(PembayaranSantriService::class)->batalkanPotongGaji($paket->id);
        PotonganTercatat::where('id_paket', $paket->id)->delete();
    }

    /** Sumber ini sedang ikut paket yang diajukan (menunggu keuangan) atau sudah disetujui → datanya tak boleh diubah. */
    public static function terpakai(string $jenis, array $id): bool
    {
        if (PotonganTercatat::where('jenis', $jenis)->whereIn('id_sumber', $id)->exists()) {
            return true;
        }
        $id = array_flip($id);

        return PaketGaji::where('status', 'diajukan')->get(['id', 'ringkasan_jurnal'])
            ->contains(fn ($p) => collect($p->ringkasan_jurnal['terhubung'] ?? [])->contains(fn ($t) => $t['jenis'] === $jenis && isset($id[$t['id']])));
    }

    /** @return \Illuminate\Support\Collection<int,PembayaranSantri> pembayaran potong gaji satu tagihan */
    public static function pembayaran(int $idTagihan)
    {
        return PembayaranSantri::where('id_tagihan', $idTagihan)->where('sumber', 'potong_gaji')->where('status', 'terverifikasi')->orderBy('tanggal')->get();
    }

    private static function rupiah(string|int|float|null $v): int
    {
        return (int) round((float) $v);
    }
}
