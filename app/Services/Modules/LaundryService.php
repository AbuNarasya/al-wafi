<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Hrd\PesertaLaundry;
use App\Models\JenisPakaianLaundry;
use App\Models\Karyawan;
use App\Models\Laundry;
use App\Models\Santri;
use App\Services\Ledger\DocNumber;
use App\Support\Teks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * LAUNDRY tahap 1 (keputusan user 26 Okt 2026).
 *
 *   terima    — santri tap kartu (atau dicari manual), petugas MENIMBANG saja → `diterima` (paket 1, 3 Nov 2026)
 *   periksa   — meja pemeriksaan: timbang ulang + jenis & jumlah pakaian (WAJIB) → `diperiksa`; berat ulang yang dihitung kuota
 *   majukan   — papan proses: `diperiksa` → `diproses` → `selesai` (sudah dipacking), satu-satu atau sekaligus banyak;
 *               tim penyerahan: `selesai` → `siap` (Siap Diambil, 9 Des 2026 — satu-satunya jalan sejak serah terima dihapus 10 Des)
 *   serahkan  — HANYA kantong `siap` (wajib dimajukan dulu, keputusan user 9 Des 2026); santri tap kartu lagi, pakaian dicocokkan satu per satu → `diserahkan`; kurang = ditandai + catatan wajib
 *   batalkan  — selama masih `diterima` / `diperiksa` (salah catat)
 *   ubah      — berat, daftar pakaian & catatan sampai diserahkan; alasan wajib, tercatat di jejak audit
 *   TERTAHAN  — (paket 3) santri yang menunggak kelebihan laundry ≥ N periode lewat jatuh tempo tak bisa mengambil cucian;
 *               setor tetap boleh. Izin mendesak (`$izin` = alasan) boleh berkali-kali, tercatat di jejak audit.
 *
 *   KARYAWAN  — (HRD tahap C) karyawan peserta laundry memakai alur yang sama, tanpa kabar wali & tanpa penahanan;
 *               kelebihannya dipotong dari gaji.
 *
 * Tiap langkah menyimpan waktu & petugasnya. Kuota & tagihan kelebihan menyusul (tahap 2).
 */
class LaundryService
{
    public const BERAT_MAKS = 30;

