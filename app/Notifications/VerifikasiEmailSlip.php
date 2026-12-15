<?php

namespace App\Notifications;

use App\Support\Instans;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tautan verifikasi email slip gaji karyawan (HRD Fase 8b). Tidak di-antre. */
class VerifikasiEmailSlip extends Notification
{
    public function __construct(public readonly string $nama, public readonly string $tautan, public readonly int $hari) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verifikasi email slip gaji — '.Instans::nama())
            ->greeting("Assalamu'alaikum {$this->nama},")
            ->line('HRD mendaftarkan alamat email ini untuk menerima slip gaji Anda setiap bulan.')
            ->line('Buka tautan di bawah untuk memastikan email ini milik Anda dan membuat **sandi pembuka PDF slip gaji**. Slip yang dikirim nanti hanya bisa dibuka dengan sandi itu.')
            ->action('Verifikasi & buat sandi', $this->tautan)
            ->line("Tautan berlaku {$this->hari} hari dan hanya bisa dipakai sekali.")
            ->line('Bila Anda tidak merasa bekerja di '.Instans::nama().', abaikan email ini.')
            ->salutation('HRD '.Instans::nama());
    }
}
