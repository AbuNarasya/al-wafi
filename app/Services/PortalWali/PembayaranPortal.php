<?php

namespace App\Services\PortalWali;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\DompetWali;
use App\Models\MutasiDompet;
use App\Models\PembayaranSantri;
use App\Models\PengajuanTarikTabungan;
use App\Models\TagihanSantri;
use App\Models\Wali;
use App\Services\Modules\AutoDebetService;
use App\Services\Modules\DompetService;
use App\Services\Modules\PembayaranSantriService;
use App\Services\Ppsb\BayarDompet;
use App\Services\Ppsb\Tahap;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PEMBAYARAN DARI PORTAL WALI — tiga alur, semuanya menumpang service yang sudah ada.
 *
 *  A. Santri AKTIF: bayar tagihan dari Dompet Wali (BayarDompet) — seketika,
 *     berjurnal, tanpa verifikasi.
 *  B. Isi Dompet Wali lewat transfer bank (DompetService::topUp) — menunggu
 *     verifikasi keuangan.
 *  C. CALON: bayar tagihan PSB langsung lewat transfer (PembayaranSantriService::catat)
 *     — menunggu verifikasi keuangan. Calon belum berdompet.
 *
 * Yang ditambahkan di sini hanyalah penjaga pintu publik: tagihan harus milik
 * keluarga yang masuk, status anak menentukan alur mana yang sah, rekening
 * hanya yang dipilih keuangan untuk portal, dan baris dompet & tagihan DIKUNCI
 * — wali yang menekan tombol dua kali tak boleh terpotong dua kali.
 */
class PembayaranPortal
{
    /** Tagihan yang wajib dilunasi sekaligus dari dompet — sama dengan AutoDebetService. */
    public const PENUH = ['spp', 'lain'];

    /** Tagihan PSB yang dibayar calon lewat transfer. */
    public const PSB = ['registrasi', 'uang_pangkal', 'perlengkapan'];

    /** Hasil pemotongan yang langsung berjalan saat setAutoDebet(true); null = tidak dijalankan. */
    public ?array $hasilAutoDebet = null;

    /** @param  array{id:int, peran:string}  $pencatat */
    public function __construct(private readonly Wali $wali, private readonly array $pencatat) {}

    public static function dari(Wali $wali, string $peran): self
    {
        return new self($wali, ['id' => $wali->id, 'peran' => $peran]);
    }

    /** Tagihan milik keluarga ini, beserta santri & jenisnya — atau 404. */
    public function tagihan(int $id): TagihanSantri
    {
        $t = TagihanSantri::with(['santri', 'jenis'])->find($id);
        if (! $t || ! $t->santri || $t->santri->id_wali !== $this->wali->id) {
            throw new AppException(404, __('Tagihan tidak ditemukan.'));
        }

        return $t;
    }

    /**
     * 'dompet' | 'transfer' | 'keduanya' | null (tak bisa dibayar dari portal) — beserta alasannya.
     *
     *  • santri AKTIF: Dompet Wali, VA, atau transfer + bukti (keputusan user 21 Okt 2026; dulu dompet saja)
     *    — termasuk registrasi pendaftaran lanjutan (gerbang tahapnya ditangani bayarDariDompet).
     *  • CALON: tagihan PSB lewat transfer; bila keluarganya SUDAH punya anak
     *    aktif (berarti punya Dompet Wali), boleh juga dari dompet — 'keduanya'.
     */
    public static function alur(TagihanSantri $t): array
    {
        if (! $t->berlaku() || $t->status === 'lunas' || Money::lte($t->sisa, '0')) {
            return [null, __('Tagihan ini sudah lunas atau tidak berlaku lagi.')];
        }
        $status = (string) $t->santri->status;
        if ($status === 'aktif') {
            return ['keduanya', null];
        }
        // Santri yang sudah KELUAR: seluruh tagihannya tetap ditagih (keputusan user 22 Okt 2026), jadi tetap
        // bisa dilunasi dari portal — dari Dompet Wali bila keluarganya masih ber-dompet, selain itu transfer/VA.
        if ($status === 'keluar') {
            return [self::keluargaBerdompet((int) $t->santri->id_wali) ? 'keduanya' : 'transfer', null];
        }
        if (! Tahap::isFinal($status) && in_array($t->perilaku, self::PSB, true)) {
            return [self::keluargaBerdompet((int) $t->santri->id_wali) ? 'keduanya' : 'transfer', null];
        }

        return [null, __('Tagihan ini tidak bisa dibayar dari portal. Silakan hubungi bagian keuangan.')];
    }

    /** Keluarga yang sudah punya anak berstatus aktif — merekalah yang ber-Dompet Wali. */
    /** Menu verifikasi staf untuk tagihan ini: PPSB (registrasi, uang pangkal, perlengkapan) atau Kependidikan. */
    public static function lingkup(TagihanSantri $t): string
    {
        return in_array($t->perilaku, self::PSB, true) ? 'ppsb' : 'kesantrian';
    }

