<?php

namespace App\Services\Hrd;

use App\Models\HakAksesModul;
use App\Models\Hrd\Brankas;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\PemegangKunci;
use App\Models\User;
use App\Support\Instans;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * BRANKAS KUNCI DATA GAJI HRD (Fase 1, opsi B — keputusan user 14 Des 2026).
 *
 * Satu KUNCI DATA acak (secretbox libsodium) mengenkripsi seluruh data gaji per orang. Ia tak pernah
 * tersimpan terbuka di database, .env, repo, cadangan, maupun berkas sesi:
 *   - tiap pemegang punya pasangan kunci box; kunci rahasianya dibungkus kunci turunan SANDI BRANKAS
 *     pemegang (Argon2id), dan kunci data DISEGEL (crypto_box_seal) ke kunci publiknya;
 *   - pendaftar menyetel sandinya sendiri → anggota yang brankasnya terbuka tinggal menyegel kunci data
 *     untuknya (tak ada sandi sementara yang berpindah tangan);
 *   - kunci cadangan (kode di amplop, dipegang user) membungkus kunci data secara terpisah;
 *   - saat terbuka, kunci data di sesi dienkripsi lagi dengan kunci acak yang HANYA ada di cookie
 *     peramban (httpOnly) → berkas sesi di server saja tak cukup untuk membukanya.
 * Terkunci sendiri setelah MENIT_DIAM tanpa kegiatan, saat keluar, atau saat izin pemegang dicabut/berakhir.
 *
 * Batas jujurnya: orang yang menguasai server yang SEDANG berjalan dan berniat jahat masih bisa menyadap
 * saat brankas terbuka. Yang ditutup adalah jalur mudah: database, pg_dump, cadangan, salinan uji, admin aplikasi.
 */
final class BrankasHrd
{
    public const MODUL = 'hrd-gaji';

    public const SESI = 'hrd_brankas';

    public const COOKIE = 'hrd_kunci';

    public const MENIT_DIAM = 30;

    public const SANDI_MIN = 10;

    public const JAM_PEMELIHARAAN_MAKS = 8;

    private const TEKS_PEMERIKSA = 'brankas-hrd-al-wafi-v1';

    private const AWALAN = 'hrd1:';

    private const ATRIBUT = 'hrd.kunci_data';

    private const KUNCI_ADVISORY = 7410001;

    /**
     * SEMUA kolom terenkripsi kunci data brankas: tabel => [kolom kunci baris, daftar kolom]. Rotasi kunci
     * mengenkripsi ulang tepat daftar ini — kolom RahasiaHrd baru WAJIB didaftarkan di sini (dijaga test).
     */
    public const KOLOM_RAHASIA = [
        'hrd_karyawan_rahasia' => ['kunci' => 'kode_karyawan', 'kolom' => ['npwp', 'nama_bank', 'no_rekening', 'atas_nama_rekening', 'email', 'sandi_slip', 'nik_ktp']],
        'hrd_verifikasi_email' => ['kunci' => 'id', 'kolom' => ['token']],
        'hrd_templat_gaji_rinci' => ['kunci' => 'id', 'kolom' => ['nominal']],
        'hrd_gaji_karyawan' => ['kunci' => 'id', 'kolom' => ['nominal']],
        'hrd_kepesertaan_bpjs' => ['kunci' => 'kode_karyawan', 'kolom' => ['dasar_upah']],
        'hrd_slip_gaji' => ['kunci' => 'id', 'kolom' => ['isian', 'rincian']],
        'hrd_pembayaran_gaji_orang' => ['kunci' => 'id', 'kolom' => ['nominal']],
        'hrd_tarif_komponen' => ['kunci' => 'id', 'kolom' => ['nominal']],
        'hrd_pengalihan' => ['kunci' => 'id', 'kolom' => ['nominal']],
        'hrd_rapel' => ['kunci' => 'id', 'kolom' => ['nominal']],
        'hrd_penawaran' => ['kunci' => 'id_pelamar', 'kolom' => ['gaji_pokok', 'tunjangan', 'catatan_gaji']],
        'hrd_pph21_awal' => ['kunci' => 'id', 'kolom' => ['bruto', 'pph', 'iuran_pensiun']],
    ];

    // ── Status ────────────────────────────────────────────────────────────

    public static function ada(): bool
    {
        return Brankas::query()->exists();
    }

