<?php

namespace App\Services\Ppsb;

use App\Exceptions\AppException;
use App\Models\Santri;
use App\Models\SesiWawancara;
use App\Models\TemplateWawancara;
use App\Models\TemplateWawancaraPertanyaan;
use App\Support\Audit\Jejak;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * WAWANCARA & OBSERVASI PPSB (21 Des 2026, keputusan user).
 *
 * Template → sesi per calon → pewawancara mengisi lewat LINK tanpa akun ERP. Link itu:
 *  • hanya tampil sebagai QR di layar staf (pewawancara datang ke PPSB & memindai — petugas melihat orangnya);
 *  • TERIKAT ke HP pertama yang memindai (cookie acak; yang disimpan hanya sidiknya). HP lain ditolak;
 *    petugas menekan "Ikat ulang" untuk mengganti HP (kode lama ikut mati);
 *  • berlaku sampai sesi selesai, paling lama HARI_BERLAKU hari sesudah jadwal; terkunci begitu Selesai.
 * Hasilnya RAHASIA: tak tampil di portal wali, tak dikirim ke ISE; setiap tampil/cetak tercatat di Log Aktivitas.
 */
class Wawancara
{
    public const HARI_BERLAKU = 14;

    public const MODUL = 'wawancara-ppsb';

    /** Umur kode masuk 6 digit untuk laptop (menit). */
    public const MENIT_KODE_MASUK = 10;

    // ---------------------------------------------------------------- Template

    /**
     * @param  array{nama:string,jenis:string,judul_cetak:?string,penanda:?string,petunjuk:?string,aktif?:bool,jenjang?:array,bagian:array}  $data
     */
    public function simpanTemplate(?TemplateWawancara $tpl, array $data, ?int $idPengguna): TemplateWawancara
    {
        if ($tpl && $tpl->dipakai()) {
            throw new AppException(422, "Template \"{$tpl->nama}\" sudah dipakai sesi wawancara, jadi isinya tak bisa diubah. Duplikat template ini lalu ubah salinannya.");
        }
        $bagian = $this->bersihkanBagian($data['bagian'] ?? []);
        if ($bagian === []) {
            throw new AppException(422, 'Template harus punya minimal satu bagian berisi pertanyaan.');
        }
        if (! array_key_exists($data['jenis'] ?? '', TemplateWawancara::JENIS)) {
            throw new AppException(422, 'Jenis template tidak dikenal.');
        }

        return DB::transaction(function () use ($tpl, $data, $bagian, $idPengguna) {
            $isi = [
                'nama' => trim($data['nama']), 'jenis' => $data['jenis'],
                'judul_cetak' => trim((string) ($data['judul_cetak'] ?? '')) ?: null,
                'penanda' => trim((string) ($data['penanda'] ?? '')) ?: 'Pewawancara',
                'petunjuk' => trim((string) ($data['petunjuk'] ?? '')) ?: null,
                'aktif' => (bool) ($data['aktif'] ?? true), 'diubah_oleh' => $idPengguna,
            ];
            $baru = $tpl === null;
            $tpl ??= new TemplateWawancara(['dibuat_oleh' => $idPengguna]);
            $tpl->fill($isi)->save();
            $tpl->jenjang()->sync(array_values(array_filter((array) ($data['jenjang'] ?? []))));
            $tpl->bagian()->delete();
            foreach ($bagian as $i => $b) {
                $row = $tpl->bagian()->create(['urutan' => $i + 1, 'nama' => $b['nama']]);
                foreach ($b['pertanyaan'] as $j => $p) {
                    $row->pertanyaan()->create($p + ['urutan' => $j + 1]);
                }
            }
            Jejak::catat($baru ? 'buat_template_wawancara' : 'ubah_template_wawancara', [
                'modul' => 'template-wawancara', 'ref_jenis' => 'TemplateWawancara', 'ref_id' => $tpl->id, 'id_pengguna' => $idPengguna,
                'detail' => "Template wawancara \"{$tpl->nama}\" ".($baru ? 'dibuat' : 'diubah').'.',
            ]);

            return $tpl;
        });
    }

