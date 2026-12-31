<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\CompanySettings;
use App\Models\PembayaranSantri;
use App\Models\TagihanSantri;
use App\Models\Wali;
use App\Services\Ppsb\BayarDompet;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * AUTO-DEBET — memotong saldo Dompet Wali untuk melunasi tagihan santri bagi
 * keluarga yang opt-in (Wali.auto_debet). Tunggakan tertua dulu, tak pernah
 * minus, hanya Dompet Wali. Sejak 21 Des 2026 HANYA tagihan rutin bulanan (SPP &
 * jenis biaya `berulang`) — lihat penyaring di jalankan().
 *
 * REGISTRASI dikecualikan sama sekali: itu biaya tahap pendaftaran yang disetor
 * di meja PPSB, dan pelunasannya yang memajukan tahap calon. Membayarnya lewat
 * proses latar akan memajukan tahap tanpa ada petugas yang menyaksikannya.
 *
 * SEBAGIAN boleh untuk tagihan yang memang bisa diangsur (uang pangkal punya
 * modul Angsurannya sendiri) — TETAPI TIDAK UNTUK SPP DAN TAGIHAN LAIN-LAIN.
 * Keduanya dipotong penuh atau tidak sama sekali; yang saldonya kurang dibiarkan
 * menggantung utuh sampai dompetnya diisi, lalu terpotong penuh dengan sendirinya
 * (verifikasi top-up memanggil kembali auto-debet — lihat
 * DompetService::verifikasiTopUp).
 */
class AutoDebetService
{
    /**
     * Perilaku yang TIDAK BOLEH terpotong sebagian.
     *
     * `lain` menyusul SPP sejak rancangan Tagihan Lain-lain v2 mengunci aturan
     * "lunas sekaligus". Sebelum ini laundry Rp 87.500 dengan saldo dompet
     * Rp 40.000 TERPOTONG Rp 40.000 dan berubah jadi tagihan cicilan — tanpa
     * siapa pun menekan apa pun, dan tanpa modul angsuran yang menaunginya.
     * Sisa Rp 47.500 lalu menggantung sebagai "sebagian" yang tak pernah
     * direncanakan siapa-siapa.
     */
    private const PENUH_ATAU_TIDAK = ['spp', 'lain'];

    /**
     * Saklar umum (31 Des 2026, permintaan user): KEPENDIDIKAN › Dompet & Tabungan › Pengaturan, bawaan MATI.
     * Selama mati tak satu pun dompet terpotong otomatis — dari tombol staf, penerbitan tagihan, maupun top-up.
     */
    public static function nyala(): bool
    {
        return (bool) CompanySettings::whereKey(1)->value('auto_debet_aktif');
    }

    public function setIzin(int $idWali, bool $aktif): Wali
    {
        if ($aktif && ! self::nyala()) {
            throw new AppException(422, __('Auto-debet sedang dimatikan oleh pesantren. Tagihan dibayar dari halaman Tagihan.'));
        }
        $wali = Wali::find($idWali);
        if (! $wali) {
            throw new AppException(404, 'Wali tidak ditemukan.');
        }
        $wali->update(['auto_debet' => $aktif]);

        return $wali;
    }

