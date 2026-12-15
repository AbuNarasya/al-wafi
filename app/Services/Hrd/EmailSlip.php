<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\KirimanSlip;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\SlipGaji;
use App\Models\Hrd\VerifikasiEmail;
use App\Models\Karyawan;
use App\Models\User;
use App\Notifications\SlipGajiEmail;
use App\Notifications\VerifikasiEmailSlip;
use App\Services\Modules\ResetSandiStafService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * SLIP GAJI LEWAT EMAIL TERVERIFIKASI (HRD Fase 8b, keputusan user K7 15 Des 2026).
 *
 * Alur: HRD mengisi email karyawan (data rahasia) → "Kirim tautan verifikasi" → karyawan membuka tautan
 * (tanpa akun & tanpa brankas) dan MEMBUAT SANDI PDF → HRD mengirim slip paket yang sudah disetujui; PDF-nya
 * dikunci sandi itu.
 *
 * Sandi buatan karyawan tak boleh tersimpan terbuka, padahal saat ia membuatnya brankas tidak terbuka.
 * Jalan keluarnya: sandi disegel dengan kunci turunan TOKEN tautan; token disimpan terenkripsi kunci brankas.
 * Hanya HRD (brankas terbuka) yang bisa membuka token → membuka segel → memindahkan sandi ke
 * hrd_karyawan_rahasia.sandi_slip (serap()). Server tanpa brankas hanya memegang segel yang tak terbaca.
 *
 * Pengiriman HARUS sinkron selagi brankas terbuka (bertahap PER_LANGKAH slip per permintaan): antrean latar tak
 * memegang kunci brankas, dan menitipkan PDF gaji ke tabel antrean = menyimpannya tanpa enkripsi.
 */
final class EmailSlip
{
    public const BERLAKU_HARI = 7;

    public const PER_LANGKAH = 10;

    public const SANDI_MIN = 6;