    /** Rapikan isian builder: buang bagian/pertanyaan kosong, periksa tipe & pilihan. */
    private function bersihkanBagian(array $bagian): array
    {
        $hasil = [];
        foreach ($bagian as $b) {
            $nama = trim((string) ($b['nama'] ?? ''));
            $daftar = [];
            foreach ((array) ($b['pertanyaan'] ?? []) as $p) {
                $teks = trim((string) ($p['teks'] ?? ''));
                if ($teks === '') {
                    continue;
                }
                $tipe = $p['tipe'] ?? 'teks';
                if (! array_key_exists($tipe, TemplateWawancaraPertanyaan::TIPE)) {
                    throw new AppException(422, "Tipe jawaban \"{$tipe}\" tidak dikenal.");
                }
                $opsi = $tipe === 'teks' ? null : array_map(fn ($o) => trim((string) $o), array_values((array) ($p['opsi'] ?? [])));
                if ($opsi !== null && count(array_filter($opsi, fn ($o) => $o !== '')) < 2) {
                    throw new AppException(422, "Pertanyaan \"{$teks}\" bertipe ".TemplateWawancaraPertanyaan::TIPE[$tipe].' butuh minimal dua pilihan jawaban.');
                }
                $daftar[] = [
                    'sub_aspek' => trim((string) ($p['sub_aspek'] ?? '')) ?: null, 'teks' => $teks,
                    'penjelasan' => trim((string) ($p['penjelasan'] ?? '')) ?: null, 'tipe' => $tipe, 'opsi' => $opsi,
                    'tindak_lanjut' => trim((string) ($p['tindak_lanjut'] ?? '')) ?: null, 'wajib' => (bool) ($p['wajib'] ?? false),
                ];
            }
            if ($daftar === []) {
                continue;
            }
            if ($nama === '') {
                throw new AppException(422, 'Setiap bagian yang berisi pertanyaan harus diberi nama.');
            }
            $hasil[] = ['nama' => $nama, 'pertanyaan' => $daftar];
        }

        return $hasil;
    }

    /** Struktur template untuk builder (Alpine) — juga dipakai Duplikat. */
    public static function struktur(TemplateWawancara $tpl): array
    {
        $tpl->loadMissing('bagian.pertanyaan');

        return $tpl->bagian->map(fn ($b) => ['nama' => $b->nama, 'pertanyaan' => $b->pertanyaan->map(fn ($p) => [
            'sub_aspek' => $p->sub_aspek, 'teks' => $p->teks, 'penjelasan' => $p->penjelasan, 'tipe' => $p->tipe,
            'opsi' => $p->opsi ?? [], 'tindak_lanjut' => $p->tindak_lanjut, 'wajib' => $p->wajib,
        ])->all()])->all();
    }

    public function duplikat(TemplateWawancara $tpl, ?int $idPengguna): TemplateWawancara
    {
        $tpl->loadMissing('jenjang');

        return $this->simpanTemplate(null, [
            'nama' => $tpl->nama.' (salinan)', 'jenis' => $tpl->jenis, 'judul_cetak' => $tpl->judul_cetak,
            'penanda' => $tpl->penanda, 'petunjuk' => $tpl->petunjuk, 'aktif' => false,
            'jenjang' => $tpl->jenjang->pluck('kode')->all(), 'bagian' => self::struktur($tpl),
        ], $idPengguna);
    }

    public function hapusTemplate(TemplateWawancara $tpl, ?int $idPengguna): void
    {
        if ($tpl->dipakai()) {
            throw new AppException(422, 'Template ini sudah dipakai sesi wawancara, jadi tak bisa dihapus. Nonaktifkan saja.');
        }
        Jejak::catat('hapus_template_wawancara', ['modul' => 'template-wawancara', 'id_pengguna' => $idPengguna,
            'detail' => "Template wawancara \"{$tpl->nama}\" dihapus."]);
        $tpl->delete();
    }

    // ---------------------------------------------------------------- Sesi (staf)

    /** Calon yang masih bisa diwawancarai: belum final & belum aktif. */
    public static function calonDalamProses()
    {
        return Santri::whereNotIn('status', array_merge(Tahap::STATUS_FINAL, ['aktif']));
    }