    /** SPP & tagihan lain-lain dilunasi sekaligus — di dompet, VA, maupun transfer. */
    public static function assertPenuh(TagihanSantri $t, string $nominal, ?string $nama = null): void
    {
        if (in_array($t->perilaku, self::PENUH, true) && ! Money::eq($nominal, $t->sisa)) {
            throw new AppException(422, __(':nama harus dilunasi sekaligus (:nominal), tidak bisa dicicil.', [
                'nama' => $nama ?? __('Tagihan ini'), 'nominal' => 'Rp '.number_format((float) $t->sisa, 0, ',', '.'),
            ]));
        }
    }

    /**
     * Rencana termin AKTIF sebuah tagihan, dipecah per termin (21 Des 2026, keputusan user): di portal tiap termin
     * tampil sebagai tagihan sendiri dan HARUS dibayar berurutan. Yang sudah terbayar (terverifikasi = nominal − sisa)
     * dialokasikan ke termin terawal. Di buku tetap satu tagihan; jurnal tak berubah.
     *
     * @return array{jumlah:int, daftar:list<array{urutan:int,nominal:string,jatuh_tempo:mixed,tertutup:string,sisa:string,status:string}>, aktif:?array}|null
     */
    public static function termin(TagihanSantri $t): ?array
    {
        $rencana = \App\Models\RencanaAngsuranUangPangkal::where('id_tagihan', $t->id)->where('status', 'aktif')
            ->with(['termin' => fn ($q) => $q->orderBy('urutan')])->first();
        if (! $rencana || $rencana->termin->isEmpty()) {
            return null;
        }
        $sisaBagi = Money::sub($t->nominal, $t->sisa);
        $daftar = [];
        foreach ($rencana->termin as $tm) {
            $nominal = Money::of($tm->nominal);
            $tertutup = Money::lte($sisaBagi, '0') ? '0' : (Money::gte($sisaBagi, $nominal) ? $nominal : $sisaBagi);
            $sisaBagi = Money::sub($sisaBagi, $tertutup);
            $daftar[] = ['urutan' => (int) $tm->urutan, 'nominal' => $nominal, 'jatuh_tempo' => $tm->jatuh_tempo,
                'tertutup' => Money::of($tertutup), 'sisa' => Money::sub($nominal, $tertutup),
                'status' => Money::gte($tertutup, $nominal) ? 'lunas' : (Money::gtZero($tertutup) ? 'sebagian' : 'belum')];
        }
        $aktif = collect($daftar)->firstWhere('status', '!=', 'lunas');
        // Sisa tagihan melebihi jumlah termin (mis. potongan gelombang hangus) → tanpa pembatasan termin.
        if (! $aktif || Money::lte($t->sisa, '0')) {
            return null;
        }

        return ['jumlah' => count($daftar), 'daftar' => $daftar, 'aktif' => $aktif];
    }

    /**
     * Yang bisa dibayar sekarang = sisa termin aktif dikurangi yang sedang tertahan (setoran menunggu verifikasi /
     * VA belum dibayar). Termin boleh dicicil (keputusan user 21 Des 2026, jalan A) tetapi tak boleh melewati
     * termin aktif — termin berikutnya baru terbuka setelah termin ini lunas.
     */
    public static function ruangTermin(TagihanSantri $t, ?array $termin = null): string
    {
        $ruang = self::ruang($t);
        $termin ??= self::termin($t);
        if (! $termin) {
            return $ruang;
        }
        $sisaTermin = Money::sub($termin['aktif']['sisa'], Money::sub($t->sisa, $ruang));

        return Money::gtZero($sisaTermin) ? $sisaTermin : Money::of('0');
    }

    /** Tagihan bertermin: boleh dicicil, tetapi paling banyak sisa termin yang sedang berjalan (berurutan). */
    public static function assertTermin(TagihanSantri $t, string $nominal, ?string $nama = null): void
    {
        $termin = self::termin($t);
        if (! $termin) {
            return;
        }
        $maks = self::ruangTermin($t, $termin);
        if (Money::lte($nominal, '0') || Money::gt($nominal, $maks)) {
            throw new AppException(422, __(':nama dibayar per termin, berurutan: untuk Termin :ke paling banyak :nominal. Termin berikutnya terbuka setelah Termin :ke lunas.', [
                'nama' => $nama ?? __('Tagihan ini'), 'ke' => $termin['aktif']['urutan'],
                'nominal' => 'Rp '.number_format((float) $maks, 0, ',', '.'),
            ]));
        }
    }

    public static function keluargaBerdompet(int $idWali): bool
    {
        // Sengaja tanpa cache statis: ia hidup melewati batas test dalam satu proses.
        return \App\Models\Santri::where('id_wali', $idWali)->where('status', 'aktif')->exists();
    }

