<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\PersetujuanTerm;
use App\Models\TermTemplate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * SURAT PERNYATAAN WALI — teks berversi yang disetujui wali saat mendaftar di portal.
 *
 * EMPAT JENIS (keputusan user 22 Des 2026): SDTQ, SMP/SMA, SDTQ indent, SMP/SMA indent — lihat jenisUntuk().
 *
 * Tiga aturan, berlaku PER JENIS:
 *  • nomor VERSI bertambah sendiri, tak diketik petugas;
 *  • tepat SATU versi aktif per jenis — itulah yang tampil kepada wali calon jenis itu.
 *    Mengaktifkan satu versi menonaktifkan versi lain SEJENIS dalam transaksi yang sama;
 *  • versi yang SUDAH disetujui seorang wali TERKUNCI: judul, isi, dan tanggal
 *    berlakunya tak bisa diubah, dan versinya tak bisa dihapus. Persetujuan
 *    memang menyimpan salinan teksnya sendiri, tapi tanpa kunci ini "versi 2"
 *    bisa berarti dua teks berbeda tergantung kapan seseorang membacanya.
 *    Mengubah isinya berarti membuat versi baru.
 */
class SuratPernyataanService
{
    public const JENIS = [
        'sdtq' => 'SDTQ',
        'smp_sma' => 'SMP/SMA',
        'sdtq_indent' => 'SDTQ indent',
        'smp_sma_indent' => 'SMP/SMA indent',
    ];

    /** @return Collection<int,TermTemplate> */
    public function list(?string $jenis = null): Collection
    {
        return TermTemplate::withCount('persetujuan')
            ->when($jenis, fn ($q) => $q->where('jenis', $jenis))->orderByDesc('versi')->get();
    }

    /** Versi aktif sebuah jenis — yang tampil kepada wali calon jenis itu; null bila belum ada. */
    public static function aktif(string $jenis): ?TermTemplate
    {
        return TermTemplate::where('jenis', $jenis)->where('status', 'aktif')->orderByDesc('versi')->first();
    }

    /** @return array<string,?TermTemplate> jenis => versi aktif (null = jenis ini belum punya surat aktif) */
    public static function aktifSemua(): array
    {
        $aktif = TermTemplate::where('status', 'aktif')->get()->keyBy('jenis');

        return array_map(fn ($j) => $aktif->get($j), array_combine(array_keys(self::JENIS), array_keys(self::JENIS)));
    }

    /**
     * Kelompok jenjang surat: jenjang TAK berasrama = SDTQ, berasrama = SMP/SMA (master Jenjang → "Berasrama").
     */
    public static function kelompokJenjang(?string $kodeJenjang): string
    {
        $berasrama = $kodeJenjang === null ? true : \App\Models\Jenjang::whereKey($kodeJenjang)->value('berasrama');

        return $berasrama === false ? 'sdtq' : 'smp_sma';
    }

    /**
     * INDENT = mendaftar untuk T.A SETELAH T.A pendaftaran yang sedang dibuka (Setting Awal → Tahun Ajaran,
     * "default pendaftaran"). Contoh: Desember 2026 PSB membuka 2027/2028 → calon 2027/2028 biasa,
     * calon 2028/2029 ke atas indent. Dibandingkan lewat tanggal mulai T.A, bukan teks kodenya.
     */
    public static function indent(?string $tahunAjaran): bool
    {
        $acuan = (new TahunAjaranService)->defaultPendaftaran();
        $tujuan = $tahunAjaran ? \App\Models\TahunAjaran::where('kode', $tahunAjaran)->first() : null;
        if (! $acuan || ! $tujuan || ! $acuan->tanggal_mulai || ! $tujuan->tanggal_mulai) {
            return false;
        }

        return \Illuminate\Support\Carbon::parse($tujuan->tanggal_mulai)->gt(\Illuminate\Support\Carbon::parse($acuan->tanggal_mulai));
    }

    /** Jenis surat untuk calon berjenjang & ber-T.A masuk ini, menurut keadaan HARI INI. */
    public static function jenisUntuk(?string $kodeJenjang, ?string $tahunAjaran): string
    {
        return self::kelompokJenjang($kodeJenjang).(self::indent($tahunAjaran) ? '_indent' : '');
    }

    /** Persetujuan yang BERLAKU untuk seorang santri (paling banyak satu). */
    public static function persetujuanBerlaku(\App\Models\Santri $santri): ?PersetujuanTerm
    {
        return PersetujuanTerm::where('id_santri', $santri->id)->where('status', 'disetujui')->latest('id')->first();
    }