    /**
     * Jalankan auto-debet untuk seluruh keluarga yang mengizinkan (atau subset).
     * @param  array<int>|null  $hanyaWali
     * @param  array{id:int,peran:string}|null  $wali  pencatat bila tak ada staf yang memicu —
     *         mis. sesudah top-up online (DOKU) yang lunas sendiri (lihat PembayaranOnline)
     */
    public function jalankan(?int $idPengguna, ?string $tanggal = null, ?array $hanyaWali = null, ?array $wali = null): array
    {
        if (! self::nyala()) {
            return ['keluarga' => 0, 'tagihan' => 0, 'total' => '0', 'rincian' => []];
        }

        $tanggal ??= Carbon::now()->toDateString();
        $waliList = Wali::where('auto_debet', true)->where('status', 'aktif')
            ->when($hanyaWali, fn ($q) => $q->whereIn('id', $hanyaWali))
            ->whereHas('dompet', fn ($q) => $q->where('saldo', '>', 0))
            ->with('dompet')->get();

        $jumlahTagihan = 0;
        $totalDibayar = '0';
        $rincian = [];

        foreach ($waliList as $w) {
            if (! $w->dompet) {
                continue;
            }
            $saldo = Money::of($w->dompet->saldo);
            if (Money::lte($saldo, '0')) {
                continue;
            }

            // Santri yang sudah KELUAR ikut: seluruh tagihannya tetap ditagih (keputusan user 22 Okt 2026).
            $tagihanList = TagihanSantri::whereHas('santri', fn ($q) => $q->where('id_wali', $w->id)->whereIn('status', ['aktif', 'keluar']))
                ->whereIn('status', ['belum_bayar', 'sebagian'])
                // REGISTRASI tak pernah ikut auto-debet. Biaya itu milik tahap
                // PENDAFTARAN — disetor di meja PPSB sebagai syarat calon boleh
                // maju, dan pelunasannyalah yang memajukan tahapnya. Membiarkan
                // dompet memotongnya diam-diam memindahkan keputusan itu ke
                // proses latar yang tak dilihat petugas PPSB.
                ->where('perilaku', '!=', 'registrasi')
                // HANYA TAGIHAN RUTIN BULANAN (keputusan user 21 Des 2026): SPP & jenis biaya bertanda `berulang`
                // (laundry, ekskul berbayar, …). Uang pangkal, perlengkapan, daftar ulang & tagihan lain-lain
                // sekali jalan TIDAK pernah dipotong otomatis — wali membayarnya sendiri dari halaman Tagihan.
                ->where(fn ($q) => $q->where('perilaku', 'spp')
                    ->orWhere(fn ($w) => $w->where('perilaku', 'lain')->whereHas('jenis', fn ($j) => $j->where('berulang', true))))
                ->with(['jenis', 'santri'])
                // Tertua dulu. Tunggakan pindahan tak punya jatuh tempo, dan NULL diurutkan TERAKHIR oleh PostgreSQL —
                // tanpa ini SPP baru terpotong sebelum tunggakannya. Usianya dibaca dari periode, lalu tanggal terbit.
                ->orderByRaw("COALESCE(jatuh_tempo::date, CASE WHEN periode ~ '^[0-9]{4}-(0[1-9]|1[0-2])$' THEN to_date(periode || '-01', 'YYYY-MM-DD') END, created_at::date)")
                ->orderBy('periode')->orderBy('id')->get();

            foreach ($tagihanList as $t) {
                if (Money::lte($saldo, '0')) {
                    break;
                }
                $menunggu = PembayaranSantri::where('id_tagihan', $t->id)->where('status', 'menunggu_verifikasi')->sum('nominal');
                $ruang = Money::sub($t->sisa, $menunggu);
                if (Money::lte($ruang, '0')) {
                    continue;
                }
                // Wali sedang membayar tagihan ini lewat VA / transfer (sejak 21 Okt 2026 santri aktif boleh
                // keduanya) → dompet tak ikut memotong, supaya tak terbayar dua kali.
                if (Money::gtZero($menunggu) || \App\Services\PortalWali\PembayaranPortal::vaMenunggu((int) $t->santri->id_wali, [$t->id])->isNotEmpty()) {
                    continue;
                }

                if (in_array($t->perilaku, self::PENUH_ATAU_TIDAK, true)) {
                    // Penuh atau tidak sama sekali. `continue` — bukan `break` —
                    // supaya satu tagihan yang tak terjangkau tidak ikut membekukan
                    // tagihan lain keluarga yang sama yang saldonya cukup.
                    // Setoran yang belum diverifikasi juga menahan: sisanya masih
                    // bisa berubah, jadi "penuh" belum tentu benar-benar penuh.
                    if (Money::gtZero($menunggu) || Money::lt($saldo, $t->sisa)) {
                        continue;
                    }
                    $bayar = Money::of($t->sisa);
                } else {
                    $bayar = Money::lt($ruang, $saldo) ? $ruang : $saldo;
                }

                if (Money::lte($bayar, '0')) {
                    continue;
                }

                DB::transaction(fn () => BayarDompet::bayarTagihanDariDompet($t, [
                    'id_dompet' => $w->dompet->id, 'nominal' => (string) $bayar, 'tanggal' => $tanggal,
                    'id_pengguna' => $idPengguna, 'wali' => $wali, 'namaSantri' => $t->santri->nama, 'otomatis' => true,
                ]));

                $saldo = Money::sub($saldo, $bayar);
                $totalDibayar = Money::add($totalDibayar, $bayar);
                $jumlahTagihan++;
                $rincian[] = ['wali' => $w->nama, 'santri' => $t->santri->nama, 'tagihan' => "{$t->jenis->nama}".($t->periode ? " {$t->periode}" : ''), 'nominal' => (string) $bayar];
            }
        }

        return [
            'keluarga' => count(array_unique(array_column($rincian, 'wali'))),
            'tagihan' => $jumlahTagihan, 'total' => $totalDibayar, 'rincian' => $rincian,
        ];
    }
}
