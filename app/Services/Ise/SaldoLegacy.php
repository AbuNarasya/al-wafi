<?php

namespace App\Services\Ise;

use App\Exceptions\AppException;
use App\Models\DompetSantri;
use App\Models\KartuSantri;
use App\Models\Santri;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * BACA SALDO DOMPET LEGACY (Wafi Pay) lewat API ISE & bandingkan dengan ERP (29 Des 2026). HANYA MEMBACA:
 * tak ada saldo, jurnal, atau baris database yang ditulis.
 *
 *  • GET /santri/wallet, kunci tersendiri (ISE_KUNCI_DOMPET), berpaginasi maksimal 1000 baris.
 *  • id_erp = santri.id. `saldo` null = dompet TIDAK DITEMUKAN, bukan nol. Lebih dari satu dompet = saldonya dijumlah ISE.
 *  • Saldo hanya keadaan saat dibaca (tanpa riwayat), jadi bacaan yang dipakai memindahkan saldo harus diambil
 *    sesudah Wafi Pay berhenti; `transaksi_akhir` membuktikannya.
 *  • Bacaan yang tak utuh (halaman kurang, id ganda, isi tak terbaca) = GAGAL, bukan laporan setengah jadi.
 */
final class SaldoLegacy
{
    private const PER_HALAMAN = 1000;

    /** Cara pencocokan ISE yang tak perlu diperiksa ulang; selain ini (mis. `name`) ditandai. */
    private const COCOK_PASTI = ['mapping', 'rfid', 'nis'];

    /** @return list<array<string,mixed>> */
    public function tarik(): array
    {
        $kunci = (string) config('services.ise.kunci_dompet');
        if ($kunci === '') {
            throw new AppException(422, 'ISE_KUNCI_DOMPET belum dipasang di server ini. Pasang dengan deploy/pasang-kunci-dompet-ise.sh.');
        }
        $semua = [];
        $halaman = 1;
        do {
            [$data, $meta] = $this->halaman($kunci, $halaman);
            foreach ($data as $b) {
                $id = is_array($b) ? ($b['id_erp'] ?? null) : null;
                if (! is_numeric($id)) {
                    throw new AppException(502, "Jawaban ISE halaman {$halaman} memuat baris tanpa id_erp.");
                }
                if (isset($semua[(int) $id])) {
                    throw new AppException(502, "id_erp {$id} muncul dua kali di jawaban ISE. Ulangi beberapa saat lagi.");
                }
                $semua[(int) $id] = $this->baris($b);
            }
            $akhir = (int) $meta['last_page'];
        } while ($halaman++ < $akhir);

        if (count($semua) !== (int) $meta['total']) {
            throw new AppException(502, 'Bacaan tidak utuh: ISE menyebut '.$meta['total'].' santri, yang terbaca '.count($semua).'. Ulangi beberapa saat lagi.');
        }

        return array_values($semua);
    }

