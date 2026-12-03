<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Customer;
use App\Models\MutasiSaldoPelanggan;
use App\Models\ShiftKasir;
use App\Services\Ledger\DocNumber;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * KARTU SALDO PELANGGAN (karyawan) di Wafi Mart — keputusan user 3 Des 2026 (pilihan B: saldo milik Wafi Mart).
 *
 *  • Kartu RFID terdaftar pada master customer (`uid_kartu`); UID tak boleh dipakai kartu santri.
 *  • Top-up TUNAI di kasir: uang masuk laci shift; dijurnal saat shift ditutup D Kas laci / K Titipan Saldo Pelanggan.
 *  • Belanja memotong saldo (D Titipan / K Pendapatan saat tutup shift); batal & retur mengembalikannya.
 *  • Di atas batas harian (bila diatur) pemilik kartu mengetik PIN — 5× salah = terkunci 15 menit.
 *  • Saldo hanya diubah lewat mutasi() di bawah kunci baris customer — CHECK saldo >= 0 menjaga sisanya.
 */
class SaldoPelangganService
{
    public const MAKS_GAGAL_PIN = 5;

    public const MENIT_KUNCI_PIN = 15;

    /** Pemilik kartu terdaftar, atau null bila UID bukan kartu pelanggan (mungkin kartu santri). */
    public static function cariKartu(?string $uid): ?Customer
    {
        $uid = KartuSantriService::bersihkanUid($uid);

        return $uid ? Customer::with('jenis')->where('uid_kartu', $uid)->first() : null;
    }

    /** Pemilik kartu yang boleh dipakai belanja — galat yang jelas bila diblokir / nonaktif. */
    public static function kartuAktif(Customer $c): Customer
    {
        if ($c->kartu_diblokir) {
            throw new AppException(422, "Kartu {$c->nama_customer} sedang DIBLOKIR.");
        }
        if ($c->status !== 'aktif') {
            throw new AppException(422, "{$c->nama_customer} sudah nonaktif — kartunya tak bisa dipakai.");
        }

        return $c;
    }

    /** Belanja bersih hari ini (belanja dikurangi batal/retur) — untuk batas harian. */
    public static function belanjaHariIni(string $kodeCustomer): string
    {
        $bersih = MutasiSaldoPelanggan::where('kode_customer', $kodeCustomer)->whereIn('jenis', ['belanja', 'batal', 'retur'])
            ->whereDate('waktu', today())->sum('nominal');

        return Money::sub('0', Money::of($bersih ?: 0));
    }

    public static function lewatBatas(Customer $c, string $total): bool
    {
        if ($c->batas_harian === null) {
            return false;
        }

        return Money::gt(Money::add(self::belanjaHariIni($c->kode_customer), $total), Money::of($c->batas_harian));
    }

    public static function sisaBatas(Customer $c): ?string
    {
        if ($c->batas_harian === null) {
            return null;
        }
        $sisa = Money::sub(Money::of($c->batas_harian), self::belanjaHariIni($c->kode_customer));

        return Money::isNegative($sisa) ? '0.00' : $sisa;
    }

    /** Periksa PIN pemilik kartu. Galat dilempar SESUDAH hitungan salah PIN tersimpan. */
    public function periksaPin(string $kodeCustomer, ?string $pin): void
    {
        [$kode, $info] = DB::transaction(function () use ($kodeCustomer, $pin) {
            $c = Customer::lockForUpdate()->find($kodeCustomer);
            if (! $c?->pin_hash) {
                return [428, null];
            }
            if ($c->pin_terkunci_sampai && $c->pin_terkunci_sampai->isFuture()) {
                return [423, $c->pin_terkunci_sampai->format('H:i')];
            }
            if (Hash::check((string) $pin, $c->pin_hash)) {
                if ($c->pin_gagal > 0) {
                    $c->forceFill(['pin_gagal' => 0])->save();
                }

                return [0, null];
            }
            $gagal = $c->pin_gagal + 1;
            $kunci = $gagal >= self::MAKS_GAGAL_PIN;
            $c->forceFill(['pin_gagal' => $kunci ? 0 : $gagal, 'pin_terkunci_sampai' => $kunci ? now()->addMinutes(self::MENIT_KUNCI_PIN) : null])->save();

            return [422, $kunci];
        });

        match ($kode) {
            0 => null,
            428 => throw new AppException(428, 'Belanja melewati batas harian, dan PIN kartu ini belum dipasang — kurangi belanja atau bayar tunai.'),
            423 => throw new AppException(423, "PIN kartu terkunci sampai {$info} karena salah berkali-kali."),
            default => throw new AppException(422, $info ? 'PIN salah 5 kali — kartu terkunci '.self::MENIT_KUNCI_PIN.' menit.' : 'PIN salah.'),
        };
    }

