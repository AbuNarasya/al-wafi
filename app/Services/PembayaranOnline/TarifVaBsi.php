<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * TARIF VA BSI (30 Des 2026) — setara TarifVa & TarifPotonganDoku milik DOKU, terpisah karena besarannya berbeda.
 *
 *  • BIAYA    = biaya layanan yang dipungut dari wali; VA yang sudah terbit menyimpan biayanya sendiri.
 *  • POTONGAN = yang dipotong Maja per transaksi. Hanya PEMBANDING saat pencairan: yang dijurnal selalu potongan
 *    nyata menurut uang yang masuk ke bank.
 */
final class TarifVaBsi
{
    public const BIAYA = 'biaya';

    public const POTONGAN = 'potongan';

    public const LABEL = [self::BIAYA => 'Biaya VA BSI', self::POTONGAN => 'Potongan Maja'];

    /** null = belum pernah diisi. */
    public static function berlaku(string $jenis, ?Carbon $pada = null): ?string
    {
        $n = DB::table('tarif_va_bsi')->where('jenis', $jenis)->where('berlaku_mulai', '<=', $pada ?? now())
            ->orderByDesc('berlaku_mulai')->orderByDesc('id')->value('nominal');

        return $n === null ? null : Money::of($n);
    }

    public static function terjadwal(string $jenis): Collection
    {
        return DB::table('tarif_va_bsi')->where('jenis', $jenis)->where('berlaku_mulai', '>', now())->orderBy('berlaku_mulai')->get();
    }

    public static function riwayat(string $jenis, int $batas = 20): Collection
    {
        return DB::table('tarif_va_bsi')->leftJoin('users', 'users.id_pengguna', '=', 'tarif_va_bsi.dicatat_oleh')
            ->where('jenis', $jenis)->orderByDesc('berlaku_mulai')->orderByDesc('tarif_va_bsi.id')->limit($batas)
            ->get(['tarif_va_bsi.*', 'users.nama as nama_pencatat']);
    }

    /** Hari ini = seketika; tanggal mendatang = mulai 00:00. Tanggal lampau ditolak. */
    public static function simpan(string $jenis, string|int|float $nominal, string $berlakuMulai, ?string $catatan, int $idPengguna): void
    {
        $nominal = Money::of($nominal);
        if (! isset(self::LABEL[$jenis]) || Money::isNegative($nominal) || Money::gt($nominal, '100000')) {
            throw new AppException(422, 'Tarif harus antara Rp 0 dan Rp 100.000.');
        }
        $tanggal = Carbon::parse($berlakuMulai)->startOfDay();
        if ($tanggal->lt(today())) {
            throw new AppException(422, 'Tanggal mulai berlaku tidak boleh lampau.');
        }
        $mulai = $tanggal->isToday() ? now() : $tanggal;
        $id = DB::table('tarif_va_bsi')->insertGetId([
            'jenis' => $jenis, 'nominal' => $nominal, 'berlaku_mulai' => $mulai, 'catatan' => trim((string) $catatan) ?: null,
            'dicatat_oleh' => $idPengguna, 'created_at' => now(),
        ]);
        Jejak::catat('ubah_tarif_va_bsi', ['modul' => 'pg-bsi', 'ref_jenis' => 'TarifVaBsi', 'ref_id' => $id, 'id_pengguna' => $idPengguna,
            'detail' => ['jenis' => $jenis, 'nominal' => $nominal, 'berlaku_mulai' => $mulai->toDateTimeString()]]);
    }

    public static function batalkan(int $id, int $idPengguna): void
    {
        if (! DB::table('tarif_va_bsi')->where('id', $id)->where('berlaku_mulai', '>', now())->delete()) {
            throw new AppException(422, 'Hanya tarif yang belum berlaku yang bisa dibatalkan.');
        }
        Jejak::catat('batal_tarif_va_bsi', ['modul' => 'pg-bsi', 'ref_jenis' => 'TarifVaBsi', 'ref_id' => $id, 'id_pengguna' => $idPengguna]);
    }
}