    /** @param array{id_santri:int,id_template:int,pewawancara_nama:?string,kode_karyawan:?string,jadwal:?string,tempat:?string} $data */
    public function buatSesi(array $data, ?int $idPengguna): SesiWawancara
    {
        $santri = self::calonDalamProses()->find($data['id_santri']);
        if (! $santri) {
            throw new AppException(422, 'Calon santri tidak ditemukan atau prosesnya sudah selesai.');
        }
        $tpl = TemplateWawancara::with('jenjang')->where('aktif', true)->find($data['id_template']);
        if (! $tpl) {
            throw new AppException(422, 'Template tidak ditemukan atau tidak aktif.');
        }
        if ($tpl->jenjang->isNotEmpty() && ! $tpl->jenjang->contains('kode', $santri->kode_jenjang)) {
            throw new AppException(422, "Template \"{$tpl->nama}\" tidak berlaku untuk jenjang {$santri->jenjang?->nama}.");
        }
        $nama = trim((string) ($data['pewawancara_nama'] ?? ''));
        if (! empty($data['kode_karyawan'])) {
            $nama = (string) \App\Models\Karyawan::where('kode', $data['kode_karyawan'])->value('nama') ?: $nama;
        }
        if ($nama === '') {
            throw new AppException(422, 'Pilih pewawancara dari daftar karyawan, atau tulis namanya.');
        }
        $sesi = SesiWawancara::create([
            'id_santri' => $santri->id, 'id_template' => $tpl->id, 'pewawancara_nama' => $nama,
            'kode_karyawan' => ($data['kode_karyawan'] ?? null) ?: null,
            'jadwal' => ! empty($data['jadwal']) ? Carbon::parse($data['jadwal']) : null,
            'tempat' => trim((string) ($data['tempat'] ?? '')) ?: null, 'dibuat_oleh' => $idPengguna,
        ]);
        $this->catat($sesi, 'buat_sesi_wawancara', "Sesi {$tpl->nama} untuk {$santri->nama} dibuat; pewawancara {$nama}.", $idPengguna);

        return $sesi;
    }

    /**
     * Kode link untuk QR di layar staf. Dibuat bila belum ada (atau sudah kedaluwarsa); yang masih berlaku
     * ditampilkan ulang — kode yang sama, jadi HP yang sudah terikat tetap jalan.
     */
    public function kodeUntukQr(SesiWawancara $sesi, ?int $idPengguna): string
    {
        $this->pastikanBelum($sesi);
        if ($sesi->token_enkripsi && $sesi->berlaku_sampai && now()->lt($sesi->berlaku_sampai)) {
            $kode = Crypt::decryptString($sesi->token_enkripsi);
        } else {
            $this->pastikanDalamBatas($sesi);
            $kode = $this->kodeBaru($sesi);
        }
        $this->catat($sesi, 'tampilkan_qr_wawancara', "QR wawancara {$sesi->santri?->nama} ditampilkan untuk {$sesi->pewawancara_nama}.", $idPengguna);

        return $kode;
    }

    /** Ganti HP pewawancara: kode baru, ikatan lama dilepas — link lama langsung mati. */
    /**
     * Kode masuk 6 digit untuk LAPTOP (22 Des 2026): dibuat baru setiap layar QR dibuka, berlaku 10 menit, sekali
     * pakai, dan hanya selama sesi belum terikat ke perangkat (sesudah terikat — lewat QR atau kode — kode dihapus).
     * Null bila sesi sudah terikat.
     */
    public function kodeMasukBaru(SesiWawancara $sesi): ?string
    {
        if ($sesi->perangkat_hash !== null) {
            $sesi->update(['kode_masuk_hash' => null, 'kode_masuk_sampai' => null]);

            return null;
        }
        do {
            $kode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $bentrok = SesiWawancara::where('kode_masuk_hash', self::sidikKodeMasuk($kode))->where('kode_masuk_sampai', '>', now())
                ->whereKeyNot($sesi->id)->exists();
        } while ($bentrok);
        $sesi->update(['kode_masuk_hash' => self::sidikKodeMasuk($kode), 'kode_masuk_sampai' => now()->addMinutes(self::MENIT_KODE_MASUK)]);

        return $kode;
    }

