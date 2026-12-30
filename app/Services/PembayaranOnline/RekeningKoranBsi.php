<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\PengaturanVaBsi;
use App\Models\TransaksiGateway;
use App\Models\Wali;
use App\Support\Import\BacaXlsx;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * PENCAIRAN VA BSI DARI REKENING KORAN (30 Des 2026).
 *
 * Maja mencairkan otomatis tiap malam (±23.15), SATU baris kredit per pembayaran, sudah dipotong biayanya:
 *     FT26356XXXXX\N10 | MB - BPI 3513<nomor VA> Trf Dari - … | 4,200,000.00 | CR
 * Hanya baris "BPI <angka>" yang diambil; baris lain (transfer biasa, pindah buku) dihitung lalu diabaikan. Tiap baris
 * dicocokkan ke pembayaran VA lunas milik nomor VA itu: total − jumlah masuk = potongan. Nomor FT disimpan di
 * pembayarannya, jadi rekening koran yang sama atau yang tanggalnya bertumpuk aman diunggah ulang.
 */
final class RekeningKoranBsi
{
    private const KOLOM = ['waktu' => 'Date', 'ft' => 'FT Number', 'keterangan' => 'Description', 'jumlah' => 'Amount', 'cr' => 'CR'];

    /** Selisih total VA dengan dana masuk yang masih masuk akal sebagai potongan. */
    private const POTONGAN_MAKS = '25000';

    /** @return array{rekening:string, periode:string, sampai:string, lain:int, baris:list<array{waktu:string,ft:string,va:string,keterangan:string,jumlah:string}>} */
    public static function baca(string $path): array
    {
        $kepala = null;
        $info = [];
        $lain = 0;
        $sampai = '';
        $data = [];
        $kode = (string) PengaturanVaBsi::kini()->awalan_tampil;
        foreach (BacaXlsx::baris($path) as $sel) {
            if ($kepala === null) {
                if (in_array(self::KOLOM['ft'], $sel, true)) {
                    foreach (self::KOLOM as $kunci => $judul) {
                        $kepala[$kunci] = array_search($judul, $sel, true);
                        if ($kepala[$kunci] === false) {
                            throw new AppException(422, "Kolom \"{$judul}\" tidak ada. Unggah Account Statement asli dari BSI (.xlsx).");
                        }
                    }
                } elseif (isset($sel['A'], $sel['B'])) {
                    $info[$sel['A']] = $sel['B'];
                }

                continue;
            }
            $ambil = fn (string $k) => $sel[$kepala[$k]] ?? '';
            if ($ambil('ft') === '') {
                continue;
            }
            $waktu = self::waktu($ambil('waktu'));
            $sampai = max($sampai, $waktu);
            // Kode institusi dilepas dari depan; nomor yang tak berawalan kode itu bukan VA pesantren ini.
            if (strcasecmp($ambil('cr'), 'CR') !== 0 || ! preg_match('/\bBPI\s+'.$kode.'(\d{6,})/', $ambil('keterangan'), $m)) {
                $lain++;

                continue;
            }
            $data[] = ['waktu' => $waktu, 'ft' => explode('\\', $ambil('ft'))[0], 'va' => $m[1],
                'keterangan' => $ambil('keterangan'), 'jumlah' => self::angka($ambil('jumlah'))];
        }
        if ($kepala === null) {
            throw new AppException(422, 'Tabel mutasi (kolom "FT Number") tidak ditemukan. Unggah Account Statement asli dari BSI (.xlsx).');
        }

        return ['rekening' => preg_replace('/\D/', '', $info['Account'] ?? ''), 'periode' => $info['Date Period'] ?? '', 'sampai' => $sampai,
            'lain' => $lain, 'baris' => $data];
    }

