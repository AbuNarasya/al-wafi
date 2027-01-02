<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Santri;
use App\Models\TransaksiDompetToko;
use App\Models\User;
use App\Support\BelanjaKantin;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * PENGHUBUNG DOMPET SANTRI UNTUK KASIR WAFI MART — Fase 3a (keputusan user 20 Okt 2026).
 * Dipanggil lewat API bertanda tangan ([[App\Http\Middleware\TandaTanganToko]]) dari instans Wafi Mart.
 *
 *  • Semua aturan dompet diperiksa DI SINI (pemilik uangnya): kartu aktif, santri aktif, saldo, cadangan
 *    tarik tunai, batas harian & PIN belanja anak — lewat [[DompetBelanja]], pintu yang sama dengan kasir lokal.
 *  • `nomor` dari Wafi Mart UNIK (kunci idempoten): permintaan berulang dengan nomor & nominal sama
 *    mengembalikan hasil pertama; nomor sama dengan isi berbeda DITOLAK (409).
 *  • Saldo santri TIDAK dikirim di cek kartu; hanya sisa sesudah potong, untuk dicetak di struk.
 *  • Tanpa jurnal di sini — jurnal ringkas tiap malam (`dompet:jurnal-belanja-toko`).
 */
class LayananDompetToko
{
    /**
     * Info kartu sebelum bayar: nama, sisa batas hari ini, perlu PIN atau tidak. `$asal` = `mart` (kasir Wafi
     * Mart) atau `kantin` (kantin mitra) — menentukan batas yang dihitung (mode pisah) & pilihan kantin wali.
     */
    public function cekKartu(?string $uid, string|int|float $total, ?string $asal = null): array
    {
        $santri = $this->santriKartu($uid);
        $asal = BelanjaKantin::asal($asal);
        BelanjaKantin::pastikanBoleh($santri->id, $asal);
        PenangguhanKartuService::pastikanBoleh($santri->id, $asal);   // asal mart|kantin = kode pemakaian
        $total = Money::of($total);

        return [
            'nama' => $santri->nama,
            'nis' => $santri->nis,
            'sisa_batas' => DompetBelanja::sisaBatas($santri->id, $asal),
            'perlu_pin' => DompetBelanja::lewatBatas($santri->id, $total, $asal),
            'punya_pin' => KartuSantriService::punyaPin($santri->id),
        ];
    }

    /**
     * CEK SALDO di kasir Wafi Mart (keputusan user 3 Des 2026: TANPA PIN) — membalik keputusan lama "saldo tak
     * dikirim ke kasir". Hanya nama, saldo uang saku, dan sisa batas belanja hari ini; tak ada riwayat.
     */
    public function cekSaldo(?string $uid): array
    {
        $santri = $this->santriKartu($uid);

        return [
            'nama' => $santri->nama,
            'nis' => $santri->nis,
            'saldo' => Money::of(\App\Models\DompetSantri::where('id_santri', $santri->id)->value('saldo') ?? 0),
            'sisa_batas' => DompetBelanja::sisaBatas($santri->id, 'mart'),
        ];
    }