    /**
     * @param  list<array<string,mixed>>  $legacy  hasil tarik()
     * @return array{baris:list<array<string,mixed>>, ringkas:array<string,mixed>}
     */
    public function bandingkan(array $legacy): array
    {
        $santri = Santri::query()->get(['id', 'nis', 'nama', 'status'])->keyBy('id');
        $kartu = KartuSantri::where('status', 'aktif')->pluck('uid', 'id_santri');
        $dompet = DompetSantri::pluck('saldo', 'id_santri');

        // Satu dompet Legacy yang terpasang ke dua santri akan terhitung dua kali.
        $pemakai = [];
        foreach ($legacy as $l) {
            foreach ($l['id_dompet'] as $d) {
                $pemakai[$d][] = $l['id_erp'];
            }
        }

        $baris = [];
        foreach ($legacy as $l) {
            $s = $santri->get($l['id_erp']);
            $catatan = [];
            if (! $s) {
                $catatan[] = 'tidak ada di ERP';
            } else {
                if (self::rapi($s->nama) !== self::rapi($l['nama'])) {
                    $catatan[] = 'nama beda';
                }
                if ($s->status !== 'aktif') {
                    $catatan[] = 'tidak aktif di ERP';
                }
            }
            if ($l['saldo'] === null) {
                $catatan[] = 'dompet tidak ditemukan';
            } else {
                $uid = $kartu->get($l['id_erp']);
                // ISE membuang nol di depan nomor kartu, ERP menyimpan 10 digit.
                $kartuSama = $uid !== null && in_array(ltrim((string) $uid, '0'), array_map(fn ($n) => ltrim($n, '0'), $l['nomor']), true);
                // Nomor kartu yang sama sudah membuktikan pencocokan lewat nama.
                if (! $kartuSama && ! in_array($l['cara'], self::COCOK_PASTI, true)) {
                    $catatan[] = $l['cara'] === 'name' ? 'dicocokkan lewat nama' : 'cara cocok tidak dikenal';
                }
                if (count($l['id_dompet']) > 1) {
                    $catatan[] = 'dompet lebih dari satu';
                }
                foreach ($l['id_dompet'] as $d) {
                    if (count($pemakai[$d]) > 1) {
                        $catatan[] = 'dompet dipakai santri lain';
                        break;
                    }
                }
                if (bccomp($l['saldo'], '0', 2) < 0) {
                    $catatan[] = 'saldo minus';
                }
                if ($uid !== null && ! $kartuSama) {
                    $catatan[] = 'nomor kartu beda';
                }
            }
            $baris[] = $this->hasil($l['id_erp'], $s, $l, (string) ($dompet->get($l['id_erp']) ?? '0'), $catatan);
        }

        $terbaca = array_flip(array_column($legacy, 'id_erp'));
        foreach ($santri as $s) {
            if ($s->status === 'aktif' && ! isset($terbaca[$s->id])) {
                $baris[] = $this->hasil($s->id, $s, null, (string) ($dompet->get($s->id) ?? '0'), ['tidak ada di ISE']);
            }
        }
        usort($baris, fn ($a, $b) => $a['id_santri'] <=> $b['id_santri']);

        $ringkas = ['terbaca' => count($legacy), 'berdompet' => 0, 'bersaldo' => 0, 'total_legacy' => '0', 'total_siap' => '0',
            'total_periksa' => '0', 'total_erp' => '0', 'perlu_periksa' => 0, 'catatan' => [], 'transaksi_akhir' => null];
        foreach ($baris as $b) {
            $ringkas['total_erp'] = bcadd($ringkas['total_erp'], $b['saldo_erp'], 2);
            $saldo = $b['saldo_legacy'] ?? '0';
            $ringkas['berdompet'] += $b['saldo_legacy'] !== null ? 1 : 0;
            $ringkas['bersaldo'] += bccomp($saldo, '0', 2) !== 0 ? 1 : 0;
            $ringkas['total_legacy'] = bcadd($ringkas['total_legacy'], $saldo, 2);
            $kunci = $b['catatan'] ? 'total_periksa' : 'total_siap';
            $ringkas[$kunci] = bcadd($ringkas[$kunci], $saldo, 2);
            $ringkas['perlu_periksa'] += $b['catatan'] ? 1 : 0;
            foreach ($b['catatan'] as $c) {
                $ringkas['catatan'][$c] = ($ringkas['catatan'][$c] ?? 0) + 1;
            }
            if ($b['transaksi_akhir'] && (! $ringkas['transaksi_akhir'] || $b['transaksi_akhir']->gt($ringkas['transaksi_akhir']))) {
                $ringkas['transaksi_akhir'] = $b['transaksi_akhir'];
            }
        }
        arsort($ringkas['catatan']);

        return ['baris' => $baris, 'ringkas' => $ringkas];
    }

