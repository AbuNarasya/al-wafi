<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BusinessUnit;
use App\Models\Hrd\KaryawanKeluar;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\Kontrak;
use App\Models\Karyawan;
use App\Models\User;
use App\Services\Impor\ImporSaldoAwal;
use App\Support\Akses;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * IMPOR MASSAL DATA PEGAWAI (HRD Fase 2) dari CSV hasil "Simpan sebagai CSV" di Excel.
 *
 * Alurnya sama dengan Impor Data Awal: unduh template → isi → unggah → PRATINJAU → Impor.
 *  - Kode sudah ada → baris MEMPERBARUI; SEL KOSONG = tidak diubah (bukan dikosongkan).
 *  - Kode baru → karyawan baru (nama wajib).
 *  - Kolom rekening & NPWP hanya diterima bila brankas HRD sedang terbuka.
 *  - Kolom kontrak & alasan keluar (KOLOM_PROFIL) milik profil kepegawaian: butuh hak `hrd-kepegawaian`.
 *    Satu baris = satu kontrak; kontrak dengan tanggal mulai sama diperbarui, selain itu ditambahkan.
 * Semua perubahan lewat DataKaryawan::simpan(sumber 'impor') → tercatat di riwayat.
 *
 * Isi berkas di antara pratinjau dan impor disimpan TERENKRIPSI: dengan kunci data brankas bila memuat
 * kolom rahasia, selain itu dengan APP_KEY. Berkas sementara dihapus sesudah impor / dibatalkan.
 */
final class ImporKaryawan
{
    public const SESI = 'hrd_impor_karyawan';

    private const FOLDER = 'hrd-impor';

    /** Kolom yang isinya masuk ke profil kepegawaian, bukan ke data dasar karyawan. */
    private const KOLOM_PROFIL = ['alasan_keluar', 'catatan_keluar', 'kontrak_nomor', 'kontrak_jenis', 'kontrak_mulai', 'kontrak_selesai'];

    /** Nomor kontrak wajib di tabelnya; yang tak diketahui saat impor diberi tanda ini. */
    public const TANPA_NOMOR = 'Belum dicatat';

