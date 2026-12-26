<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\AbsensiBulan;
use App\Models\Hrd\ImporAbsen;
use App\Models\Hrd\MesinAbsen;
use App\Models\Hrd\NomorAbsen;
use App\Models\Karyawan;
use App\Models\User;
use App\Support\Import\BacaXlsx;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * IMPOR BERKAS MESIN ABSENSI (HRD Lanjutan tahap E) — merek apa pun, karena susunan kolomnya disimpan per mesin (`peta`).
 *
 * Dua bentuk berkas dibaca dengan cara yang sama: daftar tap (satu baris satu tap, tanggal & jam sekolom atau terpisah)
 * dan rekap harian (satu baris satu hari, beberapa kolom jam). Setiap jam yang ditemukan menjadi satu tap.
 *
 * Alur: unggah → periksa (kolom, nomor yang belum dikenal, pratinjau) → impor. Impor ulang berkas yang sama aman: tap
 * kembar dihitung sekali. Tap pada hari yang sudah dikunci dilewati.
 */
final class ImporAbsensi
{
    public const SESI = 'hrd_impor_absensi';

    private const FOLDER = 'hrd-impor';

    public const URUTAN = ['dmy' => 'hari/bulan/tahun', 'mdy' => 'bulan/hari/tahun'];

    private const BULAN = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'agt' => 8, 'aug' => 8,
        'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];

    // ── Berkas ────────────────────────────────────────────────────────

    /** @return list<list<string>> baris berisi, sel menurut urutan kolom */
    public static function baca(string $path): array
    {
        $isi = (string) file_get_contents($path);
        if (str_starts_with($isi, 'PK')) {
            $baris = array_map(function ($r) {
                $hasil = [];
                foreach ($r as $huruf => $v) {
                    $n = 0;
                    foreach (str_split($huruf) as $c) {
                        $n = $n * 26 + ord($c) - 64;
                    }
                    if ($n >= 1 && $n <= 60) {
                        $hasil[$n - 1] = $v;
                    }
                }

                return $hasil === [] ? [] : array_replace(array_fill(0, max(array_keys($hasil)) + 1, ''), $hasil);
            }, BacaXlsx::baris($path));
        } else {
            if (str_starts_with($isi, "\xD0\xCF\x11\xE0") || preg_match('/^\s*</', $isi)) {
                throw new AppException(422, 'Bentuk berkas ini tidak terbaca. Buka di Excel, lalu Simpan Sebagai .xlsx atau CSV.');
            }
            $isi = match (true) {
                str_starts_with($isi, "\xFF\xFE") => mb_convert_encoding(substr($isi, 2), 'UTF-8', 'UTF-16LE'),
                str_starts_with($isi, "\xFE\xFF") => mb_convert_encoding(substr($isi, 2), 'UTF-8', 'UTF-16BE'),
                mb_check_encoding($isi, 'UTF-8') => preg_replace('/^\xEF\xBB\xBF/', '', $isi),
                default => mb_convert_encoding($isi, 'UTF-8', 'Windows-1252'),
            };
            $teks = array_values(array_filter(preg_split('/\r\n|\r|\n/', str_replace("\0", '', $isi)), fn ($b) => trim($b) !== ''));
            $contoh = implode("\n", array_slice($teks, 0, 20));
            $pemisah = collect(["\t", ';', ',', '|'])->sortByDesc(fn ($p) => substr_count($contoh, $p))->first();
            $baris = array_map(fn ($b) => array_map(fn ($v) => trim((string) $v), str_getcsv($b, $pemisah, '"', '\\')), $teks);
        }
        $baris = array_values(array_filter($baris, fn ($b) => implode('', $b) !== ''));
        if ($baris === []) {
            throw new AppException(422, 'Berkas kosong atau tidak terbaca.');
        }

        return $baris;
    }