    /** HMAC berkunci aplikasi — 6 digit polos terlalu mudah dibalik dari sha256 biasa. */
    public static function sidikKodeMasuk(string $kode): string
    {
        return hash_hmac('sha256', 'wawancara-masuk|'.$kode, (string) config('app.key'));
    }

    /**
     * Tukar kode masuk dengan kode link 40 karakter. Kode langsung dihapus (sekali pakai); pengikatan perangkatnya
     * terjadi saat link dibuka, persis seperti hasil pindai QR. Null = salah / kedaluwarsa / sesi sudah terikat.
     */
    public function tukarKodeMasuk(string $kode): ?string
    {
        $kode = preg_replace('/\D/', '', $kode);
        if (strlen($kode) !== 6) {
            return null;
        }
        $sesi = SesiWawancara::with('santri')->where('kode_masuk_hash', self::sidikKodeMasuk($kode))
            ->where('kode_masuk_sampai', '>', now())->whereNull('perangkat_hash')->where('status', 'belum')->first();
        if (! $sesi || ! $sesi->token_enkripsi || self::alasanTertutup($sesi)) {
            return null;
        }
        $terpakai = SesiWawancara::whereKey($sesi->id)->where('kode_masuk_hash', $sesi->kode_masuk_hash)
            ->update(['kode_masuk_hash' => null, 'kode_masuk_sampai' => null]);
        if ($terpakai !== 1) {
            return null;
        }
        $this->catat($sesi, 'kode_masuk_wawancara', "Kode masuk wawancara {$sesi->santri?->nama} dipakai (laptop/perangkat tanpa kamera).", null);

        return Crypt::decryptString($sesi->token_enkripsi);
    }

    public function ikatUlang(SesiWawancara $sesi, ?int $idPengguna): void
    {
        $this->pastikanBelum($sesi);
        $this->pastikanDalamBatas($sesi);
        $this->kodeBaru($sesi);
        $this->catat($sesi, 'ikat_ulang_wawancara', "Link wawancara {$sesi->santri?->nama} diikat ulang (HP lama dilepas).", $idPengguna);
    }

    private function kodeBaru(SesiWawancara $sesi, bool $bukaUlang = false): string
    {
        $kode = Str::random(40);
        $dasar = $sesi->jadwal && $sesi->jadwal->isFuture() ? $sesi->jadwal->copy() : now();
        $sampai = $dasar->endOfDay()->addDays(self::HARI_BERLAKU);
        if (! $bukaUlang && $sesi->jadwal) {
            $sampai = $sampai->min($sesi->jadwal->copy()->endOfDay()->addDays(self::HARI_BERLAKU));
        }
        $sesi->update([
            'token_hash' => self::sidik($kode), 'token_enkripsi' => Crypt::encryptString($kode),
            'perangkat_hash' => null, 'terikat_pada' => null,
            'berlaku_sampai' => $sampai,
        ]);

        return $kode;
    }

    public function batalkan(SesiWawancara $sesi, ?int $idPengguna): void
    {
        $this->pastikanBelum($sesi);
        $sesi->update(['status' => 'dibatalkan', 'token_hash' => null, 'token_enkripsi' => null, 'perangkat_hash' => null]);
        $this->catat($sesi, 'batal_sesi_wawancara', "Sesi wawancara {$sesi->santri?->nama} dibatalkan.", $idPengguna);
    }

    /** Sesi selesai dibuka lagi untuk diperbaiki — lewat QR baru di depan petugas. Jawaban lama tetap ada. */
    public function bukaUlang(SesiWawancara $sesi, ?int $idPengguna): void
    {
        if ($sesi->status !== 'selesai') {
            throw new AppException(422, 'Hanya sesi yang sudah selesai yang bisa dibuka ulang.');
        }
        $sesi->update(['status' => 'belum', 'selesai_pada' => null]);
        $this->kodeBaru($sesi, true);
        $this->catat($sesi, 'buka_ulang_wawancara', "Sesi wawancara {$sesi->santri?->nama} dibuka ulang untuk diperbaiki.", $idPengguna);
    }

