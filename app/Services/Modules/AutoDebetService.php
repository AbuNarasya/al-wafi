<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\CompanySettings;
use App\Models\JenisBiaya;
use App\Models\PembayaranSantri;
use App\Models\TagihanSantri;
use App\Models\TipeBiaya;
use App\Models\Wali;
use App\Services\PortalWali\KabarWali;
use App\Services\Ppsb\BayarDompet;
use App\Support\Money;
use App\Support\Teks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * AUTO-DEBET — memotong saldo Dompet Wali untuk melunasi tagihan santri bagi
 * keluarga yang opt-in (Wali.auto_debet). Menurut prioritas jenis tagihan pilihan
 * wali (Wali.prioritas_auto_debet), lalu tunggakan tertua dulu; tak pernah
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
 *
 * PEMICU (1 Jan 2027): tagihan terbit, dompet terisi, wali mengaktifkan / mengubah urutan di SANAD, tombol staf,
 * dan jadwal harian `dompet:auto-debet` pukul 06.00 yang menyapu apa pun yang terlewat.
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

    /**
     * Jenis tagihan rutin yang bisa diurutkan wali: kunci → nama, menurut jenjang anak-anaknya.
     * SPP satu kunci untuk semua jenjang; jenis berulang lain memakai `jenis_biaya.kode`.
     *
     * @return array<string,string>
     */
    public static function pilihanPrioritas(Wali $wali): array
    {
        $jenjang = $wali->santri()->whereIn('status', ['aktif', 'keluar'])->pluck('kode_jenjang')->filter()->unique();

        return ['spp' => 'SPP'] + JenisBiaya::whereIn('tipe', TipeBiaya::kodeBerperilaku('lain'))
            ->where('berulang', true)->where('status', 'aktif')
            ->where(fn ($q) => $q->whereNull('kode_jenjang')->orWhereIn('kode_jenjang', $jenjang))
            ->orderBy('nama')->pluck('nama', 'kode')->all();
    }

    /**
     * Urutan yang berlaku untuk keluarga ini: pilihan wali, lalu jenis yang baru ada sesudah ia memilih (paling bawah).
     *
     * @return array<string,string>
     */
    public static function urutanPrioritas(Wali $wali): array
    {
        $pilihan = self::pilihanPrioritas($wali);

        return array_intersect_key(array_replace(array_flip(array_intersect($wali->prioritas_auto_debet ?? [], array_keys($pilihan))), $pilihan), $pilihan);
    }

    /**
     * Mengaktifkan WAJIB menyertakan urutan prioritas (31 Des 2026, permintaan user): setiap jenis tagihan rutin
     * disebut tepat sekali, terpenting lebih dulu. Dipanggil sebelum PIN diperiksa supaya jatah PIN tak terpakai.
     *
     * @return list<string>
     */
    public function pastikanBisaAktif(Wali $wali, array $prioritas): array
    {
        if (! self::nyala()) {
            throw new AppException(422, __('Auto-debet sedang dimatikan oleh pesantren. Tagihan dibayar dari halaman Tagihan.'));
        }
        $prioritas = array_values(array_filter($prioritas, 'is_string'));
        $wajib = array_map('strval', array_keys(self::pilihanPrioritas($wali)));
        if (count($prioritas) !== count($wajib) || array_diff($wajib, $prioritas)) {
            throw new AppException(422, __('Pilih dulu urutan prioritas untuk semua jenis tagihan.'));
        }

        return $prioritas;
    }

    /** Mematikan tidak menghapus urutannya — menjadi usulan awal bila diaktifkan lagi. */
    public function setIzin(int $idWali, bool $aktif, array $prioritas = []): Wali
    {
        $wali = Wali::find($idWali);
        if (! $wali) {
            throw new AppException(404, 'Wali tidak ditemukan.');
        }
        $wali->update($aktif
            ? ['auto_debet' => true, 'prioritas_auto_debet' => $this->pastikanBisaAktif($wali, $prioritas)]
            : ['auto_debet' => false]);

        return $wali;
    }

    /**
     * Jalankan auto-debet untuk seluruh keluarga yang mengizinkan (atau subset).
     * @param  array<int>|null  $hanyaWali
     *
     * TANGGAL potongan tak pernah mundur dari hari ini (1 Jan 2027): top-up bertanggal 31 Des yang baru diverifikasi
     * Januari dulu menjurnal pelunasannya di Desember. `$tanggal` hanya berpengaruh bila lebih maju dari hari ini
     * (tagihan yang diterbitkan dengan tanggal depan).
     *
     * Kegagalan satu tagihan / satu keluarga TIDAK menghentikan yang lain: dicatat ke log & dikembalikan di `gagal`.
     *
     * @param  array{id:int,peran:string}|null  $wali  pencatat bila tak ada staf yang memicu — mis. sesudah top-up
     *         online (DOKU) yang lunas sendiri (lihat PembayaranOnline). Tanpa staf & tanpa wali (jadwal harian):
     *         dicatat atas nama kontak utama keluarga yang mengizinkannya.
     * @return array{keluarga:int, tagihan:int, total:string, rincian:list<array>, gagal:list<array{wali:string, tagihan:?string, sebab:string}>}
     */
    public function jalankan(?int $idPengguna, ?string $tanggal = null, ?array $hanyaWali = null, ?array $wali = null): array
    {
        if (! self::nyala()) {
            return ['keluarga' => 0, 'tagihan' => 0, 'total' => '0', 'rincian' => [], 'gagal' => []];
        }

        $hariIni = Carbon::now()->toDateString();
        $tanggal = $tanggal === null ? $hariIni : max($hariIni, Carbon::parse($tanggal)->toDateString());
        $waliList = Wali::where('auto_debet', true)->where('status', 'aktif')
            ->when($hanyaWali, fn ($q) => $q->whereIn('id', $hanyaWali))
            ->whereHas('dompet', fn ($q) => $q->where('saldo', '>', 0))
            ->with('dompet')->get();

        $rincian = [];
        $gagal = [];
        foreach ($waliList as $w) {
            $milikKeluarga = [];
            try {
                $this->potongKeluarga($w, $tanggal, $idPengguna, $wali, $milikKeluarga, $gagal);
            } catch (\Throwable $e) {
                $gagal[] = $this->catatGagal($w, null, $e);
            }
            $this->kabari($w, $milikKeluarga);
            array_push($rincian, ...$milikKeluarga);
        }

        return [
            'keluarga' => count(array_unique(array_column($rincian, 'id_wali'))),
            'tagihan' => count($rincian),
            'total' => array_reduce($rincian, fn ($j, $r) => Money::add($j, $r['nominal']), '0'),
            'rincian' => $rincian, 'gagal' => $gagal,
        ];
    }

    /** Satu keluarga. Yang sudah terpotong ditambahkan ke `$rincian` seketika — tetap terhitung walau sisanya gagal. */
    private function potongKeluarga(Wali $w, string $tanggal, ?int $idPengguna, ?array $wali, array &$rincian, array &$gagal): void
    {
        $pencatat = $wali ?? ($idPengguna === null ? ['id' => $w->id, 'peran' => $w->kontak_utama] : null);
        $saldo = Money::of($w->dompet->saldo);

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

        // Prioritas pilihan wali lebih dulu; di dalam jenis yang sama tetap tertua dulu (sortBy stabil).
        if ($w->prioritas_auto_debet) {
            $urutan = array_flip($w->prioritas_auto_debet);
            $tagihanList = $tagihanList->sortBy(fn ($t) => $urutan[$t->perilaku === 'spp' ? 'spp' : $t->kode_jenis] ?? PHP_INT_MAX);
        }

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

            $namaTagihan = "{$t->jenis->nama}".($t->periode ? " {$t->periode}" : '');
            try {
                // Transaksi sendiri (savepoint bila pemanggilnya sudah bertransaksi, mis. penerbitan laundry).
                DB::transaction(fn () => BayarDompet::bayarTagihanDariDompet($t, [
                    'id_dompet' => $w->dompet->id, 'nominal' => (string) $bayar, 'tanggal' => $tanggal,
                    'id_pengguna' => $idPengguna, 'wali' => $pencatat, 'namaSantri' => $t->santri->nama, 'otomatis' => true,
                ]));
            } catch (\Throwable $e) {
                $gagal[] = $this->catatGagal($w, "{$namaTagihan} — {$t->santri->nama}", $e);

                continue;
            }

            $saldo = Money::sub($saldo, $bayar);
            $rincian[] = ['id_wali' => $w->id, 'wali' => $w->nama, 'id_santri' => $t->id_santri, 'santri' => $t->santri->nama, 'tagihan' => $namaTagihan, 'nominal' => (string) $bayar];
        }
    }

    /** @return array{wali:string, tagihan:?string, sebab:string} */
    private function catatGagal(Wali $w, ?string $tagihan, \Throwable $e): array
    {
        Log::warning('Auto-debet gagal; keluarga lain tetap diproses, dicoba lagi pada jadwal harian.', [
            'id_wali' => $w->id, 'tagihan' => $tagihan, 'galat' => class_basename($e), 'pesan' => $e->getMessage(),
        ]);

        // Galat teknis (SQL dsb.) tak ditampilkan mentah ke layar.
        return ['wali' => (string) $w->nama, 'tagihan' => $tagihan, 'sebab' => $e instanceof AppException ? $e->getMessage() : 'galat sistem, lihat log'];
    }

    /** Kabar ke keluarga (1 Jan 2027): satu kabar per pemotongan. Gagal mengabari tak membatalkan pembayarannya. */
    private function kabari(Wali $w, array $rincian): void
    {
        if (! $rincian) {
            return;
        }
        try {
            $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
            $santri = array_values(array_unique(array_column($rincian, 'id_santri')));
            DB::transaction(fn () => KabarWali::keKeluarga($w, [
                'judul' => Teks::k('Auto-debet: :nominal dibayar dari Dompet Wali', ['nominal' => $rp(array_reduce($rincian, fn ($j, $r) => Money::add($j, $r['nominal']), '0'))]),
                'pesan' => Teks::k('Lunas: :rincian. Sisa saldo Dompet Wali :saldo.', [
                    'rincian' => implode('; ', array_map(fn ($r) => "{$r['tagihan']} — {$r['santri']} (".$rp($r['nominal']).')', $rincian)),
                    'saldo' => $rp($w->dompet()->value('saldo')),
                ]),
                'jenis' => 'auto_debet', 'ref_jenis' => 'Wali', 'ref_id' => (string) $w->id,
                'id_santri' => count($santri) === 1 ? $santri[0] : null,
            ]));
        } catch (\Throwable $e) {
            Log::warning('Kabar auto-debet gagal dikirim', ['id_wali' => $w->id, 'pesan' => $e->getMessage()]);
        }
    }
}