    public static function bisaDompet(?string $alur): bool
    {
        return in_array($alur, ['dompet', 'keduanya'], true);
    }

    public static function bisaTransfer(?string $alur): bool
    {
        return in_array($alur, ['transfer', 'keduanya'], true);
    }

    /**
     * Sisa yang belum tertutup setoran lain yang masih menunggu verifikasi — termasuk
     * VA online (DOKU) yang sudah dipesan tapi belum dibayar.
     */
    public const PESAN_RUANG_HABIS = 'seluruh sisanya sedang menunggu — Virtual Account yang belum dibayar atau bukti transfer yang sedang diperiksa keuangan. Lihat kotak di halaman Tagihan untuk melanjutkan atau mengganti metode.';

    public static function ruang(TagihanSantri $t): string
    {
        // Tak pernah minus (21 Okt 2026): pembayaran staf tak menghitung VA, jadi VA yang lebih dulu
        // dipesan bisa melebihi sisa — dulu berbuah pesan "antara Rp 1 dan Rp -15.000.000".
        $ruang = self::ruangMentah($t);

        return Money::isNegative($ruang) ? Money::of('0') : $ruang;
    }

    /** ruang() tanpa batas bawah — minus = ada VA menunggu yang melebihi sisa (VA basi). */
    public static function ruangMentah(TagihanSantri $t): string
    {
        $menunggu = PembayaranSantri::where('id_tagihan', $t->id)->where('status', 'menunggu_verifikasi')->sum('nominal');
        $online = \App\Models\TransaksiGateway::where('id_tagihan', $t->id)->where('status', 'menunggu')->sum('nominal');
        $onlineKelompok = \App\Models\TransaksiGatewayTagihan::where('id_tagihan', $t->id)
            ->whereHas('transaksi', fn ($q) => $q->where('status', 'menunggu'))->sum('nominal');

        return Money::sub(Money::sub(Money::sub($t->sisa, (string) $menunggu), (string) $online), (string) $onlineKelompok);
    }

    /** Bukti transfer / setoran yang masih menunggu diperiksa keuangan (bagian dari yang dikurangkan ruang()). */
    public static function menungguVerifikasi(int $idTagihan): string
    {
        return Money::of(PembayaranSantri::where('id_tagihan', $idTagihan)->where('status', 'menunggu_verifikasi')->sum('nominal'));
    }

