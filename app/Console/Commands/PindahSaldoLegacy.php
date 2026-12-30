<?php

namespace App\Console\Commands;

use App\Exceptions\AppException;
use App\Models\CompanySettings;
use App\Models\DompetSantri;
use App\Models\MutasiDompet;
use App\Models\OpeningBalance;
use App\Models\Santri;
use App\Models\User;
use App\Services\Impor\ImporSaldoAwal;
use App\Services\Modules\DompetService;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Masukkan saldo Wafi Pay (Legacy) ke Dompet Santri sebagai SALDO AWAL, tanpa jurnal (keputusan user 30 Des 2026).
 * Berkas CSV: id_santri, nis, nama, saldo. TANPA --jalankan = uji coba, tak ada yang ditulis.
 * Semua baris diperiksa dulu; satu saja bermasalah, seluruhnya batal.
 */
class PindahSaldoLegacy extends Command
{
    protected $signature = 'dompet:pindah-saldo-legacy
        {berkas : CSV berkolom id_santri, nis, nama, saldo}
        {--total= : Total rupiah yang diharapkan (wajib, angka saja)}
        {--jumlah= : Jumlah santri bersaldo yang diharapkan (wajib)}
        {--pengguna=admin : Username pencatat}
        {--jalankan : Benar-benar menulis. Tanpa ini hanya uji coba.}';

    protected $description = 'Masukkan saldo Wafi Pay (Legacy) ke Dompet Santri sebagai saldo awal tanpa jurnal.';

    public function handle(DompetService $dompet): int
    {
        try {
            $pengguna = User::where('username', $this->option('pengguna'))->first() ?? throw new AppException(422, 'Pengguna pencatat tidak ada.');
            $periode = CompanySettings::query()->value('periode_awal_pembukuan') ?? throw new AppException(422, 'Periode awal pembukuan belum diatur.');
            if (OpeningBalance::where('posted', true)->exists()) {
                throw new AppException(409, 'Saldo Awal sudah difinalisasi. Saldo dompet harus masuk sebelum finalisasi.');
            }
            $tanggal = Carbon::parse($periode)->subDay()->toDateString();
            if (! is_file($this->argument('berkas'))) {
                throw new AppException(422, 'Berkas tidak ditemukan.');
            }
            $baris = $this->periksa((new ImporSaldoAwal)->baca($this->argument('berkas')));

            $sungguhan = (bool) $this->option('jalankan');
            $db = config('database.connections.'.config('database.default').'.database');
            $this->line(($sungguhan ? 'SUNGGUHAN' : 'UJI COBA, tidak ada yang ditulis')." · database {$db} · tanggal {$tanggal}");
            $sebelum = Money::of(DompetSantri::sum('saldo'));
            $total = array_reduce($baris, fn ($s, $b) => Money::add($s, $b['saldo']), '0');

            if ($sungguhan) {
                DB::transaction(function () use ($baris, $dompet, $tanggal, $pengguna, $sebelum, $total) {
                    foreach ($baris as $b) {
                        $dompet->saldoAwalSantri($b['id'], $b['saldo'], $tanggal, 'Saldo pindahan Wafi Pay', $pengguna->id_pengguna);
                    }
                    if (! Money::eq(DompetSantri::sum('saldo'), Money::add($sebelum, $total))) {
                        throw new AppException(500, 'Total dompet sesudah pemindahan tidak cocok, semuanya dibatalkan.');
                    }
                });
            }
        } catch (AppException $e) {
            $this->error('DIBATALKAN, tidak ada yang berubah.');
            $this->line($e->getMessage());

            return self::FAILURE;
        }

        $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $this->table(['Ringkasan', 'Nilai'], [
            ['Santri menerima saldo awal', count($baris)],
            ['Total dompet santri sebelumnya', $rp($sebelum)],
            ['Saldo pindahan', $rp($total)],
            ['Total dompet santri sesudahnya', $rp(Money::add($sebelum, $total))],
        ]);

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string,string>>  $rows
     * @return list<array{id:int,saldo:string}>
     */
    private function periksa(array $rows): array
    {
        $santri = Santri::whereIn('id', array_filter(array_column($rows, 'id_santri'), 'ctype_digit'))->get()->keyBy('id');
        $sudah = MutasiDompet::where('jenis', 'saldo_awal')->where('pemilik', 'santri')
            ->join('dompet_santri', 'dompet_santri.id', '=', 'mutasi_dompet.id_dompet')->pluck('dompet_santri.id_santri')->flip();
        $rapi = fn ($n) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $n));
        $masalah = [];
        $hasil = [];
        $lihat = [];
        foreach ($rows as $i => $r) {
            $id = $r['id_santri'] ?? '';
            $s = $santri->get((int) $id);
            $saldo = $r['saldo'] ?? '';
            $sebab = match (true) {
                ! ctype_digit($id) || ! $s => 'santri tidak ditemukan',
                isset($lihat[$id]) => 'santri muncul dua kali',
                $s->status !== 'aktif' => 'santri tidak aktif',
                ($r['nis'] ?? '') !== (string) $s->nis => 'NIS berbeda dengan ERP',
                $rapi($r['nama'] ?? '') !== $rapi($s->nama) => 'nama berbeda dengan ERP',
                ! ctype_digit($saldo) => 'saldo bukan bilangan bulat positif',
                isset($sudah[$s->id]) => 'sudah punya saldo awal',
                default => null,
            };
            $lihat[$id] = true;
            if ($sebab) {
                $masalah[] = 'baris '.($i + 2).' ('.($r['nama'] ?? '?')."): {$sebab}";
            } elseif ((int) $saldo > 0) {
                $hasil[] = ['id' => $s->id, 'saldo' => Money::of($saldo)];
            }
        }
        if ($masalah) {
            throw new AppException(422, count($masalah)." baris bermasalah:\n".implode("\n", array_slice($masalah, 0, 30)));
        }
        $total = array_reduce($hasil, fn ($s, $b) => Money::add($s, $b['saldo']), '0');
        if (! ctype_digit((string) $this->option('total')) || ! Money::eq($total, $this->option('total'))) {
            throw new AppException(422, 'Total berkas '.Money::of($total).' tidak sama dengan --total.');
        }
        if ((string) count($hasil) !== (string) $this->option('jumlah')) {
            throw new AppException(422, 'Jumlah santri bersaldo '.count($hasil).' tidak sama dengan --jumlah.');
        }

        return $hasil;
    }
}
