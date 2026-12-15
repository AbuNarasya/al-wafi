<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Slip gaji bulanan (HRD Fase 8b) — PDF terlampir, dikunci sandi buatan karyawan. TIDAK BOLEH di-antre
 * (ShouldQueue): lampirannya data gaji, dan tabel antrean tidak terenkripsi.
 */
class SlipGajiEmail extends Notification
{
    public function __construct(
        public readonly string $nama,
        public readonly string $periode,
        public readonly string $lembaga,
        public readonly string $pdf,
        public readonly string $namaBerkas,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Slip gaji {$this->periode} — {$this->lembaga}")
            ->greeting("Assalamu'alaikum {$this->nama},")
            ->line("Terlampir slip gaji Anda bulan {$this->periode}.")
            ->line('Buka berkas PDF-nya dengan **sandi yang Anda buat saat verifikasi email**. Lupa sandi? Minta HRD mengirim ulang tautan verifikasi, lalu buat sandi baru.')
            ->line('Slip ini rahasia — jangan teruskan email ini kepada orang lain.')
            ->attachData($this->pdf, $this->namaBerkas, ['mime' => 'application/pdf'])
            ->salutation('HRD '.$this->lembaga);
    }
}
