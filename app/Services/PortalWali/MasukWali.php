<?php

namespace App\Services\PortalWali;

use App\Exceptions\AppException;
use App\Models\OtpWali;
use App\Models\Wali;
use App\Notifications\KodeMasukWali;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * MASUK PORTAL WALI — email → kode 6 angka → masuk.
 *
 * Pintu daftar baru: kode dikirim ke email apa pun yang sah. Pintu "wali terdaftar,
 * pertama kali masuk" & lupa password: email yang tak tercatat ditolak sebelum kode
 * dikirim (keputusan user 12 Nov 2026 — membantu salah ketik; menebak email dibatasi
 * jatah per IP). Masuk dengan password tetap tak pernah menyebut terdaftar atau tidak.
 * Sesudah kode benar barulah ditentukan: masuk, mendaftar, atau ditolak.
 *
 * Kode dikirim ke email yang DIKETIK, dan memasukkan kode yang benar adalah
 * bukti menguasai email itu. Itulah sebabnya identitas = email: tak ada jalan
 * masuk ke sebuah keluarga tanpa menguasai email yang tercatat di datanya.
 */
class MasukWali
{
    public const MENIT = 10;

    /** Jeda minta kode lagi untuk email & tujuan yang sama — tombol "Kirim ulang kode" terbuka sesudahnya (keputusan user 3 Nov 2026). */
    public const JEDA_DETIK = 180;

    public const MAKS_SALAH = 5;

    /** Batas minta kode per email & per IP — melindungi kotak masuk orang dan kuota SMTP. */
    private const BATAS_EMAIL = [3, 15 * 60];

    // Per IP dilonggarkan 10 → 40 (31 Des 2026): Wi-Fi & operator seluler membuat banyak keluarga berbagi satu IP.
    private const BATAS_IP = [40, 60 * 60];

    public const PERAN = ['ayah', 'ibu', 'wali'];

    public static function normalEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Mode uji (dev.erp, data salinan produksi): surel tak dikirim, jadi kodenya
     * ditampilkan di layar. DUA syarat sengaja dituntut — saklar `.env` DAN surel
     * mode log — supaya saklar yang terbawa ke server dengan SMTP sungguhan tetap
     * tak pernah membocorkan kode ke layar orang yang sekadar mengetik email.
     */
    public static function modeUji(): bool
    {
        return (bool) config('app.otp_tampil_di_layar') && config('mail.default') === 'log';
    }

    /**
     * @return string|null kodenya — HANYA dalam mode uji, selain itu selalu null
     *
     * @throws AppException
     */
    public function mintaKode(string $email, string $tujuan, ?string $ip, bool $wajibTerdaftar = false): ?string
    {
        $email = self::normalEmail($email);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new AppException(422, __('Alamat email tidak sah.'));
        }

        if (($sisa = $this->sisaJeda($email, $tujuan)) > 0) {
            throw new AppException(429, __('Kode baru saja dikirim. Tunggu :menit menit sebelum meminta lagi.', ['menit' => (int) ceil($sisa / 60)]));
        }
        foreach (['email' => [$email, self::BATAS_EMAIL], 'ip' => [$ip ?? '-', self::BATAS_IP]] as $jenis => [$nilai, [$maks, $detik]]) {
            $kunci = "portal-otp:{$jenis}:{$nilai}";
            if (RateLimiter::tooManyAttempts($kunci, $maks)) {
                $menit = (int) ceil(RateLimiter::availableIn($kunci) / 60);
                throw new AppException(429, __('Terlalu banyak permintaan kode. Coba lagi dalam :menit menit.', ['menit' => $menit]));
            }
            RateLimiter::hit($kunci, $detik);
        }
        // Pintu "wali terdaftar" & lupa password (keputusan user 12 Nov 2026): email yang tak tercatat di keluarga mana pun
        // ditolak SEBELUM kode dikirim, supaya salah ketik (gmail.con) langsung ketahuan. Diperiksa SESUDAH pembatas di atas,
        // jadi menebak-nebak email tetap terhitung jatah per IP. Pintu daftar baru (PSB) tak memakai saklar ini.
        if ($wajibTerdaftar && $this->cariKeluarga($email)['status'] === 'baru') {
            throw new AppException(422, __('Email yang Anda masukkan tidak terdaftar. Pastikan penulisan alamat email sudah benar.'));
        }

        $kode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otp = DB::transaction(function () use ($email, $tujuan, $kode, $ip) {
            // Kode lama yang belum terpakai gugur: hanya kode TERBARU yang berlaku.
            OtpWali::where('email', $email)->where('tujuan', $tujuan)->whereNull('dipakai_pada')
                ->update(['kedaluwarsa_pada' => now()]);

            return OtpWali::create([
                'email' => $email, 'tujuan' => $tujuan, 'kode_hash' => Hash::make($kode),
                'kedaluwarsa_pada' => now()->addMinutes(self::MENIT), 'ip' => $ip,
            ]);
        });

