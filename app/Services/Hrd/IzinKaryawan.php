<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\Hrd\Izin;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Karyawan;
use App\Models\User;
use App\Services\Modules\NotificationService;
use App\Support\Akses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * IZIN, SAKIT, CUTI & DINAS LUAR KARYAWAN (HRD Lanjutan tahap E).
 *
 * Karyawan mengajukan untuk dirinya (akun login tertaut di data karyawan); petugas absensi boleh mencatatkan siapa pun.
 * Yang memutus: atasan, yaitu pemegang hak `hrd-setuju-izin` yang bagiannya sama atau di atas bagian karyawan itu. Petugas
 * absensi yang juga memegang hak itu boleh memutus semua bagian. Tak seorang pun memutus izinnya sendiri atau yang ia ajukan.
 */
final class IzinKaryawan
{
    public const MODUL_SETUJU = 'hrd-setuju-izin';

    public const KUNCI_CUTI = 'cuti_jatah_hari';

    public static function jatahCuti(): int
    {
        return (int) (PengaturanHrd::nilai(self::KUNCI_CUTI) ?? 12);
    }

    /** Boleh mengurus izin semua karyawan (bukan hanya miliknya). */
    public static function pengelola(User $u): bool
    {
        return Akses::bolehUntuk($u, 'hrd-absensi', 'ubah');
    }

    /** @param array{kode_karyawan:string,jenis:string,mulai:string,selesai:string,keterangan:?string} $d */
    public static function ajukan(array $d, ?UploadedFile $berkas, User $oleh): Izin
    {
        $k = Karyawan::findOrFail($d['kode_karyawan']);
        if ($k->id_pengguna !== $oleh->id_pengguna && ! self::pengelola($oleh)) {
            throw new AppException(403, 'Anda hanya bisa mengajukan izin untuk diri sendiri.');
        }
        $seharian = in_array($d['jenis'], Izin::SEHARIAN, true);
        if (! $seharian) {
            $d['selesai'] = $d['mulai'];
        }
        $path = $berkas?->store('hrd-izin', 'local');
        $izin = Absensi::gembok(function () use ($d, $k, $seharian, $path, $berkas, $oleh) {
            Absensi::pastikanTerbuka($d['mulai'], $d['selesai']);
            $bentrok = Izin::where('kode_karyawan', $k->kode)->whereIn('status', ['diajukan', 'disetujui'])
                ->whereIn('jenis', $seharian ? Izin::SEHARIAN : [$d['jenis']])
                ->whereDate('mulai', '<=', $d['selesai'])->whereDate('selesai', '>=', $d['mulai'])->first();
            if ($bentrok) {
                throw new AppException(422, "{$k->nama} sudah punya ".strtolower(Izin::JENIS[$bentrok->jenis])." pada {$bentrok->rentang()}.");
            }
            if ($seharian && Prorata::hariKerja($k, Carbon::parse($d['mulai']), Carbon::parse($d['selesai'])) === 0) {
                throw new AppException(422, 'Tanggal itu bukan hari kerja, jadi tidak perlu izin.');
            }

            return Izin::create(['kode_karyawan' => $k->kode, 'jenis' => $d['jenis'], 'mulai' => $d['mulai'], 'selesai' => $d['selesai'],
                'keterangan' => $d['keterangan'] ?? null, 'berkas' => $path, 'nama_berkas' => $berkas?->getClientOriginalName(), 'status' => 'diajukan', 'dibuat_oleh' => $oleh->id_pengguna]);
        });
        self::kabari(self::pemutus($izin)->pluck('id_pengguna')->all(), $izin, 'Izin karyawan menunggu persetujuan', "{$k->nama}: ".Izin::JENIS[$izin->jenis].", {$izin->rentang()}.");

        return $izin;
    }

    public static function putuskan(Izin $izin, bool $setuju, ?string $catatan, User $oleh): void
    {
        if (! self::bolehMemutus($izin, $oleh)) {
            throw new AppException(403, 'Izin ini harus diputus atasan lain.');
        }
        if (! $setuju && blank($catatan)) {
            throw new AppException(422, 'Tulis alasan penolakannya.');
        }
        Absensi::gembok(function () use ($izin, $setuju, $catatan, $oleh) {
            $i = Izin::findOrFail($izin->id);
            if ($i->status !== 'diajukan') {
                throw new AppException(422, 'Izin ini sudah '.strtolower(Izin::STATUS[$i->status]).'.');
            }
            if ($setuju) {
                Absensi::pastikanTerbuka($i->mulai->toDateString(), $i->selesai->toDateString());
            }
            $i->update(['status' => $setuju ? 'disetujui' : 'ditolak', 'catatan_putusan' => $catatan, 'diputus_oleh' => $oleh->id_pengguna, 'diputus_pada' => now()]);
        });
        $izin->refresh();
        self::kabari(array_filter([$izin->dibuat_oleh, $izin->karyawan->id_pengguna]), $izin, 'Izin '.strtolower(Izin::STATUS[$izin->status]),
            Izin::JENIS[$izin->jenis]." {$izin->rentang()}".($catatan ? ": {$catatan}" : '.'));
    }

