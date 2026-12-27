<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PenundaanPotongan;
use App\Models\Karyawan;
use App\Models\User;
use App\Services\Modules\NotificationService;
use App\Support\Akses;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PENUNDAAN POTONG GAJI: karyawan mengajukan satu potongannya tidak dipotong pada satu bulan gaji, HRD memutus.
 * Yang disetujui memundurkan pelunasannya satu bulan; potongan bulan berikutnya tetap sebesar biasanya.
 *
 * Tak seorang pun memutus penundaan miliknya sendiri atau yang ia ajukan. Bulan yang paket gajinya sudah diajukan ke
 * keuangan tak bisa ditunda lagi, dan paket tak bisa diajukan selama masih ada penundaan yang belum diputus.
 */
final class TundaPotongan
{
    public const MODUL = 'hrd-penundaan';

    /** HRD: melihat & memutus penundaan semua karyawan. */
    public static function pengelola(User $u): bool
    {
        return Akses::bolehUntuk($u, self::MODUL, 'ubah');
    }

    /** @return list<string> kunci potongan yang disetujui ditunda pada bulan itu */
    public static function disetujui(string $kodeKaryawan, string $periode): array
    {
        return PenundaanPotongan::where('kode_karyawan', $kodeKaryawan)->whereDate('periode', $periode)->where('status', 'disetujui')->pluck('kunci')->all();
    }

    public static function ajukan(string $kunci, string $bulan, string $alasan, User $oleh): PenundaanPotongan
    {
        $milik = self::pengelola($oleh) ? null : Karyawan::where('id_pengguna', $oleh->id_pengguna)->where('status', 'aktif')->pluck('kode')->all();
        $s = collect(PotonganTerhubung::sumber($milik))->first(fn ($s) => $s['kunci'] === $kunci && $s['sisa'] > 0);
        if (! $s) {
            throw new AppException(422, 'Potongan itu tidak ditemukan atau sudah lunas.');
        }
        $periode = Carbon::parse($bulan.'-01');
        if ($periode->lt($s['mulai'])) {
            throw new AppException(422, "{$s['nama']} baru mulai dipotong pada gaji ".PaketGaji::namaBulan($s['mulai']).', jadi belum perlu ditunda.');
        }
        if ($periode->lt(now()->startOfMonth()->subMonth()) || $periode->gt(now()->startOfMonth()->addYear())) {
            throw new AppException(422, 'Pilih bulan gaji antara bulan lalu dan setahun ke depan.');
        }

        $p = self::gembok(function () use ($s, $periode, $alasan, $oleh) {
            self::pastikanBelumDiajukan($periode);
            if (PenundaanPotongan::where('kunci', $s['kunci'])->whereDate('periode', $periode)->whereIn('status', ['diajukan', 'disetujui'])->exists()) {
                throw new AppException(422, "Penundaan {$s['nama']} untuk gaji ".PaketGaji::namaBulan($periode).' sudah pernah diajukan.');
            }

            return PenundaanPotongan::create(['kode_karyawan' => $s['kode_karyawan'], 'kunci' => $s['kunci'], 'nama' => mb_substr($s['nama'], 0, 255),
                'periode' => $periode->toDateString(), 'alasan' => $alasan, 'status' => 'diajukan', 'dibuat_oleh' => $oleh->id_pengguna]);
        });
        $hrd = User::where('status', 'aktif')->whereIn('id_pengguna', DB::table('hak_akses_modul')->where('kode_modul', self::MODUL)->where('ubah', true)->select('id_pengguna'))
            ->get()->filter(fn ($u) => self::bolehMemutus($p, $u));
        self::kabari($hrd->pluck('id_pengguna')->all(), $p, 'Penundaan potong gaji menunggu keputusan', "{$p->karyawan->nama}: {$p->nama}, gaji {$p->namaBulan()}.");

        return $p;
    }

    public static function bolehMemutus(PenundaanPotongan $p, User $u): bool
    {
        return self::pengelola($u) && $p->dibuat_oleh !== $u->id_pengguna && $p->karyawan?->id_pengguna !== $u->id_pengguna;
    }

    /** Yang menunggu keputusan pengguna ini. */
    public static function menunggu(User $u): int
    {
        return self::pengelola($u) ? PenundaanPotongan::with('karyawan')->where('status', 'diajukan')->get()->filter(fn ($p) => self::bolehMemutus($p, $u))->count() : 0;
    }