    /** HMAC alamat — pengenal status verifikasi yang tak membuka alamatnya. */
    public static function hash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }

    /**
     * Status email slip satu karyawan, tanpa brankas bila $email tak diberikan (hanya "terverifikasi atau tidak").
     *
     * @return 'kosong'|'belum'|'menunggu'|'terverifikasi'
     */
    public static function status(?KaryawanRahasia $r, ?string $email): string
    {
        if (blank($email)) {
            return 'kosong';
        }
        $h = self::hash($email);
        if ($r && $r->email_terverifikasi_hash === $h) {
            return 'terverifikasi';
        }
        $tunggu = VerifikasiEmail::where('kode_karyawan', $r?->kode_karyawan)->where('email_hash', $h)
            ->whereNull('dipakai_pada')->where('kedaluwarsa_pada', '>', now())->exists();

        return $tunggu ? 'menunggu' : 'belum';
    }

    public const STATUS = [
        'kosong' => 'Belum ada email',
        'belum' => 'Belum diverifikasi',
        'menunggu' => 'Menunggu karyawan',
        'terverifikasi' => 'Terverifikasi',
    ];

    // ── Verifikasi ──────────────────────────────────────────────────────

    /** Kirim tautan verifikasi ke email yang tercatat (brankas terbuka). Kembalian: alamat tersamar. */
    public static function kirimVerifikasi(Karyawan $k, User $oleh): string
    {
        $r = KaryawanRahasia::find($k->kode);
        $email = $r?->email;
        if (blank($email)) {
            throw new AppException(422, "Email {$k->nama} belum diisi. Isi dulu di data karyawan (bagian rahasia).");
        }
        if ($k->status !== 'aktif') {
            throw new AppException(422, "{$k->nama} tidak aktif.");
        }
        $token = Str::random(64);
        DB::transaction(function () use ($k, $email, $token, $oleh) {
            // Tautan lama yang belum dipakai gugur: hanya tautan terbaru yang sah.
            VerifikasiEmail::where('kode_karyawan', $k->kode)->whereNull('dipakai_pada')->delete();
            VerifikasiEmail::create([
                'kode_karyawan' => $k->kode,
                'email_hash' => self::hash($email),
                'token_hash' => hash('sha256', $token),
                'token' => $token,
                'kedaluwarsa_pada' => now()->addDays(self::BERLAKU_HARI),
                'dikirim_oleh' => $oleh->id_pengguna,
                'dibuat_pada' => now(),
            ]);
        });
        Notification::route('mail', $email)->notify(new VerifikasiEmailSlip(
            $k->nama, route('slip_email.verifikasi', $token), self::BERLAKU_HARI));

        return ResetSandiStafService::samarkan($email);
    }

    /** Tautan yang masih sah, atau null (tanpa brankas — dipakai halaman publik). */
    public static function cariTautan(string $token): ?VerifikasiEmail
    {
        return VerifikasiEmail::with('karyawan')->where('token_hash', hash('sha256', $token))
            ->whereNull('dipakai_pada')->where('kedaluwarsa_pada', '>', now())->first();
    }

    /** Karyawan menetapkan sandi PDF lewat tautan (TANPA brankas). */
    public static function verifikasi(string $token, string $sandi): Karyawan
    {
        return DB::transaction(function () use ($token, $sandi) {
            $v = VerifikasiEmail::where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (! $v || $v->dipakai_pada || $v->kedaluwarsa_pada->isPast()) {
                throw new AppException(410, 'Tautan ini sudah dipakai atau kedaluwarsa. Minta HRD mengirim tautan baru.');
            }
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            // Kolom RahasiaHrd (token) sengaja tak disentuh: update lewat query builder.
            VerifikasiEmail::whereKey($v->id)->update([
                'sandi_tersegel' => base64_encode($nonce.sodium_crypto_secretbox($sandi, $nonce, self::kunciToken($token))),
                'dipakai_pada' => now(),
            ]);
            KaryawanRahasia::query()->insertOrIgnore(['kode_karyawan' => $v->kode_karyawan]);
            KaryawanRahasia::whereKey($v->kode_karyawan)->update([
                'email_terverifikasi_hash' => $v->email_hash,
                'email_terverifikasi_pada' => now(),
            ]);

            return $v->karyawan;
        });
    }

    /**
     * Pindahkan sandi tersegel ke sandi_slip (brankas terbuka) — dari tautan yang sudah dipakai, untuk email
     * yang masih sama. Segel & token lalu dibuang. Kembalian: jumlah sandi yang diserap.
     */
    public static function serap(): int
    {
        $n = 0;
        foreach (VerifikasiEmail::whereNotNull('dipakai_pada')->whereNotNull('sandi_tersegel')->orderBy('id')->get() as $v) {
            $r = KaryawanRahasia::find($v->kode_karyawan);
            $mentah = base64_decode($v->sandi_tersegel);
            $sandi = sodium_crypto_secretbox_open(substr($mentah, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($mentah, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::kunciToken((string) $v->token));
            if ($r && $sandi !== false && $r->email && self::hash($r->email) === $v->email_hash) {
                $r->sandi_slip = $sandi;
                $r->save();
                $n++;
            }
            VerifikasiEmail::whereKey($v->id)->update(['sandi_tersegel' => null, 'token' => null]);
        }

        return $n;
    }

    private static function kunciToken(string $token): string
    {
        return hash_hkdf('sha256', $token, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'hrd-sandi-slip');
    }

    // ── Kirim slip ──────────────────────────────────────────────────────

    /**
     * Daftar slip paket beserta kesiapan kirimnya (brankas terbuka).
     *
     * @return list<array{slip:SlipGaji,status:string,siap:bool,alasan:?string,terkirim:?KirimanSlip,email:?string}>
     */
    public static function daftar(PaketGaji $paket): array
    {
        self::serap();
        $kiriman = KirimanSlip::whereIn('id_slip', $paket->slip()->pluck('id'))->where('status', 'terkirim')
            ->orderByDesc('id')->get()->unique('id_slip')->keyBy('id_slip');
        $hasil = [];
        foreach ($paket->slip()->with('karyawan')->get()->sortBy(fn ($s) => $s->karyawan?->nama) as $s) {
            $r = KaryawanRahasia::find($s->kode_karyawan);
            $email = $r?->email;
            $status = self::status($r, $email);
            $alasan = match (true) {
                $s->karyawan?->status !== 'aktif' => 'karyawan tidak aktif',
                $status !== 'terverifikasi' => mb_strtolower(self::STATUS[$status]),
                blank($r?->sandi_slip) => 'sandi PDF belum ada — kirim ulang tautan verifikasi',
                default => null,
            };
            $hasil[] = ['slip' => $s, 'status' => $status, 'siap' => $alasan === null, 'alasan' => $alasan,
                'terkirim' => $kiriman[$s->id] ?? null, 'email' => $email ? ResetSandiStafService::samarkan($email) : null];
        }

        return $hasil;
    }

    /**
     * Kirim satu langkah (maks PER_LANGKAH) slip yang siap & belum terkirim (atau semua yang siap bila $ulang).
     * $sudah = id slip yang sudah diolah di langkah sebelumnya dalam putaran yang sama (agar $ulang tak berputar).
     *
     * @param  list<int>  $sudah
     * @return array{terkirim:int,gagal:int,diolah:list<int>,sisa:int}
     */
    public static function kirimLangkah(PaketGaji $paket, User $oleh, bool $ulang = false, array $sudah = []): array
    {
        if (! in_array($paket->status, LaporanGaji::FINAL, true)) {
            throw new AppException(422, 'Slip baru bisa dikirim setelah paket disetujui keuangan.');
        }
        $antre = array_values(array_filter(self::daftar($paket),
            fn ($d) => $d['siap'] && ! in_array($d['slip']->id, $sudah, true) && ($ulang || ! $d['terkirim'])));
        $langkah = array_slice($antre, 0, self::PER_LANGKAH);
        $hasil = ['terkirim' => 0, 'gagal' => 0, 'diolah' => [], 'sisa' => count($antre) - count($langkah)];
        $lembaga = LaporanGaji::lembaga();
        foreach ($langkah as $d) {
            $s = $d['slip'];
            $r = KaryawanRahasia::find($s->kode_karyawan);
            $data = LaporanGaji::dataSlip($s);
            try {
                $pdf = LaporanGaji::pdfSlip([$data], $lembaga, (string) $r->sandi_slip);
                Notification::route('mail', $r->email)->notify(new SlipGajiEmail($data['nama'], $data['periode'], $lembaga['nama'],
                    $pdf, 'Slip-Gaji-'.$paket->periode->format('Y-m').'-'.$s->kode_karyawan.'.pdf'));
                $status = 'terkirim';
                $pesan = null;
                $hasil['terkirim']++;
            } catch (\Throwable $e) {
                report($e);
                $status = 'gagal';
                $pesan = Str::limit($e->getMessage(), 250);
                $hasil['gagal']++;
            }
            KirimanSlip::create(['id_slip' => $s->id, 'kode_karyawan' => $s->kode_karyawan, 'email_samaran' => $d['email'],
                'status' => $status, 'pesan' => $pesan, 'dikirim_oleh' => $oleh->id_pengguna, 'dikirim_pada' => now()]);
            $hasil['diolah'][] = $s->id;
        }
        if ($langkah) {
            BrankasHrd::catatUnduh('Email slip gaji '.$paket->namaPeriode().' — '.$hasil['terkirim'].' terkirim'
                .($hasil['gagal'] ? ', '.$hasil['gagal'].' gagal' : ''));
        }

        return $hasil;
    }
}
