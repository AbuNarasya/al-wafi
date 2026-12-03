<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CompanySettings;
use App\Models\Customer;
use App\Models\PembayaranTagihanTempo;
use App\Models\Penjualan;
use App\Models\ReturPenjualan;
use App\Models\TagihanTempo;
use App\Services\Ledger\DocNumber;
use App\Services\Ledger\PostingService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * BELANJA TEMPO (keputusan user 3 Des 2026) — unit/bagian Al Wafi mengambil barang, ditagih bulanan.
 *
 *  • Struk tempo: pelanggan (customers.boleh_tempo) + nama pengambil. Piutangnya dijurnal RINGKAS saat shift
 *    ditutup (KasirService::jurnalShift): D Piutang pelanggan / K Pendapatan.
 *  • Akun piutang = customers.kode_coa_piutang, cadangan company_settings.kode_coa_piutang_tempo.
 *  • Tagihan bulanan mengumpulkan struk tempo dari shift yang SUDAH DITUTUP (jurnalnya sudah terbit),
 *    dikurangi retur. Struk yang sudah ditagih tak bisa diretur lagi.
 *  • Pelunasan (boleh cicil): D Kas/Bank / K Piutang.
 */
class TempoService
{
    public static function akunPiutang(?Customer $c): string
    {
        return ($c?->kode_coa_piutang ?: CompanySettings::query()->value('kode_coa_piutang_tempo'))
            ?: throw new AppException(422, 'Akun Piutang Tempo belum diatur (di master pelanggan atau Pengaturan Perusahaan).');
    }

    /** Piutang berjalan satu pelanggan: struk tempo − retur tempo − pelunasan. */
    public static function piutang(string $kodeCustomer): string
    {
        $struk = Money::of(Penjualan::where('kode_customer', $kodeCustomer)->where('metode', 'tempo')->where('status', 'selesai')->sum('total') ?: 0);
        $retur = Money::of(ReturPenjualan::where('metode', 'tempo')
            ->whereIn('id_penjualan', Penjualan::where('kode_customer', $kodeCustomer)->where('metode', 'tempo')->select('id_penjualan'))->sum('total') ?: 0);
        $bayar = Money::of(PembayaranTagihanTempo::whereIn('id_tagihan', TagihanTempo::where('kode_customer', $kodeCustomer)->select('id'))->sum('nominal') ?: 0);

        return Money::sub(Money::sub($struk, $retur), $bayar);
    }

    /** Pelanggan yang boleh belanja tempo sebesar $total — dipanggil di dalam transaksi struk (kunci baris). */
    public static function periksaPelanggan(?string $kodeCustomer, string $total): Customer
    {
        $c = $kodeCustomer ? Customer::lockForUpdate()->find($kodeCustomer) : null;
        if (! $c) {
            throw new AppException(422, 'Pilih pelanggan tempo.');
        }
        if ($c->status !== 'aktif' || ! $c->boleh_tempo) {
            throw new AppException(422, "{$c->nama_customer} tidak diizinkan belanja tempo.");
        }
        self::akunPiutang($c);
        if ($c->batas_tempo !== null) {
            $setelah = Money::add(self::piutang($c->kode_customer), $total);
            if (Money::gt($setelah, Money::of($c->batas_tempo))) {
                throw new AppException(422, "Melewati batas piutang {$c->nama_customer} (".self::rp($c->batas_tempo).'; piutang berjalan '
                    .self::rp(self::piutang($c->kode_customer)).').');
            }
        }

        return $c;
    }

    /** Struk tempo yang siap ditagih s.d. akhir bulan $periode (shift sudah ditutup, belum ditagih). */
    public static function strukSiapTagih(Carbon $periode, ?string $kodeCustomer = null)
    {
        return Penjualan::with(['details.persediaan', 'customer'])
            ->where('metode', 'tempo')->where('status', 'selesai')->whereNull('id_tagihan_tempo')
            ->where('waktu', '<', $periode->copy()->startOfMonth()->addMonth())
            ->whereHas('shift', fn ($q) => $q->where('status', '!=', 'buka'))
            ->when($kodeCustomer, fn ($q) => $q->where('kode_customer', $kodeCustomer))
            ->orderBy('waktu')->get();
    }