    /**
     * @param  list<array{id_jenis_pakaian:int|string, jumlah:int|string}>  $item
     */
    public function terima(Santri|Karyawan $santri, string $berat, array $item, ?string $catatan, string $cara, int $idPengguna): Laundry
    {
        if ($santri->status !== 'aktif') {
            throw new AppException(422, "{$santri->nama} bukan ".($santri instanceof Karyawan ? 'karyawan' : 'santri').' aktif.');
        }
        if ($santri instanceof Karyawan && ! PesertaLaundry::whereKey($santri->kode)->where('aktif', true)->exists()) {
            throw new AppException(422, "{$santri->nama} belum terdaftar sebagai peserta laundry karyawan (Pengaturan Laundry).");
        }
        $berat = round((float) $berat, 2);
        if ($berat <= 0 || $berat > self::BERAT_MAKS) {
            throw new AppException(422, 'Berat cucian harus lebih dari 0 dan paling banyak '.self::BERAT_MAKS.' kg — periksa lagi timbangannya.');
        }
        // Daftar pakaian di penerimaan TIDAK wajib lagi — dicatat di meja pemeriksaan (paket 1).
        $baris = $this->rapikanItem($item, wajib: false);

        // Nomor per pusat penerimaan (keputusan user 3 Nov 2026): LDI- ikhwan, LDA- akhwat, urutan masing-masing.
        // Kantong lama tetap LDR-. Kuncinya juga per awalan — dua pusat tak saling menunggu.
        $awalan = self::awalanNomor($santri);

        // Kabar kuota TIDAK dikirim di sini: berat penerimaan hanya formalitas — kabarnya menunggu berat final di pemeriksaan.
        return DB::transaction(function () use ($santri, $berat, $baris, $catatan, $cara, $idPengguna, $awalan) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('laundry-nomor-'.$awalan)]);
            $base = DocNumber::docBase($awalan, now());
            $l = Laundry::create([
                'nomor' => DocNumber::nextDocNumber($base, Laundry::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor')),
                ...($santri instanceof Karyawan ? ['kode_karyawan' => $santri->kode] : ['id_santri' => $santri->id]), 'berat' => $berat, 'berat_terima' => $berat, 'catatan' => self::tandaiCatatan('Penerimaan', $catatan, $idPengguna),
                'status' => 'diterima', 'cara_terima' => $cara, 'diterima_pada' => now(), 'diterima_oleh' => $idPengguna,
            ]);
            foreach ($baris as $b) {
                $l->item()->create($b);
            }
            return $l;
        });
    }

    /**
     * Majukan satu langkah di papan proses. Kantong yang statusnya tak sesuai (sudah dimajukan petugas lain)
     * dilewati, bukan menggagalkan seluruhnya.
     *
     * @param  list<int>  $ids
     * @return array{dimajukan:int, dilewati:int}
     */
    public function majukan(array $ids, string $dari, int $idPengguna): array
    {
        $ke = Laundry::MAJU[$dari] ?? throw new AppException(422, 'Langkah tidak dikenal.');

        return DB::transaction(function () use ($ids, $dari, $ke, $idPengguna) {
            $baris = Laundry::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $sah = $baris->where('status', $dari);
            if ($sah->isNotEmpty()) {
                Laundry::whereIn('id', $sah->pluck('id'))->update(['status' => $ke, "{$ke}_pada" => now(), "{$ke}_oleh" => $idPengguna]);
                if ($ke === 'siap') {
                    $this->kabariSiap($sah->pluck('id')->all());
                }
            }

            return ['dimajukan' => $sah->count(), 'dilewati' => count($ids) - $sah->count()];
        });
    }

    /**
     * Kabar "siap diambil" ke wali — sejak 9 Des 2026 dikirim saat kantong SAMPAI di bagian penyerahan (`siap`), bukan
     * saat selesai dicuci. Paket 3: santri tertahan dikabari bahwa cucian sudah selesai TETAPI belum bisa diambil.
     *
     * @param  list<int>  $ids
     */
    private function kabariSiap(array $ids): void
    {
        $monitor = new MonitorLaundryService;
        foreach (Laundry::with(['item', 'santri.wali'])->whereNotNull('id_santri')->whereIn('id', $ids)->get() as $l) {
            if ($tahan = $monitor->tertahan($l->santri)) {
                $this->kabari($l, Teks::k('Cucian :nama selesai, tetapi tertahan', ['nama' => $l->santri->nama]),
                    Teks::k(':nomor sudah selesai dicuci, tetapi belum bisa diambil karena tunggakan kelebihan laundry :periode periode (Rp :nominal) sudah lewat jatuh tempo. Silakan lunasi di menu Tagihan.',
                        ['nomor' => $l->nomor, 'periode' => $tahan->jumlah, 'nominal' => number_format((float) $tahan->sisa, 0, ',', '.')]), 'laundry_tertahan');

                continue;
            }
            $this->kabari($l, Teks::k('Cucian :nama siap diambil', ['nama' => $l->santri->nama]),
                Teks::k(':nomor (:berat kg, :potong potong) sudah selesai dicuci dan bisa diambil di laundry.',
                    ['nomor' => $l->nomor, 'berat' => self::kg($l->berat), 'potong' => $l->jumlahPotong()]), 'laundry_selesai');
        }
    }

    /** Kantong santri yang siap diambil (`siap`) — dan yang belum, untuk diberitahukan di layar penyerahan. */
    public function untukDiserahkan(Santri|Karyawan $santri): Collection
    {
        return Laundry::with('item')->milik($santri)->whereIn('status', Laundry::BERJALAN)
            ->orderBy('diterima_pada')->get();
    }

    /**
     * Serahkan kantong-kantong `siap` (Siap Diambil) milik SATU santri. `$kembali` = [id_item => jumlah yang dikembalikan];
     * kurang dari yang diterima = ditandai kurang, dan catatannya wajib.
     *
     * @param  list<int>  $ids
     * @param  array<int|string, int|string>  $kembali
     */
    public function serahkan(Santri|Karyawan $santri, array $ids, array $kembali, ?string $catatan, string $cara, int $idPengguna, ?string $izin = null): int
    {
        if ($ids === []) {
            throw new AppException(422, 'Pilih kantong yang diserahkan.');
        }
        // Karyawan tak pernah tertahan: kelebihannya dipotong dari gaji, bukan ditagih.
        $tahan = $santri instanceof Santri ? (new MonitorLaundryService)->tertahan($santri) : null;
        $izin = trim((string) $izin);
        if ($tahan && $izin === '') {
            throw new AppException(423, "Cucian {$santri->nama} TERTAHAN: tunggakan kelebihan laundry {$tahan->jumlah} periode (Rp "
                .number_format((float) $tahan->sisa, 0, ',', '.').') sudah lewat jatuh tempo. Lunasi dulu, atau minta izin mendesak dari admin laundry.');
        }

        return DB::transaction(function () use ($santri, $ids, $kembali, $catatan, $cara, $idPengguna, $tahan, $izin) {
            $kantong = Laundry::with('item')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            foreach ($kantong as $l) {
                if ($santri instanceof Karyawan ? $l->kode_karyawan !== $santri->kode : (int) $l->id_santri !== (int) $santri->id) {
                    throw new AppException(422, "Kantong {$l->nomor} bukan milik {$santri->nama}.");
                }
                if ($l->status !== 'siap') {
                    throw new AppException(422, $l->status === 'selesai'
                        ? "Kantong {$l->nomor} belum sampai di bagian penyerahan — majukan dulu ke Siap Diambil."
                        : "Kantong {$l->nomor} berstatus \"{$l->labelStatus()}\" — hanya yang Siap Diambil yang bisa diserahkan.");
                }
            }
            if ($kantong->count() !== count(array_unique($ids))) {
                throw new AppException(404, 'Ada kantong yang tidak ditemukan.');
            }

            $adaKurang = false;
            foreach ($kantong as $l) {
                $kurangDiKantong = false;
                foreach ($l->item as $it) {
                    $n = array_key_exists($it->id, $kembali) ? (int) $kembali[$it->id] : $it->jumlah;
                    if ($n < 0 || $n > $it->jumlah) {
                        throw new AppException(422, "Jumlah {$it->namaLengkap()} yang dikembalikan harus antara 0 dan {$it->jumlah}.");
                    }
                    $it->update(['jumlah_kembali' => $n]);
                    $kurangDiKantong = $kurangDiKantong || $n < $it->jumlah;
                }
                $adaKurang = $adaKurang || $kurangDiKantong;
                $l->update(['status' => 'diserahkan', 'diserahkan_pada' => now(), 'diserahkan_oleh' => $idPengguna, 'cara_serah' => $cara,
                    'ada_kurang' => $kurangDiKantong, 'catatan_serah' => trim((string) $catatan) ?: null]);
            }
            if ($adaKurang && trim((string) $catatan) === '') {
                throw new AppException(422, 'Ada pakaian yang kurang — tulis catatan (mis. dicari dulu / diganti / sudah dikonfirmasi santri).');
            }
            if ($tahan) {
                \App\Support\Audit\Jejak::catat('izin_laundry_tertahan', ['modul' => 'laundry-izin', 'ref_jenis' => 'Santri', 'ref_id' => $santri->id,
                    'id_pengguna' => $idPengguna, 'detail' => ['santri' => $santri->nama, 'kantong' => $kantong->pluck('nomor')->all(), 'alasan' => $izin,
                        'tunggakan_periode' => $tahan->periode, 'tunggakan_rp' => (string) $tahan->sisa]]);
            }
            foreach ($santri instanceof Santri ? $kantong : [] as $l) {
                $l->setRelation('santri', $santri->loadMissing('wali'));
                $kurang = $l->item->filter(fn ($it) => $it->kurang() > 0)->map(fn ($it) => "{$it->namaLengkap()} {$it->kurang()}")->join(', ');
                $this->kabari($l, Teks::k('Cucian :nama sudah diserahkan', ['nama' => $santri->nama]), $kurang === ''
                    ? Teks::k(':nomor sudah diterima santri, lengkap :potong potong.', ['nomor' => $l->nomor, 'potong' => $l->jumlahPotong()])
                    : Teks::k(':nomor sudah diterima santri, tetapi ada pakaian yang kurang: :kurang. Catatan petugas: :catatan',
                        ['nomor' => $l->nomor, 'kurang' => $kurang, 'catatan' => trim((string) $catatan)]), 'laundry_diserahkan');
            }

            return $kantong->count();
        });
    }

    public function batalkan(Laundry $l, string $alasan, int $idPengguna): void
    {
        if (trim($alasan) === '') {
            throw new AppException(422, 'Tulis alasan pembatalan.');
        }
        DB::transaction(function () use ($l, $alasan, $idPengguna) {
            $kini = Laundry::whereKey($l->id)->lockForUpdate()->first()
                ?? throw new AppException(404, 'Kantong tidak ditemukan — mungkin sudah dihapus.');
            if (! in_array($kini->status, ['diterima', 'diperiksa'], true)) {
                throw new AppException(422, 'Hanya kantong yang belum dicuci (Diterima / Diperiksa) yang bisa dibatalkan.');
            }
            $this->assertBelumDitagih($kini);
            $kini->update(['status' => 'dibatalkan', 'dibatalkan_pada' => now(), 'dibatalkan_oleh' => $idPengguna, 'alasan_batal' => trim($alasan)]);
        });
    }

    /** Kabar ke keluarga (kategori push "Progress laundry"), disusun per orang dalam bahasanya. Tak pernah menggagalkan transaksi. */
    /** Awalan nomor kantong menurut pusat penerimaan: LDI (ikhwan), LDA (akhwat). */
    public static function awalanNomor(Santri|Karyawan $santri): string
    {
        return match (\App\Support\BagianLaundry::dariJk($santri->jenis_kelamin)) {
            'akhwat' => 'LDA',
            'ikhwan' => 'LDI',
            default => throw new AppException(422, "Jenis kelamin {$santri->nama} belum diisi, jadi belum masuk laundry ikhwan maupun akhwat. Lengkapi datanya dulu."),
        };
    }

    private function kabari(Laundry $l, Teks $judul, Teks $pesan, string $jenis): void
    {
        try {
            \App\Services\PortalWali\KabarWali::keKeluarga($l->santri?->wali, ["judul" => $judul, "pesan" => $pesan, "jenis" => $jenis,
                "ref_jenis" => "Laundry", "ref_id" => (string) $l->id, "id_santri" => $l->id_santri]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Kabar kuota SEKALI saat pemakaian bulan ini melewati 80% atau 100% kuota (bukan tiap setoran). */
    private function kabariKuota(Santri $santri, array $sebelum, array $sesudah): void
    {
        $kuota = (float) $sesudah['kuota'];
        if ($kuota <= 0) {
            return;
        }
        [$a, $b] = [(float) $sebelum['terpakai'] / $kuota, (float) $sesudah['terpakai'] / $kuota];
        $l = new Laundry(['id_santri' => $santri->id]);
        $l->setRelation('santri', $santri->loadMissing('wali'));
        if ($a <= 1 && $b > 1) {
            $this->kabari($l, Teks::k('Kuota laundry :nama terlampaui', ['nama' => $santri->nama]), $sesudah['perkiraan'] !== null
                ? Teks::k('Pemakaian bulan ini :terpakai kg dari kuota :kuota kg. Kelebihannya (perkiraan Rp :nominal) ditagih awal bulan depan.',
                    ['terpakai' => self::kg($sesudah['terpakai']), 'kuota' => self::kg($sesudah['kuota']), 'nominal' => number_format((float) $sesudah['perkiraan'], 0, ',', '.')])
                : Teks::k('Pemakaian bulan ini :terpakai kg dari kuota :kuota kg. Kelebihannya ditagih awal bulan depan.',
                    ['terpakai' => self::kg($sesudah['terpakai']), 'kuota' => self::kg($sesudah['kuota'])]), 'laundry_kuota');
        } elseif ($a < 0.8 && $b >= 0.8 && $b <= 1) {
            $this->kabari($l, Teks::k('Kuota laundry :nama hampir habis', ['nama' => $santri->nama]),
                Teks::k('Sisa kuota bulan ini :sisa kg dari :kuota kg.', ['sisa' => self::kg($sesudah['sisa']), 'kuota' => self::kg($sesudah['kuota'])]), 'laundry_kuota');
        }
    }

    private static function kg(string|float $kg): string
    {
        return rtrim(rtrim(number_format((float) $kg, 2, ',', '.'), '0'), ',');
    }

    /** Koreksi salah timbang — selama bulannya belum ditagih. Tercatat di jejak audit (lama → baru + alasan). */
    /**
     * MEJA PEMERIKSAAN (paket 1, 3 Nov 2026): timbang ulang + daftar pakaian (wajib) → `diperiksa`. Berat ulang inilah
     * yang dihitung kuota; berat penerimaan tetap di `berat_terima`. Kabar kuota dihitung ulang dari berat baru.
     *
     * @param  list<array{id_jenis_pakaian:int|string, jumlah:int|string}>  $item
     */
    /**
     * Catatan kantong diawali tahap & nama penulisnya (1 Des 2026, permintaan user): "[Pemeriksaan · Budi] Gamis robek".
     * Catatan penerimaan & pemeriksaan digabung dalam satu kolom, jadi tanpa awalan ini penulisnya tak terlacak.
     */
    public static function tandaiCatatan(string $tahap, ?string $catatan, int $idPengguna): ?string
    {
        $isi = trim((string) $catatan);
        if ($isi === '') {
            return null;
        }
        $nama = \App\Models\User::whereKey($idPengguna)->value('nama');

        return '['.$tahap.($nama ? ' · '.$nama : '').'] '.$isi;
    }

    public function periksa(Laundry $l, string $berat, array $item, ?string $catatan, int $idPengguna): Laundry
    {
        $baru = $this->beratSah($berat);
        $baris = $this->rapikanItem($item, sudahDipakai: $l->item()->pluck('id_jenis_pakaian')->filter()->all());
        $kuota = new TagihanLaundryService;

        return DB::transaction(function () use ($l, $baru, $baris, $catatan, $idPengguna, $kuota) {
            $kini = Laundry::with('santri.wali')->whereKey($l->id)->lockForUpdate()->firstOrFail();
            if ($kini->status !== 'diterima') {
                throw new AppException(422, "{$kini->nomor} berstatus \"{$kini->labelStatus()}\" — hanya kantong yang baru Diterima yang diperiksa.");
            }
            if (round((float) $kini->berat, 2) !== $baru) {
                $this->assertBelumDitagih($kini);
            }
            // Bulan kuota = bulan kantong DITERIMA (audit 10 Nov 2026: dulu bulan hari ini → kabar bulan lalu tak terkirim).
            $periode = $kini->diterima_pada->format('Y-m');
            $sebelum = $kuota->ringkas($kini->pemilik(), $periode, hanyaDiperiksa: true);
            $kini->item()->delete();
            foreach ($baris as $b) {
                $kini->item()->create($b);
            }
            $tambahan = (string) self::tandaiCatatan('Pemeriksaan', $catatan, $idPengguna);
            $kini->update(['berat' => $baru, 'status' => 'diperiksa', 'diperiksa_pada' => now(), 'diperiksa_oleh' => $idPengguna,
                'catatan' => $tambahan === '' ? $kini->catatan : trim(($kini->catatan ? $kini->catatan."\n" : '').$tambahan)]);
            if ($kini->santri) {
                $this->kabariKuota($kini->santri, $sebelum, $kuota->ringkas($kini->santri, $periode, hanyaDiperiksa: true));
            }

            return $kini->load('item');
        });
    }

    /**
     * UBAH DATA (paket 1): berat, daftar pakaian, catatan — sampai kantong diserahkan. Alasan wajib; isi lama & baru
     * dicatat di jejak audit. Berat terkunci bila kelebihan bulan itu sudah ditagih. Daftar pakaian wajib sejak diperiksa.
     *
     * @param  list<array{id_jenis_pakaian:int|string, jumlah:int|string}>  $item
     */
    public function ubah(Laundry $l, string $berat, array $item, ?string $catatan, string $alasan, int $idPengguna): void
    {
        $baru = $this->beratSah($berat);
        if (trim($alasan) === '') {
            throw new AppException(422, 'Tulis alasan perubahan data.');
        }

        DB::transaction(function () use ($l, $baru, $item, $catatan, $alasan, $idPengguna) {
            $kini = Laundry::with('item')->whereKey($l->id)->lockForUpdate()->firstOrFail();
            if (! in_array($kini->status, Laundry::BERJALAN, true)) {
                throw new AppException(422, "{$kini->nomor} sudah {$kini->labelStatus()} — datanya tak bisa diubah lagi.");
            }
            $baris = $this->rapikanItem($item, wajib: $kini->status !== 'diterima', sudahDipakai: $kini->item->pluck('id_jenis_pakaian')->filter()->all());
            $daftar = fn ($rows) => collect($rows)->map(fn ($b) => $b['nama_pakaian'].(filled($b['warna'] ?? null) ? " ({$b['warna']})" : '')." {$b['jumlah']}")->implode(', ');
            $lama = ['berat' => (string) $kini->berat, 'pakaian' => $daftar($kini->item->map->only(['nama_pakaian', 'warna', 'jumlah'])), 'catatan' => (string) $kini->catatan];
            $sesudah = ['berat' => number_format($baru, 2, '.', ''), 'pakaian' => $daftar($baris), 'catatan' => trim((string) $catatan)];
            $berubah = array_keys(array_filter($sesudah, fn ($v, $k) => $v !== $lama[$k], ARRAY_FILTER_USE_BOTH));
            if ($berubah === []) {
                throw new AppException(422, 'Tidak ada data yang berubah.');
            }
            if (in_array('berat', $berubah, true)) {
                $this->assertBelumDitagih($kini);
            }
            if (in_array('pakaian', $berubah, true)) {
                $kini->item()->delete();
                foreach ($baris as $b) {
                    $kini->item()->create($b);
                }
            }
            // Masih "diterima" = belum ada timbang ulang: koreksi berat juga membetulkan berat penerimaan (audit 10 Nov 2026,
            // dulu label & layar detail tetap memakai angka salah timbang).
            $kini->update(['berat' => $baru, 'catatan' => $sesudah['catatan'] ?: null]
                + ($kini->status === 'diterima' ? ['berat_terima' => $baru] : []));
            \App\Support\Audit\Jejak::catat('ubah_laundry', ['modul' => 'laundry', 'ref_jenis' => 'Laundry', 'ref_id' => $kini->id,
                'id_pengguna' => $idPengguna, 'detail' => ['nomor' => $kini->nomor, 'alasan' => trim($alasan)]
                    + collect($berubah)->mapWithKeys(fn ($k) => [$k => ['lama' => $lama[$k], 'baru' => $sesudah[$k]]])->all()]);
        });
    }

    /**
     * PINDAHKAN KANTONG ke santri lain (7 Des 2026) — salah pilih santri saat penerimaan manual. Hanya selama kantong
     * berjalan, ke santri AKTIF di bagian laundry yang sama (nomor LDI/LDA tetap benar) dan jenjangnya memakai laundry.
     * Ditolak bila kelebihan bulan itu sudah ditagih pada salah satu santri (beratnya sudah jadi tagihan wali).
     * Label yang sudah dicetak memuat nama lama → status cetaknya dikosongkan supaya dicetak ulang.
     */
    public function pindahSantri(Laundry $l, int $idSantriBaru, string $alasan, int $idPengguna): void
    {
        if (trim($alasan) === '') {
            throw new AppException(422, 'Tulis alasan pemindahan.');
        }

        DB::transaction(function () use ($l, $idSantriBaru, $alasan, $idPengguna) {
            $kini = Laundry::with('santri')->whereKey($l->id)->lockForUpdate()->firstOrFail();
            if (! in_array($kini->status, Laundry::BERJALAN, true)) {
                throw new AppException(422, "{$kini->nomor} sudah {$kini->labelStatus()} — tak bisa dipindahkan lagi.");
            }
            if ($kini->milikKaryawan()) {
                throw new AppException(422, 'Kantong milik karyawan tidak bisa dipindahkan ke santri. Batalkan lalu terima ulang.');
            }
            $baru = Santri::find($idSantriBaru) ?? throw new AppException(404, 'Santri tujuan tidak ditemukan.');
            $lama = $kini->santri;
            if ($baru->id === $kini->id_santri) {
                throw new AppException(422, "Kantong ini sudah tercatat atas {$baru->nama}.");
            }
            if ($baru->status !== 'aktif') {
                throw new AppException(422, "{$baru->nama} bukan santri aktif.");
            }
            if (\App\Support\BagianLaundry::dariJk($baru->jenis_kelamin) !== \App\Support\BagianLaundry::dariJk($lama?->jenis_kelamin)) {
                throw new AppException(422, "{$baru->nama} dilayani bagian laundry lain — kantong hanya bisa dipindah ke santri di bagian yang sama.");
            }
            if ($baru->kode_jenjang && in_array($baru->kode_jenjang, (new TagihanLaundryService)->jenjangTanpaLaundry(), true)) {
                throw new AppException(422, "{$baru->nama} di jenjang yang tidak memakai fasilitas laundry.");
            }
            $this->assertBelumDitagih($kini);
            if ((new TagihanLaundryService)->terkunci($baru->id, $kini->diterima_pada->format('Y-m'))) {
                throw new AppException(422, "Kelebihan laundry bulan {$kini->diterima_pada->format('m/Y')} {$baru->nama} sudah ditagih — kantong tak bisa dipindah ke santri ini.");
            }

            $kini->update(['id_santri' => $baru->id, 'label_dicetak_pada' => null]);
            $sebut = fn (?Santri $s) => $s ? trim("{$s->nama} ".($s->nis ? "({$s->nis})" : '')) : '—';
            \App\Support\Audit\Jejak::catat('ubah_laundry', ['modul' => 'laundry', 'ref_jenis' => 'Laundry', 'ref_id' => $kini->id,
                'id_pengguna' => $idPengguna, 'detail' => ['nomor' => $kini->nomor, 'alasan' => trim($alasan),
                    'santri' => ['lama' => $sebut($lama), 'baru' => $sebut($baru)]]]);
        });
    }

    private function beratSah(string $berat): float
    {
        $b = round((float) $berat, 2);
        if ($b <= 0 || $b > self::BERAT_MAKS) {
            throw new AppException(422, 'Berat harus lebih dari 0 dan paling banyak '.self::BERAT_MAKS.' kg — periksa lagi timbangannya.');
        }

        return $b;
    }

    /** Bulan yang kelebihannya sudah DITAGIH terkunci: angkanya sudah jadi tagihan wali. */
    private function assertBelumDitagih(Laundry $l): void
    {
        if (! (new TagihanLaundryService)->terkunci($l->pemilik(), $l->diterima_pada->format('Y-m'))) {
            return;
        }
        if ($l->milikKaryawan()) {
            throw new AppException(422, 'Kelebihan laundry bulan '.$l->diterima_pada->format('m/Y').' karyawan ini sudah diteruskan ke potongan gaji, jadi kantongnya terkunci. Kecualikan dulu di Kuota & Tagihan.');
        } else {
            throw new AppException(422, 'Kelebihan laundry bulan '.$l->diterima_pada->format('m/Y').' santri ini sudah ditagih — kantongnya terkunci. Koreksi lewat Koreksi Nominal Tagihan.');
        }
    }

    /**
     * Daftar pakaian WAJIB (keputusan user): minimal satu baris, jenis aktif, jumlah 1–200; jenis yang sama digabung.
     *
     * @return list<array{id_jenis_pakaian:int, nama_pakaian:string, jumlah:int}>
     */
    private function rapikanItem(array $item, bool $wajib = true, array $sudahDipakai = []): array
    {
        // Digabung per (jenis, warna) — warna opsional & diketik bebas (1 Des 2026); "Hitam" = "hitam ".
        $gabung = [];
        foreach ($item as $b) {
            $id = (int) ($b['id_jenis_pakaian'] ?? 0);
            $n = (int) ($b['jumlah'] ?? 0);
            $warna = mb_substr(preg_replace('/\s+/u', ' ', trim((string) ($b['warna'] ?? ''))), 0, 50);
            if ($id === 0 && $n === 0) {
                continue; // baris kosong di formulir
            }
            if ($id === 0 || $n < 1 || $n > 200) {
                throw new AppException(422, 'Setiap baris pakaian butuh jenis dan jumlah (1–200).');
            }
            $kunci = $id.'|'.mb_strtolower($warna);
            $gabung[$kunci] ??= ['id' => $id, 'warna' => $warna === '' ? null : $warna, 'jumlah' => 0];
            $gabung[$kunci]['jumlah'] += $n;
        }
        // Batas 1–200 juga berlaku SESUDAH digabung (audit 1 Des 2026: 150 + 100 baris kembar dulu lolos jadi 250).
        foreach ($gabung as $g) {
            if ($g['jumlah'] > 200) {
                throw new AppException(422, 'Jumlah satu jenis pakaian (dengan warna yang sama) paling banyak 200.');
            }
        }
        if ($gabung === []) {
            if (! $wajib) {
                return [];
            }
            throw new AppException(422, 'Daftar pakaian wajib diisi — catat jenis dan jumlah tiap pakaian.');
        }
        // Jenis nonaktif tetap sah bila memang sudah ada di kantong ini (audit 10 Nov 2026).
        $idJenis = array_values(array_unique(array_column($gabung, 'id')));
        $jenis = JenisPakaianLaundry::whereIn('id', $idJenis)
            ->where(fn ($q) => $q->where('aktif', true)->orWhereIn('id', $sudahDipakai ?: [0]))->pluck('nama', 'id');
        if ($jenis->count() !== count($idJenis)) {
            throw new AppException(422, 'Ada jenis pakaian yang tidak dikenal atau sudah nonaktif.');
        }

        return array_values(array_map(fn ($g) => ['id_jenis_pakaian' => $g['id'], 'nama_pakaian' => $jenis[$g['id']], 'warna' => $g['warna'], 'jumlah' => $g['jumlah']], $gabung));
    }
}