    /** Pasang / ganti PIN 6 digit (dari layar master pelanggan). null = hapus PIN. */
    public function aturPin(string $kodeCustomer, ?string $pin): void
    {
        if ($pin !== null && ! preg_match('/^\d{6}$/', $pin)) {
            throw new AppException(422, 'PIN harus 6 digit angka.');
        }
        Customer::whereKey($kodeCustomer)->update(['pin_hash' => $pin === null ? null : Hash::make($pin), 'pin_gagal' => 0, 'pin_terkunci_sampai' => null]);
    }

    /**
     * Ubah saldo di bawah kunci baris. Dipanggil DI DALAM transaksi pemanggil (struk, retur, top-up).
     *
     * @param  array<string,mixed>  $attr  id_shift, id_penjualan, id_retur, nomor, keterangan, id_pengguna
     */
    public function mutasi(string $kodeCustomer, string $jenis, string $nominal, array $attr = []): MutasiSaldoPelanggan
    {
        $c = Customer::lockForUpdate()->find($kodeCustomer) ?? throw new AppException(404, 'Pemilik kartu tidak ditemukan.');
        $saldo = Money::add(Money::of($c->saldo), $nominal);
        if (Money::isNegative($saldo)) {
            throw new AppException(422, "Saldo kartu {$c->nama_customer} tidak cukup (sisa ".self::rp($c->saldo).').');
        }
        $c->forceFill(['saldo' => $saldo])->save();

        return MutasiSaldoPelanggan::create([
            'kode_customer' => $kodeCustomer, 'waktu' => now(), 'jenis' => $jenis, 'nominal' => $nominal, 'saldo_setelah' => $saldo,
        ] + $attr);
    }

    /**
     * TOP-UP TUNAI di kasir: uang diterima masuk laci shift yang sedang buka. Jurnal menyusul saat tutup shift.
     */
    public function topup(int $idShift, ?string $uid, string|int|float $nominal, int $idKasir): MutasiSaldoPelanggan
    {
        $nominal = Money::of($nominal);
        if (! Money::gtZero($nominal)) {
            throw new AppException(422, 'Nominal top-up harus lebih dari nol.');
        }
        if (! \App\Models\CompanySettings::query()->value('kode_coa_saldo_pelanggan')) {
            throw new AppException(422, 'Akun Titipan Saldo Pelanggan belum diatur di Pengaturan Perusahaan.');
        }
        $c = self::cariKartu($uid) ?? throw new AppException(404, 'Kartu ini belum terdaftar sebagai kartu saldo pelanggan.');
        self::kartuAktif($c);

        return DB::transaction(function () use ($idShift, $c, $nominal, $idKasir) {
            $shift = ShiftKasir::lockForUpdate()->find($idShift) ?? throw new AppException(404, 'Shift tidak ditemukan.');
            if ($shift->status !== 'buka') {
                throw new AppException(409, 'Shift sudah ditutup — muat ulang halaman.');
            }
            if ($shift->id_kasir !== $idKasir) {
                throw new AppException(403, 'Shift ini milik kasir lain.');
            }
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('topup-saldo-nomor')]);
            $base = 'TU-'.now()->format('ymd').'-';
            $nomor = DocNumber::nextDocNumber($base, MutasiSaldoPelanggan::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor'));

            return $this->mutasi($c->kode_customer, 'topup', $nominal, [
                'nomor' => $nomor, 'id_shift' => $shift->id_shift, 'id_pengguna' => $idKasir,
                'keterangan' => "Top-up tunai di {$shift->lokasi?->nama}",
            ]);
        });
    }

    private static function rp($v): string
    {
        return 'Rp '.number_format((float) $v, 0, ',', '.');
    }
}