    /**
     * Hak `hrd-gaji` yang BENAR-BENAR diberikan di matriks — jalan pintas admin TIDAK berlaku di sini.
     * Hak ini hanya membuat seseorang boleh MENDAFTAR; menjadi pemegang tetap butuh persetujuan anggota.
     */
    public static function hakEksplisit(User $user): bool
    {
        if (! Instans::modulHidup(self::MODUL) || $user->status !== 'aktif') {
            return false;
        }

        return HakAksesModul::query()
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_modul', self::MODUL)
            ->where('lihat', true)
            ->exists();
    }

    /** Pegangan yang masih hidup (menunggu / aktif) milik pengguna. */
    public static function pegangan(User $user): ?PemegangKunci
    {
        return PemegangKunci::query()
            ->where('id_pengguna', $user->id_pengguna)
            ->whereIn('status', ['menunggu', 'aktif'])
            ->first();
    }

    public static function terbuka(): bool
    {
        try {
            self::kunciData();

            return true;
        } catch (BrankasTerkunci) {
            return false;
        }
    }

    /** Pegangan yang dipakai membuka brankas pada sesi ini (null bila terkunci). */
    public static function pemegangSesi(): ?PemegangKunci
    {
        if (! self::terbuka()) {
            return null;
        }

        return PemegangKunci::find(session(self::SESI.'.pemegang'));
    }

    /** Pemegang sesi ini anggota HRD (bukan izin pemeliharaan IT)? Syarat menyetujui/mencabut. */
    public static function anggotaTerbuka(): ?PemegangKunci
    {
        $p = self::pemegangSesi();

        return $p && $p->jenis === 'anggota' ? $p : null;
    }

    // ── Penyiapan & pendaftaran ──────────────────────────────────────────

