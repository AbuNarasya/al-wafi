<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\Lowongan;
use App\Models\Hrd\Pelamar;
use App\Models\Hrd\PelamarBerkas;
use App\Models\Hrd\PelamarNilai;
use App\Models\Hrd\PelamarRiwayat;
use App\Models\Hrd\Penawaran;
use App\Models\Karyawan;
use App\Models\User;
use App\Support\Audit\Jejak;
use App\Support\Unggahan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Rekrutmen (HRD Lanjutan tahap F): lowongan → pelamar → seleksi → penawaran → karyawan.
 * Jejak audit sengaja TANPA nama pelamar: jejak tak bisa dihapus, sedangkan data pelamar wajib bisa hilang.
 */
final class Rekrutmen
{
    public const MODUL = 'hrd-rekrutmen';

    public const MODUL_SETUJU = 'hrd-setuju-lowongan';

    public const MODUL_NILAI = 'hrd-nilai-pelamar';

    /** Rem formulir publik: di atas ini lowongannya berhenti menerima (disk & spam); HRD tetap bisa mengetik sendiri. */
    public const MAKS_PELAMAR = 500;

    // ── Lowongan ──────────────────────────────────────────────────────

    public static function ajukan(Lowongan $l, User $oleh): void
    {
        self::ubahLowongan($l, ['draf'], function (Lowongan $l) use ($oleh) {
            if ($l->batas_lamaran->lt(today())) {
                throw new AppException(422, 'Batas lamaran sudah lewat. Perbarui tanggalnya dulu.');
            }

            return ['status' => 'diajukan', 'diajukan_oleh' => $oleh->id_pengguna, 'diajukan_pada' => now(),
                'diputus_oleh' => null, 'diputus_pada' => null, 'catatan_putusan' => null];
        });
        self::jejak('ajukan_lowongan', $l);
    }

    public static function tarik(Lowongan $l): void
    {
        self::ubahLowongan($l, ['diajukan'], fn () => ['status' => 'draf']);
    }

    public static function putuskan(Lowongan $l, bool $setuju, ?string $catatan, User $oleh): void
    {
        self::ubahLowongan($l, ['diajukan'], function (Lowongan $l) use ($setuju, $catatan, $oleh) {
            if ($l->diajukan_oleh === $oleh->id_pengguna) {
                throw new AppException(422, 'Lowongan yang Anda ajukan sendiri harus diputuskan orang lain.');
            }

            return ['status' => $setuju ? 'dibuka' : 'draf', 'diputus_oleh' => $oleh->id_pengguna, 'diputus_pada' => now(), 'catatan_putusan' => $catatan];
        });
        self::jejak($setuju ? 'setujui_lowongan' : 'tolak_lowongan', $l);
    }

    public static function tutup(Lowongan $l): void
    {
        self::ubahLowongan($l, ['dibuka'], fn () => ['status' => 'ditutup']);
        self::jejak('tutup_lowongan', $l);
    }

    /** Sudah pernah disetujui, jadi membukanya lagi tak perlu persetujuan ulang. */
    public static function bukaLagi(Lowongan $l): void
    {
        self::ubahLowongan($l, ['ditutup'], fn () => ['status' => 'dibuka']);
        self::jejak('buka_lagi_lowongan', $l);
    }

    /** @param list<string> $dari */
    private static function ubahLowongan(Lowongan $l, array $dari, callable $isi): void
    {
        DB::transaction(function () use ($l, $dari, $isi) {
            $kini = Lowongan::whereKey($l->id)->lockForUpdate()->firstOrFail();
            if (! in_array($kini->status, $dari, true)) {
                throw new AppException(422, 'Status lowongan sudah berubah menjadi "'.Lowongan::STATUS[$kini->status].'". Muat ulang halamannya.');
            }
            $kini->update($isi($kini));
        });
        $l->refresh();
    }

    // ── Pelamar ───────────────────────────────────────────────────────

