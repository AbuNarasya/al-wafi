<?php

namespace App\Console\Commands;

use App\Exceptions\AppException;
use App\Services\Ise\SaldoLegacy;
use Illuminate\Console\Command;

/** Baca saldo Wafi Pay (Legacy) dari ISE & bandingkan dengan ERP. Tak mengubah apa pun — lihat App\Services\Ise\SaldoLegacy. */
class SaldoLegacyBandingkan extends Command
{
    protected $signature = 'ise:saldo-legacy
        {--berkas= : Tulis rincian per santri ke berkas CSV ini (berisi nama & saldo santri, hapus sesudah dipakai)}';

    protected $description = 'Baca saldo dompet Legacy dari ISE dan bandingkan dengan santri ERP. Hanya membaca, tidak mengubah saldo.';

    public function handle(SaldoLegacy $layanan): int
    {
        $berkas = trim((string) $this->option('berkas'));
        if ($berkas !== '' && file_exists($berkas)) {
            $this->error("Berkas sudah ada: {$berkas}. Pakai nama lain.");

            return self::FAILURE;
        }
        try {
            $legacy = $layanan->tarik();
        } catch (AppException $e) {
            $this->error('GAGAL, tidak ada laporan yang dibuat.');
            $this->line($e->getMessage());

            return self::FAILURE;
        }
        $dibaca = now('Asia/Jakarta');
        ['baris' => $baris, 'ringkas' => $r] = $layanan->bandingkan($legacy);

        $rp = fn (string $v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $this->info('Saldo Legacy dibaca '.$dibaca->format('d/m/Y H:i:s').' WIB. Saldo ERP tidak diubah.');
        $this->table(['Ringkasan', 'Nilai'], [
            ['Santri terbaca dari ISE', $r['terbaca']],
            ['Punya dompet Legacy', $r['berdompet']],
            ['Saldonya tidak nol', $r['bersaldo']],
            ['Total saldo Legacy', $rp($r['total_legacy'])],
            ['  tanpa catatan', $rp($r['total_siap'])],
            ['  perlu diperiksa', $rp($r['total_periksa'])],
            ['Total saldo dompet santri di ERP', $rp($r['total_erp'])],
            ['Santri perlu diperiksa', $r['perlu_periksa']],
            ['Transaksi Legacy terakhir', $r['transaksi_akhir']?->format('d/m/Y H:i:s') ?? '-'],
        ]);
        if ($r['catatan']) {
            $this->table(['Yang perlu diperiksa', 'Santri'], array_map(null, array_keys($r['catatan']), array_values($r['catatan'])));
        }

        return $berkas === '' ? self::SUCCESS : $this->tulis($berkas, $baris);
    }

    /** @param list<array<string,mixed>> $baris */
    private function tulis(string $berkas, array $baris): int
    {
        $umask = umask(0077); // hanya pemilik akun server yang bisa membaca
        $f = @fopen($berkas, 'x');
        umask($umask);
        if (! $f) {
            $this->error("Berkas tidak bisa ditulis: {$berkas}");

            return self::FAILURE;
        }
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['ID Santri', 'NIS', 'Nama ERP', 'Nama ISE', 'Saldo Legacy', 'Saldo ERP', 'Cara cocok', 'Nomor dompet', 'Transaksi terakhir', 'Catatan'], ';', '"', '\\');
        foreach ($baris as $b) {
            fputcsv($f, array_map(self::aman(...), [$b['id_santri'], $b['nis'], $b['nama'], $b['nama_ise'],
                $b['saldo_legacy'] === null ? '' : (float) $b['saldo_legacy'], (float) $b['saldo_erp'], $b['cara'], $b['nomor'],
                $b['transaksi_akhir']?->format('Y-m-d H:i:s') ?? '', implode('; ', $b['catatan'])]), ';', '"', '\\');
        }
        fclose($f);
        $this->line('Rincian '.count($baris)." santri: {$berkas}");

        return self::SUCCESS;
    }

    /** Teks dari luar tak boleh dibaca Excel sebagai rumus. */
    private static function aman(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && str_contains("=+-@\t\r", $v[0]) ? "'".$v : $v;
    }
}
