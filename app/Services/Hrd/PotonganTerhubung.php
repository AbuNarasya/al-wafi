<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\CaraPotong;
use App\Models\Hrd\Daycare;
use App\Models\Hrd\DaycareBulan;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\PotonganKaryawan;
use App\Models\Hrd\PotonganTercatat;
use App\Models\Hrd\SlipGaji;
use App\Models\PembayaranSantri;
use App\Models\PinjamanKaryawan;
use App\Models\TagihanLaundry;
use App\Models\User;
use App\Services\Modules\PembayaranSantriService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * POTONGAN GAJI YANG TERHUBUNG KE MODUL LAIN — satu aturan untuk semuanya (keputusan user 27 Des 2026).
 *
 *  - pinjaman     : pinjaman & piutang karyawan lain yang cara bayarnya potong gaji (PinjamanKaryawan).
 *  - daftar_ulang : rencana potong gaji atas tagihan anak karyawan, apa pun jenis biayanya (PotonganKaryawan).
 *  - daycare      : isian petugas pada bulan yang sudah DIKUNCI.
 *  - laundry      : kelebihan kuota karyawan pada bulan yang tagihannya sudah TERBIT.
 *
 * Yang disepakati hanya BERAPA KALI potong gaji dan mulai gaji bulan apa. Tiap paket gaji memotong satu bagian
 * (dasar ÷ kali) sampai sisanya habis. Bulan yang ditunda atau dipotong lebih kecil memundurkan pelunasannya; potongan
 * bulan berikutnya tetap satu bagian, tak pernah menumpuk. Menambah jenis kewajiban baru = menambah satu sumber di sini.
 *
 * Yang sudah dipotong: pinjaman di pembayarannya, selain itu di `hrd_potongan_tercatat` (diisi saat paket disetujui).
 */
final class PotonganTerhubung
{
    public const JENIS = ['daftar_ulang' => 'Tagihan anak karyawan', 'daycare' => 'Daycare', 'laundry' => 'Kelebihan laundry'];

    /** Jenis yang cicilannya disimpan di CaraPotong (bawaannya dipotong sekaligus). */
    public const LAYANAN = ['daycare', 'laundry'];

    public const KUNCI_BATAS = 'batas_potongan_persen';

    public const BATAS_BAWAAN = 50;

    /** Batas jumlah potongan terhadap pendapatan (persen). 0 = tanpa batas. */
    public static function batas(): int
    {
        return (int) (PengaturanHrd::nilai(self::KUNCI_BATAS) ?? self::BATAS_BAWAAN);
    }

    /** Besar satu kali potongan. Dibulatkan ke atas, jadi yang terakhir sedikit lebih kecil. */
    public static function angsuran(int $dasar, int $kali): int
    {
        return (int) ceil($dasar / max(1, $kali));
    }

    /** Bulan gaji berikutnya yang belum diajukan ke keuangan — bawaan isian "mulai gaji bulan". */
    public static function bulanBerikut(): Carbon
    {
        $m = now()->startOfMonth();
        while (PaketGaji::whereDate('periode', $m->toDateString())->where('status', '!=', 'draf')->exists()) {
            $m = $m->copy()->addMonthNoOverflow();
        }

        return $m;
    }

