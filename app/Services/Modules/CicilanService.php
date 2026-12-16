<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BankLoan;
use App\Models\BusinessUnit;
use App\Models\CashOut;
use App\Models\CoaDetail;
use App\Models\JadwalCicilan;
use App\Models\PembayaranCicilan;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cicilan rutin bulanan di atas Register Kewajiban (bank_loans) — 16 Des 2026.
 *
 * Jadwal diatur di Register Kewajiban; Pengingat Cicilan Bulanan hanya menagih &
 * membayar. Aturan hitung (keputusan user):
 *  • Tagihan tiap bulan TETAP sebesar nominal terminnya.
 *  • Kekurangan sebuah bulan tidak menaikkan bulan berikutnya — ia DITUMPUK ke
 *    termin terakhir.
 *  • Kelebihan bayar menutup tumpukan itu dulu, lalu mengurangi termin dari
 *    BELAKANG (lunas lebih cepat); bulan-bulan berikutnya tetap tampil penuh.
 *
 * Semua itu jatuh dari satu hitungan: sisa kewajiban dibagikan ke termin mulai
 * bulan berjalan, masing-masing paling banyak sebesar nominalnya, dan termin
 * terakhir menerima seluruh sisanya.
 *
 * Pembayaran = Kas Keluar biasa yang tertaut ke kewajiban (id_bank_loan), jadi
 * jurnal, void, rekap, dan neraca tetap satu jalur. Kas Keluar yang dibuat dari
 * Pengingat membawa termin tujuannya (pembayaran_cicilan); Kas Keluar manual
 * dihitung ke termin yang bulannya sama dengan tanggalnya.
 */
class CicilanService
{
    /**
     * Jadwal bawaan: setiap termin bernominal sama persis (= cicilan); total
     * margin = tenor × cicilan − pokok, dibagi rata, sisa pembulatannya di termin
     * terakhir. Hitungan dalam sen supaya tak ada pembulatan yang hilang.
     *
     * @return list<array{pokok:string,margin:string}>
     */
    public static function jadwalBawaan(string $pokokAwal, int $tenor, string $cicilan): array
    {
        $P = self::sen($pokokAwal);
        $C = self::sen($cicilan);
        $M = $tenor * $C - $P;
        if ($tenor < 1 || $C <= 0) {
            throw new AppException(422, 'Tenor dan nominal cicilan harus lebih dari nol.');
        }
        if ($M < 0) {
            throw new AppException(422, 'Tenor × cicilan per bulan lebih kecil dari pokok — cicilan tidak akan melunasi pokoknya.');
        }
        $m = intdiv($M, $tenor);
        $baris = [];
        for ($i = 1; $i <= $tenor; $i++) {
            $margin = $i < $tenor ? $m : $M - ($tenor - 1) * $m;
            $baris[] = ['pokok' => self::rp($C - $margin), 'margin' => self::rp($margin)];
        }

        return $baris;
    }

    /** Tanggal jatuh tempo termin ke-i (0-based) dari bulan pertama; hari dipangkas ke akhir bulan. */
    public static function tanggalTermin(string $bulanPertama, int $hari, int $i): Carbon
    {
        $awal = Carbon::createFromFormat('Y-m-d', $bulanPertama.'-01')->startOfDay()->addMonthsNoOverflow($i);

        return $awal->setDay(min($hari, $awal->daysInMonth));
    }