    /**
     * Cocokkan dengan pembayaran VA BSI lunas yang belum cair.
     * status: cocok · sudah (pernah dibukukan) · periksa (VA milik keluarga di ERP tapi pembayarannya tak ketemu) · asing.
     *
     * @return array{baris:list<array<string,mixed>>, total:array<string,string>, jumlah:array<string,int>, beda:int, belum:\Illuminate\Support\Collection}
     */
    public static function periksa(array $koran): array
    {
        $va = array_values(array_unique(array_column($koran['baris'], 'va')));
        $semua = TransaksiGateway::with('wali')->where('penyedia', 'bsi')->where('status', 'lunas')->whereIn('nomor_va', $va)
            ->orderBy('dibayar_pada')->orderBy('id')->get();
        $cair = \App\Models\SettlementGateway::whereIn('id', $semua->pluck('id_settlement')->filter()->unique())->get()->keyBy('id');
        $keluarga = Wali::whereIn('nomor_va_bsi', $va)->pluck('nama', 'nomor_va_bsi');
        $sudahFt = $semua->pluck('ft_bank')->filter()->flip();
        $terpakai = [];
        $pasangan = [];
        $potongan = fn (TransaksiGateway $t, array $b) => Money::sub((string) $t->total, $b['jumlah']);

        // Putaran 1 = potongannya persis tarif; putaran 2 = potongan lain yang masih masuk akal. Yang persis didahulukan
        // supaya dua pembayaran keluarga yang sama tak saling tertukar.
        foreach ([true, false] as $persis) {
            foreach ($koran['baris'] as $i => $b) {
                if (isset($pasangan[$i]) || isset($sudahFt[$b['ft']])) {
                    continue;
                }
                $calon = $semua->first(function ($t) use ($b, $persis, $terpakai, $potongan) {
                    // Batas bawah memakai waktu DIBUAT: waktu lunas di ERP bisa terlambat bila notifikasinya tak sampai.
                    if ($t->id_settlement !== null || isset($terpakai[$t->id]) || $t->nomor_va !== $b['va'] || $t->created_at->gt($b['waktu'])) {
                        return false;
                    }
                    $p = $potongan($t, $b);

                    return $persis ? Money::eq($p, self::tarif($t)) : ! Money::isNegative($p) && Money::lte($p, self::POTONGAN_MAKS);
                });
                if ($calon) {
                    $pasangan[$i] = $calon;
                    $terpakai[$calon->id] = true;
                }
            }
        }

        $hasil = [];
        $total = ['total' => '0', 'potongan' => '0', 'cair' => '0'];
        $jumlah = ['cocok' => 0, 'sudah' => 0, 'periksa' => 0, 'asing' => 0];
        $beda = 0;
        foreach ($koran['baris'] as $i => $b) {
            $t = $pasangan[$i] ?? null;
            $p = $t ? $potongan($t, $b) : null;
            $manual = ! $t && $semua->contains(fn ($s) => $s->ft_bank === null && $s->nomor_va === $b['va'] && ! Money::isNegative($potongan($s, $b))
                && Money::lte($potongan($s, $b), self::POTONGAN_MAKS) && ($cair[$s->id_settlement] ?? null)?->tanggal_cair->toDateString() === substr($b['waktu'], 0, 10));
            $status = match (true) {
                $t !== null => 'cocok',
                isset($sudahFt[$b['ft']]), $manual => 'sudah',
                isset($keluarga[$b['va']]) => 'periksa',
                default => 'asing',
            };
            $lain = $t !== null && self::tarif($t) !== null && ! Money::eq($p, self::tarif($t));
            $jumlah[$status]++;
            $beda += $lain ? 1 : 0;
            $hasil[] = $b + ['status' => $status, 'id_transaksi' => $t?->id, 'order_id' => $t?->order_id, 'total' => $t ? (string) $t->total : null,
                'potongan' => $p, 'beda_potongan' => $lain, 'keluarga' => $keluarga[$b['va']] ?? $t?->wali?->nama];
            if ($t) {
                $total = ['total' => Money::add($total['total'], (string) $t->total), 'potongan' => Money::add($total['potongan'], $p),
                    'cair' => Money::add($total['cair'], $b['jumlah'])];
            }
        }

        return ['baris' => $hasil, 'total' => $total, 'jumlah' => $jumlah, 'beda' => $beda,
            'belum' => $koran['sampai'] === '' ? collect() : PencairanBsi::belumCair()->reject(fn ($t) => isset($terpakai[$t->id]))
                ->filter(fn ($t) => $t->dibayar_pada->lte($koran['sampai']))->values()];
    }

    /** Rekening bank di ERP yang nomornya sama dengan rekening korannya. */
    public static function rekeningErp(array $koran): ?string
    {
        return $koran['rekening'] === '' ? null : BankAccount::where('status', 'aktif')->get()
            ->first(fn ($b) => preg_replace('/\D/', '', (string) $b->no_rekening) === $koran['rekening'])?->kode_coa;
    }

    private static function tarif(TransaksiGateway $t): ?string
    {
        return TarifVaBsi::berlaku(TarifVaBsi::POTONGAN, $t->dibayar_pada);
    }

    private static function angka(string $v): string
    {
        $v = str_replace([',', ' '], '', $v);
        if (! is_numeric($v)) {
            throw new AppException(422, "Nominal \"{$v}\" di rekening koran tidak terbaca.");
        }

        return Money::of($v);
    }

    private static function waktu(string $v): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', $v)->toDateTimeString();
        } catch (\Throwable) {
            throw new AppException(422, "Tanggal \"{$v}\" di rekening koran tidak terbaca.");
        }
    }
}
