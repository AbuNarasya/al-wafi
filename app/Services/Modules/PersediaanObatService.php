<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\MutasiObatKlinik;
use App\Models\ObatKlinik;
use App\Models\StokObatKlinik;
use App\Support\Audit\Jejak;
use App\Support\BagianKlinik;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PERSEDIAAN OBAT KLINIK (keputusan user 17 Des 2026) — jumlah saja, tanpa jurnal.
 *
 * Daftar obat BERSAMA; stok, stok minimal, dan kartu stok PER KLINIK (ikhwan/akhwat). Satu pintu untuk semua perubahan
 * stok: `mutasi()` mengunci baris stok klinik itu, menolak stok minus ("tersisa X"), menulis kartu stok dengan saldo
 * sesudahnya. Keluar ke santri dipanggil KlinikService di dalam transaksi kunjungan (klinik = jenis kelamin santri).
 * Hak akses diperiksa di controller (BagianKlinik), bukan di sini.
 */
class PersediaanObatService
{
    /** @param array{nama:string, satuan:string, keterangan?:string|null, aktif?:bool} $d */
    public function simpanObat(array $d, ?ObatKlinik $obat = null): ObatKlinik
    {
        $nama = trim($d['nama']);
        $kembar = ObatKlinik::whereRaw('lower(trim(nama)) = ?', [mb_strtolower($nama)])
            ->when($obat, fn ($q) => $q->whereKeyNot($obat->id))->exists();
        if ($kembar) {
            throw new AppException(422, "Obat \"{$nama}\" sudah ada di daftar.");
        }
        $isi = ['nama' => $nama, 'satuan' => trim($d['satuan']), 'keterangan' => $d['keterangan'] ?? null, 'aktif' => (bool) ($d['aktif'] ?? true)];
        if ($obat) {
            $obat->update($isi);

            return $obat;
        }

        return ObatKlinik::create($isi);
    }

    public function aturMinimal(int $idObat, string $klinik, int $minimal): StokObatKlinik
    {
        $s = $this->barisStok($idObat, $klinik);
        $s->update(['stok_minimal' => max(0, $minimal)]);

        return $s;
    }

    public function masuk(int $idObat, string $klinik, int $jumlah, string $tanggal, ?string $kedaluwarsa, ?string $keterangan, int $idPengguna): MutasiObatKlinik
    {
        $this->wajibPositif($jumlah);

        return $this->mutasi($idObat, $klinik, 'masuk', $jumlah, $idPengguna,
            ['tanggal' => $tanggal, 'kedaluwarsa' => $kedaluwarsa, 'keterangan' => $keterangan]);
    }

    public function keluarKaryawan(int $idObat, string $klinik, int $jumlah, string $namaKaryawan, ?string $keluhan, string $tanggal, int $idPengguna): MutasiObatKlinik
    {
        $this->wajibPositif($jumlah);
        if (trim($namaKaryawan) === '') {
            throw new AppException(422, 'Nama karyawan wajib diisi.');
        }

        return $this->mutasi($idObat, $klinik, 'keluar_karyawan', -$jumlah, $idPengguna,
            ['tanggal' => $tanggal, 'nama_karyawan' => trim($namaKaryawan), 'keluhan' => $keluhan]);
    }

    /** Rusak, kedaluwarsa, atau koreksi hitung fisik — $jumlah bertanda (+ tambah, − kurang), alasan wajib. */
    public function sesuaikan(int $idObat, string $klinik, int $jumlah, string $alasan, string $tanggal, int $idPengguna): MutasiObatKlinik
    {
        if ($jumlah === 0) {
            throw new AppException(422, 'Jumlah penyesuaian tidak boleh nol.');
        }
        if (trim($alasan) === '') {
            throw new AppException(422, 'Alasan penyesuaian wajib diisi.');
        }
        $m = $this->mutasi($idObat, $klinik, 'penyesuaian', $jumlah, $idPengguna, ['tanggal' => $tanggal, 'keterangan' => trim($alasan)]);
        Jejak::catat('penyesuaian_obat_klinik', ['modul' => BagianKlinik::BAGIAN[$klinik]['modul'], 'ref_jenis' => 'ObatKlinik', 'ref_id' => $idObat,
            'id_pengguna' => $idPengguna, 'detail' => ['klinik' => $klinik, 'jumlah' => $jumlah, 'alasan' => trim($alasan), 'saldo' => $m->saldo_sesudah]]);

        return $m;
    }

    /** Pindah stok antar klinik — dua baris kartu stok dalam satu transaksi. @return array{0:MutasiObatKlinik,1:MutasiObatKlinik} */
    public function pindah(int $idObat, string $dari, string $ke, int $jumlah, ?string $keterangan, string $tanggal, int $idPengguna): array
    {
        $this->wajibPositif($jumlah);
        if ($dari === $ke) {
            throw new AppException(422, 'Klinik asal dan tujuan harus berbeda.');
        }

        return DB::transaction(function () use ($idObat, $dari, $ke, $jumlah, $keterangan, $tanggal, $idPengguna) {
            $ket = trim((string) $keterangan);
            $keluar = $this->mutasi($idObat, $dari, 'pindah', -$jumlah, $idPengguna,
                ['tanggal' => $tanggal, 'keterangan' => trim('Ke '.BagianKlinik::label($ke).($ket !== '' ? " — {$ket}" : ''))]);
            $masuk = $this->mutasi($idObat, $ke, 'pindah', $jumlah, $idPengguna,
                ['tanggal' => $tanggal, 'keterangan' => trim('Dari '.BagianKlinik::label($dari).($ket !== '' ? " — {$ket}" : ''))]);

            return [$keluar, $masuk];
        });
    }