    /** @return array{0:list<mixed>,1:array<string,mixed>} */
    private function halaman(string $kunci, int $halaman): array
    {
        try {
            $r = Http::withHeaders(['X-Api-Key' => $kunci])->acceptJson()->timeout(60)->connectTimeout(10)
                // Daftar izin IP ISE hanya IPv4 VPS; kunci tak boleh ikut pengalihan ke alamat lain.
                ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]])
                ->get(rtrim((string) config('services.ise.url'), '/').'/santri/wallet',
                    ['page' => $halaman, 'per_page' => self::PER_HALAMAN, 'sort' => 'id_erp', 'order' => 'asc']);
        } catch (\Throwable $e) {
            throw new AppException(502, 'ISE tidak terjangkau: '.mb_substr($e->getMessage(), 0, 200));
        }
        $isi = $r->json();
        if (! $r->ok() || ! is_array($isi) || ($isi['success'] ?? false) !== true) {
            $pesan = is_array($isi) && is_string($isi['message'] ?? null) ? mb_substr($isi['message'], 0, 200) : 'jawaban tidak dikenal';
            $saran = match ($r->status()) {
                401 => ' Periksa ISE_KUNCI_DOMPET.',
                403 => ' Minta ISE mengizinkan alamat IP server ini.',
                503 => ' Database Legacy sedang tidak dapat dihubungi ISE.',
                default => '',
            };
            throw new AppException(502, "ISE menolak (HTTP {$r->status()}): {$pesan}.{$saran}");
        }
        $meta = $isi['meta'] ?? null;
        if (! is_array($isi['data'] ?? null) || ! is_array($meta) || ! is_numeric($meta['total'] ?? null) || ! is_numeric($meta['last_page'] ?? null)) {
            throw new AppException(502, 'Bentuk jawaban ISE tidak sesuai dokumennya (data / meta).');
        }

        return [array_values($isi['data']), $meta];
    }

    /** @param array<string,mixed> $b @return array<string,mixed> */
    private function baris(array $b): array
    {
        $dompet = array_values(array_filter((array) ($b['wallets'] ?? []), 'is_array'));
        $saldo = $b['saldo'] ?? null;
        if (($saldo !== null && ! is_numeric($saldo)) || ($saldo === null) !== ($dompet === [])) {
            throw new AppException(502, "Saldo id_erp {$b['id_erp']} tidak terbaca di jawaban ISE.");
        }
        $waktu = array_filter(array_map(fn ($d) => self::waktu($d['transaksi_terakhir'] ?? null), $dompet));

        return [
            'id_erp' => (int) $b['id_erp'],
            'nis' => (string) ($b['nis'] ?? ''),
            'nama' => (string) ($b['name'] ?? ''),
            'cara' => (string) ($b['match_method'] ?? ''),
            'saldo' => $saldo === null ? null : number_format((float) $saldo, 2, '.', ''),
            'id_dompet' => array_map(fn ($d) => (string) ($d['id'] ?? ''), $dompet),
            'nomor' => array_map(fn ($d) => (string) ($d['wallet_number'] ?? ''), $dompet),
            'transaksi_akhir' => $waktu ? max($waktu) : null,
        ];
    }

    /**
     * @param  array<string,mixed>|null  $l
     * @param  list<string>  $catatan
     * @return array<string,mixed>
     */
    private function hasil(int $id, ?Santri $s, ?array $l, string $saldoErp, array $catatan): array
    {
        return [
            'id_santri' => $id, 'nis' => $s?->nis ?? $l['nis'] ?? '', 'nama' => $s?->nama ?? $l['nama'] ?? '',
            'nama_ise' => $l['nama'] ?? '', 'saldo_legacy' => $l['saldo'] ?? null, 'saldo_erp' => $saldoErp,
            'cara' => $l['cara'] ?? '', 'nomor' => implode(' ', $l['nomor'] ?? []),
            'transaksi_akhir' => $l['transaksi_akhir'] ?? null, 'catatan' => $catatan,
        ];
    }

    /** "20:48:54 24/12/2026" → waktu; bentuk lain diabaikan. */
    private static function waktu(mixed $teks): ?Carbon
    {
        try {
            return is_string($teks) && $teks !== '' ? Carbon::createFromFormat('H:i:s d/m/Y', $teks, 'Asia/Jakarta') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function rapi(?string $nama): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $nama));
    }
}