    /** @return array<string,array{wajib:bool,contoh:string,ket:string}> */
    public static function kolom(): array
    {
        return [
            'kode' => ['wajib' => true, 'contoh' => 'K001', 'ket' => 'Kode / NIK pegawai. Sudah ada → diperbarui; baru → ditambahkan.'],
            'nama' => ['wajib' => false, 'contoh' => 'Ahmad Fauzi', 'ket' => 'Wajib untuk pegawai baru.'],
            'jabatan' => ['wajib' => false, 'contoh' => 'Guru Tahfidz', 'ket' => ''],
            'bagian' => ['wajib' => false, 'contoh' => 'B001', 'ket' => 'Kode atau nama bagian.'],
            'status' => ['wajib' => false, 'contoh' => 'aktif', 'ket' => 'aktif / nonaktif. Pegawai baru tanpa isian → aktif.'],
            'tanggal_masuk' => ['wajib' => false, 'contoh' => '2020-07-01', 'ket' => 'TTTT-BB-HH atau HH/BB/TTTT.'],
            'tanggal_keluar' => ['wajib' => false, 'contoh' => '', 'ket' => 'TTTT-BB-HH atau HH/BB/TTTT.'],
            'status_kepegawaian' => ['wajib' => false, 'contoh' => 'tetap', 'ket' => implode(' / ', array_keys(Karyawan::STATUS_KEPEGAWAIAN)).'.'],
            'golongan' => ['wajib' => false, 'contoh' => 'III/a', 'ket' => ''],
            'unit' => ['wajib' => false, 'contoh' => 'U001', 'ket' => 'Kode atau nama unit bisnis.'],
            'jenis_kelamin' => ['wajib' => false, 'contoh' => 'L', 'ket' => 'L / P.'],
            'status_ptkp' => ['wajib' => false, 'contoh' => 'K/1', 'ket' => implode(' ', Karyawan::STATUS_PTKP).'.'],
            'no_bpjs_kesehatan' => ['wajib' => false, 'contoh' => '0001234567890', 'ket' => 'Ketik sebagai teks di Excel supaya nol di depan tak hilang.'],
            'no_bpjs_ketenagakerjaan' => ['wajib' => false, 'contoh' => '12345678901', 'ket' => ''],
            'alasan_keluar' => ['wajib' => false, 'contoh' => '', 'ket' => 'Untuk yang sudah berhenti: '.implode(' / ', KaryawanKeluar::ALASAN).'.'],
            'catatan_keluar' => ['wajib' => false, 'contoh' => '', 'ket' => 'Penjelasan alasan berhenti.'],
            'kontrak_nomor' => ['wajib' => false, 'contoh' => '', 'ket' => 'Nomor surat perjanjian. Kosong → "'.self::TANPA_NOMOR.'".'],
            'kontrak_jenis' => ['wajib' => false, 'contoh' => '', 'ket' => implode(' / ', array_keys(Kontrak::JENIS)).'. Kosong → mengikuti status kepegawaian.'],
            'kontrak_mulai' => ['wajib' => false, 'contoh' => '', 'ket' => 'Kontrak dengan tanggal mulai sama diperbarui; tanggal lain menjadi kontrak baru.'],
            'kontrak_selesai' => ['wajib' => false, 'contoh' => '', 'ket' => 'Wajib untuk kontrak baru, kecuali jenisnya tetap.'],
            'nik_ktp' => ['wajib' => false, 'contoh' => '', 'ket' => 'RAHASIA — 16 angka, ketik sebagai teks di Excel supaya angkanya tak berubah.'],
            'npwp' => ['wajib' => false, 'contoh' => '', 'ket' => 'RAHASIA — hanya diterima saat brankas HRD terbuka.'],
            'nama_bank' => ['wajib' => false, 'contoh' => '', 'ket' => 'RAHASIA.'],
            'no_rekening' => ['wajib' => false, 'contoh' => '', 'ket' => 'RAHASIA.'],
            'atas_nama_rekening' => ['wajib' => false, 'contoh' => '', 'ket' => 'RAHASIA.'],
        ];
    }

    public static function template(): string
    {
        $kolom = self::kolom();
        $f = fopen('php://memory', 'r+');
        fputcsv($f, array_keys($kolom), ',', '"', '\\');
        fputcsv($f, array_map(fn ($d) => $d['contoh'], $kolom), ',', '"', '\\');
        rewind($f);
        $isi = stream_get_contents($f);
        fclose($f);

        return "\xEF\xBB\xBF".$isi;
    }

    /**
     * Baca berkas unggahan, simpan terenkripsi, kembalikan pratinjaunya.
     *
     * @return array<string,mixed>
     */
    public static function unggah(string $path, string $namaBerkas): array
    {
        self::buang();
        $rows = (new ImporSaldoAwal)->baca($path);
        if (self::adaIsi($rows, self::KOLOM_PROFIL) && ! (Akses::boleh('hrd-kepegawaian', 'buat') && Akses::boleh('hrd-kepegawaian', 'ubah'))) {
            return ['galat' => 'Berkas memuat kontrak atau alasan keluar. Mengimpornya butuh hak Profil Karyawan, Jabatan & Kontrak (HRD) (Buat dan Ubah). Kosongkan kolom itu, atau mintalah haknya.'];
        }
        $rahasia = self::adaIsi($rows, array_keys(KaryawanRahasia::KOLOM));
        if ($rahasia && ! BrankasHrd::terbuka()) {
            return ['galat' => 'Berkas memuat kolom rekening / NPWP yang terisi, sedangkan brankas gaji Anda terkunci. Buka brankas dulu, atau kosongkan kolom rahasianya.'];
        }

        $json = json_encode($rows, JSON_UNESCAPED_UNICODE);
        $token = Str::random(40);
        Storage::disk('local')->put(self::FOLDER."/{$token}.bin", $rahasia ? BrankasHrd::enkripsi($json) : Crypt::encryptString($json));
        session([self::SESI => ['token' => $token, 'rahasia' => $rahasia, 'berkas' => $namaBerkas]]);

        return self::periksa($rows) + ['berkas' => $namaBerkas, 'rahasia' => $rahasia];
    }