    /**
     * Simpan (atau ganti) jadwal cicilan sebuah kewajiban.
     *
     * @param  array{tenor:int,cicilan_per_bulan:string|float,hari_jatuh_tempo:int,bulan_pertama:string,kode_rekening_bayar:string,kode_unit_bayar:string,kode_coa_beban_bunga?:?string,termin?:list<array{pokok:mixed,margin:mixed}>}  $in
     */
    public function simpanJadwal(BankLoan $loan, array $in): BankLoan
    {
        if ($loan->status === 'void') {
            throw new AppException(409, 'Kewajiban sudah di-void.');
        }
        $tenor = (int) $in['tenor'];
        $cicilan = Money::of($in['cicilan_per_bulan']);
        $hari = (int) $in['hari_jatuh_tempo'];
        if ($hari < 1 || $hari > 31) {
            throw new AppException(422, 'Tanggal jatuh tempo harus 1–31.');
        }
        if (! BankAccount::find($in['kode_rekening_bayar'])) {
            throw new AppException(422, 'Rekening pembayar tidak ditemukan.');
        }
        if (! BusinessUnit::find($in['kode_unit_bayar'])) {
            throw new AppException(422, 'Unit bisnis tidak ditemukan.');
        }
        $beban = $in['kode_coa_beban_bunga'] ?? $loan->kode_coa_beban_bunga;
        if ($beban && ! CoaDetail::find($beban)) {
            throw new AppException(422, 'Akun beban margin tidak ditemukan.');
        }

        $baris = ! empty($in['termin']) ? array_values($in['termin']) : self::jadwalBawaan(Money::of($loan->pokok_awal), $tenor, $cicilan);
        if (count($baris) !== $tenor) {
            throw new AppException(422, 'Jumlah baris termin tidak sama dengan tenor.');
        }
        $sumPokok = 0;
        $sumMargin = 0;
        foreach ($baris as $i => $b) {
            $p = self::sen($b['pokok'] ?? 0);
            $m = self::sen($b['margin'] ?? 0);
            if ($p < 0 || $m < 0) {
                throw new AppException(422, 'Pokok dan margin termin '.($i + 1).' tidak boleh negatif.');
            }
            if ($p + $m <= 0) {
                throw new AppException(422, 'Nominal termin '.($i + 1).' harus lebih dari nol.');
            }
            $sumPokok += $p;
            $sumMargin += $m;
        }
        if ($sumPokok !== self::sen($loan->pokok_awal)) {
            throw new AppException(422, 'Jumlah pokok seluruh termin ('.self::rpTeks($sumPokok).') harus sama dengan pokok kewajiban ('.self::rpTeks(self::sen($loan->pokok_awal)).').');
        }
        if ($sumMargin > 0 && ! $beban) {
            throw new AppException(422, 'Jadwal memuat margin — pilih akun beban margin dulu.');
        }
        $bagian = $in['kode_bagian_bayar'] ?? null;
        if ($bagian && ! Bagian::find($bagian)) {
            throw new AppException(422, 'Bagian tidak ditemukan.');
        }
        if ($sumMargin > 0 && ! $bagian) {
            throw new AppException(422, 'Jadwal memuat margin — pilih Bagian untuk beban marginnya.');
        }

        return DB::transaction(function () use ($loan, $in, $tenor, $cicilan, $hari, $beban, $bagian, $baris, $sumMargin) {
            $loan->jadwal()->delete();
            $akhir = null;
            foreach ($baris as $i => $b) {
                $akhir = self::tanggalTermin($in['bulan_pertama'], $hari, $i);
                JadwalCicilan::create([
                    'id_bank_loan' => $loan->id,
                    'termin_ke' => $i + 1,
                    'jatuh_tempo' => $akhir->toDateString(),
                    'pokok' => self::rp(self::sen($b['pokok'])),
                    'margin' => self::rp(self::sen($b['margin'] ?? 0)),
                ]);
            }
            $loan->update([
                'tenor_bulan' => $tenor,
                'cicilan_per_bulan' => $cicilan,
                'hari_jatuh_tempo' => $hari,
                'kode_rekening_bayar' => $in['kode_rekening_bayar'],
                'kode_unit_bayar' => $in['kode_unit_bayar'],
                'kode_bagian_bayar' => $bagian,
                'kode_coa_beban_bunga' => $beban,
                'margin' => self::rp($sumMargin),
                'tanggal_jatuh_tempo' => $akhir?->toDateString(),
            ]);

            return $loan->refresh();
        });
    }

