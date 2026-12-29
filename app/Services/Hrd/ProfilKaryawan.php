<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\Biodata;
use App\Models\Hrd\Dokumen;
use App\Models\Hrd\Jabatan;
use App\Models\Hrd\JabatanKaryawan;
use App\Models\Hrd\KaryawanKeluar;
use App\Models\Hrd\Keluarga;
use App\Models\Hrd\Kontrak;
use App\Models\Hrd\Pendidikan;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Karyawan;
use App\Models\User;
use App\Support\Unggahan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Profil karyawan (HRD Lanjutan tahap A) — satu pintu simpan & hapus supaya riwayatnya selalu tercatat.
 * Riwayat dibaca juga oleh pemegang hak `karyawan`, jadi isinya ringkas: tanpa alamat, HP, atau nama keluarga.
 */
final class ProfilKaryawan
{
    /** Bagian berbentuk daftar → model & labelnya. */
    public const BAGIAN = [
        'keluarga' => [Keluarga::class, 'Keluarga'],
        'pendidikan' => [Pendidikan::class, 'Pendidikan'],
        'jabatan' => [JabatanKaryawan::class, 'Jabatan'],
        'kontrak' => [Kontrak::class, 'Kontrak'],
        'dokumen' => [Dokumen::class, 'Dokumen'],
    ];

    /** @param array<string,mixed> $data */
    public static function simpanBiodata(Karyawan $k, array $data, User $oleh): void
    {
        DB::transaction(function () use ($k, $data, $oleh) {
            $b = Biodata::find($k->kode) ?? new Biodata(['kode_karyawan' => $k->kode]);
            $berubah = [];
            foreach (array_intersect_key($data, Biodata::KOLOM) as $kolom => $nilai) {
                if (DataKaryawan::normal($b->{$kolom}) !== DataKaryawan::normal($nilai)) {
                    $b->{$kolom} = DataKaryawan::normal($nilai);
                    $berubah[] = Biodata::KOLOM[$kolom];
                }
            }
            if ($berubah) {
                $b->save();
                self::catat($k, 'biodata', null, 'diubah: '.implode(', ', $berubah), $oleh);
            }
        });
    }

