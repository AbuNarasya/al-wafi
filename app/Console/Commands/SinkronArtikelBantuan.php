<?php

namespace App\Console\Commands;

use App\Support\Instans;
use Illuminate\Console\Command;

/**
 * Menyamakan artikel Asisten Bantuan di database dengan berkas panduan di `docs/` — dijalankan otomatis oleh
 * skrip kirim/rilis sesudah migrasi (aturan user 16 Des 2026: setiap perubahan sistem ikut memperbarui
 * Asisten Bantuan). Berkas dipilih menurut instans; tiap berkas diimpor lewat `bantuan:impor-artikel`
 * (cocok lewat JUDUL: yang ada diperbarui, yang baru ditambah, yang tak ada di berkas dibiarkan).
 *
 * Satu berkas gagal (mis. masih bertanda [PERLU DICEK]) tak menghentikan yang lain; perintah lalu keluar
 * GAGAL supaya terlihat di log kirim — skrip kirim tetap melanjutkan.
 */
class SinkronArtikelBantuan extends Command
{
    protected $signature = 'bantuan:sinkron {--uji : hanya menampilkan rencana, tidak menyimpan}';

    protected $description = 'Samakan artikel Asisten Bantuan dengan berkas docs/bantuan-* sesuai instans';

    /** @return list<array{0:string,1:string}> [berkas, audiens] untuk instans ini */
    public static function daftarBerkas(): array
    {
        $staf = Instans::adalah('wafimart')
            ? ['umum', 'keuangan', 'wafimart']
            : ['umum', 'keuangan', 'erp-kesantrian', 'erp-tambahan'];
        // Panduan HRD baru dimuat saat modulnya hidup (HRD_AKTIF, dan bukan instans Wafi Mart).
        if (Instans::modulHidup('hrd-gaji')) {
            $staf[] = 'hrd';
        }
        $daftar = array_map(fn ($b) => ["docs/bantuan-staf/{$b}.md", 'staf'], $staf);
        if (Instans::portalWali()) {
            $daftar[] = ['docs/bantuan-wali/panduan-portal-wali.md', 'wali'];
            $daftar[] = ['docs/bantuan-wali/faq-wali.md', 'wali'];
        }

        return $daftar;
    }

    public function handle(): int
    {
        $gagal = 0;
        foreach (self::daftarBerkas() as [$berkas, $audiens]) {
            if (! is_file(base_path($berkas))) {
                $this->warn("Lewati (tak ada): {$berkas}");

                continue;
            }
            $this->line("{$berkas} ({$audiens}):");
            $hasil = $this->call('bantuan:impor-artikel', array_filter([
                'berkas' => $berkas, '--audiens' => $audiens, '--jalankan' => ! $this->option('uji'),
            ]));
            $gagal += $hasil === self::SUCCESS ? 0 : 1;
        }

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }
}
