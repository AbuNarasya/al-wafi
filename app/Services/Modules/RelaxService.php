<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Mitra;
use App\Models\RelaxKursi;
use App\Models\RelaxLayanan;
use App\Models\RelaxPerangkat;
use App\Models\RelaxToken;
use App\Models\User;
use App\Support\Audit\Jejak;
use App\Support\Instans;
use App\Support\Money;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * RELAX — POS LAYANAN KURSI PIJAT (mitra penyedia jasa, instans Wafi Mart).
 *
 * Sisi ini mengurus: master layanan & kursi (diisi petugas Wafi Mart di layar Mitra Kantin), masuk/keluar
 * akun mitra lewat token API untuk FE Relax di folder `relax/`, dan pemasangan perangkat kiosk.
 * Penjualan sesi ada di [[KasirRelaxService]]; saldo, penarikan, laporan, & jurnal memakai milik mitra kantin.
 */
class RelaxService
{
    public const MODUL = 'mitra-kantin';

    /** Masa berlaku kode pasang kiosk (menit). */
    public const MENIT_KODE_KIOSK = 15;

    private const ALFABET_KODE = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    // ---- Master layanan & kursi (layar staf) ----

    public function simpanLayanan(Mitra $mitra, array $d, ?RelaxLayanan $layanan = null): RelaxLayanan
    {
        $nama = trim((string) ($d['nama'] ?? ''));
        $durasi = (int) ($d['durasi_menit'] ?? 0);
        $harga = Money::of($d['harga'] ?? 0);
        if ($nama === '') {
            throw new AppException(422, 'Nama layanan wajib diisi.');
        }
        if ($durasi < 1 || $durasi > 600) {
            throw new AppException(422, 'Durasi layanan 1–600 menit.');
        }
        if (! Money::gtZero($harga)) {
            throw new AppException(422, 'Harga layanan harus lebih dari nol.');
        }
        $bentrok = RelaxLayanan::where('id_mitra', $mitra->id)->whereRaw('lower(nama) = ?', [mb_strtolower($nama)])
            ->when($layanan, fn ($q) => $q->whereKeyNot($layanan->id))->exists();
        if ($bentrok) {
            throw new AppException(422, "Layanan \"{$nama}\" sudah ada di {$mitra->nama}.");
        }
        $isi = ['nama' => mb_substr($nama, 0, 100), 'durasi_menit' => $durasi, 'harga' => $harga, 'aktif' => (bool) ($d['aktif'] ?? true)];
        if ($layanan) {
            abort_unless($layanan->id_mitra === $mitra->id, 404);
            $layanan->update($isi);

            return $layanan;
        }

        return RelaxLayanan::create($isi + ['id_mitra' => $mitra->id]);
    }

    public function simpanKursi(Mitra $mitra, array $d, ?RelaxKursi $kursi = null): RelaxKursi
    {
        $nama = trim((string) ($d['nama'] ?? ''));
        if ($nama === '') {
            throw new AppException(422, 'Nama kursi wajib diisi.');
        }
        $bentrok = RelaxKursi::where('id_mitra', $mitra->id)->whereRaw('lower(nama) = ?', [mb_strtolower($nama)])
            ->when($kursi, fn ($q) => $q->whereKeyNot($kursi->id))->exists();
        if ($bentrok) {
            throw new AppException(422, "Kursi \"{$nama}\" sudah ada di {$mitra->nama}.");
        }
        $isi = ['nama' => mb_substr($nama, 0, 100), 'aktif' => (bool) ($d['aktif'] ?? true)];
        if ($kursi) {
            abort_unless($kursi->id_mitra === $mitra->id, 404);
            $kursi->update($isi);

            return $kursi;
        }

        return RelaxKursi::create($isi + ['id_mitra' => $mitra->id]);
    }

    // ---- Masuk / keluar (token Bearer untuk FE Relax) ----

