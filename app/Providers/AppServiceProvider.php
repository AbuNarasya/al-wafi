<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Modules\ApprovalService;
use App\Services\Modules\BudgetPengajuanService;
use App\Services\Modules\NotificationService;
use App\Services\Modules\PengajuanPembayaranService;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Kode masuk wawancara 6 digit (22 Des 2026): batas sendiri, tak berbagi hitungan dengan halaman wawancara —
        // 5/menit per IP dan 20/menit seluruhnya, supaya menebak sejuta kemungkinan tak masuk akal dalam umur kode 10 menit.
        \Illuminate\Support\Facades\RateLimiter::for('kode-wawancara', fn (\Illuminate\Http\Request $r) => [
            // Beberapa laptop pewawancara di jaringan sekolah berbagi SATU IP publik → dilonggarkan (audit 22 Des 2026).
            // 40/mnt × 10 menit masa kode = 400 tebakan dari 1 juta kemungkinan.
            \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('kode-wawancara|'.$r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perMinute(40)->by('kode-wawancara|semua'),
        ]);

        // Hari pertama pekan disebut "Ahad", bukan "Minggu" (permintaan user 15 Nov 2026) — berlaku untuk semua
        // tanggal berbahasa Indonesia yang dibentuk Carbon (translatedFormat('l'/'D'), isoFormat).
        \Carbon\Carbon::getTranslator()->setMessages('id', [
            'weekdays' => ['Ahad', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'],
            'weekdays_short' => ['Ahd', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'],
            'weekdays_min' => ['Ah', 'Sn', 'Sl', 'Rb', 'Km', 'Jm', 'Sb'],
        ]);

        $this->daftarApprovalPengajuan();
        $this->daftarApprovalAnggaran();

        // @rp(nilai) → "Rp 1.234.567" (nilai boleh string desimal "1234567.00").
        // Dibungkus <span class="rp"> + spasi tak-putus: "Rp" tak pernah pindah
        // baris meninggalkan angkanya, dan digit-nya tabular agar kolom lurus.
        Blade::directive('rp', fn ($expr) => "<?php echo '<span class=\"rp\">Rp&nbsp;' . number_format((float) ($expr), 0, ',', '.') . '</span>'; ?>");
    }

    /**
     * Sambungkan efek approval untuk Pengajuan Pembayaran ke mesin approval.
     * Pengajuan SENGAJA tidak memakai daftarHandler (posting menunggu verifikasi
     * keuangan, bukan rantai selesai) — lihat PengajuanPembayaranService.
     */
    private function daftarApprovalPengajuan(): void
    {
        $sumber = PengajuanPembayaranService::SUMBER;

        // Rantai selesai → beri tahu tim keuangan agar memverifikasi.
        ApprovalService::daftarSelesai($sumber, function (string $idDokumen) use ($sumber) {
            $rec = \App\Models\PengajuanPembayaran::find((int) $idDokumen);
            if (! $rec) {
                return;
            }
            $keuangan = User::where('tim_keuangan', true)->where('status', 'aktif')->get(['id_pengguna']);
            (new NotificationService)->kirim($keuangan->map(fn ($u) => [
                'id_pengguna' => $u->id_pengguna,
                'judul' => 'Pengajuan menunggu verifikasi keuangan',
                'pesan' => "{$rec->nomor} sudah disetujui seluruh approver. Tetapkan akun hutang & verifikasi agar biayanya diakui.",
                'jenis' => 'verifikasi_menunggu',
                'ref_jenis' => $sumber,
                'ref_id' => (string) $rec->id,
            ])->all());
        });

        // Ditolak → dokumen ikut ditolak (melepas komitmen anggaran).
        ApprovalService::daftarPenolakan($sumber, function (string $idDokumen) {
            (new PengajuanPembayaranService)->applyRejected($idDokumen);
        });
    }

    /**
     * Sambungkan Pengajuan Anggaran (§3.c) ke mesin approval.
     *
     * Memakai daftarHandler — BERBEDA dari Pengajuan Pembayaran yang menunda
     * efeknya ke verifikasi keuangan. Anggaran tak punya langkah sesudah rantai:
     * persetujuan penuh ADALAH pemicu penulisan ke tabel `budgets`.
     */
    private function daftarApprovalAnggaran(): void
    {
        $sumber = BudgetPengajuanService::SUMBER;

        ApprovalService::daftarHandler($sumber, function (string $idDokumen) {
            (new BudgetPengajuanService)->applyApproved($idDokumen);
        });

        ApprovalService::daftarPenolakan($sumber, function (string $idDokumen) {
            (new BudgetPengajuanService)->applyRejected($idDokumen);
        });

        ApprovalService::daftarPratinjau($sumber, function (string $idDokumen) {
            return (new BudgetPengajuanService)->pratinjau($idDokumen);
        });
    }
}
