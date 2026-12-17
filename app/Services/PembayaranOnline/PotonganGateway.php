<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Models\CompanySettings;
use App\Models\TransaksiGateway;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * POTONGAN AKTUAL PENYEDIA PEMBAYARAN (keputusan user 17 Des 2026) — berapa yang benar-benar dipotong penyedia
 * (DOKU; kelak VA host-to-host BSI) per transaksi, terpisah dari biaya yang dipungut dari wali (TarifVa).
 *
 * Pencarian: baris KANAL + BANK yang sudah berlaku → baris kanal untuk SEMUA bank → tidak ada (null = potongan
 * dianggap sama dengan biaya, perilaku lama). Selisih biaya − potongan dibukukan ke akun pendapatan selisih
 * (Pengaturan Perusahaan); tanpa akun itu potongan aktual tidak dipakai, supaya jurnal tak pernah timpang.
 */
final class PotonganGateway
{
    public const KANAL = ['doku' => 'DOKU'];

    /** Potongan aktual yang berlaku; null = belum diatur (ikut biaya yang dipungut). */
    public static function berlaku(string $kanal, ?string $bank, ?Carbon $pada = null): ?string
    {
        $dasar = DB::table('potongan_gateway')->where('kanal', $kanal)->where('berlaku_mulai', '<=', $pada ?? now())
            ->orderByDesc('berlaku_mulai')->orderByDesc('id');
        $nilai = $bank !== null && $bank !== ''
            ? (clone $dasar)->where('bank', $bank)->value('potongan')
            : null;
        $nilai ??= (clone $dasar)->whereNull('bank')->value('potongan');

        return $nilai === null ? null : Money::of($nilai);
    }

    /** Akun pendapatan selisih biaya layanan (Pengaturan Perusahaan); null = belum dipilih. */
    public static function akunSelisih(): ?string
    {
        return CompanySettings::whereKey(1)->value('kode_coa_selisih_biaya_va') ?: null;
    }

    /**
     * Potongan yang DIPAKAI untuk pembukuan: hanya bila potongan aktual diatur DAN akun selisihnya ada
     * (atau tak ada selisih). Selain itu = biaya yang dipungut (perilaku lama, tanpa baris selisih).
     *
     * @return array{potongan:string, akun_selisih:?string}
     */
    public static function untukPembukuan(string $kanal, ?string $bank, string $biaya): array
    {
        $potongan = self::berlaku($kanal, $bank);
        if ($potongan === null || Money::isZero(Money::sub($biaya, $potongan))) {
            return ['potongan' => Money::of($biaya), 'akun_selisih' => null];
        }
        $akun = self::akunSelisih();
        if ($akun === null) {
            \Illuminate\Support\Facades\Log::warning('Potongan aktual gateway diabaikan: akun pendapatan selisih belum dipilih', compact('kanal', 'bank'));

            return ['potongan' => Money::of($biaya), 'akun_selisih' => null];
        }

        return ['potongan' => $potongan, 'akun_selisih' => $akun];
    }

    /** Tarif yang sedang berlaku per bank (null = semua bank) + yang terjadwal, untuk layar. */
    public static function daftar(string $kanal = 'doku'): Collection
    {
        return DB::table('potongan_gateway')->leftJoin('users', 'users.id_pengguna', '=', 'potongan_gateway.dicatat_oleh')
            ->where('kanal', $kanal)->orderByDesc('berlaku_mulai')->orderByDesc('potongan_gateway.id')->limit(30)
            ->get(['potongan_gateway.*', 'users.nama as nama_pencatat']);
    }

    public static function simpan(string $kanal, ?string $bank, string|int|float $potongan, string $berlakuMulai, ?string $catatan, int $idPengguna): void
    {
        if (! isset(self::KANAL[$kanal])) {
            throw new AppException(422, 'Kanal pembayaran tidak dikenal.');
        }
        $bank = trim((string) $bank) ?: null;
        if ($bank !== null && ! isset(TransaksiGateway::LABEL_BANK[$bank])) {
            throw new AppException(422, 'Bank tidak dikenal.');
        }
        if (self::akunSelisih() === null) {
            throw new AppException(422, 'Pilih dulu Akun Pendapatan Selisih Biaya Layanan di Pengaturan Perusahaan, lalu simpan.');
        }
        $potongan = Money::of($potongan);
        if (Money::isNegative($potongan) || Money::gt($potongan, '100000')) {
            throw new AppException(422, 'Potongan harus antara Rp 0 dan Rp 100.000.');
        }
        $tanggal = Carbon::parse($berlakuMulai)->startOfDay();
        if ($tanggal->lt(today())) {
            throw new AppException(422, 'Tanggal mulai berlaku tidak boleh lampau.');
        }
        $mulai = $tanggal->isToday() ? now() : $tanggal;

        $id = DB::table('potongan_gateway')->insertGetId([
            'kanal' => $kanal, 'bank' => $bank, 'potongan' => $potongan, 'berlaku_mulai' => $mulai,
            'catatan' => trim((string) $catatan) ?: null, 'dicatat_oleh' => $idPengguna, 'created_at' => now(),
        ]);
        Jejak::catat('ubah_potongan_gateway', ['modul' => 'company-settings', 'ref_jenis' => 'PotonganGateway', 'ref_id' => $id,
            'id_pengguna' => $idPengguna, 'detail' => ['kanal' => $kanal, 'bank' => $bank, 'potongan' => $potongan, 'berlaku_mulai' => $mulai->toDateTimeString()]]);
    }

    /** Yang belum berlaku boleh dibatalkan; yang sudah berlaku menjadi riwayat. */
    public static function batalkan(int $id, int $idPengguna): void
    {
        if (! DB::table('potongan_gateway')->where('id', $id)->where('berlaku_mulai', '>', now())->delete()) {
            throw new AppException(422, 'Hanya potongan yang belum berlaku yang bisa dibatalkan.');
        }
        Jejak::catat('batal_potongan_gateway', ['modul' => 'company-settings', 'ref_jenis' => 'PotonganGateway', 'ref_id' => $id, 'id_pengguna' => $idPengguna]);
    }
}