    /** Pratinjau berkas yang sedang ditahan (null bila tak ada). @return array<string,mixed>|null */
    public static function pratinjauTertahan(): ?array
    {
        $rows = self::rowsTertahan();
        if ($rows === null) {
            return null;
        }
        $s = session(self::SESI);

        return self::periksa($rows) + ['berkas' => $s['berkas'], 'rahasia' => $s['rahasia']];
    }

    /** @return array{baru:int,ubah:int} */
    public static function jalankan(User $oleh): array
    {
        $rows = self::rowsTertahan();
        if ($rows === null) {
            throw new AppException(422, 'Tak ada berkas impor yang menunggu — unggah ulang.');
        }
        // Satu transaksi: brankas yang terkunci di tengah jalan membatalkan SEMUA, bukan setengah berkas.
        $n = DB::transaction(function () use ($rows, $oleh) {
            $n = ['baru' => 0, 'ubah' => 0];
            foreach (self::periksa($rows)['baris'] as $b) {
                if (! in_array($b['status'], ['baru', 'ubah'], true)) {
                    continue;
                }
                self::simpanBaris($b, $oleh);
                $n[$b['status']]++;
            }

            return $n;
        });
        self::buang();

        return $n;
    }

    /** Simpan satu baris hasil periksa() yang berstatus baru / ubah. @param array<string,mixed> $b */
    public static function simpanBaris(array $b, ?User $oleh): void
    {
        $k = $b['status'] === 'baru' ? null : Karyawan::findOrFail($b['kode']);
        $k = DataKaryawan::simpan($k, $b['data'], $b['rahasia'] ?: null, $oleh, 'impor');
        if ($b['kontrak']) {
            ProfilKaryawan::imporKontrak($k, $b['kontrak'], $oleh);
        }
        if ($b['keluar']) {
            ProfilKaryawan::imporAlasanKeluar($k, $b['keluar'], $oleh);
        }
    }

    public static function buang(): void
    {
        $s = session(self::SESI);
        if (is_array($s) && isset($s['token'])) {
            Storage::disk('local')->delete(self::FOLDER."/{$s['token']}.bin");
        }
        session()->forget(self::SESI);
    }

    /** @return list<array<string,string>>|null */
    private static function rowsTertahan(): ?array
    {
        $s = session(self::SESI);
        if (! is_array($s) || ! preg_match('/^[A-Za-z0-9]{40}$/', (string) ($s['token'] ?? ''))) {
            return null;
        }
        $isi = Storage::disk('local')->get(self::FOLDER."/{$s['token']}.bin");
        if ($isi === null) {
            return null;
        }
        $json = $s['rahasia'] ? BrankasHrd::dekripsi($isi) : Crypt::decryptString($isi);

        return json_decode($json, true);
    }