    /**
     * Potongan yang masuk slip ini. `kunci` = jenis-idSumber, dipakai isian HRD untuk menimpa nominalnya.
     *
     * @param  array<string,int>  $timpa  kunci => nominal isian HRD
     * @return list<array{kunci:string,jenis:string,id:int,nama:string,nomor:?string,sisa:int,otomatis:int,nominal:int,ditimpa:bool,ke:int,kali:int,ditunda:bool}>
     */
    public static function untuk(SlipGaji $slip, string $kode, CarbonInterface $akhir, array $timpa): array
    {
        $sumber = array_filter(self::sumber([$kode]), fn ($s) => $s['mulai']->lte($akhir));
        if ($sumber === []) {
            return [];
        }
        // Sudah dimasukkan paket lain yang belum disetujui (belum tercatat sebagai potongan).
        $tertahan = [];
        $lain = SlipGaji::where('kode_karyawan', $kode)->where('hrd_slip_gaji.id', '!=', $slip->id)
            ->whereHas('paket', fn ($q) => $q->whereIn('status', ['draf', 'diajukan']))->get();
        foreach ($lain as $s) {
            $r = $s->dataRincian();
            foreach (array_merge($r['cicilan'] ?? [], $r['terhubung'] ?? []) as $t) {
                $kunci = $t['kunci'] ?? 'pinjaman-'.$t['id'];
                $tertahan[$kunci] = ($tertahan[$kunci] ?? 0) + (int) $t['nominal'];
            }
        }
        $tunda = array_flip(TundaPotongan::disetujui($kode, $akhir->copy()->startOfMonth()->toDateString()));

        $hasil = [];
        foreach ($sumber as $s) {
            $kunci = $s['kunci'];
            $tahan = $tertahan[$kunci] ?? 0;
            $sisa = max(0, $s['sisa'] - $tahan);
            if ($sisa === 0) {
                continue;
            }
            $ditunda = isset($tunda[$kunci]);
            $otomatis = $ditunda ? 0 : min($sisa, $s['angsuran']);
            $ditimpa = array_key_exists($kunci, $timpa);
            $hasil[] = ['kunci' => $kunci, 'jenis' => $s['jenis'], 'id' => $s['id'], 'nama' => $s['nama'], 'nomor' => $s['nomor'] ?? null, 'sisa' => $sisa, 'otomatis' => $otomatis,
                'nominal' => $ditimpa ? min($sisa, (int) $timpa[$kunci]) : $otomatis, 'ditimpa' => $ditimpa,
                'ke' => self::ke($s, $tahan), 'kali' => $s['kali'], 'ditunda' => $ditunda];
        }

        return $hasil;
    }

    /** Potongan ke berapa, dihitung dari rupiah yang sudah dipotong: bulan yang ditunda tak ikut terhitung. */
    public static function ke(array $s, int $tertahan = 0): int
    {
        return min($s['kali'], intdiv($s['sudah'] + $tertahan, max(1, $s['angsuran'])) + 1);
    }

    /** "Pinjaman PKJ-… (potongan ke-2 dari 6)". Slip lama belum menyimpan urutannya. */
    public static function label(array $t): string
    {
        return ($t['nama'] ?? 'Cicilan pinjaman '.($t['nomor'] ?? '')).(($t['kali'] ?? 1) > 1 ? " (potongan ke-{$t['ke']} dari {$t['kali']})" : '');
    }

    /**
     * Semua kewajiban potong gaji yang belum lunas, tanpa melihat bulan maupun gaji siapa pun.
     *
     * @param  ?list<string>  $karyawan  NULL = semua karyawan
     * @return list<array{kunci:string,jenis:string,id:int,kode_karyawan:string,nama:string,dasar:int,kali:int,angsuran:int,mulai:Carbon,sudah:int,sisa:int,nomor?:string}>
     */
    public static function sumber(?array $karyawan): array
    {
        if ($karyawan === []) {
            return [];
        }
        $hasil = [];
        foreach ([...self::pinjaman($karyawan), ...self::tagihanAnak($karyawan), ...self::daycare($karyawan), ...self::laundry($karyawan)] as $s) {
            if ($s['sisa'] > 0) {
                $hasil[] = $s + ['kunci' => $s['jenis'].'-'.$s['id'], 'angsuran' => self::angsuran($s['dasar'], $s['kali'])];
            }
        }

        return $hasil;
    }

    private static function pinjaman(?array $karyawan): array
    {
        return PinjamanKaryawan::with('jenisPiutang')->where('status', 'aktif')->where('cara_bayar', 'potong_gaji')
            ->when($karyawan, fn ($q) => $q->whereIn('kode_karyawan', $karyawan))->orderBy('tanggal')->orderBy('id')->get()
            ->map(fn ($p) => ['jenis' => 'pinjaman', 'id' => $p->id, 'kode_karyawan' => $p->kode_karyawan, 'nomor' => $p->nomor,
                'nama' => ($p->jenisPiutang?->nama ?? 'Pinjaman').' '.$p->nomor, 'dasar' => $dasar = self::rupiah($p->dasar_potong), 'kali' => $p->kali_potong,
                'mulai' => $p->mulai_potong->copy(), 'sudah' => max(0, $dasar - self::rupiah($p->sisa)), 'sisa' => self::rupiah($p->sisa)])->all();
    }

