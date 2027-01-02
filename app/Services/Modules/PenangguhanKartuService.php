<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\PenangguhanKartu;
use App\Models\Santri;
use App\Support\Audit\Jejak;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PENANGGUHAN KARTU SANTRI (9 Des 2026) — hukuman spam tap di mesin absensi ISE.
 *
 * Aturan user:
 *  1. Bawaan, kartu yang ditangguhkan HANYA ditolak untuk jajan (Wafi Mart, kantin, tarik tunai);
 *     absen, laundry, klinik, perizinan tetap jalan. Pemakaian yang ditolak diatur lewat CHECKLIST.
 *  2. Lama penangguhan bisa diubah-ubah (4 jam, 24 jam, …); lama bawaan dipakai untuk laporan ISE.
 *  3. Deteksi spam (5 tap berjeda ≤ 2 detik) dijalankan ISE, lalu ISE melapor ke ERP.
 *
 * Hukuman melekat pada SANTRI (ganti kartu tak menghapusnya); nomor kartu tak pernah diubah;
 * pulih otomatis karena keberlakuan cukup dibandingkan dengan jam sekarang.
 */
class PenangguhanKartuService
{
    /** Kode pemakaian kartu → label (urutan = urutan checklist). */
    public const PEMAKAIAN = [
        'mart' => 'Belanja di kasir Wafi Mart',
        'kantin' => 'Jajan di kantin / toko mitra',
        'relax' => 'Layanan Relax (kursi pijat)',
        'tarik_tunai' => 'Penarikan tunai kegiatan',
        'laundry' => 'Laundry (terima & serah cucian)',
        'klinik' => 'Klinik',
        'perizinan' => 'Perizinan (keluar / kembali)',
        'absensi' => 'Absensi di ISE',
    ];

    /** Pemakaian yang baru berlaku bila sistem lain membacanya (ISE lewat API). */
    public const PEMAKAIAN_LUAR = ['absensi'];

    public const BLOKIR_BAWAAN = ['mart', 'kantin', 'relax', 'tarik_tunai'];

    public const DURASI_BAWAAN_JAM = 24;

    /** Batas atas lama penangguhan — jaga-jaga salah ketik (mis. 2400 jam). */
    public const MAKS_JAM = 24 * 90;

    /** Pilihan cepat di layar staf (jam). */
    public const PILIHAN_JAM = [4 => '4 jam', 24 => '24 jam', 72 => '3 hari', 168 => '7 hari'];

    /** Aturan deteksi spam yang dijalankan ISE — hanya keterangan di layar (diubah di ISE). */
    public const ATURAN_SPAM_ISE = '5 kali tap berturut-turut dengan jeda masing-masing paling lama 2 detik (kartu atau face recognition)';

    // ---- Pengaturan ----

    /** @return array{blokir: list<string>, durasi_bawaan_jam: int, diubah_oleh: ?int, updated_at: mixed} */
    public static function pengaturan(): array
    {
        $b = DB::table('pengaturan_penangguhan_kartu')->where('id', 1)->first();
        $blokir = $b ? json_decode((string) $b->blokir, true) : null;

        return [
            'blokir' => is_array($blokir) ? array_values(array_intersect(array_keys(self::PEMAKAIAN), $blokir)) : self::BLOKIR_BAWAAN,
            'durasi_bawaan_jam' => (int) ($b->durasi_bawaan_jam ?? self::DURASI_BAWAAN_JAM) ?: self::DURASI_BAWAAN_JAM,
            'diubah_oleh' => $b->diubah_oleh ?? null,
            'updated_at' => $b->updated_at ?? null,
        ];
    }

    /** @param list<string> $blokir */
    public function simpanPengaturan(array $blokir, int $durasiJam, ?int $idPengguna): void
    {
        $blokir = array_values(array_intersect(array_keys(self::PEMAKAIAN), $blokir));
        if ($durasiJam < 1 || $durasiJam > self::MAKS_JAM) {
            throw new AppException(422, 'Lama bawaan harus 1 sampai '.self::MAKS_JAM.' jam.');
        }
        $lama = self::pengaturan();
        $data = ['blokir' => json_encode($blokir), 'durasi_bawaan_jam' => $durasiJam, 'diubah_oleh' => $idPengguna, 'updated_at' => now()];
        DB::table('pengaturan_penangguhan_kartu')->where('id', 1)->exists()
            ? DB::table('pengaturan_penangguhan_kartu')->where('id', 1)->update($data)
            : DB::table('pengaturan_penangguhan_kartu')->insert($data + ['id' => 1, 'created_at' => now()]);
        Jejak::catat('ubah_pengaturan_penangguhan_kartu', ['modul' => 'kartu-santri', 'id_pengguna' => $idPengguna,
            'detail' => 'Pengaturan penangguhan kartu diubah',
            'perubahan' => ['blokir' => ['dari' => $lama['blokir'], 'ke' => $blokir],
                'durasi_bawaan_jam' => ['dari' => $lama['durasi_bawaan_jam'], 'ke' => $durasiJam]]]);
    }