    /**
     * @param  list<array<string,string>>  $rows
     * @param  list<string>  $kolom
     */
    private static function adaIsi(array $rows, array $kolom): bool
    {
        foreach ($rows as $r) {
            foreach ($kolom as $c) {
                if (trim((string) ($r[$c] ?? '')) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<array<string,string>>  $rows
     * @return array{kolom_hilang:list<string>,kolom_asing:list<string>,baris:list<array<string,mixed>>,jumlah:array<string,int>}
     */
    public static function periksa(array $rows): array
    {
        $judul = array_keys($rows[0] ?? []);
        $hilang = in_array('kode', $judul, true) ? [] : ['kode'];
        $asing = array_values(array_diff($judul, array_keys(self::kolom())));

        $bagian = self::peta(Bagian::query()->get(['kode_bagian', 'nama_bagian']), 'kode_bagian', 'nama_bagian');
        $unit = self::peta(BusinessUnit::query()->get(['kode_unit', 'nama_unit']), 'kode_unit', 'nama_unit');
        $ada = Karyawan::query()->get()->keyBy('kode');
        $kontrakAda = Kontrak::query()->get()->groupBy('kode_karyawan');
        $keluarAda = KaryawanKeluar::query()->get()->keyBy('kode_karyawan');
        $dilihat = [];
        $baris = [];

        foreach ($rows as $i => $r) {
            $nomor = $i + 2; // baris 1 = judul
            $kode = trim((string) ($r['kode'] ?? ''));
            $masalah = [];
            $data = [];
            $rahasia = [];

            if ($kode === '') {
                $masalah[] = 'kode kosong';
            } elseif (isset($dilihat[$kode])) {
                $masalah[] = "kode kembar dengan baris {$dilihat[$kode]}";
            } elseif (mb_strlen($kode) > 50) {
                $masalah[] = 'kode lebih dari 50 karakter';
            }
            $dilihat[$kode] ??= $nomor;
            $k = $ada->get($kode);
            if (! $k) {
                $data['kode'] = $kode;
            }

            $isi = fn (string $c) => trim((string) ($r[$c] ?? ''));

            foreach (['nama' => 255, 'jabatan' => 255, 'golongan' => 50, 'no_bpjs_kesehatan' => 30, 'no_bpjs_ketenagakerjaan' => 30] as $c => $maks) {
                if ($isi($c) !== '') {
                    mb_strlen($isi($c)) > $maks ? $masalah[] = "{$c} lebih dari {$maks} karakter" : $data[$c] = $isi($c);
                }
            }
            if (! $k && ! isset($data['nama'])) {
                $masalah[] = 'nama wajib untuk pegawai baru';
            }
            if ($isi('bagian') !== '') {
                ($v = $bagian[mb_strtolower($isi('bagian'))] ?? null) ? $data['kode_bagian'] = $v : $masalah[] = "bagian \"{$isi('bagian')}\" tidak dikenal";
            }
            if ($isi('unit') !== '') {
                ($v = $unit[mb_strtolower($isi('unit'))] ?? null) ? $data['kode_unit'] = $v : $masalah[] = "unit \"{$isi('unit')}\" tidak dikenal";
            }
            if ($isi('status') !== '') {
                in_array($v = mb_strtolower($isi('status')), ['aktif', 'nonaktif'], true) ? $data['status'] = $v : $masalah[] = 'status harus aktif / nonaktif';
            } elseif (! $k) {
                $data['status'] = 'aktif';
            }
            foreach (['tanggal_masuk', 'tanggal_keluar'] as $c) {
                if ($isi($c) !== '') {
                    ($v = self::tanggal($isi($c))) ? $data[$c] = $v : $masalah[] = "{$c} \"{$isi($c)}\" bukan tanggal";
                }
            }
            if ($isi('status_kepegawaian') !== '') {
                ($v = self::cocokPilihan($isi('status_kepegawaian'), Karyawan::STATUS_KEPEGAWAIAN)) ? $data['status_kepegawaian'] = $v : $masalah[] = 'status_kepegawaian tidak dikenal';
            }
            if ($isi('jenis_kelamin') !== '') {
                ($v = self::cocokPilihan($isi('jenis_kelamin'), Karyawan::JENIS_KELAMIN)) ? $data['jenis_kelamin'] = $v : $masalah[] = 'jenis_kelamin harus L / P';
            }
            if ($isi('status_ptkp') !== '') {
                $v = strtoupper(str_replace(' ', '', $isi('status_ptkp')));
                in_array($v, Karyawan::STATUS_PTKP, true) ? $data['status_ptkp'] = $v : $masalah[] = 'status_ptkp tidak dikenal';
            }
            foreach (array_keys(KaryawanRahasia::KOLOM) as $c) {
                if ($isi($c) !== '') {
                    if (mb_strlen($isi($c)) > 255) {
                        $masalah[] = "{$c} terlalu panjang";
                    } elseif ($c === 'email' && ! filter_var($isi($c), FILTER_VALIDATE_EMAIL)) {
                        $masalah[] = 'email tidak sah';
                    } elseif ($c === 'nik_ktp' && ! preg_match('/^\d{16}$/', $isi($c))) {
                        $masalah[] = 'nik_ktp harus 16 angka (ketik sebagai teks di Excel)';
                    } else {
                        $rahasia[$c] = $c === 'email' ? mb_strtolower($isi($c)) : $isi($c);
                    }
                }
            }
            $masuk = $data['tanggal_masuk'] ?? DataKaryawan::normal($k?->tanggal_masuk);
            $keluar = $data['tanggal_keluar'] ?? DataKaryawan::normal($k?->tanggal_keluar);
            if ($masuk && $keluar && $keluar < $masuk) {
                $masalah[] = 'tanggal_keluar sebelum tanggal_masuk';
            }

            $kontrakLama = null;
            $kontrak = self::bacaKontrak($isi, $kontrakAda->get($kode), $data['status_kepegawaian'] ?? $k?->status_kepegawaian, $masalah, $kontrakLama);
            $keluarLama = $keluarAda->get($kode);
            $keluarBaru = [];
            if ($isi('alasan_keluar') !== '') {
                ($v = self::cocokPilihan($isi('alasan_keluar'), KaryawanKeluar::ALASAN)) ? $keluarBaru['alasan'] = $v : $masalah[] = 'alasan_keluar tidak dikenal';
            }
            if ($isi('catatan_keluar') !== '') {
                mb_strlen($isi('catatan_keluar')) > 1000 ? $masalah[] = 'catatan_keluar lebih dari 1000 karakter' : $keluarBaru['catatan'] = $isi('catatan_keluar');
            }
            if (isset($keluarBaru['catatan']) && ! isset($keluarBaru['alasan']) && ! $keluarLama && $isi('alasan_keluar') === '') {
                $masalah[] = 'catatan_keluar butuh alasan_keluar';
            }
            if ($keluarBaru && ($data['status'] ?? $k?->status) === 'aktif' && ! $keluar) {
                $masalah[] = 'alasan_keluar hanya untuk yang nonaktif atau punya tanggal_keluar';
            }

            $berubah = [];
            if (! $masalah && $k) {
                foreach ($data as $c => $v) {
                    if (DataKaryawan::normal($k->getAttribute($c)) !== $v) {
                        $berubah[] = $c;
                    }
                }
                $berubah = array_merge($berubah, array_keys($rahasia)); // nilai lama rahasia tak dibuka di pratinjau
            }
            $berubah = array_map(fn ($c) => DataKaryawan::label($c), $berubah);
            if ($kontrak && (! $kontrakLama || (clone $kontrakLama)->fill($kontrak)->isDirty())) {
                $berubah[] = $kontrakLama ? 'Kontrak' : 'Kontrak baru';
            } else {
                $kontrak = [];
            }
            if ($keluarBaru && (! $keluarLama || (clone $keluarLama)->fill($keluarBaru)->isDirty())) {
                $berubah[] = 'Alasan keluar';
            } else {
                $keluarBaru = [];
            }

            $baris[] = [
                'nomor' => $nomor,
                'kode' => $kode,
                'nama' => $data['nama'] ?? $k?->nama ?? '',
                'status' => $masalah ? 'masalah' : (! $k ? 'baru' : ($berubah ? 'ubah' : 'sama')),
                'alasan' => implode('; ', $masalah),
                'berubah' => $berubah,
                'data' => $data,
                'rahasia' => $rahasia,
                'kontrak' => $kontrak,
                'keluar' => $keluarBaru,
            ];
        }

        $jumlah = array_count_values(array_column($baris, 'status')) + ['baru' => 0, 'ubah' => 0, 'sama' => 0, 'masalah' => 0];

        return ['kolom_hilang' => $hilang, 'kolom_asing' => $asing, 'baris' => $baris, 'jumlah' => $jumlah];
    }

    /**
     * Isian kontrak satu baris. $lama diisi kontrak bertanggal mulai sama (yang akan diperbarui), bila ada.
     *
     * @param  \Closure(string):string  $isi
     * @param  list<string>  $masalah
     * @return array<string,?string>
     */
    private static function bacaKontrak(\Closure $isi, ?\Illuminate\Support\Collection $ada, ?string $kepegawaian, array &$masalah, ?Kontrak &$lama): array
    {
        $mulai = $isi('kontrak_mulai');
        if ($mulai === '') {
            if ($isi('kontrak_nomor').$isi('kontrak_jenis').$isi('kontrak_selesai') !== '') {
                $masalah[] = 'kontrak_mulai kosong';
            }

            return [];
        }
        $jumlah = count($masalah);
        $d = ['mulai' => self::tanggal($mulai)];
        if (! $d['mulai']) {
            $masalah[] = "kontrak_mulai \"{$mulai}\" bukan tanggal";
        }
        $lama = $ada?->first(fn ($r) => $r->mulai->format('Y-m-d') === $d['mulai']);
        if ($isi('kontrak_nomor') !== '') {
            mb_strlen($isi('kontrak_nomor')) > 100 ? $masalah[] = 'kontrak_nomor lebih dari 100 karakter' : $d['nomor'] = $isi('kontrak_nomor');
        } elseif (! $lama) {
            $d['nomor'] = self::TANPA_NOMOR;
        }
        if ($isi('kontrak_jenis') !== '') {
            ($v = self::cocokPilihan($isi('kontrak_jenis'), Kontrak::JENIS)) ? $d['jenis'] = $v : $masalah[] = 'kontrak_jenis tidak dikenal';
        } elseif (! $lama) {
            $d['jenis'] = isset(Kontrak::JENIS[$kepegawaian]) ? $kepegawaian : 'pkwt'; // status "kontrak" = PKWT
        }
        if ($isi('kontrak_selesai') !== '') {
            ($v = self::tanggal($isi('kontrak_selesai'))) ? $d['selesai'] = $v : $masalah[] = "kontrak_selesai \"{$isi('kontrak_selesai')}\" bukan tanggal";
        } elseif (! $lama && ($d['jenis'] ?? null) !== 'tetap') {
            $masalah[] = 'kontrak_selesai kosong';
        }
        if ($d['mulai'] && isset($d['selesai']) && $d['selesai'] < $d['mulai']) {
            $masalah[] = 'kontrak_selesai sebelum kontrak_mulai';
        }

        return count($masalah) === $jumlah ? $d : [];
    }

    /** @return array<string,string> kode & nama (huruf kecil) → kode */
    private static function peta($rows, string $kode, string $nama): array
    {
        $p = [];
        foreach ($rows as $r) {
            $p[mb_strtolower((string) $r->{$nama})] = $r->{$kode};
            $p[mb_strtolower((string) $r->{$kode})] = $r->{$kode};
        }

        return $p;
    }

    /** @param array<string,string> $pilihan kunci => label */
    private static function cocokPilihan(string $v, array $pilihan): ?string
    {
        $v = mb_strtolower(trim($v));
        foreach ($pilihan as $kunci => $label) {
            if ($v === mb_strtolower($kunci) || $v === mb_strtolower($label)) {
                return $kunci;
            }
        }

        return null;
    }

    private static function tanggal(string $v): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'j/n/Y'] as $f) {
            try {
                $t = Carbon::createFromFormat('!'.$f, $v);
                if ($t && $t->format($f) === $v && $t->year >= 1950 && $t->year <= 2100) {
                    return $t->format('Y-m-d');
                }
            } catch (Throwable) {
            }
        }

        return null;
    }
}