    /**
     * Jenis surat yang HARUS disetujui ulang wali, atau null bila tak perlu.
     *
     * Hanya untuk calon yang pernah menyetujui surat dan masih di alur PPSB. Terpicu bila jenjang atau T.A calon
     * berubah sejak disetujui DAN jenis suratnya jadi berbeda. Status indent tak dihitung ulang bila T.A tidak
     * berubah — supaya bergesernya T.A pendaftaran tiap tahun tak memaksa semua calon indent menyetujui ulang.
     */
    public static function perluSetujuUlang(\App\Models\Santri $santri): ?string
    {
        if ($santri->status === 'aktif' || \App\Services\Ppsb\Tahap::isFinal((string) $santri->status)) {
            return null;
        }
        $p = self::persetujuanBerlaku($santri);
        if (! $p || ! $p->jenis_surat) {
            return null;
        }
        $taBerubah = (string) $p->tahun_ajaran_saat_setuju !== (string) $santri->tahun_ajaran;
        if (! $taBerubah && (string) $p->kode_jenjang_saat_setuju === (string) $santri->kode_jenjang) {
            return null;
        }
        $indent = $taBerubah ? self::indent($santri->tahun_ajaran) : str_ends_with($p->jenis_surat, '_indent');
        $jenis = self::kelompokJenjang($santri->kode_jenjang).($indent ? '_indent' : '');

        return $jenis === $p->jenis_surat ? null : $jenis;
    }

    /** Folder berkas PDF surat pernyataan di disk `local` (tak bisa dibuka langsung dari web). */
    public const FOLDER_PDF = 'surat-pernyataan';

    /** Batas PDF surat pernyataan — lebih longgar dari Unggahan::MAKS_KB (keputusan user 4 Nov 2026). */
    public const MAKS_PDF_KB = 2048;

    public function create(array $data, int $idPengguna, ?UploadedFile $pdf = null): TermTemplate
    {
        $berkas = $pdf ? $this->simpanPdf($pdf) : [];

        return DB::transaction(function () use ($data, $idPengguna, $berkas) {
            // Dikunci supaya dua petugas yang menyimpan bersamaan tak berebut nomor yang sama.
            DB::statement('LOCK TABLE term_template IN SHARE ROW EXCLUSIVE MODE');
            $jenis = isset(self::JENIS[$data['jenis'] ?? '']) ? $data['jenis'] : 'smp_sma';
            $versi = (int) TermTemplate::where('jenis', $jenis)->max('versi') + 1;

            $baru = TermTemplate::create($this->bersih($data) + $berkas + [
                'jenis' => $jenis,
                'versi' => $versi,
                // Versi pertama sebuah jenis langsung aktif: tanpa itu wali jenis ini tak punya surat sama sekali.
                'status' => TermTemplate::where('jenis', $jenis)->where('status', 'aktif')->exists() ? 'nonaktif' : 'aktif',
                'dibuat_oleh' => $idPengguna,
            ]);

            return $baru;
        });
    }

    /** PDF ikut terkunci bersama versinya: hanya bisa diganti/dihapus selama belum ada yang menyetujui. */
    public function update(int $id, array $data, ?UploadedFile $pdf = null, bool $hapusPdf = false): TermTemplate
    {
        $surat = $this->cari($id);
        $this->pastikanBelumDipakai($surat, 'diubah');
        $lama = $surat->berkas_pdf;

        $isi = $this->bersih($data);
        if ($pdf) {
            $isi += $this->simpanPdf($pdf);
        } elseif ($hapusPdf) {
            $isi += ['berkas_pdf' => null, 'berkas_pdf_nama' => null];
        }
        $surat->update($isi);

        if ($lama && $lama !== $surat->berkas_pdf) {
            Storage::disk('local')->delete($lama);
        }

        return $surat;
    }

    /** @return array{berkas_pdf:string,berkas_pdf_nama:string} */
    private function simpanPdf(UploadedFile $pdf): array
    {
        return [
            'berkas_pdf' => $pdf->store(self::FOLDER_PDF, 'local'),
            'berkas_pdf_nama' => mb_substr($pdf->getClientOriginalName(), 0, 255),
        ];
    }

    /**
     * Wali menyetujui ulang surat jenis baru untuk calon yang jenjang / T.A-nya diubah petugas.
     * Persetujuan lama berstatus `diganti` (tetap disimpan sebagai jejak); hard copy bermaterai yang sudah
     * diterima untuk surat lama dibatalkan — wali menyerahkan cetakan surat yang baru.
     *
     * @param  array{versi:int, sidik:?string, nama:string, telepon:?string, email:string, peran:string, ip:?string, user_agent:?string}  $penanda
     *
     * @throws AppException
     */
    public function setujuUlang(\App\Models\Santri $santri, array $penanda): PersetujuanTerm
    {
        return DB::transaction(function () use ($santri, $penanda) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('surat-ulang|'.$santri->id)]);
            $jenis = self::perluSetujuUlang($santri);
            if ($jenis === null) {
                throw new AppException(409, __('Surat pernyataan anak ini sudah sesuai — tidak perlu disetujui ulang.'));
            }
            $surat = self::aktif($jenis);
            if (! $surat || $surat->versi !== (int) $penanda['versi']
                || ($penanda['sidik'] !== null && ! hash_equals(\App\Services\PortalWali\PendaftaranPortal::sidikSurat($surat), (string) $penanda['sidik']))) {
                throw new AppException(409, __('Surat pernyataan baru saja diperbarui panitia. Muat ulang halaman dan baca kembali.'));
            }