    /** @param array<string,mixed> $data */
    public static function simpanBaris(string $bagian, Karyawan $k, ?Model $baris, array $data, ?UploadedFile $berkas, User $oleh): Model
    {
        [$kelas] = self::BAGIAN[$bagian];
        $path = $berkas?->store(Dokumen::FOLDER, 'local');
        if ($berkas && ! $path) {
            throw new AppException(422, 'Berkas gagal disimpan. Coba unggah lagi.');
        }
        $usang = null;
        try {
            $hasil = DB::transaction(function () use ($bagian, $kelas, $k, $baris, $data, $berkas, $path, $oleh, &$usang) {
                Karyawan::whereKey($k->kode)->lockForUpdate()->first(); // dua simpan serentak tak boleh lolos periksa tumpang tindih
                if ($bagian === 'jabatan') {
                    self::tolakTumpangTindih($k, $baris?->id, $data);
                }
                $isiBerkas = $berkas ? ['path' => $path, 'nama_asli' => mb_substr($berkas->getClientOriginalName(), 0, 255),
                    'mime' => Unggahan::mime($berkas), 'ukuran' => $berkas->getSize(), 'diunggah_oleh' => $oleh->id_pengguna] : [];
                if ($bagian === 'dokumen') {
                    $data += $isiBerkas;
                } elseif ($bagian === 'kontrak' && $berkas) {
                    $usang = $baris?->id_dokumen;
                    $data['id_dokumen'] = Dokumen::create(['kode_karyawan' => $k->kode, 'jenis' => 'kontrak', 'keterangan' => $data['nomor']] + $isiBerkas)->id;
                }

                $lama = $baris ? self::ringkas($bagian, $baris) : null;
                $r = $baris ?? new $kelas(['kode_karyawan' => $k->kode]);
                $r->fill($data);
                if ($r->isDirty() || ! $r->exists) {
                    $r->save();
                    self::catat($k, $bagian, $lama, self::ringkas($bagian, $r->refresh()), $oleh);
                }

                return $r;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        if ($usang && ($d = Dokumen::find($usang))) {
            self::buangDokumen($d);
        }

        return $hasil;
    }

    /** Berkas lamaran yang berpindah menjadi dokumen karyawan (rekrutmen). @param array{path:string,nama_asli:string,mime:string,ukuran:int} $berkas */
    public static function terimaDokumen(Karyawan $k, string $jenis, string $keterangan, array $berkas, User $oleh): void
    {
        $d = Dokumen::create(['kode_karyawan' => $k->kode, 'jenis' => $jenis, 'keterangan' => $keterangan, 'diunggah_oleh' => $oleh->id_pengguna] + $berkas);
        self::catat($k, 'dokumen', null, self::ringkas('dokumen', $d), $oleh);
    }

    public static function hapusBaris(string $bagian, Karyawan $k, Model $baris, User $oleh): void
    {
        $dokumen = match ($bagian) {
            'dokumen' => $baris,
            'kontrak' => $baris->dokumen,
            default => null,
        };
        DB::transaction(function () use ($bagian, $k, $baris, $oleh, $dokumen) {
            self::catat($k, $bagian, self::ringkas($bagian, $baris), null, $oleh);
            $baris->delete();
            $dokumen?->delete();
        });
        if ($dokumen) {
            Storage::disk('local')->delete($dokumen->path); // sesudah transaksi: berkas tak bisa di-rollback
        }
    }

    // ── Impor massal (dipanggil ImporKaryawan sesudah barisnya diperiksa) ──

    /** Kontrak bertanggal mulai sama diperbarui, selain itu ditambahkan. @param array<string,?string> $data */
    public static function imporKontrak(Karyawan $k, array $data, ?User $oleh): void
    {
        DB::transaction(function () use ($k, $data, $oleh) {
            $r = Kontrak::where('kode_karyawan', $k->kode)->whereDate('mulai', $data['mulai'])->orderBy('id')->first();
            $lama = $r ? self::ringkas('kontrak', $r) : null;
            $r ??= new Kontrak(['kode_karyawan' => $k->kode]);
            $r->fill($data)->save();
            self::catat($k, 'kontrak', $lama, self::ringkas('kontrak', $r->refresh()), $oleh, 'impor');
        });
    }

    /** Hanya alasan & catatannya; tanggal keluar dan status sudah disimpan lewat DataKaryawan. @param array{alasan?:string,catatan?:string} $data */
    public static function imporAlasanKeluar(Karyawan $k, array $data, ?User $oleh): void
    {
        KaryawanKeluar::updateOrCreate(['kode_karyawan' => $k->kode], $data + ['dicatat_oleh' => $oleh?->id_pengguna]);
    }

    // ── Karyawan keluar ───────────────────────────────────────────────

    /** @param array{tanggal_keluar:string,alasan:string,catatan:?string,periksa:array<string,bool>} $data */
    public static function keluar(Karyawan $k, array $data, User $oleh): void
    {
        DB::transaction(function () use ($k, $data, $oleh) {
            KaryawanKeluar::updateOrCreate(['kode_karyawan' => $k->kode], [
                'alasan' => $data['alasan'], 'catatan' => $data['catatan'], 'periksa' => $data['periksa'], 'dicatat_oleh' => $oleh->id_pengguna,
            ]);
            // Tanggal di depan: tetap aktif sampai harinya tiba, supaya gaji bulan-bulan sebelumnya tetap diproses.
            DataKaryawan::simpan($k, [
                'tanggal_keluar' => $data['tanggal_keluar'],
                'status' => $data['tanggal_keluar'] <= today()->toDateString() ? 'nonaktif' : 'aktif',
            ], null, $oleh, 'profil');
        });
    }

    public static function batalKeluar(Karyawan $k, User $oleh): void
    {
        DB::transaction(function () use ($k, $oleh) {
            KaryawanKeluar::whereKey($k->kode)->delete();
            DataKaryawan::simpan($k, ['tanggal_keluar' => null, 'status' => 'aktif'], null, $oleh, 'profil');
        });
    }

    /** Dijadwalkan harian: karyawan yang tanggal keluarnya sudah tiba dinonaktifkan. Gaji bulan terakhir tetap ikut diproses. */
    public static function nonaktifkanYangKeluar(): int
    {
        $rows = Karyawan::where('status', 'aktif')->whereDate('tanggal_keluar', '<=', today()->toDateString())
            ->whereIn('kode', KaryawanKeluar::select('kode_karyawan'))->get();
        foreach ($rows as $k) {
            DataKaryawan::simpan($k, ['status' => 'nonaktif'], null, null, 'otomatis');
        }

        return $rows->count();
    }

    // ── Dasar tunjangan (dipakai tahap B) ─────────────────────────────

    /** Jenjang pendidikan tertinggi yang diakui pada tanggal itu, atau null. */
    public static function pendidikanDiakui(string $kodeKaryawan, string $tanggal): ?string
    {
        $urut = array_flip(array_keys(Pendidikan::JENJANG));

        return Pendidikan::where('kode_karyawan', $kodeKaryawan)->whereDate('diakui_mulai', '<=', $tanggal)
            ->pluck('jenjang')->sortByDesc(fn ($j) => $urut[$j] ?? -1)->first();
    }

    // ── Bagian dalam ──────────────────────────────────────────────────

    /** Path berkas milik karyawan — dipakai saat karyawannya dihapus (barisnya ikut terhapus oleh database). @return list<string> */
    public static function berkasMilik(string $kode): array
    {
        return Dokumen::where('kode_karyawan', $kode)->pluck('path')->all();
    }

    private static function buangDokumen(Dokumen $d): void
    {
        $d->delete();
        Storage::disk('local')->delete($d->path);
    }

    /** Jabatan yang SAMA tak boleh berlaku dua kali di waktu yang sama — tunjangannya akan terhitung dobel. */
    private static function tolakTumpangTindih(Karyawan $k, ?int $kecuali, array $data): void
    {
        $ada = JabatanKaryawan::where('kode_karyawan', $k->kode)->where('id_jabatan', $data['id_jabatan'])
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))
            ->where(fn ($q) => $q->whereNull('selesai')->orWhereDate('selesai', '>=', $data['mulai']))
            ->when($data['selesai'] ?? null, fn ($q, $s) => $q->whereDate('mulai', '<=', $s))
            ->first();
        if ($ada) {
            throw new AppException(422, 'Jabatan "'.$ada->jabatan->nama.'" sudah dipangku karyawan ini pada masa yang sama ('.self::masa($ada).'). Isi tanggal selesainya dulu.');
        }
    }

    public static function masa(Model $r): string
    {
        return $r->mulai->format('d/m/Y').' – '.($r->selesai?->format('d/m/Y') ?? 'sekarang');
    }

    private static function ringkas(string $bagian, Model $r): string
    {
        return match ($bagian) {
            'keluarga' => Keluarga::HUBUNGAN[$r->hubungan].($r->id_santri ? ' (tertaut santri)' : ''),
            'pendidikan' => Pendidikan::JENJANG[$r->jenjang].($r->diakui_mulai ? ', diakui mulai '.$r->diakui_mulai->format('d/m/Y') : ', tidak diakui'),
            'jabatan' => Jabatan::find($r->id_jabatan)?->nama.' ('.self::masa($r).')',
            'kontrak' => $r->nomor.' ('.$r->mulai->format('d/m/Y').' – '.($r->selesai?->format('d/m/Y') ?? 'tanpa batas').')',
            'dokumen' => Dokumen::JENIS[$r->jenis],
        };
    }

    private static function catat(Karyawan $k, string $bagian, ?string $lama, ?string $baru, ?User $oleh, string $sumber = 'profil'): void
    {
        RiwayatKaryawan::create(['kode_karyawan' => $k->kode, 'id_pengguna' => $oleh?->id_pengguna, 'sumber' => $sumber,
            'kolom' => "profil:{$bagian}", 'nilai_lama' => $lama, 'nilai_baru' => $baru ?? 'dihapus', 'rahasia' => false, 'dibuat_pada' => now()]);
    }
}