    /**
     * Keadaan cicilan sebuah kewajiban pada hari tertentu. null = belum berjadwal.
     *
     * @return array<string,mixed>|null
     */
    public function keadaan(BankLoan $loan, ?Carbon $hari = null): ?array
    {
        $hari = ($hari ?? Carbon::today())->copy()->startOfDay();
        $jadwal = $loan->relationLoaded('jadwal') ? $loan->jadwal : $loan->jadwal()->get();
        if ($jadwal->isEmpty()) {
            return null;
        }
        $n = $jadwal->count();
        $terminPerBulan = $jadwal->mapWithKeys(fn ($j) => [$j->jatuh_tempo->format('Y-m') => $j->termin_ke])->all();
        $pertama = $jadwal->first();
        $terakhir = $jadwal->last();

        // ---- Pembayaran (Kas Keluar aktif tertaut) ----
        $beban = $loan->kode_coa_beban_bunga;
        $tautan = PembayaranCicilan::where('id_bank_loan', $loan->id)->pluck('termin_ke', 'id_cash_out')->all();
        $bayar = CashOut::where('id_bank_loan', $loan->id)->where('status', 'aktif')->with('details')->orderBy('tanggal')->get();
        $dibayarTermin = array_fill(1, $n, 0);
        $pokokDibayar = 0;
        $marginDibayar = 0;
        $riwayat = [];
        foreach ($bayar as $v) {
            $pokok = $v->details->where('kode_coa', $loan->kode_coa_hutang)->sum(fn ($d) => self::sen($d->nominal));
            $margin = $beban ? $v->details->where('kode_coa', $beban)->sum(fn ($d) => self::sen($d->nominal)) : 0;
            $tgl = Carbon::parse($v->tanggal);
            $termin = $tautan[$v->kode_transaksi] ?? $terminPerBulan[$tgl->format('Y-m')]
                ?? ($tgl->lt($pertama->jatuh_tempo->copy()->startOfMonth()) ? 1 : $n);
            $termin = max(1, min($n, (int) $termin));
            $dibayarTermin[$termin] += $pokok + $margin;
            $pokokDibayar += $pokok;
            $marginDibayar += $margin;
            $riwayat[] = [
                'kode_transaksi' => $v->kode_transaksi, 'nomor_transaksi' => $v->nomor_transaksi,
                'tanggal' => $v->tanggal, 'termin_ke' => $termin,
                'pokok' => self::rp($pokok), 'margin' => self::rp($margin), 'total' => self::rp($pokok + $margin),
            ];
        }

        $total = $jadwal->sum(fn ($j) => self::sen($j->pokok) + self::sen($j->margin));
        $totalPokok = $jadwal->sum(fn ($j) => self::sen($j->pokok));
        $dibayar = $pokokDibayar + $marginDibayar;
        $sisa = max(0, $total - $dibayar);

        // ---- Termin bulan berjalan ----
        $k = $terminPerBulan[$hari->format('Y-m')] ?? null;
        if ($k === null) {
            $k = $hari->lt($pertama->jatuh_tempo->copy()->startOfMonth()) ? 0 : $n;  // 0 = belum mulai
        }
        $status = match (true) {
            $sisa <= 0 => 'lunas',
            $k === 0 => 'belum_mulai',
            $hari->gt($terakhir->jatuh_tempo) => 'lewat_tenor',
            default => 'berjalan',
        };

        // Bagikan sisa ke termin mulai bulan berjalan: tiap termin ≤ nominalnya
        // (termin berjalan dikurangi yang sudah dibayar untuknya), termin terakhir
        // menampung seluruh sisanya. Termin sebelum bulan berjalan sudah ditutup.
        $harus = array_fill(1, $n, 0);
        $R = $sisa;
        $mulai = max(1, $k);
        for ($j = $mulai; $j <= $n; $j++) {
            $nom = self::sen($jadwal[$j - 1]->pokok) + self::sen($jadwal[$j - 1]->margin);
            if ($j === $n) {
                $harus[$j] = $R;
            } else {
                $dasar = $j === $k ? max(0, $nom - $dibayarTermin[$j]) : $nom;
                $harus[$j] = min($dasar, $R);
            }
            $R -= $harus[$j];
        }

        $rincian = [];
        foreach ($jadwal as $j) {
            $t = $j->termin_ke;
            $nom = self::sen($j->pokok) + self::sen($j->margin);
            $rincian[] = [
                'termin_ke' => $t,
                'jatuh_tempo' => $j->jatuh_tempo->toDateString(),
                'pokok' => self::rp(self::sen($j->pokok)),
                'margin' => self::rp(self::sen($j->margin)),
                'nominal' => self::rp($nom),
                'dibayar' => self::rp($dibayarTermin[$t]),
                // Kewajiban yang masih harus dibayar pada termin ini (termin lampau: 0 —
                // kekurangannya sudah pindah ke termin terakhir).
                'harus' => self::rp($harus[$t]),
                'lampau' => $k !== 0 && $t < $k,
                'berjalan' => $t === $k,
            ];
        }
        $kini = $k > 0 ? $jadwal[$k - 1] : null;
        $nomKini = $kini ? self::sen($kini->pokok) + self::sen($kini->margin) : 0;
        $kurang = $k > 0 ? $harus[$k] : 0;
        $nomAkhir = self::sen($terakhir->pokok) + self::sen($terakhir->margin);

        return [
            'termin_ke' => $k,
            'tenor' => $n,
            'status' => $status,
            'jatuh_tempo' => $kini?->jatuh_tempo->toDateString(),
            'tagihan' => self::rp($nomKini),
            'dibayar_termin' => self::rp($k > 0 ? $dibayarTermin[$k] : 0),
            'kurang' => self::rp($kurang),
            'terlambat' => $kini && $kurang > 0 && $hari->gt($kini->jatuh_tempo),
            // Tumpukan kekurangan yang menunggu di termin terakhir (negatif = kelebihan
            // yang sudah memangkas termin dari belakang).
            'tumpukan_akhir' => self::rp($k === $n ? 0 : $harus[$n] - $nomAkhir),
            'total' => self::rp($total),
            'dibayar' => self::rp($dibayar),
            'sisa' => self::rp($sisa),
            'sisa_pokok' => self::rp(max(0, $totalPokok - $pokokDibayar)),
            'sisa_margin' => self::rp(max(0, ($total - $totalPokok) - $marginDibayar)),
            'usul' => $kurang > 0 ? $this->usulPembagian($loan, $kini ?? $terakhir, self::rp($kurang), $totalPokok - $pokokDibayar) : null,
            'rincian' => $rincian,
            'riwayat' => $riwayat,
        ];
    }