    private function pastikanBelum(SesiWawancara $sesi): void
    {
        if ($sesi->status !== 'belum') {
            throw new AppException(422, 'Sesi ini sudah '.mb_strtolower($sesi->labelStatus()).'.');
        }
        if (in_array($sesi->santri?->status, Tahap::STATUS_FINAL, true)) {
            throw new AppException(422, 'Calon santri ini sudah '.mb_strtolower(Tahap::labelStatus($sesi->santri->status)).', jadi wawancaranya tak bisa dilanjutkan.');
        }
    }

    /**
     * Batas mutlak link = jadwal + HARI_BERLAKU. Dulu menampilkan QR sesudah kedaluwarsa menerbitkan kode baru yang
     * dihitung dari HARI INI, sehingga batas 14 hari bisa diperpanjang tanpa akhir (audit PPSB 22 Des 2026).
     * Buka Ulang (perbaikan hasil yang sudah selesai) tetap boleh — tindakan sadar yang tercatat.
     */
    private function pastikanDalamBatas(SesiWawancara $sesi): void
    {
        if ($sesi->jadwal && now()->gt($sesi->jadwal->copy()->endOfDay()->addDays(self::HARI_BERLAKU))) {
            throw new AppException(422, 'Sesi ini sudah lewat '.self::HARI_BERLAKU.' hari dari jadwalnya, jadi link-nya tak bisa diterbitkan lagi. Batalkan sesi ini lalu buat sesi baru.');
        }
    }

    // ---------------------------------------------------------------- Link pewawancara

    public static function sidik(string $kode): string
    {
        return hash('sha256', $kode);
    }

    public function kenali(string $kode): ?SesiWawancara
    {
        if (strlen($kode) !== 40) {
            return null;
        }

        return SesiWawancara::with(['santri.jenjang', 'template'])->where('token_hash', self::sidik($kode))->first();
    }

    /** Alasan link tak bisa dipakai, atau null bila bisa. Pesannya sengaja umum. */
    public static function alasanTertutup(?SesiWawancara $sesi): ?string
    {
        return match (true) {
            $sesi === null => 'Link wawancara tidak dikenal atau sudah diganti. Minta petugas PPSB menampilkan QR yang baru.',
            $sesi->status === 'selesai' => 'Sesi wawancara ini sudah selesai dan terkunci. Terima kasih.',
            $sesi->status === 'dibatalkan' => 'Sesi wawancara ini sudah dibatalkan oleh PPSB.',
            // Calon tak lulus / gagal med check / mundur: link-nya ikut mati (audit PPSB 22 Des 2026).
            in_array($sesi->santri?->status, Tahap::STATUS_FINAL, true) => 'Calon santri ini sudah tidak dalam proses penerimaan, jadi wawancaranya ditutup.',
            ! $sesi->berlaku_sampai || now()->gte($sesi->berlaku_sampai) => 'Link wawancara ini sudah kedaluwarsa. Minta petugas PPSB menampilkan QR yang baru.',
            default => null,
        };
    }

    /**
     * Ikat ke HP pertama. Mengembalikan nilai cookie baru bila baru diikat; melempar bila HP lain.
     */
    public function ikatPerangkat(SesiWawancara $sesi, ?string $cookie): ?string
    {
        if ($sesi->perangkat_hash === null) {
            $nilai = Str::random(40);
            $terikat = SesiWawancara::whereKey($sesi->id)->whereNull('perangkat_hash')
                ->update(['perangkat_hash' => self::sidik($nilai), 'terikat_pada' => now(), 'dibuka_terakhir' => now(),
                    'kode_masuk_hash' => null, 'kode_masuk_sampai' => null]);
            if ($terikat === 1) {
                $this->catat($sesi, 'ikat_hp_wawancara', "Link wawancara {$sesi->santri?->nama} terikat ke perangkat {$sesi->pewawancara_nama}.", null);

                return $nilai;
            }
            $sesi->refresh(); // HP lain mendahului sepersekian detik
        }
        if ($cookie === null || ! hash_equals($sesi->perangkat_hash, self::sidik($cookie))) {
            $this->catat($sesi, 'tolak_hp_wawancara', "Link wawancara {$sesi->santri?->nama} dibuka dari HP lain — ditolak.", null);
            throw new AppException(403, 'Link ini sudah terikat ke perangkat lain. Bila perangkat Anda berganti, minta petugas PPSB menekan "Ikat ulang" lalu pindai QR atau ketik kode masuknya lagi.');
        }
        $sesi->update(['dibuka_terakhir' => now()]);

        return null;
    }