            PersetujuanTerm::where('id_santri', $santri->id)->where('status', 'disetujui')->update(['status' => 'diganti']);
            $baru = self::catatPersetujuan($santri, $surat, $penanda);
            if ($santri->pernyataan_cetak_diterima_pada) {
                $santri->update(['pernyataan_cetak_diterima_pada' => null, 'pernyataan_cetak_diterima_oleh' => null]);
            }
            \App\Support\Audit\Jejak::catat('surat_pernyataan_disetujui_ulang', [
                'modul' => 'surat-pernyataan', 'ref_jenis' => 'Santri', 'ref_id' => $santri->id,
                'detail' => 'Surat pernyataan '.$santri->nama.' disetujui ulang: '.self::JENIS[$jenis].' versi '.$surat->versi
                    .' oleh '.$penanda['email'].'.',
            ]);

            return $baru;
        });
    }

    /**
     * Simpan persetujuan: salinan teks + hash, tanda tangan elektronik (email terbukti OTP), jenis surat,
     * serta jenjang & T.A calon saat itu (acuan perluSetujuUlang()).
     *
     * @param  array{nama:string, telepon:?string, email:string, peran:string, ip:?string, user_agent:?string}  $penanda
     */
    public static function catatPersetujuan(\App\Models\Santri $santri, TermTemplate $surat, array $penanda): PersetujuanTerm
    {
        return PersetujuanTerm::create([
            'id_santri' => $santri->id, 'id_wali' => $santri->id_wali, 'id_term_template' => $surat->id,
            'jenis_surat' => $surat->jenis, 'kode_jenjang_saat_setuju' => $santri->kode_jenjang,
            'tahun_ajaran_saat_setuju' => $santri->tahun_ajaran,
            'isi_umum' => $surat->isi, 'hash_sha256' => hash('sha256', $surat->isi),
            'metode_ttd' => 'otp_email', 'status' => 'disetujui', 'disetujui_pada' => now(),
            'penanda_tangan_nama' => $penanda['nama'], 'penanda_tangan_telepon' => $penanda['telepon'],
            'penanda_tangan_email' => $penanda['email'], 'penanda_tangan_peran' => $penanda['peran'],
            'ip_address' => $penanda['ip'], 'user_agent' => mb_substr((string) $penanda['user_agent'], 0, 1000),
            // Email-nya dibuktikan dengan kode saat masuk sesi ini.
            'otp_terverifikasi_pada' => now(),
        ]);
    }

    public function aktifkan(int $id): TermTemplate
    {
        $surat = $this->cari($id);

        DB::transaction(function () use ($surat) {
            TermTemplate::where('jenis', $surat->jenis)->where('id', '!=', $surat->id)->where('status', 'aktif')->update(['status' => 'nonaktif']);
            $surat->update(['status' => 'aktif']);
        });

        return $surat;
    }

    public function remove(int $id): void
    {
        $surat = $this->cari($id);
        $this->pastikanBelumDipakai($surat, 'dihapus');
        if ($surat->status === 'aktif') {
            throw new AppException(422, 'Versi '.$surat->versi.' '.self::JENIS[$surat->jenis].' sedang aktif. Aktifkan versi lain dulu, baru hapus yang ini.');
        }
        $surat->delete();
        if ($surat->berkas_pdf) {
            Storage::disk('local')->delete($surat->berkas_pdf);
        }
    }

    public static function dipakai(TermTemplate $surat): int
    {
        // Persetujuan yang sudah DIGANTI pun mengunci versinya: teks itu pernah ditandatangani seseorang.
        return PersetujuanTerm::where('id_term_template', $surat->id)->count();
    }

    private function pastikanBelumDipakai(TermTemplate $surat, string $aksi): void
    {
        $jumlah = self::dipakai($surat);
        if ($jumlah > 0) {
            throw new AppException(422, "Versi {$surat->versi} sudah disetujui {$jumlah} wali, jadi tak bisa {$aksi}. "
                .'Buat versi baru bila isinya perlu diganti.');
        }
    }

    private function cari(int $id): TermTemplate
    {
        $surat = TermTemplate::find($id);
        if (! $surat) {
            throw new AppException(404, 'Surat pernyataan tidak ditemukan.');
        }

        return $surat;
    }

    /** @return array<string,mixed> */
    private function bersih(array $data): array
    {
        return [
            'judul' => trim($data['judul']),
            // Baris baru Windows diseragamkan: teksnya akan di-hash saat disetujui wali.
            'isi' => trim(str_replace("\r\n", "\n", $data['isi'])),
            'berlaku_mulai' => $data['berlaku_mulai'],
        ];
    }
}