    /**
     * @param  array{nomor:string, uid:string, nominal:string|int|float, pin?:?string, kode_toko?:?string, nama_toko?:?string, keterangan?:?string, rincian?:?array}  $d
     */
    public function potong(array $d): array
    {
        $nomor = $this->nomor($d['nomor'] ?? null);
        $nominal = Money::of($d['nominal'] ?? 0);
        if (! Money::gtZero($nominal)) {
            throw new AppException(422, 'Nominal belanja harus lebih dari nol.');
        }
        if ($ada = TransaksiDompetToko::where('nomor_toko', $nomor)->first()) {
            return $this->ulang($ada, 'potong', $nominal);
        }

        $santri = $this->santriKartu($d['uid'] ?? null);
        $asal = BelanjaKantin::asal($d['asal'] ?? null);
        // Belanja kantin yang dimatikan wali ditolak SEBELUM PIN diminta — tak ada gunanya mengetik PIN.
        BelanjaKantin::pastikanBoleh($santri->id, $asal);
        PenangguhanKartuService::pastikanBoleh($santri->id, $asal);
        // PIN di LUAR transaksi: hitungan salah PIN tak boleh ikut tergulung saat galat dilempar.
        $pinBenar = false;
        if (DompetBelanja::lewatBatas($santri->id, $nominal, $asal)) {
            // RELAX: PIN wajib di setiap transaksi (tanpa pengecualian nominal/batas).
            $relax = $asal === 'relax';
            // PIN belum dikirim ≠ PIN salah: jangan dihitung sebagai percobaan gagal (5× = terkunci).
            if (trim((string) ($d['pin'] ?? '')) === '' && KartuSantriService::punyaPin($santri->id)) {
                throw new AppException(409, $relax
                    ? 'Transaksi Relax wajib memakai PIN belanja — minta santri mengetik PIN belanjanya.'
                    : 'Melewati batas belanja harian — minta santri mengetik PIN belanjanya.');
            }
            try {
                (new KartuSantriService)->periksaPin($santri->id, $d['pin'] ?? null);
            } catch (AppException $e) {
                if ($relax && $e->status === 428) {
                    throw new AppException(428, 'Transaksi Relax wajib PIN belanja, tetapi wali belum memasang PIN belanja anak ini.');
                }
                throw $e;
            }
            $pinBenar = true;
        }

        return DB::transaction(function () use ($d, $nomor, $nominal, $santri, $pinBenar, $asal) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('dompet-toko:'.$nomor)]);
            if ($ada = TransaksiDompetToko::where('nomor_toko', $nomor)->first()) {
                return $this->ulang($ada, 'potong', $nominal);
            }
            $toko = trim((string) ($d['nama_toko'] ?? '')) ?: ($asal === 'kantin' ? 'Kantin' : 'Wafi Mart');
            $mutasi = DompetBelanja::potong($santri->id, $nominal, "Belanja {$toko} {$nomor}", $this->pencatat(), $pinBenar, $asal);
            $t = TransaksiDompetToko::create([
                'nomor_toko' => $nomor, 'jenis' => 'potong', 'asal' => $asal, 'id_santri' => $santri->id,
                'uid_kartu' => KartuSantriService::bersihkanUid($d['uid']), 'nominal' => $nominal,
                'kode_toko' => $d['kode_toko'] ?? null, 'nama_toko' => $toko, 'keterangan' => $d['keterangan'] ?? null,
                'id_mutasi_dompet' => $mutasi->id, 'status' => 'berhasil', 'tanggal' => now()->toDateString(),
                'rincian' => RincianBelanja::bersihkan($d['rincian'] ?? null),
            ]);

