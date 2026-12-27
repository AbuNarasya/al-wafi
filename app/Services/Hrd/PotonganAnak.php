<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\Dokumen;
use App\Models\Hrd\Keluarga;
use App\Models\Hrd\PotonganKaryawan;
use App\Models\Karyawan;
use App\Models\TagihanSantri;
use App\Models\User;
use App\Services\Modules\PembayaranSantriService;
use App\Support\Unggahan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Rencana potong gaji untuk tagihan anak karyawan: daftar ulang, uang pangkal, SPP, dan lainnya. Hitungan per slip:
 * PotonganTerhubung. Registrasi tidak ikut, karena calon santri baru diproses sesudah biayanya dibayar.
 */
final class PotonganAnak
{
    public const TIDAK_IKUT = ['registrasi'];

    /** "SPP SMP Januari 2027" / "Daftar Ulang 2026/2027". */
    public static function namaTagihan(TagihanSantri $t): string
    {
        return trim(($t->jenis?->nama ?? 'Tagihan').' '.(preg_match('/^\d{4}-\d{2}$/', (string) $t->periode) ? \App\Models\Hrd\PaketGaji::namaBulan(Carbon::parse($t->periode.'-01')) : $t->tahun_ajaran));
    }

    /** @return Collection<int,TagihanSantri> tagihan anak karyawan aktif yang belum punya rencana; `ortu` = kode => nama */
    public static function belumDiatur(): Collection
    {
        $keluarga = Keluarga::whereNotNull('id_santri')->whereIn('kode_karyawan', Karyawan::where('status', 'aktif')->select('kode'))->get();
        $nama = Karyawan::whereIn('kode', $keluarga->pluck('kode_karyawan'))->pluck('nama', 'kode');

        return TagihanSantri::query()->berlaku()->with(['santri:id,nama', 'jenis:kode,nama'])->whereNotIn('perilaku', self::TIDAK_IKUT)->where('sisa', '>', 0)
            ->whereIn('id_santri', $keluarga->pluck('id_santri'))->whereNotIn('id', PotonganKaryawan::where('status', 'aktif')->select('id_tagihan'))
            ->orderBy('id')->get()
            ->each(fn ($t) => $t->ortu = $keluarga->where('id_santri', $t->id_santri)->mapWithKeys(fn ($k) => [$k->kode_karyawan => $nama[$k->kode_karyawan]])->all());
    }

    /** Subkueri id tagihan yang masih akan dipotong dari gaji. */
    public static function sedangDipotong(): \Illuminate\Database\Eloquent\Builder
    {
        return PotonganKaryawan::where('status', 'aktif')->whereRaw("total > coalesce((select sum(t.nominal) from hrd_potongan_tercatat t
            where t.jenis = 'daftar_ulang' and t.id_sumber = hrd_potongan_karyawan.id), 0)")->select('id_tagihan');
    }

    /** @param array{kode_karyawan:string,id_tagihan:int,total:int,jumlah_bulan:int,mulai:string,catatan:?string} $d */
    public static function buat(array $d, ?UploadedFile $berkas, User $oleh): PotonganKaryawan
    {
        return self::denganBerkas($berkas, function (?string $path) use ($d, $berkas, $oleh) {
            $t = TagihanSantri::with('santri')->whereKey($d['id_tagihan'])->lockForUpdate()->first();
            if (! $t || ! $t->berlaku() || in_array($t->perilaku, self::TIDAK_IKUT, true)
                || ! Keluarga::where('kode_karyawan', $d['kode_karyawan'])->where('id_santri', $t->id_santri)->exists()) {
                throw new AppException(422, 'Pilih tagihan milik anak karyawan itu. Anaknya ditautkan di profil karyawan, tab Keluarga.');
            }
            if (PotonganKaryawan::where('id_tagihan', $t->id)->where('status', 'aktif')->exists()) {
                throw new AppException(422, 'Tagihan '.self::namaTagihan($t)." {$t->santri?->nama} sudah punya rencana potong gaji.");
            }
            $ruang = (int) round((float) app(PembayaranSantriService::class)->ruangBayar($t));
            if ($d['total'] < 1 || $d['total'] > $ruang) {
                throw new AppException(422, 'Jumlah yang dipotong harus antara Rp 1 dan sisa tagihan yang belum dibayar, Rp '.number_format($ruang, 0, ',', '.').'.');
            }

            return PotonganKaryawan::create(['kode_karyawan' => $d['kode_karyawan'], 'id_tagihan' => $t->id, 'total' => $d['total'],
                'jumlah_bulan' => $d['jumlah_bulan'], 'mulai' => Carbon::parse($d['mulai'].'-01')->toDateString(), 'catatan' => $d['catatan'],
                'id_dokumen' => $path ? self::dokumen($path, $berkas, $d['kode_karyawan'], $t, $oleh)->id : null, 'status' => 'aktif', 'dibuat_oleh' => $oleh->id_pengguna]);
        });
    }

    /** Surat persetujuan yang menyusul. Sekali saja: surat yang sudah ada tak ditimpa. */
    public static function unggahPersetujuan(int $id, UploadedFile $berkas, User $oleh): void
    {
        self::denganBerkas($berkas, function (string $path) use ($id, $berkas, $oleh) {
            $p = PotonganKaryawan::with('tagihan.santri')->lockForUpdate()->findOrFail($id);
            if ($p->id_dokumen) {
                throw new AppException(422, 'Persetujuan untuk potongan ini sudah diunggah.');
            }
            $p->update(['id_dokumen' => self::dokumen($path, $berkas, $p->kode_karyawan, $p->tagihan, $oleh)->id]);
        });
    }

    private static function dokumen(string $path, UploadedFile $berkas, string $karyawan, TagihanSantri $t, User $oleh): Dokumen
    {
        return Dokumen::create(['kode_karyawan' => $karyawan, 'jenis' => 'persetujuan', 'path' => $path,
            'keterangan' => mb_substr('Potong gaji '.self::namaTagihan($t)." {$t->santri?->nama}", 0, 255),
            'nama_asli' => mb_substr($berkas->getClientOriginalName(), 0, 255), 'mime' => Unggahan::mime($berkas), 'ukuran' => $berkas->getSize(),
            'diunggah_oleh' => $oleh->id_pengguna]);
    }

    /** Simpan berkasnya lalu jalankan $f dalam satu transaksi; bila gagal, berkasnya ikut dibuang. */
    private static function denganBerkas(?UploadedFile $berkas, callable $f): mixed
    {
        $path = $berkas?->store(Dokumen::FOLDER, 'local');
        if ($berkas && ! $path) {
            throw new AppException(422, 'Berkas gagal disimpan. Coba unggah lagi.');
        }
        try {
            return DB::transaction(fn () => $f($path));
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    /** Berhenti memotong; yang sudah dipotong tetap tercatat, sisanya kembali menjadi tanggungan wali. */
    public static function hentikan(PotonganKaryawan $p, string $alasan, User $oleh): void
    {
        if ($p->status !== 'aktif') {
            throw new AppException(422, 'Rencana ini sudah dihentikan.');
        }
        $p->update(['status' => 'berhenti', 'alasan_berhenti' => $alasan, 'dihentikan_oleh' => $oleh->id_pengguna]);
    }
}