    /**
     * @param  array<string,mixed>  $data
     * @param  array<string,?UploadedFile>  $berkas  jenis → berkas
     * @param  ?User  $oleh  null = pelamar sendiri lewat formulir publik
     */
    public static function daftarkan(Lowongan $l, array $data, array $berkas, ?User $oleh): Pelamar
    {
        $tersimpan = [];
        try {
            return DB::transaction(function () use ($l, $data, $berkas, $oleh, &$tersimpan) {
                $l = Lowongan::whereKey($l->id)->lockForUpdate()->firstOrFail();
                if ($oleh ? $l->status !== 'dibuka' : ! $l->menerima() || $l->pelamar()->count() >= self::MAKS_PELAMAR) {
                    throw new AppException(422, $oleh ? 'Lowongan ini tidak sedang dibuka.' : 'Lowongan ini sudah tidak menerima lamaran.');
                }
                $p = Pelamar::create($data + [
                    'id_lowongan' => $l->id, 'nomor' => self::nomorBaru(), 'sumber' => $oleh ? 'hrd' : 'formulir',
                    'setuju_data_pada' => $oleh ? null : now(), 'simpan_bulan' => $l->simpan_bulan, 'tahap' => 'lamaran', 'tahap_pada' => now(),
                ]);
                foreach (array_filter($berkas) as $jenis => $f) {
                    $tersimpan[] = self::simpanBerkas($p, $jenis, $f);
                }
                self::catat($p, 'lamaran', $oleh ? 'Diketik HRD' : 'Melamar lewat formulir', $oleh);

                return $p;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($tersimpan);
            throw $e;
        }
    }

    /** @return string path berkas yang tersimpan */
    public static function simpanBerkas(Pelamar $p, string $jenis, UploadedFile $f): string
    {
        $path = $f->store(PelamarBerkas::FOLDER, 'local');
        if (! $path) {
            throw new AppException(422, 'Berkas gagal disimpan. Coba unggah lagi.');
        }
        try {
            PelamarBerkas::create(['id_pelamar' => $p->id, 'jenis' => $jenis, 'path' => $path,
                'nama_asli' => mb_substr($f->getClientOriginalName(), 0, 255), 'mime' => Unggahan::mime($f), 'ukuran' => $f->getSize()]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return $path;
    }

    public static function hapusBerkas(PelamarBerkas $b): void
    {
        $b->delete();
        Storage::disk('local')->delete($b->path);
    }

    public static function pindah(Pelamar $p, string $tahap, ?string $catatan, User $oleh): bool
    {
        return DB::transaction(function () use ($p, $tahap, $catatan, $oleh) {
            $p = self::kunci($p);
            if ($p->tahap === $tahap) {
                return false;
            }
            if ($tahap === 'diterima' && $p->penawaran && $p->penawaran->jawaban !== 'diterima') {
                throw new AppException(422, "Penawaran untuk {$p->nama} belum dijawab \"diterima\". Catat jawabannya di bagian Penawaran.");
            }
            $p->update(['tahap' => $tahap, 'tahap_pada' => now()]);
            self::catat($p, $tahap, $catatan, $oleh);

            return true;
        });
    }

    /** Tanggal & jawaban penawaran. Jawabannya langsung menggerakkan tahap. @param array{mulai_kerja:?string,berlaku_sampai:?string,jawaban:string} $data */
    public static function tawarkan(Pelamar $p, array $data, User $oleh): void
    {
        DB::transaction(function () use ($p, $data, $oleh) {
            $p = self::kunci($p);
            $lama = $p->penawaran;
            Penawaran::updateOrCreate(['id_pelamar' => $p->id], $data + [
                'dijawab_pada' => $data['jawaban'] === 'menunggu' ? null : ($lama?->jawaban === $data['jawaban'] ? $lama->dijawab_pada : now()),
            ]);
            $p->unsetRelation('penawaran');
            [$tahap, $catatan] = match ($data['jawaban']) {
                'diterima' => ['diterima', 'Pelamar menerima penawaran'],
                'ditolak' => ['ditolak', 'Pelamar menolak penawaran'],
                default => ['penawaran', 'Penawaran disiapkan'],
            };
            self::pindah($p, $tahap, $catatan, $oleh);
        });
    }

    /** Angka gaji penawaran — brankas harus terbuka (kolomnya melempar BrankasTerkunci bila tidak). */
    public static function tawarkanGaji(Pelamar $p, array $data): void
    {
        DB::transaction(function () use ($p, $data) {
            $p = self::kunci($p);
            Penawaran::updateOrCreate(['id_pelamar' => $p->id], $data);
        });
        self::jejak('isi_gaji_penawaran', $p);
    }

    /** @param array{nilai:int,saran:string,catatan:?string} $data */
    public static function nilai(Pelamar $p, array $data, User $oleh): void
    {
        DB::transaction(function () use ($p, $data, $oleh) {
            $p = self::kunci($p);
            if (! in_array($p->tahap, Pelamar::TAHAP_DINILAI, true)) {
                throw new AppException(422, 'Pelamar ini sudah tidak dalam tahap penilaian.');
            }
            PelamarNilai::updateOrCreate(['id_pelamar' => $p->id, 'id_pengguna' => $oleh->id_pengguna, 'tahap' => $p->tahap], $data);
        });
    }

    /**
     * Rata-rata per tahap & keseluruhan. Keseluruhan = rata-rata antar tahap, supaya tahap yang penilainya
     * lebih banyak tak berbobot lebih besar.
     *
     * @param  Collection<int,PelamarNilai>  $nilai  milik satu pelamar
     * @return array{per:array<string,float>,total:?float}
     */
    public static function rerata(Collection $nilai): array
    {
        $per = $nilai->groupBy('tahap')->map(fn ($g) => round((float) $g->avg('nilai'), 1))->all();

        return ['per' => $per, 'total' => $per ? round(array_sum($per) / count($per), 1) : null];
    }

    // ── Jadikan karyawan ──────────────────────────────────────────────

    /**
     * Biodata, pendidikan, dan berkas disalin dari lamaran; jabatan & kontrak dari isian HRD. Gaji tidak ikut.
     *
     * @param  array<string,mixed>  $d  kode, status_kepegawaian, tanggal_masuk, kode_bagian, kode_unit, id_jabatan, kontrak_nomor, kontrak_jenis, kontrak_selesai
     */
    public static function jadikanKaryawan(Pelamar $p, array $d, User $oleh): Karyawan
    {
        $k = DB::transaction(function () use ($p, $d, $oleh) {
            $p = self::kunci($p);
            if ($p->tahap !== 'diterima') {
                throw new AppException(422, 'Hanya pelamar yang sudah diterima yang bisa dijadikan karyawan.');
            }
            $k = DataKaryawan::simpan(null, [
                'kode' => $d['kode'], 'nama' => $p->nama, 'jabatan' => $p->lowongan->posisi, 'status' => 'aktif', 'jenis_kelamin' => $p->jenis_kelamin,
                'kode_bagian' => $d['kode_bagian'], 'kode_unit' => $d['kode_unit'], 'status_kepegawaian' => $d['status_kepegawaian'], 'tanggal_masuk' => $d['tanggal_masuk'],
            ], null, $oleh, 'rekrutmen');

            ProfilKaryawan::simpanBiodata($k, ['tempat_lahir' => $p->tempat_lahir, 'tanggal_lahir' => $p->tanggal_lahir, 'alamat' => $p->alamat, 'no_hp' => $p->no_hp], $oleh);
            if ($p->jenjang && $p->institusi) {
                ProfilKaryawan::simpanBaris('pendidikan', $k, null, ['jenjang' => $p->jenjang, 'institusi' => $p->institusi, 'jurusan' => $p->jurusan,
                    'tahun_lulus' => $p->tahun_lulus, 'keterangan' => 'Dari lamaran kerja'], null, $oleh);
            }
            if ($d['id_jabatan']) {
                ProfilKaryawan::simpanBaris('jabatan', $k, null, ['id_jabatan' => $d['id_jabatan'], 'mulai' => $d['tanggal_masuk'], 'selesai' => null], null, $oleh);
            }
            if ($d['kontrak_nomor']) {
                ProfilKaryawan::simpanBaris('kontrak', $k, null, ['nomor' => $d['kontrak_nomor'], 'jenis' => $d['kontrak_jenis'],
                    'mulai' => $d['tanggal_masuk'], 'selesai' => $d['kontrak_selesai']], null, $oleh);
            }
            // Berkasnya berpindah pemilik (bukan disalin): tak ada berkas pribadi yang tertinggal dobel di disk.
            foreach ($p->berkas as $b) {
                ProfilKaryawan::terimaDokumen($k, in_array($b->jenis, ['ijazah', 'sertifikat'], true) ? $b->jenis : 'lainnya',
                    PelamarBerkas::JENIS[$b->jenis].' (lamaran)', $b->only(['path', 'nama_asli', 'mime', 'ukuran']), $oleh);
                $b->delete();
            }
            $p->update(['kode_karyawan' => $k->kode]);
            self::catat($p, 'diterima', 'Menjadi karyawan '.$k->kode, $oleh);

            return $k;
        });
        self::jejak('pelamar_jadi_karyawan', $p);

        return $k;
    }

    // ── Hapus & masa simpan ───────────────────────────────────────────

    public static function hapus(Pelamar $p): void
    {
        $path = DB::transaction(function () use ($p) {
            $p = self::kunci($p);
            $path = $p->berkas()->pluck('path')->all();
            $p->delete();

            return $path;
        });
        Storage::disk('local')->delete($path); // sesudah transaksi: berkas tak bisa di-rollback
    }

    /** Dijadwalkan harian: pelamar yang masa simpannya habis dihapus berikut berkasnya. */
    public static function hapusKedaluwarsa(): int
    {
        $n = 0;
        Pelamar::whereNull('kode_karyawan')->whereRaw("tahap_pada + make_interval(months => simpan_bulan::int) <= ?", [now()])
            ->orderBy('id')->each(function (Pelamar $p) use (&$n) {
                self::hapus($p);
                $n++;
            });
        if ($n) {
            Jejak::catat('hapus_pelamar_kedaluwarsa', ['modul' => self::MODUL, 'detail' => "{$n} pelamar dihapus karena masa simpannya habis"]);
        }

        return $n;
    }

    // ── Bagian dalam ──────────────────────────────────────────────────

    private static function kunci(Pelamar $p): Pelamar
    {
        $kini = Pelamar::whereKey($p->id)->lockForUpdate()->firstOrFail();
        if ($kini->kode_karyawan) {
            throw new AppException(422, "{$kini->nama} sudah menjadi karyawan. Lanjutkan di profil karyawannya.");
        }

        return $kini;
    }

    private static function catat(Pelamar $p, string $tahap, ?string $catatan, ?User $oleh): void
    {
        PelamarRiwayat::create(['id_pelamar' => $p->id, 'id_pengguna' => $oleh?->id_pengguna, 'tahap' => $tahap, 'catatan' => $catatan, 'dibuat_pada' => now()]);
    }

    /** Tanpa huruf/angka yang mirip (0/O, 1/I/L) karena nomornya dibacakan lewat telepon. */
    private static function nomorBaru(): string
    {
        do {
            $n = 'LMR-'.implode('', array_map(fn () => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)], range(1, 8)));
        } while (Pelamar::where('nomor', $n)->exists());

        return $n;
    }

    public static function tokenBaru(): string
    {
        return Str::lower(Str::random(32));
    }

    private static function jejak(string $aksi, Lowongan|Pelamar $r): void
    {
        Jejak::catat($aksi, ['modul' => self::MODUL, 'ref_jenis' => class_basename($r), 'ref_id' => $r->id,
            'detail' => $r instanceof Lowongan ? $r->posisi : 'Pelamar '.$r->nomor]);
    }
}