    private static function tagihanAnak(?array $karyawan): array
    {
        $rencana = PotonganKaryawan::with(['tagihan.jenis', 'tagihan.santri'])->where('status', 'aktif')
            ->when($karyawan, fn ($q) => $q->whereIn('kode_karyawan', $karyawan))->orderBy('id')->get();
        $terpotong = PotonganTercatat::terpotong('daftar_ulang', $rencana->pluck('id'));

        return $rencana->filter(fn ($r) => $r->tagihan?->berlaku())->map(fn ($r) => ['jenis' => 'daftar_ulang', 'id' => $r->id, 'kode_karyawan' => $r->kode_karyawan,
            'nama' => PotonganAnak::namaTagihan($r->tagihan).' '.$r->tagihan->santri?->nama, 'dasar' => $total = self::rupiah($r->total), 'kali' => $r->jumlah_bulan,
            'mulai' => $r->mulai->copy(), 'sudah' => $sudah = $terpotong[$r->id] ?? 0,
            // Wali boleh saja membayar lewat jalan lain → yang dipotong tak pernah melebihi sisa tagihannya.
            'sisa' => max(0, min($total - $sudah, self::ruang($r)))])->values()->all();
    }

    /** Sisa tagihan yang belum dijanjikan setoran wali (menunggu verifikasi). */
    private static function ruang(PotonganKaryawan $r): int
    {
        return self::rupiah(app(PembayaranSantriService::class)->ruangBayar($r->tagihan));
    }

    private static function daycare(?array $karyawan): array
    {
        $baris = Daycare::when($karyawan, fn ($q) => $q->whereIn('kode_karyawan', $karyawan))
            ->whereIn('periode', DaycareBulan::query()->select('periode'))->orderBy('periode')->orderBy('id')->get();

        return self::layanan('daycare', $baris, fn ($d) => ["Daycare {$d->nama_anak}, ".PaketGaji::namaBulan($d->periode), $d->periode->copy()]);
    }

    private static function laundry(?array $karyawan): array
    {
        $baris = TagihanLaundry::whereNotNull('kode_karyawan')->when($karyawan, fn ($q) => $q->whereIn('kode_karyawan', $karyawan))
            ->where('status', 'terbit')->orderBy('periode')->orderBy('id')->get();

        return self::layanan('laundry', $baris, fn ($t) => ['Kelebihan laundry '.PaketGaji::namaBulan($m = Carbon::parse($t->periode.'-01')), $m]);
    }

    /** Dipotong sekaligus di gaji bulan pemakaiannya, kecuali cicilannya diatur (CaraPotong). */
    private static function layanan(string $jenis, $baris, callable $namaMulai): array
    {
        $terpotong = PotonganTercatat::terpotong($jenis, $baris->pluck('id'));
        $cara = CaraPotong::where('jenis', $jenis)->whereIn('id_sumber', $baris->pluck('id'))->get()->keyBy('id_sumber');

        return $baris->map(function ($b) use ($jenis, $namaMulai, $terpotong, $cara) {
            [$nama, $mulai] = $namaMulai($b);
            $c = $cara[$b->id] ?? null;
            $dasar = self::rupiah($b->nominal);
            $sudah = $terpotong[$b->id] ?? 0;

            return ['jenis' => $jenis, 'id' => $b->id, 'kode_karyawan' => $b->kode_karyawan, 'nama' => $nama, 'dasar' => $dasar, 'kali' => $c?->kali ?? 1,
                'mulai' => $c?->mulai->copy() ?? $mulai, 'sudah' => $sudah, 'sisa' => $dasar - $sudah];
        })->all();
    }

    /**
     * Akun & unit yang dikredit untuk satu potongan. Tagihan anak mengikuti jenis biaya tagihannya (piutang bila sudah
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
                    throw new AppException(422, 'Status akrual tagihan anak karyawan berubah sejak paket diajukan.'.$ulang);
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