    /**
     * Terbitkan tagihan bulan $periode — satu per pelanggan yang punya struk siap tagih.
     *
     * @return list<TagihanTempo>
     */
    public function terbitkan(string $periode, ?string $kodeCustomer, ?string $jatuhTempo, int $idPengguna): array
    {
        $bulan = Carbon::parse($periode)->startOfMonth();

        return DB::transaction(function () use ($bulan, $kodeCustomer, $jatuhTempo, $idPengguna) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('tagihan-tempo')]);
            $struk = self::strukSiapTagih($bulan, $kodeCustomer);
            if ($struk->isEmpty()) {
                throw new AppException(422, 'Tidak ada struk tempo yang siap ditagih (struk dari shift yang masih buka belum bisa ditagih).');
            }
            $hasil = [];
            foreach ($struk->groupBy('kode_customer') as $kode => $daftar) {
                $retur = Money::of(ReturPenjualan::whereIn('id_penjualan', $daftar->pluck('id_penjualan'))->sum('total') ?: 0);
                $total = Money::sub(Money::of($daftar->sum('total')), $retur);
                $base = 'TT-'.$bulan->format('ym').'-';
                $nomor = DocNumber::nextDocNumber($base, TagihanTempo::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor'));
                $t = TagihanTempo::create([
                    'nomor' => $nomor, 'kode_customer' => $kode, 'periode' => $bulan->toDateString(), 'tanggal' => today()->toDateString(),
                    'jatuh_tempo' => $jatuhTempo ?: null, 'total' => $total, 'terbayar' => 0,
                    'status' => Money::gtZero($total) ? 'terbit' : 'lunas', 'id_pengguna' => $idPengguna,
                ]);
                Penjualan::whereIn('id_penjualan', $daftar->pluck('id_penjualan'))->update(['id_tagihan_tempo' => $t->id]);
                $hasil[] = $t;
            }

            return $hasil;
        });
    }

    /** Batalkan tagihan yang BELUM dibayar sama sekali — struknya kembali siap ditagih. */
    public function batal(int $idTagihan, int $idPengguna): TagihanTempo
    {
        return DB::transaction(function () use ($idTagihan) {
            $t = TagihanTempo::lockForUpdate()->find($idTagihan) ?? throw new AppException(404, 'Tagihan tidak ditemukan.');
            if ($t->status === 'batal') {
                throw new AppException(409, "Tagihan {$t->nomor} sudah dibatalkan.");
            }
            if (PembayaranTagihanTempo::where('id_tagihan', $t->id)->exists()) {
                throw new AppException(409, "Tagihan {$t->nomor} sudah ada pembayarannya — tak bisa dibatalkan.");
            }
            Penjualan::where('id_tagihan_tempo', $t->id)->update(['id_tagihan_tempo' => null]);
            $t->update(['status' => 'batal']);

            return $t;
        });
    }

    /** Pelunasan / cicilan: D Kas-Bank / K Piutang pelanggan. */
    public function bayar(int $idTagihan, string $tanggal, string|int|float $nominal, string $kodeCoaKas, ?string $keterangan, int $idPengguna): PembayaranTagihanTempo
    {
        $nominal = Money::of($nominal);
        if (! Money::gtZero($nominal)) {
            throw new AppException(422, 'Nominal pembayaran harus lebih dari nol.');
        }
        $kas = BankAccount::where('kode_coa', $kodeCoaKas)->where('status', 'aktif')->first()
            ?? throw new AppException(422, 'Pilih rekening kas/bank yang aktif.');

        return DB::transaction(function () use ($idTagihan, $tanggal, $nominal, $kas, $keterangan, $idPengguna) {
            $t = TagihanTempo::with('customer')->lockForUpdate()->find($idTagihan) ?? throw new AppException(404, 'Tagihan tidak ditemukan.');
            if ($t->status !== 'terbit') {
                throw new AppException(409, "Tagihan {$t->nomor} ".($t->status === 'lunas' ? 'sudah lunas.' : 'sudah dibatalkan.'));
            }
            $sisa = Money::sub(Money::of($t->total), Money::of($t->terbayar));
            if (Money::gt($nominal, $sisa)) {
                throw new AppException(422, 'Pembayaran melebihi sisa tagihan ('.self::rp($sisa).').');
            }
            $ket = "Pelunasan tagihan tempo {$t->nomor} — {$t->customer->nama_customer}";
            $entry = PostingService::postJournal([
                'referensi' => DocNumber::nextJournalRef('TTB', Carbon::parse($tanggal)),
                'tanggal' => $tanggal,
                'kode_unit' => CompanySettings::query()->value('kode_unit_neraca'),
                'keterangan' => $ket,
                'sumber_modul' => 'TagihanTempo',
                'id_sumber' => (string) $t->id,
                'id_pengguna' => $idPengguna,
                'lines' => [
                    ['kode_coa' => $kas->kode_coa, 'debet' => $nominal, 'kredit' => '0', 'keterangan' => $ket],
                    ['kode_coa' => self::akunPiutang($t->customer), 'debet' => '0', 'kredit' => $nominal, 'keterangan' => $ket],
                ],
            ]);
            $p = PembayaranTagihanTempo::create([
                'id_tagihan' => $t->id, 'tanggal' => $tanggal, 'nominal' => $nominal, 'kode_coa_kas' => $kas->kode_coa,
                'journal_entry_id' => $entry->id, 'keterangan' => $keterangan, 'id_pengguna' => $idPengguna,
            ]);
            $terbayar = Money::add(Money::of($t->terbayar), $nominal);
            $t->update(['terbayar' => $terbayar, 'status' => Money::gte($terbayar, Money::of($t->total)) ? 'lunas' : 'terbit']);

            return $p;
        });
    }

    private static function rp($v): string
    {
        return 'Rp '.number_format((float) $v, 0, ',', '.');
    }
}