    public static function putuskan(PenundaanPotongan $p, bool $setuju, ?string $catatan, User $oleh): void
    {
        if (! self::bolehMemutus($p, $oleh)) {
            throw new AppException(403, 'Penundaan ini harus diputus petugas HRD lain.');
        }
        if (! $setuju && blank($catatan)) {
            throw new AppException(422, 'Tulis alasan penolakannya.');
        }
        self::ubah($p, ['diajukan'], $setuju, ['status' => $setuju ? 'disetujui' : 'ditolak', 'catatan_putusan' => $catatan], $oleh);
        self::kabari(array_filter([$p->dibuat_oleh, $p->karyawan?->id_pengguna]), $p, 'Penundaan potong gaji '.strtolower(PenundaanPotongan::STATUS[$p->status]),
            "{$p->nama}, gaji {$p->namaBulan()}".($catatan ? ": {$catatan}" : '.'));
    }

    /** Yang masih menunggu ditarik pengajunya; yang sudah disetujui dibatalkan HRD selama paket gajinya belum diajukan. */
    public static function batalkan(PenundaanPotongan $p, User $oleh): void
    {
        $pemilik = in_array($oleh->id_pengguna, [$p->dibuat_oleh, $p->karyawan?->id_pengguna], true);
        if (! self::pengelola($oleh) && ! ($pemilik && $p->status === 'diajukan')) {
            throw new AppException(403, 'Penundaan yang sudah diputus hanya bisa dibatalkan HRD.');
        }
        self::ubah($p, ['diajukan', 'disetujui'], $p->status === 'disetujui', ['status' => 'batal'], $oleh);
    }

    /** @param list<string> $dari */
    private static function ubah(PenundaanPotongan $p, array $dari, bool $mengubahSlip, array $nilai, User $oleh): void
    {
        self::gembok(function () use ($p, $dari, $mengubahSlip, $nilai, $oleh) {
            $p->refresh();
            if (! in_array($p->status, $dari, true)) {
                throw new AppException(422, 'Penundaan ini sudah '.strtolower(PenundaanPotongan::STATUS[$p->status]).'.');
            }
            if ($mengubahSlip) {
                self::pastikanBelumDiajukan($p->periode);
            }
            $p->update($nilai + ['diputus_oleh' => $oleh->id_pengguna, 'diputus_pada' => now()]);
        });
    }

    /** Dipanggil saat paket gaji diajukan, di dalam transaksinya. */
    public static function pastikanSudahDiputus(PaketGaji $paket): void
    {
        self::kunciTabel();
        $n = PenundaanPotongan::whereDate('periode', $paket->periode)->where('status', 'diajukan')
            ->whereIn('kode_karyawan', $paket->slip()->select('kode_karyawan'))->count();
        if ($n) {
            throw new AppException(422, "Ada {$n} pengajuan penundaan potong gaji yang belum diputus. Putuskan dulu di HRD › Karyawan › Penundaan Potong Gaji.");
        }
    }

    private static function pastikanBelumDiajukan($periode): void
    {
        if (PaketGaji::whereDate('periode', $periode)->where('status', '!=', 'draf')->exists()) {
            throw new AppException(422, 'Paket gaji '.PaketGaji::namaBulan($periode).' sudah diajukan ke keuangan, jadi potongannya tidak bisa diubah lagi. Pilih bulan berikutnya.');
        }
    }

    private static function gembok(callable $f): mixed
    {
        return DB::transaction(function () use ($f) {
            self::kunciTabel();

            return $f();
        });
    }

    private static function kunciTabel(): void
    {
        DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('hrd-penundaan-potongan')]);
    }

    /** @param list<int> $penerima */
    private static function kabari(array $penerima, PenundaanPotongan $p, string $judul, string $pesan): void
    {
        app(NotificationService::class)->kirim(array_map(fn ($id) => ['id_pengguna' => $id, 'judul' => $judul, 'pesan' => $pesan,
            'jenis' => 'penundaan_potongan', 'ref_jenis' => 'PenundaanPotongan', 'ref_id' => (string) $p->id], array_values(array_unique($penerima))));
    }
}