    /** Pengajuan yang masih menunggu ditarik pengajunya; yang sudah disetujui dibatalkan petugas absensi dengan alasan. */
    public static function batalkan(Izin $izin, ?string $alasan, User $oleh): void
    {
        $pemilik = in_array($oleh->id_pengguna, [$izin->dibuat_oleh, $izin->karyawan->id_pengguna], true);
        if (! self::pengelola($oleh) && ! ($pemilik && $izin->status === 'diajukan')) {
            throw new AppException(403, 'Izin yang sudah diputus hanya bisa dibatalkan petugas absensi.');
        }
        Absensi::gembok(function () use ($izin, $alasan, $oleh) {
            $i = Izin::findOrFail($izin->id);
            if (! in_array($i->status, ['diajukan', 'disetujui'], true)) {
                throw new AppException(422, 'Izin ini sudah '.strtolower(Izin::STATUS[$i->status]).'.');
            }
            if ($i->status === 'disetujui') {
                if (blank($alasan)) {
                    throw new AppException(422, 'Tulis alasan membatalkan izin yang sudah disetujui.');
                }
                Absensi::pastikanTerbuka($i->mulai->toDateString(), $i->selesai->toDateString());
            }
            $i->update(['status' => 'batal', 'catatan_putusan' => $alasan ?: $i->catatan_putusan, 'diputus_oleh' => $oleh->id_pengguna, 'diputus_pada' => now()]);
        });
    }

    // ── Wewenang ──────────────────────────────────────────────────────

    public static function bolehMemutus(Izin $i, User $u): bool
    {
        return Akses::bolehUntuk($u, self::MODUL_SETUJU, 'ubah') && $i->dibuat_oleh !== $u->id_pengguna
            && self::cakupan($u)->whereKey($i->id)->exists();
    }

    /** Izin yang boleh DILIHAT atasan ini di layar persetujuan: karyawan di bagiannya & bawahannya, kecuali dirinya. */
    public static function cakupan(User $u): Builder
    {
        return Izin::query()->whereHas('karyawan', function ($q) use ($u) {
            $q->where(fn ($w) => $w->whereNull('id_pengguna')->orWhere('id_pengguna', '!=', $u->id_pengguna));
            if (! self::pengelola($u)) {
                $q->whereIn('kode_bagian', self::subBagian($u->kode_bagian));
            }
        });
    }

    public static function menunggu(User $u): Builder
    {
        return self::cakupan($u)->where('status', 'diajukan')->where(fn ($q) => $q->whereNull('dibuat_oleh')->orWhere('dibuat_oleh', '!=', $u->id_pengguna));
    }

    /** Pengguna yang bisa memutus izin ini, untuk dikabari. */
    public static function pemutus(Izin $i)
    {
        return User::where('status', 'aktif')->whereIn('id_pengguna', DB::table('hak_akses_modul')->where('kode_modul', self::MODUL_SETUJU)->where('ubah', true)->select('id_pengguna'))
            ->get()->filter(fn ($u) => self::bolehMemutus($i, $u))->values();
    }

    /** @return list<string> bagian itu beserta seluruh bagian di bawahnya */
    private static function subBagian(?string $kode): array
    {
        if (! $kode) {
            return [];
        }
        $anak = Bagian::whereNotNull('kode_induk')->get(['kode_bagian', 'kode_induk'])->groupBy('kode_induk');
        $hasil = [];
        $antre = [$kode];
        while ($antre) {
            $b = array_pop($antre);
            if (! in_array($b, $hasil, true)) {
                $hasil[] = $b;
                array_push($antre, ...($anak[$b] ?? collect())->pluck('kode_bagian')->all());
            }
        }

        return $hasil;
    }

    // ── Cuti ──────────────────────────────────────────────────────────

    /** Hari kerja cuti yang sudah disetujui dalam satu tahun. */
    public static function cutiTerpakai(Karyawan $k, int $tahun): int
    {
        $n = 0;
        foreach (Izin::where('kode_karyawan', $k->kode)->where('jenis', 'cuti')->where('status', 'disetujui')
            ->whereDate('mulai', '<=', "{$tahun}-12-31")->whereDate('selesai', '>=', "{$tahun}-01-01")->get() as $i) {
            $n += Prorata::hariKerja($k, $i->mulai->copy()->max(Carbon::parse("{$tahun}-01-01")), $i->selesai->copy()->min(Carbon::parse("{$tahun}-12-31")));
        }

        return $n;
    }

    /** @param list<int> $penerima */
    private static function kabari(array $penerima, Izin $i, string $judul, string $pesan): void
    {
        app(NotificationService::class)->kirim(array_map(fn ($id) => ['id_pengguna' => $id, 'judul' => $judul, 'pesan' => $pesan,
            'jenis' => 'izin_karyawan', 'ref_jenis' => 'IzinKaryawan', 'ref_id' => (string) $i->id], array_values(array_unique($penerima))));
    }
}