    /** Dipanggil KlinikService di dalam transaksi kunjungan. */
    public function keluarSantri(int $idObat, string $klinik, int $jumlah, int $idKunjungan, int $idPengguna): MutasiObatKlinik
    {
        $this->wajibPositif($jumlah);

        return $this->mutasi($idObat, $klinik, 'keluar_santri', -$jumlah, $idPengguna,
            ['tanggal' => now('Asia/Jakarta')->toDateString(), 'id_kunjungan' => $idKunjungan]);
    }

    /** Obat aktif beserta stok di satu klinik (untuk pilihan di Catat Kunjungan). */
    public static function stokKlinik(string $klinik): Collection
    {
        $stok = StokObatKlinik::where('klinik', $klinik)->pluck('stok', 'id_obat');

        return ObatKlinik::where('aktif', true)->orderBy('nama')->get(['id', 'nama', 'satuan'])
            ->each(fn ($o) => $o->setAttribute('stok', (int) ($stok[$o->id] ?? 0)));
    }

    /** @param list<string> $klinik  Stok ≤ minimal pada obat aktif. */
    public static function menipis(array $klinik): Collection
    {
        return StokObatKlinik::with('obat')->whereIn('klinik', $klinik)->where('stok_minimal', '>', 0)
            ->whereColumn('stok', '<=', 'stok_minimal')->whereHas('obat', fn ($q) => $q->where('aktif', true))->get()
            ->sortBy(fn ($s) => $s->obat->nama)->values();
    }

    /**
     * @param  list<string>  $klinik
     *                                Stok masuk yang kedaluwarsa dalam $hari ke depan (atau sudah lewat) untuk obat yang masih ada stoknya di klinik
     *                                itu — peringatan saja; stok tidak dipecah per batch.
     */
    public static function segeraKedaluwarsa(array $klinik, int $hari = 30): Collection
    {
        return MutasiObatKlinik::with('obat')->where('jenis', 'masuk')->whereIn('klinik', $klinik)->whereNotNull('kedaluwarsa')
            ->where('kedaluwarsa', '<=', today()->addDays($hari))
            ->whereExists(fn ($q) => $q->from('stok_obat_klinik as s')->whereColumn('s.id_obat', 'mutasi_obat_klinik.id_obat')
                ->whereColumn('s.klinik', 'mutasi_obat_klinik.klinik')->where('s.stok', '>', 0))
            ->whereHas('obat', fn ($q) => $q->where('aktif', true))
            ->orderBy('kedaluwarsa')->get();
    }

    private function mutasi(int $idObat, string $klinik, string $jenis, int $jumlah, int $idPengguna, array $isi): MutasiObatKlinik
    {
        if (! isset(BagianKlinik::BAGIAN[$klinik])) {
            throw new AppException(422, 'Klinik tidak dikenal.');
        }

        return DB::transaction(function () use ($idObat, $klinik, $jenis, $jumlah, $idPengguna, $isi) {
            $obat = ObatKlinik::find($idObat) ?? throw new AppException(404, 'Obat tidak ditemukan.');
            if (! $obat->aktif && $jumlah < 0 && ! in_array($jenis, ['penyesuaian', 'pindah'], true)) {
                throw new AppException(422, "Obat \"{$obat->nama}\" nonaktif.");
            }
            $this->barisStok($idObat, $klinik);
            $stok = StokObatKlinik::where('id_obat', $idObat)->where('klinik', $klinik)->lockForUpdate()->first();
            $saldo = $stok->stok + $jumlah;
            if ($saldo < 0) {
                throw new AppException(422, "Stok {$obat->nama} di ".BagianKlinik::label($klinik)." tidak cukup: tersisa {$stok->stok} {$obat->satuan}, diminta ".abs($jumlah).'.');
            }
            $stok->update(['stok' => $saldo]);

            return MutasiObatKlinik::create($isi + ['id_obat' => $obat->id, 'klinik' => $klinik, 'jenis' => $jenis, 'jumlah' => $jumlah,
                'saldo_sesudah' => $saldo, 'dicatat_oleh' => $idPengguna]);
        });
    }

    private function barisStok(int $idObat, string $klinik): StokObatKlinik
    {
        // insertOrIgnore: aman bila dua petugas menyentuh obat yang sama pertama kali bersamaan (unik id_obat+klinik).
        StokObatKlinik::insertOrIgnore(['id_obat' => $idObat, 'klinik' => $klinik, 'stok' => 0, 'stok_minimal' => 0,
            'created_at' => now(), 'updated_at' => now()]);

        return StokObatKlinik::where('id_obat', $idObat)->where('klinik', $klinik)->first();
    }

    private function wajibPositif(int $jumlah): void
    {
        if ($jumlah <= 0) {
            throw new AppException(422, 'Jumlah harus lebih dari nol.');
        }
    }
}