    /**
     * Usulan pembagian pokok/margin untuk nominal bayar: mengikuti komposisi
     * termin, dibatasi sisa pokok. Petugas boleh mengubahnya di formulir.
     *
     * @return array{pokok:string,margin:string}
     */
    public function usulPembagian(BankLoan $loan, JadwalCicilan $termin, string $nominal, ?int $sisaPokokSen = null): array
    {
        $X = self::sen($nominal);
        $nom = self::sen($termin->pokok) + self::sen($termin->margin);
        // Dibulatkan ke rupiah penuh (bukan sen) supaya angka usulannya rapi.
        $margin = $nom > 0 ? intdiv(intdiv($X * self::sen($termin->margin), $nom), 100) * 100 : 0;
        $pokok = $X - $margin;
        $sisaPokok = $sisaPokokSen ?? self::sen($loan->pokok_awal) - self::sen($loan->pokok_terbayar);
        if ($pokok > $sisaPokok) {
            $margin += $pokok - $sisaPokok;
            $pokok = $sisaPokok;
        }

        return ['pokok' => self::rp(max(0, $pokok)), 'margin' => self::rp(max(0, $margin))];
    }

    /**
     * Bayar cicilan — penuh, sebagian, atau lebih. Membuat Kas Keluar biasa yang
     * tertaut ke kewajiban (jurnal D Hutang & D Beban margin / K Kas-Bank).
     *
     * @param  array{tanggal:string,termin_ke:int,pokok:mixed,margin:mixed,kode_rekening:string,kode_unit:string,keterangan?:?string,referensi?:?string}  $in
     */
    public function bayar(BankLoan $loan, array $in, ?int $idPengguna): CashOut
    {
        if ($loan->status === 'void') {
            throw new AppException(409, 'Kewajiban sudah di-void.');
        }
        $keadaan = $this->keadaan($loan, Carbon::parse($in['tanggal']));
        if (! $keadaan) {
            throw new AppException(422, 'Kewajiban ini belum punya jadwal cicilan. Atur dulu di Register Kewajiban.');
        }
        $pokok = self::sen($in['pokok'] ?? 0);
        $margin = self::sen($in['margin'] ?? 0);
        if ($pokok < 0 || $margin < 0 || $pokok + $margin <= 0) {
            throw new AppException(422, 'Nominal pembayaran harus lebih dari nol.');
        }
        if ($pokok <= 0) {
            throw new AppException(422, 'Bagian pokok harus lebih dari nol.');
        }
        if ($pokok > self::sen($keadaan['sisa_pokok'])) {
            throw new AppException(422, 'Bagian pokok melebihi sisa pokok ('.self::rpTeks(self::sen($keadaan['sisa_pokok'])).').');
        }
        if ($margin > self::sen($keadaan['sisa_margin'])) {
            throw new AppException(422, 'Bagian margin melebihi sisa margin ('.self::rpTeks(self::sen($keadaan['sisa_margin'])).').');
        }
        if ($margin > 0 && ! $loan->kode_coa_beban_bunga) {
            throw new AppException(422, 'Kewajiban ini belum punya akun beban margin.');
        }
        $bagian = ($in['kode_bagian'] ?? null) ?: $loan->kode_bagian_bayar;
        if ($margin > 0 && ! $bagian) {
            throw new AppException(422, 'Pilih Bagian untuk beban margin.');
        }
        $termin = max(1, min((int) $keadaan['tenor'], (int) $in['termin_ke']));

        $ket = trim((string) ($in['keterangan'] ?? '')) ?: "Cicilan {$loan->nama_bank}"
            .($loan->nomor_kontrak ? " ({$loan->nomor_kontrak})" : '')." termin {$termin}/{$keadaan['tenor']}";
        $details = [['tipe' => 'lainnya', 'kode_coa' => $loan->kode_coa_hutang, 'nominal' => self::rp($pokok), 'keterangan' => "Pokok — {$ket}"]];
        if ($margin > 0) {
            $details[] = ['tipe' => 'lainnya', 'kode_coa' => $loan->kode_coa_beban_bunga, 'nominal' => self::rp($margin), 'keterangan' => "Margin — {$ket}", 'kode_bagian' => $bagian];
        }

        return DB::transaction(function () use ($loan, $in, $idPengguna, $ket, $details, $termin) {
            $kk = (new CashOutService)->create([
                'tanggal' => $in['tanggal'],
                'kode_rekening' => $in['kode_rekening'],
                'kode_unit' => $in['kode_unit'],
                'keterangan' => $ket,
                'referensi' => $in['referensi'] ?? null,
                'id_bank_loan' => $loan->id,
                'details' => $details,
            ], $idPengguna);
            PembayaranCicilan::create(['id_bank_loan' => $loan->id, 'id_cash_out' => $kk->kode_transaksi, 'termin_ke' => $termin]);

            return $kk;
        });
    }