    /** Label untuk di tengah kalimat: huruf pertama kecil saja ("belanja di kasir Wafi Mart"). */
    public static function labelKecil(string $pemakaian): string
    {
        return \Illuminate\Support\Str::lcfirst(self::PEMAKAIAN[$pemakaian] ?? $pemakaian);
    }

    public static function diblokir(string $pemakaian): bool
    {
        return in_array($pemakaian, self::pengaturan()['blokir'], true);
    }

    // ---- Pemeriksaan di titik pemakaian ----

    public static function berlaku(int $idSantri): ?PenangguhanKartu
    {
        return PenangguhanKartu::where('id_santri', $idSantri)->berlaku()->orderByDesc('sampai')->first();
    }

    /** "Senin 15 Des 14.00" */
    public static function waktu(CarbonInterface $t): string
    {
        return $t->copy()->locale('id')->translatedFormat('l j M Y H.i');
    }

    /**
     * Tolak pemakaian kartu bila santri sedang ditangguhkan DAN pemakaian ini dicentang.
     * Pemakaian yang tak dicentang lolos (pakai peringatan() untuk keterangan di layar).
     */
    public static function pastikanBoleh(int $idSantri, string $pemakaian): void
    {
        if (! self::diblokir($pemakaian) || ! ($p = self::berlaku($idSantri))) {
            return;
        }
        $nama = $p->santri?->nama ?? 'Santri ini';

        // 403 (bukan 423 = PIN terkunci) — sama dengan "belanja kantin dimatikan wali", diteruskan penghubung apa adanya.
        throw new AppException(403, "Kartu {$nama} sedang DITANGGUHKAN sampai ".self::waktu($p->sampai)
            ." ({$p->alasan}) — tidak bisa dipakai untuk ".self::labelKecil($pemakaian).'.');
    }

    /** Keterangan untuk petugas bila santri ditangguhkan tetapi pemakaian ini tetap boleh. */
    public static function peringatan(int $idSantri, string $pemakaian): ?string
    {
        if (self::diblokir($pemakaian) || ! ($p = self::berlaku($idSantri))) {
            return null;
        }

        return 'Kartu santri ini sedang ditangguhkan sampai '.self::waktu($p->sampai)." ({$p->alasan}) — untuk "
            .self::labelKecil($pemakaian).' tetap boleh dilayani.';
    }

    // ---- Tindakan ----

    /**
     * Tangguhkan kartu santri. Staf: $jam ATAU $sampai wajib; bila santri masih ditangguhkan → ditolak (ubah lamanya).
     * ISE: lama bawaan; bila masih ditangguhkan → penangguhan yang ada dikembalikan, TIDAK diperpanjang.
     *
     * @return array{0: PenangguhanKartu, 1: bool} [penangguhan, baru dibuat?]
     */
    public function tangguhkan(Santri $santri, string $alasan, string $sumber, ?int $idPengguna = null,
        ?int $jam = null, ?CarbonInterface $sampai = null, ?string $refIse = null): array
    {
        $alasan = mb_substr(trim($alasan), 0, 500);
        if ($alasan === '') {
            throw new AppException(422, 'Alasan penangguhan wajib diisi.');
        }
        $mulai = now();
        $sampai = $this->hitungSampai($mulai, $jam ?? ($sumber === 'ise' ? self::pengaturan()['durasi_bawaan_jam'] : null), $sampai);

        return DB::transaction(function () use ($santri, $alasan, $sumber, $idPengguna, $mulai, $sampai, $refIse) {
            // Kunci baris santri supaya dua laporan serentak tak membuat dua penangguhan.
            Santri::whereKey($santri->id)->lockForUpdate()->first();
            if ($refIse !== null && ($ada = PenangguhanKartu::where('ref_ise', $refIse)->first())) {
                if ($ada->id_santri !== $santri->id) {
                    throw new AppException(409, "Nomor kejadian {$refIse} sudah dipakai untuk santri lain.");
                }

                return [$ada, false];
            }
            if ($ada = self::berlaku($santri->id)) {
                if ($sumber === 'ise') {
                    return [$ada, false];
                }
                throw new AppException(422, "{$santri->nama} masih ditangguhkan sampai ".self::waktu($ada->sampai).' — ubah lamanya bila perlu.');
            }
            $p = PenangguhanKartu::create([
                'id_santri' => $santri->id, 'mulai' => $mulai, 'sampai' => $sampai, 'alasan' => $alasan,
                'sumber' => $sumber, 'ref_ise' => $refIse, 'dicatat_oleh' => $idPengguna,
            ]);
            Jejak::catat('tangguhkan_kartu', ['modul' => 'kartu-santri', 'ref_jenis' => 'PenangguhanKartu', 'ref_id' => $p->id,
                'id_pengguna' => $idPengguna,
                'detail' => ['santri' => $santri->nama, 'id_santri' => $santri->id, 'sampai' => $sampai->toIso8601String(),
                    'alasan' => $alasan, 'sumber' => $sumber, 'ref_ise' => $refIse]]);

            return [$p, true];
        });
    }

