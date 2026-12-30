<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\PengaturanVaBsi;
use App\Models\SettlementGateway as SettlementBatch;
use App\Models\TransaksiGateway;

/**
 * AKUN PENAMPUNG VA = UANG DALAM PERJALANAN (keputusan user 30 Des 2026).
 *
 * Uang VA yang sudah dibayar wali tetapi belum cair BUKAN kas dan bukan rekening: akunnya akun aset biasa di COA
 * (mis. kelompok Money In Transit) yang SENGAJA tidak terdaftar di `bank_accounts`. Karena itu ia tak muncul di
 * Kas Masuk/Keluar, Pindah Buku, rekonsiliasi, saldo kas, maupun arus kas. Hanya dua hal yang menggerakkannya:
 * VA lunas (JurnalGateway) dan settlement.
 *
 * Setelan lama yang masih menunjuk rekening bank tetap jalan sampai diganti, supaya VA tak mati saat dirilis;
 * layarnya memperingatkan (lihat masihRekening()).
 */
final class AkunTransit
{
    /**
     * Akun aset aktif di grup Money In Transit yang bukan kas/rekening. Grupnya dikenali dari NAMA karena nomor grup
     * berbeda antar-instans; belum ada grupnya = semua akun aset non-rekening ditawarkan.
     * Setelan yang sedang berlaku ($kini) tetap dimuat walau di luar grup atau masih rekening, supaya
     * menyimpan isian lain di layar yang sama tak diam-diam mengosongkannya.
     *
     * @return array<string,string> kode => label
     */
    public static function pilihan(?string $kecuali = null, ?string $kini = null): array
    {
        $semua = CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '1%')
            ->whereNotIn('kode_coa', BankAccount::select('kode_coa'));
        $transit = (clone $semua)->whereIn('kode_grup', CoaGroup::where('nama_grup', 'ilike', '%transit%')
            ->orWhere('nama_grup', 'ilike', '%dalam perjalanan%')->select('kode_grup'));
        $pilihan = ($transit->exists() ? $transit : $semua)->orderBy('kode_coa')->pluck('nama_coa', 'kode_coa')
            ->map(fn ($nama, $kode) => "{$kode} — {$nama}")->all();
        if (filled($kini) && ! isset($pilihan[$kini]) && ($nama = CoaDetail::whereKey($kini)->value('nama_coa')) !== null) {
            $pilihan = [$kini => "{$kini} — {$nama}".(self::masihRekening($kini) ? ' (rekening, perlu diganti)' : '')] + $pilihan;
        }

        return array_diff_key($pilihan, [(string) $kecuali => true]);
    }

    /** @return array<string,string> kode => label; kas/rekening aktif yang bisa menerima pencairan */
    public static function pilihanPencairan(): array
    {
        return BankAccount::where('status', 'aktif')->orderBy('kode_coa')->pluck('nama_rekening', 'kode_coa')
            ->map(fn ($nama, $kode) => "{$kode} — {$nama}")->all();
    }

    /** Rekening pencairan yang ditetapkan di layar pengaturan; null = belum dipilih atau rekeningnya nonaktif. */
    public static function pencairan(string $penyedia): ?string
    {
        $kode = $penyedia === 'bsi' ? PengaturanVaBsi::kini()->kode_coa_pencairan : CompanySettings::whereKey(1)->value('kode_coa_pencairan_doku');

        return filled($kode) && BankAccount::whereKey($kode)->where('status', 'aktif')->exists() ? $kode : null;
    }

    /** Isian awal di layar settlement: pengaturan, atau rekening settlement terakhir. */
    public static function bawaanPencairan(string $penyedia): ?string
    {
        return self::pencairan($penyedia)
            ?? SettlementBatch::where('kanal', $penyedia)->where('status', 'aktif')->latest('id')->value('kode_rekening_tujuan');
    }

    /** Setelan lama: akunnya terdaftar sebagai kas/rekening, jadi uang yang belum cair terhitung sebagai kas. */
    public static function masihRekening(?string $kode): bool
    {
        return filled($kode) && BankAccount::whereKey($kode)->exists();
    }

    /** Boleh menampung uang VA: akun aset aktif, dan bila setelan lama, rekeningnya juga aktif. */
    public static function sah(?string $kode): bool
    {
        return filled($kode) && str_starts_with($kode, '1')
            && CoaDetail::whereKey($kode)->where('status', 'aktif')->exists()
            && ! BankAccount::whereKey($kode)->where('status', '!=', 'aktif')->exists();
    }

    public static function pastikan(?string $kode): void
    {
        if (! self::sah($kode)) {
            throw new AppException(422, 'Akun penampung VA belum dipilih atau berstatus nonaktif.');
        }
    }

    /**
     * Akun yang sedang atau masih menyimpan uang VA: kedua setelan + akun asal pembayaran yang belum cair.
     *
     * @return list<string>
     */
    public static function semua(): array
    {
        return array_values(array_unique(array_filter([
            PembayaranOnline::kodeRekening(), PembayaranOnline::kodeRekening('bsi'),
            ...TransaksiGateway::where('status', 'lunas')->whereNull('id_settlement')->whereNotNull('kode_coa_penampung')
                ->distinct()->pluck('kode_coa_penampung')->all(),
        ])));
    }

    /**
     * Akun yang dikredit saat uang cair: akun tempat pembayaran itu DULU dicatat, bukan setelan hari ini.
     * Kalau tidak, mengganti akun penampung membuat akun lama tak pernah kosong dan akun baru minus.
     */
    public static function asal(TransaksiGateway $t): string
    {
        return (string) ($t->kode_coa_penampung ?: PembayaranOnline::kodeRekening($t->penyedia));
    }
}