    /**
     * Simpan jawaban (draf). `$isian[id_pertanyaan] = [jawaban, tindak_lanjut, keterangan]`.
     */
    public function simpanJawaban(SesiWawancara $sesi, array $isian): void
    {
        $pertanyaan = $this->pertanyaanSesi($sesi);
        DB::transaction(function () use ($sesi, $isian, $pertanyaan) {
            foreach ($pertanyaan as $p) {
                $baris = (array) ($isian[$p->id] ?? []);
                $jawaban = trim((string) ($baris['jawaban'] ?? ''));
                if ($jawaban !== '' && $p->tipe !== 'teks' && ! in_array($jawaban, $p->pilihan(), true)) {
                    throw new AppException(422, "Jawaban untuk \"{$p->teks}\" tidak ada dalam pilihan.");
                }
                // Hanya kolom yang ikut terkirim yang diperbarui — radio yang tak dipilih tak terkirim sama sekali,
                // jadi jawaban lama dipertahankan; isian lain yang tak terkirim juga tak boleh terhapus diam-diam.
                $isi = [];
                foreach (['jawaban', 'tindak_lanjut', 'keterangan'] as $kol) {
                    if (array_key_exists($kol, $baris)) {
                        $isi[$kol] = trim((string) $baris[$kol]) ?: null;
                    }
                }
                if (array_filter($isi) === [] && ! $sesi->jawaban()->where('id_pertanyaan', $p->id)->exists()) {
                    continue;
                }
                if ($isi === []) {
                    continue;
                }
                $sesi->jawaban()->updateOrCreate(['id_pertanyaan' => $p->id], $isi);
            }
        });
    }

    public function selesaikan(SesiWawancara $sesi, array $isian, ?string $rekomendasi, ?string $catatan): void
    {
        $this->simpanJawaban($sesi, $isian);
        $terisi = $sesi->jawaban()->whereNotNull('jawaban')->pluck('id_pertanyaan')->all();
        $kurang = $this->pertanyaanSesi($sesi)->filter(fn ($p) => $p->wajib && ! in_array($p->id, $terisi, true));
        if ($kurang->isNotEmpty()) {
            throw new AppException(422, $kurang->count().' pertanyaan wajib belum dijawab, mis. "'.Str::limit($kurang->first()->teks, 60).'". Jawaban yang sudah diisi tetap tersimpan.');
        }
        if (! array_key_exists((string) $rekomendasi, SesiWawancara::REKOMENDASI)) {
            throw new AppException(422, 'Pilih hasil: Direkomendasikan atau Tidak direkomendasikan.');
        }
        $sesi->update([
            'status' => 'selesai', 'rekomendasi' => $rekomendasi, 'catatan_hasil' => trim((string) $catatan) ?: null,
            'selesai_pada' => now(), 'token_hash' => null, 'token_enkripsi' => null, 'perangkat_hash' => null,
        ]);
        $this->catat($sesi, 'selesai_wawancara', "Wawancara {$sesi->santri?->nama} diselesaikan oleh {$sesi->pewawancara_nama}: ".SesiWawancara::REKOMENDASI[$rekomendasi].'.', null);
    }

    /** @return \Illuminate\Support\Collection<int,TemplateWawancaraPertanyaan> */
    public function pertanyaanSesi(SesiWawancara $sesi)
    {
        return TemplateWawancaraPertanyaan::whereIn('id_bagian', $sesi->template->bagian()->pluck('id'))->get();
    }

    public function catat(SesiWawancara $sesi, string $aksi, string $detail, ?int $idPengguna): void
    {
        Jejak::catat($aksi, ['modul' => self::MODUL, 'ref_jenis' => 'SesiWawancara', 'ref_id' => $sesi->id,
            'id_pengguna' => $idPengguna, 'detail' => $detail]);
    }
}