        // Bahasa email = bahasa portal wali saat meminta kode (tetap benar bila kelak di-antre).
        $kirim = fn () => Notification::route('mail', $email)->notify((new KodeMasukWali($kode, self::MENIT))->locale(app()->getLocale()));
        try {
            try {
                $kirim();
            } catch (TransportExceptionInterface) {
                // Server surel kadang memutus sambungan di tengah jalan: sekali lagi dengan sambungan baru.
                Mail::purge();
                $kirim();
            }
        } catch (TransportExceptionInterface $e) {
            // Kodenya tak pernah sampai → jeda 3 menit & jatah per email tak boleh ikut termakan (audit 31 Des 2026).
            report($e);
            $otp->delete();
            RateLimiter::decrement("portal-otp:email:{$email}", self::BATAS_EMAIL[1]);
            throw new AppException(502, __('Kode belum bisa dikirim ke email Anda karena gangguan server email. Coba lagi sebentar lagi.'));
        }

        return self::modeUji() ? $kode : null;
    }

    /** Detik yang tersisa sebelum kode baru boleh diminta (0 = boleh sekarang). */
    public function sisaJeda(string $email, string $tujuan): int
    {
        $terakhir = OtpWali::where('email', self::normalEmail($email))->where('tujuan', $tujuan)->latest('id')->value('created_at');

        return $terakhir ? max(0, self::JEDA_DETIK - (int) now()->diffInSeconds($terakhir, true)) : 0;
    }

    /** Benar = kode terbaru, belum kedaluwarsa, belum dipakai. Lima kali salah = kodenya hangus. */
    public function periksa(string $email, string $tujuan, string $kode): bool
    {
        $email = self::normalEmail($email);
        $kode = preg_replace('/\D/', '', $kode);

        return DB::transaction(function () use ($email, $tujuan, $kode) {
            $otp = OtpWali::where('email', $email)->where('tujuan', $tujuan)
                ->whereNull('dipakai_pada')->where('kedaluwarsa_pada', '>', now())
                ->latest('id')->lockForUpdate()->first();
            if (! $otp || $kode === '' || $otp->percobaan >= self::MAKS_SALAH) {
                return false;
            }
            if (! Hash::check($kode, $otp->kode_hash)) {
                $otp->increment('percobaan');

                return false;
            }
            $otp->update(['dipakai_pada' => now()]);

            return true;
        });
    }

    /**
     * Keluarga pemilik email ini.
     *
     * @return array{status:'satu', wali:Wali, peran:string}|array{status:'baru'|'kembar'|'nonaktif'}|array{status:'tutup', wali:Wali}
     */
    public function cariKeluarga(string $email): array
    {
        $email = self::normalEmail($email);
        $cocok = Wali::where(function ($q) use ($email) {
            foreach (self::PERAN as $p) {
                $q->orWhereRaw("lower(trim(email_{$p})) = ?", [$email]);
            }
        })->get();

        if ($cocok->isEmpty()) {
            return ['status' => 'baru'];
        }
        // Dompet melekat per keluarga — portal tak boleh menebak keluarga yang mana.
        if ($cocok->count() > 1) {
            return ['status' => 'kembar'];
        }

        $wali = $cocok->first();
        if ($wali->status !== 'aktif') {
            return ['status' => 'nonaktif'];
        }
        // Seluruh anak berakhir & tak ada lagi tagihan/saldo — portal tertutup (AksesPortal, 11 Nov 2026).
        if (! AksesPortal::terbuka($wali)) {
            return ['status' => 'tutup', 'wali' => $wali];
        }

        return ['status' => 'satu', 'wali' => $wali, 'peran' => self::peranDariEmail($wali, $email)];
    }

    /** Peran yang emailnya cocok; kontak utama didahulukan bila ayah & ibu berbagi alamat. */
    public static function peranDariEmail(Wali $wali, string $email): string
    {
        $urutan = array_unique([$wali->kontak_utama, ...self::PERAN]);
        foreach ($urutan as $p) {
            if (self::normalEmail((string) $wali->{"email_{$p}"}) === $email) {
                return $p;
            }
        }

        return (string) $wali->kontak_utama;
    }

    public static function samarkanEmail(string $email): string
    {
        [$nama, $domain] = explode('@', $email, 2) + [1 => ''];

        return mb_substr($nama, 0, 1).str_repeat('*', max(2, mb_strlen($nama) - 1)).'@'.$domain;
    }
}