    /**
     * Pesanan VA wali yang belum dibayar — satu tagihan maupun gabungan (bukan isi dompet), terbaru
     * dulu, rinciannya ikut dimuat. Ditampilkan supaya wali yang keluar dari halaman VA tetap bisa
     * kembali membayarnya atau mengganti cara bayar (21 Okt 2026): tanpa itu tagihannya tertahan
     * ruang() sampai VA kedaluwarsa.
     *
     * @param  int[]|null  $idTagihan  hanya pesanan yang memuat salah satu tagihan ini
     * @return Collection<int, \App\Models\TransaksiGateway>
     */
    public static function vaMenunggu(int $idWali, ?array $idTagihan = null): Collection
    {
        return \App\Models\TransaksiGateway::with(['tagihan.santri', 'tagihan.jenis', 'rincian.tagihan.santri', 'rincian.tagihan.jenis'])
            ->where('id_wali', $idWali)->where('status', 'menunggu')->whereIn('jenis', ['bayar_tagihan', 'bayar_kelompok'])
            ->when($idTagihan !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('id_tagihan', $idTagihan)
                ->orWhereHas('rincian', fn ($r) => $r->whereIn('id_tagihan', $idTagihan))))
            ->orderByDesc('id')->get();
    }

    /** Bagian satu tagihan di dalam pesanan VA (pesanan gabungan memuat beberapa tagihan). */
    public static function bagianVa(\App\Models\TransaksiGateway $p, int $idTagihan): string
    {
        if ($p->jenis !== 'bayar_kelompok') {
            return (int) $p->id_tagihan === $idTagihan ? Money::of($p->nominal) : '0';
        }

        return Money::of($p->rincian->where('id_tagihan', $idTagihan)->sum('nominal'));
    }

    // ---- Bayar beberapa tagihan sekaligus (keputusan user 13 Okt 2026) ----

    public const MAKS_KERANJANG = 24;

    /**
     * Keranjang: tagihan milik keluarga ini + nominalnya, beserta cara bayar yang sah untuk
     * SEMUA isinya ('dompet' | 'transfer' | 'online'). Campuran santri aktif + calon hanya
     * lewat dompet; transfer & online hanya bila semuanya tagihan PSB calon.
     *
     * @param  array<int|string,int|string>  $isian  [id_tagihan => nominal]
     * @return array{tagihan:\Illuminate\Support\Collection<int,TagihanSantri>, nominal:array<int,string>, total:string, cara:list<string>}
     */
    /**
     * UANG PANGKAL DIDAHULUKAN (21 Des 2026, kebijakan): pembayaran diakui untuk uang pangkal lebih dulu, jadi biaya
     * perlengkapan baru bisa dibayar setelah uang pangkal anak itu lunas (terverifikasi). Sisa uang pangkal yang
     * masih terbuka, atau null bila tak menghalangi. Dijaga juga di loket staf (PembayaranSantriService).
     */
    public static function sisaUangPangkalDulu(TagihanSantri $t): ?string
    {
        if ($t->perilaku !== 'perlengkapan') {
            return null;
        }
        $sisa = TagihanSantri::where('id_santri', $t->id_santri)->where('perilaku', 'uang_pangkal')
            ->whereIn('status', ['belum_bayar', 'sebagian'])->where('sisa', '>', 0)->sum('sisa');

        return Money::gtZero((string) $sisa) ? Money::of((string) $sisa) : null;
    }

    /** `$dilunasiBersama` = nominal uang pangkal anak yang sama di keranjang yang sama (Bayar Banyak). */
    public static function assertUangPangkalDulu(TagihanSantri $t, ?string $nama = null, string $dilunasiBersama = '0'): void
    {
        $sisa = self::sisaUangPangkalDulu($t);
        if ($sisa !== null && Money::gt($sisa, $dilunasiBersama)) {
            throw new AppException(422, __(':nama baru bisa dibayar setelah Uang Pangkal lunas (sisa :nominal). Sesuai kebijakan, pembayaran diakui untuk uang pangkal lebih dulu.', [
                'nama' => $nama ?? __('Biaya perlengkapan'), 'nominal' => 'Rp '.number_format((float) $sisa, 0, ',', '.'),
            ]));
        }
    }

    /** Uang pangkal anak ini bisa dilunasi SELURUHNYA dalam satu pembayaran (tanpa termin, atau termin terakhir). */
    public static function uangPangkalBisaDilunasiSekaligus(int $idSantri): bool
    {
        $up = TagihanSantri::where('id_santri', $idSantri)->where('perilaku', 'uang_pangkal')
            ->whereIn('status', ['belum_bayar', 'sebagian'])->where('sisa', '>', 0)->get();

        return $up->isNotEmpty() && $up->every(fn (TagihanSantri $t) => Money::eq(self::ruangTermin($t), $t->sisa));
    }

    public function keranjang(array $isian): array
    {
        $isian = array_filter($isian, fn ($n) => $n !== null && $n !== '');
        if ($isian === []) {
            throw new AppException(422, __('Pilih minimal satu tagihan.'));
        }
        if (count($isian) > self::MAKS_KERANJANG) {
            throw new AppException(422, __('Paling banyak :jumlah tagihan sekali bayar.', ['jumlah' => self::MAKS_KERANJANG]));
        }

        $daftar = collect();
        $nominal = [];
        $semuaDompet = $semuaTransfer = true;
        foreach ($isian as $id => $n) {
            $t = $this->tagihan((int) $id);
            $nama = \App\Http\Controllers\PortalKeluargaController::namaTagihan($t).' — '.$t->santri->nama;
            [$alur, $alasan] = self::alur($t);
            if ($alur === null) {
                throw new AppException(422, "{$nama}: {$alasan}");
            }
            $n = Money::of($n);
            $ruang = self::ruang($t);
            if (Money::isZero($ruang)) {
                throw new AppException(422, "{$nama}: ".__(self::PESAN_RUANG_HABIS));
            }
            if (Money::lte($n, '0') || Money::gt($n, $ruang)) {
                throw new AppException(422, __(':nama: nominal harus antara Rp 1 dan :nominal.', [
                    'nama' => $nama, 'nominal' => 'Rp '.number_format((float) $ruang, 0, ',', '.'),
                ]));
            }
            self::assertPenuh($t, $n, $nama);
            self::assertTermin($t, $n, $nama);
            $semuaDompet = $semuaDompet && self::bisaDompet($alur);
            $semuaTransfer = $semuaTransfer && self::bisaTransfer($alur);
            $daftar->push($t);
            $nominal[$t->id] = $n;
        }
        // Perlengkapan ikut keranjang hanya bila uang pangkal anak yang sama ikut LUNAS di keranjang ini.
        foreach ($daftar->where('perilaku', 'perlengkapan') as $t) {
            $up = $daftar->where('id_santri', $t->id_santri)->where('perilaku', 'uang_pangkal')
                ->reduce(fn ($jml, TagihanSantri $u) => Money::add($jml, $nominal[$u->id]), '0');
            self::assertUangPangkalDulu($t, \App\Http\Controllers\PortalKeluargaController::namaTagihan($t).' — '.$t->santri->nama, $up);
        }

        $cara = array_values(array_filter([
            $semuaDompet ? 'dompet' : null,
            $semuaTransfer && \App\Services\PembayaranOnline\PembayaranOnline::tersedia() ? 'online' : null,
            $semuaTransfer && \App\Support\MetodeBayar::aktif('transfer') ? 'transfer' : null,
        ]));
        if ($cara === []) {
            throw new AppException(422, __('Tagihan santri aktif dan tagihan pendaftaran calon tidak bisa dibayar bersamaan kecuali dari Dompet Wali. Bayar terpisah, atau isi Dompet Wali dulu.'));
        }

        return ['tagihan' => $daftar, 'nominal' => $nominal, 'total' => Money::of(array_sum(array_map('floatval', $nominal))), 'cara' => $cara];
    }

    public static function nomorKelompok(string $awalan = 'KB'): string
    {
        return $awalan.'-'.now()->format('ymdHis').'-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(4));
    }

    /**
     * Bayar keranjang dari Dompet Wali — SATU PIN, semua atau tidak sama sekali. Tetap
     * satu pembayaran + satu jurnal per tagihan (lewat jalur loket yang sama), diikat
     * `kelompok_bayar`. Langkah susulan (evaluasi potongan) sesudah transaksinya selesai.
     *
     * @return \Illuminate\Support\Collection<int,PembayaranSantri>
     */
    public function bayarKelompokDariDompet(array $isian, ?string $pin): \Illuminate\Support\Collection
    {
        $k = $this->keranjang($isian);
        if (! in_array('dompet', $k['cara'], true)) {
            throw new AppException(422, __('Tagihan-tagihan ini tidak bisa dibayar dari Dompet Wali.'));
        }
        foreach ($k['tagihan'] as $t) {
            if (in_array($t->perilaku, self::PENUH, true) && ! Money::eq($k['nominal'][$t->id], $t->sisa)) {
                throw new AppException(422, __(':nama harus dilunasi sekaligus sebesar :nominal.', [
                    'nama' => \App\Http\Controllers\PortalKeluargaController::namaTagihan($t),
                    'nominal' => 'Rp '.number_format((float) $t->sisa, 0, ',', '.'),
                ]));
            }
        }
        $saldo = DompetWali::where('id_wali', $this->wali->id)->value('saldo') ?? '0';
        if (Money::lt($saldo, $k['total'])) {
            throw new AppException(422, __('Saldo Dompet Wali tidak cukup untuk total :nominal. Isi dompet terlebih dahulu.', [
                'nominal' => 'Rp '.number_format((float) $k['total'], 0, ',', '.'),
            ]));
        }
        // PIN SESUDAH semua pemeriksaan murah & DI LUAR transaksi (lihat bayarDariDompet).
        $this->pin()->periksa($pin);

        $kelompok = self::nomorKelompok();
        $hasil = DB::transaction(function () use ($k, $kelompok) {
            DompetWali::where('id_wali', $this->wali->id)->lockForUpdate()->first();
            $layanan = new PembayaranSantriService;

            return $k['tagihan']->sortBy('id')->values()->map(function (TagihanSantri $t) use ($k, $kelompok, $layanan) {
                $t = TagihanSantri::with(['santri', 'jenis'])->lockForUpdate()->find($t->id);
                [$alur, $alasan] = self::alur($t);
                if (! self::bisaDompet($alur)) {
                    throw new AppException(422, $alasan ?? __('Tagihan ini tidak bisa dibayar dari dompet.'));
                }

                return $layanan->bayarDariDompet([
                    'id_tagihan' => $t->id, 'nominal' => (string) $k['nominal'][$t->id], 'tanggal' => now()->toDateString(),
                    'catatan' => 'Dibayar dari Portal Wali (sekaligus).', 'kelompok_bayar' => $kelompok,
                ], null, $this->pencatat, tundaSusulan: true);
            });
        });

        $layanan = new PembayaranSantriService;
        foreach ($k['tagihan'] as $t) {
            $layanan->sesudahBayarGateway($t->refresh());
        }

        return $hasil;
    }

    /**
     * Transfer SATU bukti untuk beberapa tagihan PSB calon. Tiap tagihan mendapat baris
     * pembayaran sendiri (menunggu verifikasi), diikat `kelompok_bayar`; keuangan
     * memverifikasi / menolaknya sekaligus. Satu kabar ke keuangan.
     *
     * @return \Illuminate\Support\Collection<int,PembayaranSantri>
     */
    public function bayarKelompokTransfer(array $isian, array $data): \Illuminate\Support\Collection
    {
        \App\Support\MetodeBayar::pastikan('transfer');
        $k = $this->keranjang($isian);
        if (! in_array('transfer', $k['cara'], true)) {
            throw new AppException(422, __('Tagihan-tagihan ini tidak bisa dibayar lewat transfer.'));
        }
        $this->pastikanRekeningPortal($data['kode_rekening']);
        $kelompok = self::nomorKelompok();
        $layanan = new PembayaranSantriService;

        $baris = DB::transaction(fn () => $k['tagihan']->sortBy('id')->values()->map(fn (TagihanSantri $t) => $layanan->catat([
            'id_santri' => $t->id_santri, 'id_tagihan' => $t->id, 'tanggal' => $data['tanggal'],
            'nominal' => (string) $k['nominal'][$t->id], 'kode_rekening' => $data['kode_rekening'], 'metode' => 'transfer',
            'bukti_path' => $data['bukti_path'], 'catatan' => trim('Dikirim dari Portal Wali (satu bukti untuk '.$k['tagihan']->count().' tagihan). '.($data['catatan_tanggal'] ?? '')),
            'kelompok_bayar' => $kelompok,
        ], null, self::lingkup($t), $this->pencatat)));

        $layanan->kabariKelompok($baris);

        return $baris;
    }

    public function pin(): PinTransaksi
    {
        return new PinTransaksi($this->wali, $this->pencatat['peran']);
    }

    // ---- A. Bayar dari dompet ----

    /**
     * PIN diperiksa LEBIH DULU dan DI LUAR transaksi pembayaran: di dalamnya,
     * pembayaran yang batal ikut membatalkan hitungan salah PIN.
     */
    public function bayarDariDompet(int $idTagihan, string $nominal, ?string $pin): PembayaranSantri
    {
        // Yang jelas tak sah ditolak SEBELUM meminta PIN — tagihan keluarga lain
        // atau tagihan calon tak boleh menambah hitungan salah PIN. Diperiksa ulang
        // di dalam transaksi bersama kuncinya.
        [$alur, $alasan] = self::alur($this->tagihan($idTagihan));
        if (! self::bisaDompet($alur)) {
            throw new AppException(422, $alasan ?? __('Tagihan ini dibayar lewat transfer, bukan dari dompet.'));
        }
        $this->pin()->periksa($pin);

        return DB::transaction(function () use ($idTagihan, $nominal) {
            // Kunci dompet LEBIH DULU, baru tagihan — urutan tetap mencegah deadlock
            // dengan auto-debet yang juga memotong dompet keluarga yang sama.
            $dompet = DompetWali::where('id_wali', $this->wali->id)->lockForUpdate()->first();
            $t = $this->tagihan($idTagihan);
            $t = TagihanSantri::with(['santri', 'jenis'])->lockForUpdate()->find($t->id);

            [$alur, $alasan] = self::alur($t);
            if (! self::bisaDompet($alur)) {
                throw new AppException(422, $alasan ?? __('Tagihan ini dibayar lewat transfer, bukan dari dompet.'));
            }
            $nominal = Money::of($nominal);
            if (Money::lte($nominal, '0')) {
                throw new AppException(422, __('Nominal harus lebih dari nol.'));
            }
            $ruang = self::ruang($t);
            if (Money::isZero($ruang)) {
                throw new AppException(422, __(self::PESAN_RUANG_HABIS));
            }
            if (Money::gt($nominal, $ruang)) {
                throw new AppException(422, __('Nominal melebihi sisa tagihan (:nominal).', ['nominal' => 'Rp '.number_format((float) $ruang, 0, ',', '.')]));
            }
            self::assertTermin($t, $nominal);
            self::assertUangPangkalDulu($t);
            if (in_array($t->perilaku, self::PENUH, true) && ! Money::eq($nominal, $t->sisa)) {
                throw new AppException(422, __(':nama harus dilunasi sekaligus sebesar :nominal.', [
                    'nama' => __('Tagihan ini'), 'nominal' => 'Rp '.number_format((float) $t->sisa, 0, ',', '.'),
                ]));
            }
            if (! $dompet || Money::lt($dompet->saldo, $nominal)) {
                throw new AppException(422, __('Saldo Dompet Wali tidak cukup. Isi dompet terlebih dahulu.'));
            }

            // Lewat jalur dompet LOKET, bukan BayarDompet langsung: di sanalah gerbang
            // tahap PSB (registrasi lunas → calon maju / siklus lanjutan maju) dan
            // evaluasi potongan gelombang uang pangkal. Tanpa itu, registrasi calon
            // yang dibayar dari portal membuat tahapnya macet di "Calon".
            return (new PembayaranSantriService)->bayarDariDompet([
                'id_tagihan' => $t->id, 'nominal' => (string) $nominal, 'tanggal' => now()->toDateString(),
                'catatan' => 'Dibayar dari Portal Wali.',
            ], null, $this->pencatat);
        });
    }

    // ---- B. Isi dompet lewat transfer ----

    public function isiDompet(array $data): MutasiDompet
    {
        \App\Support\MetodeBayar::pastikan('transfer');
        $this->pastikanRekeningPortal($data['kode_rekening']);
        $nama = $this->wali->{'nama_'.$this->pencatat['peran']} ?: $this->wali->nama;

        return (new DompetService)->topUp([
            'id_wali' => $this->wali->id, 'kode_rekening' => $data['kode_rekening'],
            'nominal' => $data['nominal'], 'tanggal' => $data['tanggal'], 'bukti_path' => $data['bukti_path'],
            'keterangan' => "Isi dompet dari Portal Wali — {$nama}".(isset($data['catatan_tanggal']) ? '. '.$data['catatan_tanggal'] : ''),
        ], null, $this->pencatat);
    }

    // ---- C. Calon: bayar tagihan PSB lewat transfer ----

    public function bayarTransfer(int $idTagihan, array $data): PembayaranSantri
    {
        \App\Support\MetodeBayar::pastikan('transfer');
        $t = $this->tagihan($idTagihan);
        [$alur, $alasan] = self::alur($t);
        if (! self::bisaTransfer($alur)) {
            throw new AppException(422, $alasan ?? __('Tagihan ini tidak bisa dibayar lewat transfer.'));
        }
        self::assertPenuh($t, Money::of($data['nominal']));
        self::assertTermin($t, Money::of($data['nominal']));
        self::assertUangPangkalDulu($t);
        $this->pastikanRekeningPortal($data['kode_rekening']);

        return (new PembayaranSantriService)->catat([
            'id_santri' => $t->id_santri, 'id_tagihan' => $t->id, 'tanggal' => $data['tanggal'],
            'nominal' => $data['nominal'], 'kode_rekening' => $data['kode_rekening'], 'metode' => 'transfer',
            'bukti_path' => $data['bukti_path'], 'catatan' => trim('Dikirim dari Portal Wali. '.($data['catatan_tanggal'] ?? '')),
        ], null, self::lingkup($t), $this->pencatat);
    }

    // ---- D. Pindah saldo ----

    /** Arah yang bisa dipilih wali di portal. Tabungan → Wali lewat pengajuan, bukan di sini. */
    public const ARAH = [
        'wali_santri' => ['wali', 'santri', 'Dompet Wali → Uang saku'],
        'wali_tabungan' => ['wali', 'tabungan', 'Dompet Wali → Tabungan'],
        'santri_wali' => ['santri', 'wali', 'Uang saku → Dompet Wali'],
        'santri_tabungan' => ['santri', 'tabungan', 'Uang saku → Tabungan'],
    ];

    public function pindah(string $arah, int $idSantri, string $nominal, ?string $pin): void
    {
        if (! isset(self::ARAH[$arah])) {
            throw new AppException(422, __('Arah pemindahan tidak dikenal.'));
        }
        $santri = $this->anakAktif($idSantri);
        $nominal = Money::of($nominal);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, __('Nominal harus lebih dari nol.'));
        }
        $this->pin()->periksa($pin);

        [$dari, $ke, $label] = self::ARAH[$arah];
        $nama = $this->wali->{'nama_'.$this->pencatat['peran']} ?: $this->wali->nama;

        DB::transaction(function () use ($dari, $ke, $label, $santri, $nominal, $nama) {
            // Kunci dompet asal: dua pemindahan bersamaan tak boleh sama-sama lolos cek saldo.
            match ($dari) {
                'wali' => DompetWali::where('id_wali', $this->wali->id)->lockForUpdate()->first(),
                default => \App\Models\DompetSantri::where('id_santri', $santri->id)->lockForUpdate()->first(),
            };

            (new DompetService)->pindah([
                'dari' => $dari, 'ke' => $ke, 'id_wali' => $this->wali->id, 'id_santri' => $santri->id,
                'nominal' => (string) $nominal, 'tanggal' => now()->toDateString(),
                'keterangan' => "{$label} — {$santri->nama} (portal, {$nama})",
            ], null, $this->pencatat);
        });
    }

    /** Uang saku anak A → uang saku anak B (keduanya santri aktif keluarga ini). PIN. */
    public function pindahAntarAnak(int $idAsal, int $idTujuan, string $nominal, ?string $pin): void
    {
        $asal = $this->anakAktif($idAsal);
        $tujuan = $this->anakAktif($idTujuan);
        if ($asal->id === $tujuan->id) {
            throw new AppException(422, __('Pilih anak tujuan yang berbeda.'));
        }
        $nominal = Money::of($nominal);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, __('Nominal harus lebih dari nol.'));
        }
        $saldo = \App\Models\DompetSantri::where('id_santri', $asal->id)->value('saldo') ?? '0';
        if (Money::lt($saldo, $nominal)) {
            throw new AppException(422, __('Uang saku :nama tidak cukup (tersedia :nominal).', [
                'nama' => $asal->nama, 'nominal' => 'Rp '.number_format((float) $saldo, 0, ',', '.'),
            ]));
        }
        \App\Services\Modules\PenarikanTunaiService::pastikanTersedia($asal->id, $saldo, $nominal, __('Uang saku :nama tidak cukup', ['nama' => $asal->nama]));
        $this->pin()->periksa($pin);

        $nama = $this->wali->{'nama_'.$this->pencatat['peran']} ?: $this->wali->nama;
        (new DompetService)->pindahAntarSantri([
            'id_santri_asal' => $asal->id, 'id_santri_tujuan' => $tujuan->id, 'nominal' => (string) $nominal,
            'tanggal' => now()->toDateString(),
            'keterangan' => "Uang saku {$asal->nama} → {$tujuan->nama} (portal, {$nama})",
        ], null, $this->pencatat);
    }

    // ---- E. Pengajuan tarik tabungan ----

    public function ajukanTarikTabungan(int $idSantri, string $nominal, string $alasan, ?string $pin): PengajuanTarikTabungan
    {
        $santri = $this->anakAktif($idSantri);
        $nominal = Money::of($nominal);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, __('Nominal harus lebih dari nol.'));
        }
        $saldo = \App\Models\TabunganSantri::where('id_santri', $santri->id)->value('saldo') ?? '0';
        $menunggu = (string) PengajuanTarikTabungan::where('id_santri', $santri->id)->where('status', 'menunggu')->sum('nominal');
        if (Money::gt(Money::add($menunggu, $nominal), $saldo)) {
            throw new AppException(422, __('Melebihi saldo tabungan yang tersedia (:nominal).', [
                'nominal' => 'Rp '.number_format((float) Money::sub($saldo, $menunggu), 0, ',', '.'),
            ]));
        }
        $this->pin()->periksa($pin);

        $p = DB::transaction(function () use ($santri, $nominal, $alasan) {
            // Dua pengajuan serentak dulu bisa berebut nomor yang sama.
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('nomor-ttb')]);
            $base = \App\Services\Ledger\DocNumber::docBase('TTB', now());
            $last = PengajuanTarikTabungan::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor');

            return PengajuanTarikTabungan::create([
                'nomor' => \App\Services\Ledger\DocNumber::nextDocNumber($base, $last), 'id_santri' => $santri->id,
                'id_wali' => $this->wali->id, 'peran' => $this->pencatat['peran'], 'nominal' => $nominal,
                'alasan' => trim($alasan), 'status' => 'menunggu',
            ]);
        });

        $keuangan = \App\Models\User::where('tim_keuangan', true)->where('status', 'aktif')->pluck('id_pengguna');
        (new \App\Services\Modules\NotificationService)->kirim($keuangan->map(fn ($id) => [
            'id_pengguna' => $id, 'judul' => 'Pengajuan tarik tabungan menunggu persetujuan',
            'pesan' => "{$p->nomor} — {$santri->nama}, Rp ".number_format((float) $nominal, 0, ',', '.').'.',
            'jenis' => 'tarik_tabungan_menunggu', 'ref_jenis' => 'PengajuanTarikTabungan', 'ref_id' => (string) $p->id,
        ])->all());

        return $p;
    }

    public function batalkanPengajuan(int $id): void
    {
        $jumlah = PengajuanTarikTabungan::where('id', $id)->where('id_wali', $this->wali->id)
            ->where('status', 'menunggu')->update(['status' => 'batal']);
        if (! $jumlah) {
            throw new AppException(422, __('Pengajuan tidak bisa dibatalkan (sudah diputus atau tidak ditemukan).'));
        }
    }

    private function anakAktif(int $idSantri): \App\Models\Santri
    {
        $s = \App\Models\Santri::where('id', $idSantri)->where('id_wali', $this->wali->id)->first();
        if (! $s || $s->status !== 'aktif') {
            throw new AppException(422, __('Dompet & tabungan hanya untuk anak berstatus santri aktif.'));
        }

        return $s;
    }

    // ---- Auto-debet ----

    /**
     * Mengaktifkan = izin memotong untuk seterusnya → wajib urutan prioritas & PIN; mengubah urutannya lewat pintu
     * yang sama. Mematikan tidak perlu keduanya.
     */
    public function setAutoDebet(bool $aktif, ?string $pin = null, array $prioritas = []): Wali
    {
        $layanan = new AutoDebetService;
        if ($aktif) {
            $layanan->pastikanBisaAktif($this->wali, $prioritas);
            $this->pin()->periksa($pin);
        }

        $wali = $layanan->setIzin($this->wali->id, $aktif, $prioritas);
        // Langsung berlaku (1 Jan 2027): tagihan yang terbit SEBELUM ia mengaktifkan dulu menggantung sampai ada pemicu lain.
        $this->hasilAutoDebet = $aktif ? $layanan->jalankan(null, null, [$wali->id], $this->pencatat) : null;

        return $wali;
    }

    private function pastikanRekeningPortal(string $kode): void
    {
        if (! BankAccount::untukPortal()->contains('kode_coa', $kode)) {
            throw new AppException(422, __('Rekening tujuan tidak tersedia. Muat ulang halaman.'));
        }
    }
}