    public static function unggah(MesinAbsen $m, string $path, string $nama): void
    {
        $baris = self::baca($path);
        self::buang();
        // Berkas yang ditinggal di tengah jalan: sesinya sudah lama habis, jadi tak bisa dilanjutkan siapa pun.
        foreach (Storage::disk('local')->files(self::FOLDER) as $f) {
            if (Storage::disk('local')->lastModified($f) < time() - 86400) {
                Storage::disk('local')->delete($f);
            }
        }
        $token = Str::random(40);
        Storage::disk('local')->put(self::FOLDER."/{$token}.bin", Crypt::encryptString(json_encode($baris, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
        session([self::SESI => ['token' => $token, 'id_mesin' => $m->id, 'berkas' => mb_substr($nama, 0, 200)]]);
        // Susunan kolom mesin ini dipakai lagi selama masih cocok; bila tidak, ditebak ulang.
        if (! $m->peta || self::urai($baris, $m->peta)['tap'] === []) {
            $m->update(['peta' => self::tebak($baris)]);
        }
    }

    /** @return array{mesin:MesinAbsen,berkas:string,baris:list<list<string>>}|null */
    public static function tertahan(): ?array
    {
        $s = session(self::SESI);
        $m = $s ? MesinAbsen::find($s['id_mesin']) : null;
        $path = self::FOLDER.'/'.($s['token'] ?? '').'.bin';
        if (! $m || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return ['mesin' => $m, 'berkas' => $s['berkas'], 'baris' => json_decode(Crypt::decryptString(Storage::disk('local')->get($path)), true)];
    }

    public static function buang(): void
    {
        if ($t = session(self::SESI)['token'] ?? null) {
            Storage::disk('local')->delete(self::FOLDER."/{$t}.bin");
        }
        session()->forget(self::SESI);
    }

    // ── Susunan kolom ─────────────────────────────────────────────────

    /**
     * Peta: `judul` = nomor baris judul (0 = tanpa judul), selebihnya nomor kolom mulai dari 0.
     *
     * @return array{judul:int,nomor:int,nama:?int,tanggal:int,jam:list<int>,urutan:string}
     */
    public static function tebak(array $baris): array
    {
        $cari = function (array $b, string $pola, array $lewati = []) {
            foreach ($b as $i => $v) {
                if (! in_array($i, $lewati, true) && preg_match($pola, trim((string) $v))) {
                    return $i;
                }
            }

            return null;
        };
        foreach (array_slice($baris, 0, 15) as $n => $b) {
            $tanggal = $cari($b, '/tanggal|tgl|date|waktu/i');
            $nomor = $cari($b, '/^(ac[-. ]?no|pin|no\.? ?id|user ?id|id|nip|nik|no\.? ?(akun|absen|induk|mesin)|emp|badge|enroll)/i', [$tanggal]);
            if ($tanggal === null || $nomor === null) {
                continue;
            }
            $jam = array_keys(array_filter($b, fn ($v, $i) => $i !== $tanggal && $i !== $nomor && preg_match('/scan|jam|masuk|pulang|keluar|clock|check|time|^in$|^out$/i', $v)
                && ! preg_match('/telat|lembur|kerja|jml|jumlah|total|late|early|cepat|table|normal|status/i', $v), ARRAY_FILTER_USE_BOTH));
            // Berkas yang memuat jam jadwal DAN jam scan: hanya scan yang merupakan tap sungguhan.
            $scan = array_values(array_filter($jam, fn ($i) => preg_match('/scan|clock|check/i', $b[$i])));
            $jam = $scan ?: $jam;

            return ['judul' => $n + 1, 'nomor' => $nomor, 'nama' => $cari($b, '/^(nama|name)/i'), 'tanggal' => $tanggal, 'jam' => $jam, 'urutan' => self::tebakUrutan($baris, $n + 1, $tanggal)];
        }
        // Tanpa judul (mis. attlog.dat): kolom tanggal = yang isinya terbaca sebagai tanggal, nomor = kolom pertama selain itu.
        foreach ($baris[0] as $i => $v) {
            if (self::tanggal((string) $v, 'dmy') !== null) {
                return ['judul' => 0, 'nomor' => $i === 0 ? 1 : 0, 'nama' => null, 'tanggal' => $i, 'jam' => [], 'urutan' => self::tebakUrutan($baris, 0, $i)];
            }
        }

        return ['judul' => 1, 'nomor' => 0, 'nama' => null, 'tanggal' => 1, 'jam' => [], 'urutan' => 'dmy'];
    }

    /** Bila angka kedua pernah melebihi 12, berkasnya memakai urutan bulan/hari/tahun. */
    private static function tebakUrutan(array $baris, int $judul, int $kolom): string
    {
        foreach (array_slice($baris, $judul) as $b) {
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.]\d{2,4}/', $b[$kolom] ?? '', $m) && ((int) $m[1] > 12 || (int) $m[2] > 12)) {
                return (int) $m[2] > 12 ? 'mdy' : 'dmy';
            }
        }

        return 'dmy';
    }

    // ── Penguraian ────────────────────────────────────────────────────

    /**
     * @return array{tap:array<string,list<string>>,nama:array<string,string>,gagal:int,contoh_gagal:?string}
     *   nomor => daftar 'Y-m-d H:i:s' ; `gagal` = baris bernomor yang tanggalnya tak terbaca
     */
    public static function urai(array $baris, array $peta): array
    {
        $hasil = ['tap' => [], 'nama' => [], 'gagal' => 0, 'contoh_gagal' => null];
        foreach (array_slice($baris, $peta['judul']) as $b) {
            $nomor = self::nomor((string) ($b[$peta['nomor']] ?? ''));
            if ($nomor === '') {
                continue;
            }
            $isi = (string) ($b[$peta['tanggal']] ?? '');
            $tgl = self::tanggal($isi, $peta['urutan']);
            if ($tgl === null) {
                $hasil['gagal']++;
                $hasil['contoh_gagal'] ??= mb_substr($isi, 0, 40) ?: '(kosong)';

                continue;
            }
            $hasil['tap'][$nomor] ??= [];
            if ($peta['nama'] !== null && trim($b[$peta['nama']] ?? '') !== '') {
                $hasil['nama'][$nomor] = trim($b[$peta['nama']]);
            }
            $jam = self::jam($isi, true);
            foreach ($peta['jam'] as $k) {
                $jam = array_merge($jam, self::jam((string) ($b[$k] ?? '')));
            }
            $hari = 0;
            $lalu = '';
            foreach ($jam as $j) {
                // Rekap harian sif malam: jam pulang lebih kecil dari jam masuk → keesokan harinya.
                $hari += $lalu !== '' && $j < $lalu ? 1 : 0;
                $lalu = $j;
                $hasil['tap'][$nomor][] = Carbon::parse($tgl)->addDays(min(1, $hari))->toDateString().' '.$j;
            }
        }
        $hasil['tap'] = array_map(function ($t) {
            $t = array_values(array_unique($t));
            sort($t);

            return $t;
        }, $hasil['tap']);

        return $hasil;
    }

    /** "00012", "12.0", " 12 " → "12" */
    public static function nomor(string $v): string
    {
        $v = trim(preg_replace('/^(\d+)\.0+$/', '$1', trim($v)));

        return ctype_digit($v) ? (ltrim($v, '0') ?: '0') : mb_substr($v, 0, 50);
    }

    private static function tanggal(string $v, string $urutan): ?string
    {
        $v = trim($v);
        if (preg_match('/^\d{5}(\.\d+)?$/', $v)) { // angka seri Excel
            return (int) $v >= 36526 && (int) $v <= 73050 ? Carbon::parse('1899-12-30')->addDays((int) $v)->toDateString() : null;
        }
        if (preg_match('/(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $v, $m)) {
            [$y, $b, $h] = [$m[1], $m[2], $m[3]];
        } elseif (preg_match('/(?<!\d)(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})(?!\d)/', $v, $m)) {
            [$y, $b, $h] = $urutan === 'mdy' ? [$m[3], $m[1], $m[2]] : [$m[3], $m[2], $m[1]];
        } elseif (preg_match('/(\d{1,2})[- ]([a-z]{3})[a-z]*[- ,]+(\d{4}|\d{2})/i', $v, $m) && isset(self::BULAN[strtolower($m[2])])) {
            [$y, $b, $h] = [$m[3], self::BULAN[strtolower($m[2])], $m[1]];
        } else {
            return null;
        }
        $y = strlen((string) $y) === 2 ? 2000 + (int) $y : (int) $y;

        return checkdate((int) $b, (int) $h, $y) && $y >= 2000 && $y <= 2100 ? sprintf('%04d-%02d-%02d', $y, $b, $h) : null;
    }

    /** Semua jam di dalam satu sel. @return list<string> 'H:i:s' */
    private static function jam(string $v, bool $selTanggal = false): array
    {
        $v = trim($v);
        if (is_numeric($v) && ! preg_match('/^\d{1,2}\.\d{2}$/', $v) || (! $selTanggal && is_numeric($v) && (float) $v < 1)) { // pecahan hari Excel
            $detik = (int) round(((float) $v - floor((float) $v)) * 86400);

            return $detik > 0 && $detik < 86400 ? [gmdate('H:i:s', $detik)] : [];
        }
        if (! $selTanggal && preg_match('/^([01]?\d|2[0-3])\.([0-5]\d)$/', $v, $m)) {
            return [sprintf('%02d:%02d:00', $m[1], $m[2])];
        }
        preg_match_all('/(?<!\d)(\d{1,2}):([0-5]\d)(?::([0-5]\d))?\s*([ap]m)?/i', $v, $semua, PREG_SET_ORDER);
        $hasil = [];
        foreach ($semua as $m) {
            $j = (int) $m[1];
            $ap = strtolower($m[4] ?? '');
            $j = $ap === 'pm' && $j < 12 ? $j + 12 : ($ap === 'am' && $j === 12 ? 0 : $j);
            if ($j <= 23) {
                $hasil[] = sprintf('%02d:%02d:%02d', $j, $m[2], ($m[3] ?? '') === '' ? 0 : $m[3]);
            }
        }

        return $hasil;
    }

    // ── Periksa & jalankan ────────────────────────────────────────────

    /** @return array<string,mixed> */
    public static function periksa(array $t): array
    {
        $u = self::urai($t['baris'], $t['mesin']->peta);
        $kenal = NomorAbsen::where('id_mesin', $t['mesin']->id)->get()->keyBy('nomor');
        $terkunci = AbsensiBulan::all()->map(fn ($b) => [$b->mulai->toDateString(), $b->selesai->toDateString()]);
        $besok = Carbon::tomorrow()->toDateString();
        $masuk = $dikenal = $belum = [];
        $lewat = ['terkunci' => 0, 'depan' => 0, 'abaikan' => 0];
        $hari = [];
        foreach ($u['tap'] as $nomor => $tap) {
            $nomor = (string) $nomor;
            $n = $kenal[$nomor] ?? null;
            if (! $n) {
                $belum[$nomor] = ['nama' => $u['nama'][$nomor] ?? null, 'tap' => count($tap)];

                continue;
            }
            if ($n->kode_karyawan === null) {
                $lewat['abaikan'] += count($tap);

                continue;
            }
            $dikenal[$n->kode_karyawan] = true;
            foreach ($tap as $w) {
                $d = substr($w, 0, 10);
                if ($d >= $besok) {
                    $lewat['depan']++;
                } elseif ($terkunci->contains(fn ($b) => $d >= $b[0] && $d <= $b[1])) {
                    $lewat['terkunci']++;
                } else {
                    $masuk[$n->kode_karyawan.'|'.$w] = ['kode_karyawan' => $n->kode_karyawan, 'waktu' => $w];
                    $hari[$d] = true;
                }
            }
        }
        ksort($belum, SORT_NATURAL);
        ksort($hari);

        return ['masuk' => array_values($masuk), 'orang' => count($dikenal), 'belum' => $belum, 'lewat' => $lewat, 'gagal' => $u['gagal'], 'contoh_gagal' => $u['contoh_gagal'],
            'tanpa_jam' => $u['tap'] !== [] && array_sum(array_map('count', $u['tap'])) === 0, 'dari' => array_key_first($hari), 'sampai' => array_key_last($hari)];
    }

    /** @param array<string,string|null> $pilihan nomor => kode karyawan, atau '-' untuk diabaikan */
    public static function simpanNomor(MesinAbsen $m, array $pilihan): int
    {
        $ada = Karyawan::whereIn('kode', array_filter($pilihan))->pluck('kode')->flip();
        $n = 0;
        foreach ($pilihan as $nomor => $kode) {
            if ($kode !== '-' && ! isset($ada[$kode])) {
                continue;
            }
            NomorAbsen::updateOrCreate(['id_mesin' => $m->id, 'nomor' => self::nomor((string) $nomor)], ['kode_karyawan' => $kode === '-' ? null : $kode]);
            $n++;
        }

        return $n;
    }

    public static function jalankan(User $oleh): ImporAbsen
    {
        $t = self::tertahan() ?? throw new AppException(422, 'Tidak ada berkas yang menunggu. Unggah ulang.');
        $impor = Absensi::gembok(function () use ($t, $oleh) {
            $p = self::periksa($t); // di dalam gembok: bulan yang baru saja dikunci ikut dilewati
            if ($p['masuk'] === []) {
                throw new AppException(422, 'Tidak ada tap yang bisa diimpor. Periksa susunan kolom dan nomor karyawannya.');
            }
            $i = ImporAbsen::create(['id_mesin' => $t['mesin']->id, 'nama_berkas' => $t['berkas'], 'dari' => $p['dari'], 'sampai' => $p['sampai'],
                'jumlah' => count($p['masuk']), 'dibuat_oleh' => $oleh->id_pengguna]);
            foreach (array_chunk($p['masuk'], 1000) as $bagian) {
                DB::table('hrd_tap_absen')->insert(array_map(fn ($x) => $x + ['id_impor' => $i->id], $bagian));
            }

            return $i;
        });
        self::buang();

        return $impor;
    }

    public static function hapus(ImporAbsen $i): void
    {
        Absensi::gembok(function () use ($i) {
            Absensi::pastikanTerbuka($i->dari->toDateString(), $i->sampai->toDateString());
            $i->delete();
        });
    }
}