    /** @return array{token:string, pengguna:User, mitra:Mitra} */
    public function masuk(string $username, string $sandi, ?string $perangkat = null): array
    {
        $this->pastikanInstans();
        $user = User::where('username', trim($username))->first();
        if (! $user || ! Hash::check($sandi, $user->password_hash) || $user->status !== 'aktif') {
            throw new AppException(401, 'Username atau kata sandi salah, atau akun tidak aktif.');
        }
        $mitra = $user->id_mitra ? Mitra::find($user->id_mitra) : null;
        if (! $mitra || ! $mitra->aktif()) {
            throw new AppException(403, 'Akun mitra ini sedang nonaktif — hubungi petugas Wafi Mart.');
        }
        if (! $mitra->penyedia_jasa) {
            throw new AppException(403, 'Akun ini bukan penyedia jasa Relax — hubungi petugas Wafi Mart.');
        }
        $token = Str::random(80);
        RelaxToken::create([
            'id_pengguna' => $user->id_pengguna, 'nama_perangkat' => self::teks($perangkat) ?? 'Relax',
            'token_hash' => hash('sha256', $token),
        ]);

        return ['token' => $token, 'pengguna' => $user, 'mitra' => $mitra];
    }

    public function keluar(RelaxToken $token): void
    {
        $token->delete();
    }

    // ---- Kiosk ----

    /** @return array{perangkat:RelaxPerangkat, kode:string, kedaluwarsa:\Illuminate\Support\Carbon} */
    public function buatKodeKiosk(Mitra $mitra, ?string $nama, int $idPengguna): array
    {
        $nama = trim((string) $nama) ?: 'Kiosk Relax';
        $kode = $this->kodeAcak();
        $perangkat = RelaxPerangkat::create([
            'id_mitra' => $mitra->id, 'nama' => mb_substr($nama, 0, 100), 'kode_pasang' => $kode,
            'kode_kedaluwarsa' => now()->addMinutes(self::MENIT_KODE_KIOSK), 'dibuat_oleh' => $idPengguna,
        ]);
        Jejak::catat('buat_kode_kiosk_relax', ['modul' => self::MODUL, 'id_pengguna' => $idPengguna,
            'ref_jenis' => 'relax_perangkat', 'ref_id' => $perangkat->id,
            'detail' => "Kode kiosk Relax untuk {$mitra->nama} ({$perangkat->nama})"]);

        return ['perangkat' => $perangkat, 'kode' => $kode, 'kedaluwarsa' => $perangkat->kode_kedaluwarsa];
    }

    /**
     * Perangkat kiosk memasukkan kode pasang → mendapat token perangkat (disimpan di perangkat kiosk itu).
     *
     * @return array{token:string, perangkat:RelaxPerangkat, mitra:Mitra}
     */
    public function pasangKiosk(string $kode, ?string $nama = null): array
    {
        $this->pastikanInstans();
        $kode = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $kode));
        $perangkat = RelaxPerangkat::whereNotNull('kode_pasang')->where('kode_pasang', $kode)
            ->where('kode_kedaluwarsa', '>', now())->first();
        if (! $perangkat) {
            throw new AppException(422, 'Kode pasang tidak dikenal atau sudah kedaluwarsa — minta kode baru dari akun mitra.');
        }
        $mitra = $perangkat->mitra;
        if (! $mitra || ! $mitra->aktif() || ! $mitra->penyedia_jasa) {
            throw new AppException(403, 'Mitra perangkat ini tidak aktif atau bukan penyedia jasa Relax.');
        }
        $token = Str::random(80);
        $perangkat->update([
            'token_hash' => hash('sha256', $token), 'kode_pasang' => null, 'kode_kedaluwarsa' => null,
            'nama' => $nama && trim($nama) !== '' ? mb_substr(trim($nama), 0, 100) : $perangkat->nama,
        ]);

        return ['token' => $token, 'perangkat' => $perangkat, 'mitra' => $mitra];
    }

    public function cabutPerangkat(Mitra $mitra, int $id): void
    {
        $p = RelaxPerangkat::where('id_mitra', $mitra->id)->findOrFail($id);
        $p->update(['token_hash' => null, 'kode_pasang' => null, 'kode_kedaluwarsa' => null]);
        Jejak::catat('cabut_kiosk_relax', ['modul' => self::MODUL, 'ref_jenis' => 'relax_perangkat', 'ref_id' => $p->id,
            'detail' => "Kiosk Relax {$p->nama} dicabut dari {$mitra->nama}"]);
    }

    private function kodeAcak(): string
    {
        do {
            $k = '';
            for ($i = 0; $i < 6; $i++) {
                $k .= self::ALFABET_KODE[random_int(0, strlen(self::ALFABET_KODE) - 1)];
            }
        } while (RelaxPerangkat::where('kode_pasang', $k)->exists());

        return $k;
    }

    private function pastikanInstans(): void
    {
        if (! Instans::adalah('wafimart')) {
            abort(404);
        }
    }

    private static function teks(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, 100);
    }
}