    /** Ubah lama penangguhan yang sedang berlaku (diperpanjang / diperpendek). */
    public function ubahSampai(PenangguhanKartu $p, ?int $jam, ?CarbonInterface $sampai, string $alasan, ?int $idPengguna): PenangguhanKartu
    {
        if (! $p->sedangBerlaku()) {
            throw new AppException(422, 'Penangguhan ini sudah tidak berlaku — buat penangguhan baru bila perlu.');
        }
        $alasan = mb_substr(trim($alasan), 0, 500);
        if ($alasan === '') {
            throw new AppException(422, 'Alasan perubahan wajib diisi.');
        }
        // "jam" dihitung dari MULAI penangguhan (lama total), bukan dari sekarang.
        $baru = $this->hitungSampai($p->mulai, $jam, $sampai);
        if ($baru->lte(now())) {
            throw new AppException(422, 'Waktu berakhir yang baru sudah lewat — pakai "Cabut" untuk mengakhiri sekarang.');
        }
        $lama = $p->sampai;
        $p->update(['sampai' => $baru]);
        Jejak::catat('ubah_penangguhan_kartu', ['modul' => 'kartu-santri', 'ref_jenis' => 'PenangguhanKartu', 'ref_id' => $p->id,
            'id_pengguna' => $idPengguna, 'detail' => ['santri' => $p->santri?->nama, 'alasan' => $alasan],
            'perubahan' => ['sampai' => ['dari' => $lama->toIso8601String(), 'ke' => $baru->toIso8601String()]]]);
        \App\Services\Ise\KirimKartuIse::lepasTunda($p->id_santri);

        return $p;
    }

    public function cabut(PenangguhanKartu $p, string $alasan, ?int $idPengguna): PenangguhanKartu
    {
        if (! $p->sedangBerlaku()) {
            throw new AppException(422, 'Penangguhan ini sudah tidak berlaku.');
        }
        $alasan = mb_substr(trim($alasan), 0, 500);
        if ($alasan === '') {
            throw new AppException(422, 'Alasan pencabutan wajib diisi.');
        }
        $p->update(['dicabut_pada' => now(), 'dicabut_oleh' => $idPengguna, 'alasan_cabut' => $alasan]);
        \App\Services\Ise\KirimKartuIse::lepasTunda($p->id_santri);   // kiriman kartu ke ISE yang ditunda → dinilai ulang
        Jejak::catat('cabut_penangguhan_kartu', ['modul' => 'kartu-santri', 'ref_jenis' => 'PenangguhanKartu', 'ref_id' => $p->id,
            'id_pengguna' => $idPengguna, 'detail' => ['santri' => $p->santri?->nama, 'alasan' => $alasan]]);

        return $p;
    }

    private function hitungSampai(CarbonInterface $mulai, ?int $jam, ?CarbonInterface $sampai): Carbon
    {
        if ($jam !== null) {
            if ($jam < 1 || $jam > self::MAKS_JAM) {
                throw new AppException(422, 'Lama penangguhan harus 1 sampai '.self::MAKS_JAM.' jam.');
            }

            return Carbon::instance($mulai)->addHours($jam);
        }
        if ($sampai === null) {
            throw new AppException(422, 'Pilih lama penangguhan atau isi waktu berakhirnya.');
        }
        $sampai = Carbon::instance($sampai);
        if ($sampai->lte($mulai)) {
            throw new AppException(422, 'Waktu berakhir harus sesudah waktu mulai.');
        }
        if ($sampai->gt(Carbon::instance($mulai)->addHours(self::MAKS_JAM))) {
            throw new AppException(422, 'Penangguhan paling lama '.(self::MAKS_JAM / 24).' hari.');
        }

        return $sampai;
    }
}