            return $this->hasil($t, $mutasi->saldo_setelah);
        });
    }

    /**
     * Kembalikan sebagian/seluruh potongan (batal struk / retur di Wafi Mart).
     *
     * @param  array{nomor:string, nomor_asal:string, nominal:string|int|float, keterangan?:?string, rincian?:?array}  $d
     */
    public function kembalikan(array $d): array
    {
        $nomor = $this->nomor($d['nomor'] ?? null);
        $nominal = Money::of($d['nominal'] ?? 0);
        if (! Money::gtZero($nominal)) {
            throw new AppException(422, 'Nominal pengembalian harus lebih dari nol.');
        }
        if ($ada = TransaksiDompetToko::where('nomor_toko', $nomor)->first()) {
            return $this->ulang($ada, 'kembalikan', $nominal);
        }

        return DB::transaction(function () use ($d, $nomor, $nominal) {
            $asal = TransaksiDompetToko::where('nomor_toko', (string) ($d['nomor_asal'] ?? ''))->where('jenis', 'potong')
                ->where('status', 'berhasil')->lockForUpdate()->first()
                ?? throw new AppException(404, 'Transaksi asal tidak ditemukan.');
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('dompet-toko:'.$nomor)]);
            if ($ada = TransaksiDompetToko::where('nomor_toko', $nomor)->first()) {
                return $this->ulang($ada, 'kembalikan', $nominal);
            }
            $sudah = Money::of(TransaksiDompetToko::where('nomor_asal', $asal->nomor_toko)->where('jenis', 'kembalikan')
                ->where('status', 'berhasil')->sum('nominal'));
            $sisa = Money::sub($asal->nominal, $sudah);
            if (Money::gt($nominal, $sisa)) {
                throw new AppException(422, 'Pengembalian melebihi sisa potongan transaksi asal (Rp '.number_format((float) $sisa, 0, ',', '.').').');
            }
            $mutasi = DompetBelanja::kembalikan($asal->id_santri, $nominal, "Kembali dari {$asal->nama_toko} {$nomor} (asal {$asal->nomor_toko})", $this->pencatat());
            $t = TransaksiDompetToko::create([
                // Asal ikut transaksi asalnya — pengembalian belanja kantin mengembalikan jatah batas KANTIN.
                'nomor_toko' => $nomor, 'jenis' => 'kembalikan', 'asal' => $asal->asal, 'nomor_asal' => $asal->nomor_toko, 'id_santri' => $asal->id_santri,
                'uid_kartu' => $asal->uid_kartu, 'nominal' => $nominal, 'kode_toko' => $asal->kode_toko, 'nama_toko' => $asal->nama_toko,
                'keterangan' => $d['keterangan'] ?? null, 'id_mutasi_dompet' => $mutasi->id, 'status' => 'berhasil',
                'tanggal' => now()->toDateString(), 'rincian' => RincianBelanja::bersihkan($d['rincian'] ?? null),
            ]);

            return $this->hasil($t, $mutasi->saldo_setelah);
        });
    }

    /**
     * PASTIKAN nasib satu nomor (Fase 3c-1) — dipanggil kasir Wafi Mart saat jawaban potong/kembalikan tak datang.
     * Jawabannya FINAL: sudah ada & berhasil → "berhasil" + hasilnya; belum pernah ada → dicatat NISAN (status
     * dibatalkan) lalu "dibatalkan", sehingga permintaan yang terlambat tiba dengan nomor itu ditolak. Kunci advisori
     * sama dengan potong/kembalikan: permintaan yang sedang diproses ditunggu selesai dulu.
     */
    public function pastikan(string $nomor, string $jenis, string|int|float $nominal): array
    {
        $nomor = $this->nomor($nomor);
        $nominal = Money::of($nominal);

        return DB::transaction(function () use ($nomor, $jenis, $nominal) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('dompet-toko:'.$nomor)]);
            $ada = TransaksiDompetToko::where('nomor_toko', $nomor)->first();
            if ($ada && $ada->status === 'berhasil') {
                if ($ada->jenis !== $jenis || ! Money::eq($ada->nominal, $nominal)) {
                    throw new AppException(409, "Nomor {$nomor} sudah dipakai untuk transaksi lain.");
                }

                return ['status' => 'berhasil'] + $this->hasil($ada, $ada->mutasi?->saldo_setelah);
            }
            if (! $ada) {
                TransaksiDompetToko::create([
                    'nomor_toko' => $nomor, 'jenis' => $jenis, 'id_santri' => null, 'nominal' => $nominal,
                    'keterangan' => 'Dibatalkan kasir — jawaban penghubung tak sampai', 'status' => 'dibatalkan',
                    'tanggal' => now()->toDateString(),
                ]);
            }

            return ['status' => 'dibatalkan', 'nomor' => $nomor];
        });
    }

    /** Daftar transaksi satu tanggal — dasar rekonsiliasi malam di sisi Wafi Mart. */
    public function daftar(string $tanggal): array
    {
        return TransaksiDompetToko::whereDate('tanggal', $tanggal)->orderBy('id')->get()
            ->map(fn ($t) => ['nomor' => $t->nomor_toko, 'jenis' => $t->jenis, 'nomor_asal' => $t->nomor_asal,
                'nominal' => Money::of($t->nominal), 'status' => $t->status, 'kode_toko' => $t->kode_toko, 'asal' => $t->asal])->all();
    }

    // ---- pembantu ----

    public const PENGGUNA_SISTEM = 'sistem-wafimart';

    /**
     * Pencatat mutasi dari penghubung. Mutasi dompet WAJIB punya tepat satu pencatat (staf atau wali,
     * constraint `mutasi_dompet_satu_pencatat`) — jejak audit yang tak boleh dilonggarkan. Karena itu
     * penghubung mencatat atas nama akun sistem yang NONAKTIF (tak bisa masuk) tanpa hak apa pun.
     */
    private function pencatat(): int
    {
        $id = User::where('username', self::PENGGUNA_SISTEM)->value('id_pengguna');
        if ($id) {
            return $id;
        }
        $level = \App\Models\Level::orderByDesc('kode_level')->value('kode_level')
            ?? throw new AppException(500, 'Belum ada Level Otorisasi — akun sistem penghubung tak bisa dibuat.');

        return User::create([
            'username' => self::PENGGUNA_SISTEM, 'nama' => 'Sistem — Penghubung Wafi Mart', 'jabatan' => 'Akun sistem',
            'password_hash' => Hash::make(bin2hex(random_bytes(32))), 'kode_level' => $level,
            'is_admin' => false, 'tim_keuangan' => false, 'status' => 'nonaktif',
        ])->id_pengguna;
    }

    private function santriKartu(?string $uid): Santri
    {
        $k = (new KartuSantriService)->cariAktif($uid);
        if (! $k || $k->santri->status !== 'aktif') {
            throw new AppException(404, 'Kartu tidak dikenal, diblokir, atau bukan santri aktif.');
        }

        return $k->santri;
    }

    private function nomor(?string $nomor): string
    {
        $nomor = trim((string) $nomor);
        if ($nomor === '' || strlen($nomor) > 64) {
            throw new AppException(422, 'Nomor transaksi toko wajib (maks. 64 karakter).');
        }

        return $nomor;
    }

    /** Permintaan berulang: hasil yang sama bila isinya sama; nomor dipakai ulang untuk isi lain = DITOLAK. */
    private function ulang(TransaksiDompetToko $ada, string $jenis, string $nominal): array
    {
        if ($ada->status === 'dibatalkan') {
            // Nisan dari pastikan(): kasir sudah diberi tahu "tidak terjadi" — permintaan terlambat tak boleh memotong.
            throw new AppException(409, "Nomor {$ada->nomor_toko} sudah dibatalkan oleh kasir — ulangi dengan nomor baru.");
        }
        if ($ada->jenis !== $jenis || ! Money::eq($ada->nominal, $nominal)) {
            throw new AppException(409, "Nomor {$ada->nomor_toko} sudah dipakai untuk transaksi lain.");
        }

        return $this->hasil($ada, $ada->mutasi?->saldo_setelah) + ['ulang' => true];
    }

    private function hasil(TransaksiDompetToko $t, string|int|float|null $saldoSetelah): array
    {
        return [
            'nomor' => $t->nomor_toko, 'id' => $t->id, 'jenis' => $t->jenis, 'nominal' => Money::of($t->nominal),
            'nama' => $t->santri?->nama, 'sisa_saldo' => $saldoSetelah !== null ? Money::of($saldoSetelah) : null,
            'sisa_batas' => DompetBelanja::sisaBatas($t->id_santri, (string) $t->asal),
        ];
    }
}