    /**
     * Isi halaman Pengingat Cicilan Bulanan: kewajiban berjadwal yang belum lunas
     * dan sudah mulai, diurutkan yang masih kurang lebih dulu.
     *
     * @return list<array{loan:BankLoan,keadaan:array<string,mixed>}>
     */
    public function daftarPengingat(?Carbon $hari = null): array
    {
        $hasil = [];
        foreach (BankLoan::where('status', '!=', 'void')->whereHas('jadwal')->with('jadwal')->orderBy('nama_bank')->get() as $loan) {
            $k = $this->keadaan($loan, $hari);
            if (! $k || in_array($k['status'], ['lunas', 'belum_mulai'], true)) {
                continue;
            }
            $hasil[] = ['loan' => $loan, 'keadaan' => $k];
        }
        usort($hasil, fn ($a, $b) => [self::sen($b['keadaan']['kurang']) > 0 ? 1 : 0, $a['keadaan']['jatuh_tempo']]
            <=> [self::sen($a['keadaan']['kurang']) > 0 ? 1 : 0, $b['keadaan']['jatuh_tempo']]);

        return $hasil;
    }

    /** Jumlah cicilan yang masih kurang bulan ini — angka lonceng. */
    public function jumlahOutstanding(?Carbon $hari = null): int
    {
        return count(array_filter($this->daftarPengingat($hari), fn ($r) => self::sen($r['keadaan']['kurang']) > 0));
    }

    // ---- sen ⇄ rupiah ----

    private static function sen(mixed $v): int
    {
        return (int) round(((float) Money::of($v ?? 0)) * 100);
    }

    private static function rp(int $sen): string
    {
        return Money::of(number_format($sen / 100, 2, '.', ''));
    }

    private static function rpTeks(int $sen): string
    {
        return 'Rp '.number_format($sen / 100, 0, ',', '.');
    }
}
