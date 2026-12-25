<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * TARIF POTONGAN DOKU PER TRANSAKSI VA (21 Des 2026) — fee yang dipotong DOKU seketika saat VA lunas (sama untuk
 * semua bank). Dipakai JurnalGateway supaya Rekening DOKU di ERP = saldo DOKU. Belum diisi = null → cara lama
 * (fee dibukukan saat settlement). Tarif salah/terlambat diperbarui? Impor settlement mengoreksi selisihnya.
 */
final class TarifPotonganDoku
{
    public static function berlaku(?Carbon $pada = null): ?string
    {
        $p = DB::table('tarif_potongan_doku')->where('berlaku_mulai', '<=', $pada ?? now())
            ->orderByDesc('berlaku_mulai')->orderByDesc('id')->value('potongan');

        return $p === null ? null : Money::of($p);
    }

    public static function terjadwal(): Collection
    {
        return DB::table('tarif_potongan_doku')->where('berlaku_mulai', '>', now())->orderBy('berlaku_mulai')->get();
    }

    public static function riwayat(int $batas = 20): Collection
    {
        return DB::table('tarif_potongan_doku')->leftJoin('users', 'users.id_pengguna', '=', 'tarif_potongan_doku.dicatat_oleh')
            ->orderByDesc('berlaku_mulai')->orderByDesc('tarif_potongan_doku.id')->limit($batas)
            ->get(['tarif_potongan_doku.*', 'users.nama as nama_pencatat']);
    }

    /** Hari ini = seketika; tanggal mendatang = mulai 00:00. Lampau ditolak — jurnal yang sudah terbit dikoreksi oleh settlement. */
    public static function simpan(string|int|float $potongan, string $berlakuMulai, ?string $catatan, int $idPengguna): void
    {
        $potongan = Money::of($potongan);
        if (Money::isNegative($potongan) || Money::gt($potongan, '100000')) {
            throw new AppException(422, 'Potongan DOKU harus antara Rp 0 dan Rp 100.000.');
        }
        $tanggal = Carbon::parse($berlakuMulai)->startOfDay();
        if ($tanggal->lt(today())) {
            throw new AppException(422, 'Tanggal mulai berlaku tidak boleh lampau.');
        }
        $mulai = $tanggal->isToday() ? now() : $tanggal;
        $id = DB::table('tarif_potongan_doku')->insertGetId([
            'potongan' => $potongan, 'berlaku_mulai' => $mulai, 'catatan' => trim((string) $catatan) ?: null,
            'dicatat_oleh' => $idPengguna, 'created_at' => now(),
        ]);
        Jejak::catat('ubah_tarif_potongan_doku', ['modul' => 'pg-doku', 'ref_jenis' => 'TarifPotonganDoku', 'ref_id' => $id,
            'id_pengguna' => $idPengguna, 'detail' => ['potongan' => $potongan, 'berlaku_mulai' => $mulai->toDateTimeString()]]);
    }

    public static function batalkan(int $id, int $idPengguna): void
    {
        if (! DB::table('tarif_potongan_doku')->where('id', $id)->where('berlaku_mulai', '>', now())->delete()) {
            throw new AppException(422, 'Hanya tarif yang belum berlaku yang bisa dibatalkan.');
        }
        Jejak::catat('batal_tarif_potongan_doku', ['modul' => 'pg-doku', 'ref_jenis' => 'TarifPotonganDoku', 'ref_id' => $id, 'id_pengguna' => $idPengguna]);
    }
}