    /**
     * Siapkan brankas pertama kali. Penyiap langsung menjadi anggota aktif dan brankas terbuka.
     *
     * @return string kode cadangan — DITAMPILKAN SEKALI, tak pernah disimpan terbuka
     */
    public static function siapkan(User $user, string $sandi): string
    {
        self::cekSandi($sandi);

        return DB::transaction(function () use ($user, $sandi) {
            DB::select('select pg_advisory_xact_lock(?)', [self::KUNCI_ADVISORY]);
            if (self::ada()) {
                throw ValidationException::withMessages(['sandi' => 'Brankas sudah disiapkan sebelumnya.']);
            }

            $kunci = sodium_crypto_secretbox_keygen();
            $kode = self::buatKodeCadangan();
            $garam = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);

            Brankas::create([
                'pemeriksa' => self::bungkus(self::TEKS_PEMERIKSA, $kunci),
                'cadangan_terbungkus' => self::bungkus($kunci, self::turunkan(self::normalKode($kode), $garam)),
                'cadangan_garam' => base64_encode($garam),
                'dibuat_oleh' => $user->id_pengguna,
            ]);

            $p = PemegangKunci::create(self::pasanganBaru($sandi) + [
                'id_pengguna' => $user->id_pengguna,
                'jenis' => 'anggota',
            ]);
            self::segelUntuk($p, $kunci, $user);

            self::catat('siapkan', $user);
            self::simpanSesi($kunci, $p);

            return $kode;
        });
    }

    /** Pengguna berhak `hrd-gaji` mendaftar sebagai anggota; aktif setelah disetujui anggota lain. */
    public static function daftar(User $user, string $sandi): PemegangKunci
    {
        self::cekSandi($sandi);
        self::pastikanBelumPunyaPegangan($user);

        $p = PemegangKunci::create(self::pasanganBaru($sandi) + [
            'id_pengguna' => $user->id_pengguna,
            'jenis' => 'anggota',
            'status' => 'menunggu',
        ]);
        self::catat('daftar', $user);

        return $p;
    }

    /** Tim IT (admin) mengajukan izin pemeliharaan berwaktu; berlaku sejak disetujui anggota HRD. */
    public static function ajukanPemeliharaan(User $user, string $sandi, string $alasan, int $lamaJam): PemegangKunci
    {
        self::cekSandi($sandi);
        if ($lamaJam < 1 || $lamaJam > self::JAM_PEMELIHARAAN_MAKS) {
            throw ValidationException::withMessages(['lama_jam' => 'Lama izin 1–'.self::JAM_PEMELIHARAAN_MAKS.' jam.']);
        }
        self::pastikanBelumPunyaPegangan($user);

        $p = PemegangKunci::create(self::pasanganBaru($sandi) + [
            'id_pengguna' => $user->id_pengguna,
            'jenis' => 'pemeliharaan',
            'status' => 'menunggu',
            'alasan' => $alasan,
            'lama_jam' => $lamaJam,
        ]);
        self::catat('ajukan_pemeliharaan', $user, "{$lamaJam} jam — {$alasan}");

        return $p;
    }

    // ── Keputusan anggota (brankas harus terbuka) ────────────────────────

    public static function setujui(int $idPemegang, User $penyetuju): PemegangKunci
    {
        $kunci = self::kunciAnggota();

        return DB::transaction(function () use ($idPemegang, $penyetuju, $kunci) {
            $p = PemegangKunci::lockForUpdate()->findOrFail($idPemegang);
            if ($p->status !== 'menunggu') {
                throw ValidationException::withMessages(['pemegang' => 'Permintaan ini sudah diputus.']);
            }
            if ((int) $p->id_pengguna === (int) $penyetuju->id_pengguna) {
                throw ValidationException::withMessages(['pemegang' => 'Tidak bisa menyetujui permintaan sendiri.']);
            }
            if ($p->jenis === 'pemeliharaan') {
                $p->berlaku_sampai = now()->addHours((int) $p->lama_jam);
            }
            self::segelUntuk($p, $kunci, $penyetuju);
            self::catat('setujui', $penyetuju, self::uraian($p));

            return $p;
        });
    }

    public static function tolak(int $idPemegang, User $pemutus): void
    {
        self::kunciAnggota();
        $p = PemegangKunci::findOrFail($idPemegang);
        if ($p->status !== 'menunggu') {
            throw ValidationException::withMessages(['pemegang' => 'Permintaan ini sudah diputus.']);
        }
        self::akhiri($p, 'ditolak', $pemutus);
        self::catat('tolak', $pemutus, self::uraian($p));
    }

    public static function cabut(int $idPemegang, User $pemutus): void
    {
        self::kunciAnggota();
        DB::transaction(function () use ($idPemegang, $pemutus) {
            DB::select('select pg_advisory_xact_lock(?)', [self::KUNCI_ADVISORY]);
            $p = PemegangKunci::lockForUpdate()->findOrFail($idPemegang);
            if ($p->status !== 'aktif') {
                throw ValidationException::withMessages(['pemegang' => 'Pemegang ini sudah tidak aktif.']);
            }
            $sisaAnggota = PemegangKunci::where('status', 'aktif')->where('jenis', 'anggota')->count();
            if ($p->jenis === 'anggota' && $sisaAnggota <= 1) {
                throw ValidationException::withMessages(['pemegang' => 'Anggota aktif terakhir tidak bisa dicabut — tambahkan anggota lain dulu.']);
            }
            self::akhiri($p, 'dicabut', $pemutus);
            self::catat('cabut', $pemutus, self::uraian($p));
        });
        if ((int) session(self::SESI.'.pemegang') === $idPemegang) {
            self::kunci(false);
        }
    }

    /** Izin pemeliharaan yang lewat waktunya → berakhir & kunci datanya dibuang. Dijadwalkan tiap 5 menit. */
    public static function bersihkan(): int
    {
        $n = 0;
        PemegangKunci::where('jenis', 'pemeliharaan')->where('status', 'aktif')
            ->where('berlaku_sampai', '<', now())
            ->get()
            ->each(function (PemegangKunci $p) use (&$n) {
                self::akhiri($p, 'berakhir', null);
                self::catat('berakhir', $p->pengguna, self::uraian($p));
                $n++;
            });

        return $n;
    }

    // ── Buka, kunci, sandi, pemulihan ────────────────────────────────────

    public static function buka(User $user, string $sandi): void
    {
        $p = PemegangKunci::where('id_pengguna', $user->id_pengguna)->where('status', 'aktif')->first();
        if (! $p) {
            throw ValidationException::withMessages(['sandi' => 'Anda belum menjadi pemegang kunci brankas yang aktif.']);
        }
        if ($p->kedaluwarsa()) {
            self::akhiri($p, 'berakhir', null);
            self::catat('berakhir', $user, self::uraian($p));
            throw ValidationException::withMessages(['sandi' => 'Izin pemeliharaan Anda sudah berakhir.']);
        }

        $rahasia = self::rahasiaDari($p, $sandi);
        if ($rahasia === null) {
            self::catat('sandi_salah', $user);
            throw ValidationException::withMessages(['sandi' => 'Sandi brankas salah.']);
        }
        $kunci = self::bukaSegel($p, $rahasia);
        self::simpanSesi($kunci, $p);
        self::catat('buka', $user);
    }

    public static function kunci(bool $catat = true): void
    {
        $id = session(self::SESI.'.pemegang');
        session()->forget(self::SESI);
        Cookie::queue(Cookie::forget(self::COOKIE));
        request()->cookies->remove(self::COOKIE);
        request()->attributes->remove(self::ATRIBUT);
        if ($catat && $id && ($p = PemegangKunci::find($id))) {
            self::catat('kunci', $p->pengguna);
        }
    }

    public static function gantiSandi(User $user, string $lama, string $baru): void
    {
        self::cekSandi($baru);
        $p = PemegangKunci::where('id_pengguna', $user->id_pengguna)->where('status', 'aktif')->firstOrFail();
        $rahasia = self::rahasiaDari($p, $lama);
        if ($rahasia === null) {
            self::catat('sandi_salah', $user, 'saat mengganti sandi');
            throw ValidationException::withMessages(['sandi_lama' => 'Sandi brankas lama salah.']);
        }
        $garam = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $p->update([
            'rahasia_terbungkus' => self::bungkus($rahasia, self::turunkan($baru, $garam)),
            'garam' => base64_encode($garam),
        ]);
        self::catat('ganti_sandi', $user);
    }

    /**
     * Pemulihan dengan kode cadangan (amplop): pengguna berhak `hrd-gaji` menyetel sandi brankas baru dan
     * langsung menjadi anggota aktif. Dipakai bila semua sandi anggota hilang.
     */
    public static function pulihkan(User $user, string $kode, string $sandiBaru): void
    {
        self::cekSandi($sandiBaru);
        $b = Brankas::firstOrFail();
        $kunci = self::buka_(base64_decode($b->cadangan_terbungkus),
            self::turunkan(self::normalKode($kode), base64_decode($b->cadangan_garam)));
        if ($kunci === null || self::buka_(base64_decode($b->pemeriksa), $kunci) !== self::TEKS_PEMERIKSA) {
            self::catat('cadangan_salah', $user);
            throw ValidationException::withMessages(['kode_cadangan' => 'Kode cadangan salah.']);
        }

        DB::transaction(function () use ($user, $sandiBaru, $kunci) {
            $p = self::pegangan($user);
            $isi = self::pasanganBaru($sandiBaru) + ['jenis' => 'anggota', 'alasan' => null, 'lama_jam' => null, 'berlaku_sampai' => null];
            $p ? $p->fill($isi) : $p = new PemegangKunci($isi + ['id_pengguna' => $user->id_pengguna]);
            self::segelUntuk($p, $kunci, $user);
            self::catat('pulih_cadangan', $user);
            self::simpanSesi($kunci, $p);
        });
    }

    /**
     * Ganti kode cadangan (amplop baru) — kode lama langsung tak berlaku. Dipakai bila amplop pernah
     * dibuka / diragukan. Hanya anggota HRD yang brankasnya terbuka, dengan menegaskan sandinya.
     *
     * @return string kode cadangan baru — DITAMPILKAN SEKALI
     */
    public static function gantiKodeCadangan(User $user, string $sandi): string
    {
        $kunci = self::kunciAnggota();
        self::tegaskanSandi($user, $sandi);

        return DB::transaction(function () use ($user, $kunci) {
            DB::select('select pg_advisory_xact_lock(?)', [self::KUNCI_ADVISORY]);
            $kode = self::buatKodeCadangan();
            self::bungkusCadangan(Brankas::lockForUpdate()->firstOrFail(), $kunci, $kode)->save();
            self::catat('ganti_cadangan', $user);

            return $kode;
        });
    }

    /**
     * ROTASI KUNCI DATA — untuk dugaan kebocoran serius. Kunci data baru dibuat, SEMUA kolom di
     * KOLOM_RAHASIA dienkripsi ulang, kunci baru disegel ulang ke tiap pemegang aktif (lewat kunci
     * publiknya, tanpa sandi mereka), kode cadangan diganti, dan versi brankas naik sehingga sesi lain
     * yang masih memegang kunci lama otomatis terkunci. Sesudahnya sandi lama yang sudah diganti, kode
     * cadangan lama, dan cadangan database lama tak lagi bisa membuka data yang ada sekarang.
     *
     * @return array{kode:string,baris:int} kode cadangan baru (DITAMPILKAN SEKALI) & jumlah baris diolah
     */
    public static function rotasi(User $user, string $sandi): array
    {
        $lama = self::kunciAnggota();
        self::tegaskanSandi($user, $sandi);

        return DB::transaction(function () use ($user, $lama) {
            DB::select('select pg_advisory_xact_lock(?)', [self::KUNCI_ADVISORY]);
            $baru = sodium_crypto_secretbox_keygen();

            $baris = 0;
            foreach (self::KOLOM_RAHASIA as $tabel => $def) {
                DB::table($tabel)->select(array_merge([$def['kunci']], $def['kolom']))->orderBy($def['kunci'])
                    ->lockForUpdate()->get()
                    ->each(function ($r) use ($tabel, $def, $lama, $baru, &$baris) {
                        $isi = [];
                        foreach ($def['kolom'] as $c) {
                            $isi[$c] = $r->{$c} === null ? null : self::enkripsiDengan(self::dekripsiDengan($r->{$c}, $lama), $baru);
                        }
                        DB::table($tabel)->where($def['kunci'], $r->{$def['kunci']})->update($isi);
                        $baris++;
                    });
            }

            $kode = self::buatKodeCadangan();
            $b = Brankas::lockForUpdate()->firstOrFail();
            $b->pemeriksa = self::bungkus(self::TEKS_PEMERIKSA, $baru);
            self::bungkusCadangan($b, $baru, $kode);
            $b->versi = (int) $b->versi + 1;
            $b->save();

            PemegangKunci::where('status', 'aktif')->get()->each(function (PemegangKunci $p) use ($baru) {
                $p->update(['kunci_data_tersegel' => base64_encode(sodium_crypto_box_seal($baru, base64_decode($p->kunci_publik)))]);
            });

            self::catat('rotasi', $user, "{$baris} baris dienkripsi ulang");
            self::simpanSesi($baru, PemegangKunci::findOrFail(session(self::SESI.'.pemegang')));

            return ['kode' => $kode, 'baris' => $baris];
        });
    }

    // ── Enkripsi kolom ───────────────────────────────────────────────────

    public static function enkripsi(?string $teks): ?string
    {
        if ($teks === null) {
            return null;
        }
        return self::enkripsiDengan($teks, self::kunciData());
    }

    public static function dekripsi(?string $sandi): ?string
    {
        if ($sandi === null) {
            return null;
        }
        return self::dekripsiDengan($sandi, self::kunciData());
    }

    private static function enkripsiDengan(string $teks, string $kunci): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::AWALAN.base64_encode($nonce.sodium_crypto_secretbox($teks, $nonce, $kunci));
    }

    private static function dekripsiDengan(string $sandi, string $kunci): string
    {
        if (! str_starts_with($sandi, self::AWALAN)) {
            throw new RuntimeException('Nilai ini bukan data terenkripsi HRD.');
        }
        $hasil = self::buka_(base64_decode(substr($sandi, strlen(self::AWALAN))), $kunci);
        if ($hasil === null) {
            throw new RuntimeException('Data terenkripsi HRD rusak atau dari brankas lain.');
        }

        return $hasil;
    }

    /** Kunci data yang sedang terbuka pada sesi ini. */
    public static function kunciData(): string
    {
        $req = request();
        if ($req->attributes->has(self::ATRIBUT)) {
            return $req->attributes->get(self::ATRIBUT);
        }

        $sesi = session(self::SESI);
        $kunciCookie = base64_decode((string) $req->cookie(self::COOKIE), true);
        if (! is_array($sesi) || ! $kunciCookie || strlen($kunciCookie) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new BrankasTerkunci;
        }
        if (now()->timestamp - (int) $sesi['aktif'] > self::MENIT_DIAM * 60) {
            self::kunci(false);
            throw new BrankasTerkunci('Brankas terkunci otomatis karena '.self::MENIT_DIAM.' menit tidak dipakai.');
        }
        $p = PemegangKunci::find($sesi['pemegang']);
        // Sesi brankas milik pengguna lain (sesi peramban bergantian akun) tak boleh terpakai.
        if ($p && (int) $p->id_pengguna !== (int) auth()->id()) {
            self::kunci(false);
            throw new BrankasTerkunci;
        }
        if (! $p || $p->status !== 'aktif' || $p->kedaluwarsa()) {
            self::kunci(false);
            throw new BrankasTerkunci('Izin brankas Anda sudah tidak berlaku.');
        }
        if ((int) ($sesi['versi'] ?? 0) !== (int) Brankas::query()->value('versi')) {
            self::kunci(false);
            throw new BrankasTerkunci('Kunci brankas baru saja diganti — buka lagi dengan sandi brankas Anda.');
        }
        $kunci = self::buka_(base64_decode($sesi['kunci']), $kunciCookie);
        if ($kunci === null) {
            throw new BrankasTerkunci;
        }

        session()->put(self::SESI.'.aktif', now()->timestamp);
        $req->attributes->set(self::ATRIBUT, $kunci);

        return $kunci;
    }

    // ── Bagian dalam ─────────────────────────────────────────────────────

    private static function kunciAnggota(): string
    {
        $kunci = self::kunciData();
        if (! self::anggotaTerbuka()) {
            throw ValidationException::withMessages(['pemegang' => 'Hanya anggota HRD yang membuka brankas yang bisa memutus ini.']);
        }

        return $kunci;
    }

    /** Langkah berat (ganti cadangan, rotasi) meminta sandi brankas sekali lagi walau sedang terbuka. */
    private static function tegaskanSandi(User $user, string $sandi): void
    {
        $p = PemegangKunci::where('id_pengguna', $user->id_pengguna)->where('status', 'aktif')->first();
        if (! $p || self::rahasiaDari($p, $sandi) === null) {
            self::catat('sandi_salah', $user, 'saat menegaskan langkah brankas');
            throw ValidationException::withMessages(['sandi' => 'Sandi brankas salah.']);
        }
    }

    private static function bungkusCadangan(Brankas $b, string $kunci, string $kode): Brankas
    {
        $garam = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $b->cadangan_terbungkus = self::bungkus($kunci, self::turunkan(self::normalKode($kode), $garam));
        $b->cadangan_garam = base64_encode($garam);

        return $b;
    }

    private static function simpanSesi(string $kunci, PemegangKunci $p): void
    {
        $kunciCookie = sodium_crypto_secretbox_keygen();
        session()->put(self::SESI, [
            'kunci' => self::bungkus($kunci, $kunciCookie),
            'pemegang' => $p->id,
            'versi' => (int) Brankas::query()->value('versi'),
            'aktif' => now()->timestamp,
        ]);
        $nilai = base64_encode($kunciCookie);
        Cookie::queue(Cookie::make(self::COOKIE, $nilai, 0, null, null, null, true, false, 'lax'));
        request()->cookies->set(self::COOKIE, $nilai);
        request()->attributes->set(self::ATRIBUT, $kunci);
    }

    /** @return array<string,string> kolom pasangan kunci baru yang rahasianya dibungkus sandi */
    private static function pasanganBaru(string $sandi): array
    {
        $pasangan = sodium_crypto_box_keypair();
        $garam = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);

        return [
            'kunci_publik' => base64_encode(sodium_crypto_box_publickey($pasangan)),
            'rahasia_terbungkus' => self::bungkus(sodium_crypto_box_secretkey($pasangan), self::turunkan($sandi, $garam)),
            'garam' => base64_encode($garam),
            'kunci_data_tersegel' => null,
        ];
    }

    private static function segelUntuk(PemegangKunci $p, string $kunci, ?User $pemutus): void
    {
        $p->kunci_data_tersegel = base64_encode(sodium_crypto_box_seal($kunci, base64_decode($p->kunci_publik)));
        $p->status = 'aktif';
        $p->diputus_oleh = $pemutus?->id_pengguna;
        $p->diputus_pada = now();
        $p->save();
    }

    private static function akhiri(PemegangKunci $p, string $status, ?User $pemutus): void
    {
        $p->update([
            'status' => $status,
            'kunci_data_tersegel' => null,
            'rahasia_terbungkus' => null,
            'diputus_oleh' => $pemutus?->id_pengguna ?? $p->diputus_oleh,
            'diputus_pada' => now(),
        ]);
    }

    private static function rahasiaDari(PemegangKunci $p, string $sandi): ?string
    {
        if (! $p->rahasia_terbungkus || ! $p->garam) {
            return null;
        }

        return self::buka_(base64_decode($p->rahasia_terbungkus), self::turunkan($sandi, base64_decode($p->garam)));
    }

    private static function bukaSegel(PemegangKunci $p, string $rahasia): string
    {
        $pasangan = sodium_crypto_box_keypair_from_secretkey_and_publickey($rahasia, base64_decode($p->kunci_publik));
        $kunci = $p->kunci_data_tersegel ? sodium_crypto_box_seal_open(base64_decode($p->kunci_data_tersegel), $pasangan) : false;
        $b = Brankas::first();
        if ($kunci === false || ! $b || self::buka_(base64_decode($b->pemeriksa), $kunci) !== self::TEKS_PEMERIKSA) {
            throw ValidationException::withMessages(['sandi' => 'Kunci brankas Anda rusak — minta anggota lain mencabut lalu menyetujui ulang.']);
        }

        return $kunci;
    }

    private static function pastikanBelumPunyaPegangan(User $user): void
    {
        if (! self::ada()) {
            throw ValidationException::withMessages(['sandi' => 'Brankas belum disiapkan.']);
        }
        if (self::pegangan($user)) {
            throw ValidationException::withMessages(['sandi' => 'Anda sudah punya permintaan atau pegangan yang masih berlaku.']);
        }
    }

    private static function cekSandi(string $sandi): void
    {
        if (mb_strlen($sandi) < self::SANDI_MIN) {
            throw ValidationException::withMessages(['sandi' => 'Sandi brankas minimal '.self::SANDI_MIN.' karakter.']);
        }
    }

    private static function turunkan(string $sandi, string $garam): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $sandi, $garam,
            SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );
    }

    /** secretbox → base64(nonce . sandi) */
    private static function bungkus(string $isi, string $kunci): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($isi, $nonce, $kunci));
    }

    /** Kebalikan bungkus() dari bentuk BINER (sudah di-base64-decode); null bila kunci salah. */
    private static function buka_(string|false $biner, string $kunci): ?string
    {
        if ($biner === false || strlen($biner) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $hasil = sodium_crypto_secretbox_open(
            substr($biner, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($biner, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $kunci,
        );

        return $hasil === false ? null : $hasil;
    }

    /** 160 bit acak → 32 huruf base32 (A–Z, 2–7) dalam 8 kelompok, mis. ABCD-EFGH-…. */
    private static function buatKodeCadangan(): string
    {
        $abjad = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bit = '';
        foreach (str_split(random_bytes(20)) as $c) {
            $bit .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $kode = '';
        foreach (str_split($bit, 5) as $lima) {
            $kode .= $abjad[bindec($lima)];
        }

        return implode('-', str_split($kode, 4));
    }

    /** Kode ketikan manusia → bentuk baku: huruf besar, tanpa pemisah; 0/1/8 yang salah baca → O/I/B. */
    private static function normalKode(string $kode): string
    {
        $kode = strtr(strtoupper($kode), ['0' => 'O', '1' => 'I', '8' => 'B']);

        return preg_replace('/[^A-Z2-7]/', '', $kode);
    }

    private static function uraian(PemegangKunci $p): string
    {
        $nama = $p->pengguna?->nama ?? ('#'.$p->id_pengguna);

        return $p->jenis === 'pemeliharaan'
            ? "izin pemeliharaan {$nama} ({$p->lama_jam} jam)"
            : "anggota {$nama}";
    }

    /** Jejak cetak / unduh slip & laporan gaji (HRD Fase 8): data gaji yang keluar dari aplikasi. */
    public static function catatUnduh(string $keterangan): void
    {
        self::catat('unduh', auth()->user(), $keterangan);
    }

    public static function catatPengaturan(string $keterangan): void
    {
        self::catat('pengaturan', auth()->user(), $keterangan);
    }

    private static function catat(string $kejadian, ?User $user, ?string $keterangan = null): void
    {
        LogAkses::create([
            'id_pengguna' => $user?->id_pengguna,
            'kejadian' => $kejadian,
            'keterangan' => $keterangan,
            'alamat_ip' => request()->ip(),
            'dibuat_pada' => now(),
        ]);
    }
}
