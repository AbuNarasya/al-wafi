<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PembayaranGaji;
use App\Models\Hrd\PengaturanHrd;
use App\Models\User;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use Illuminate\Support\Facades\DB;

/**
 * PEMBAYARAN GAJI BERSIH (HRD Fase 7a) — melunasi Utang Gaji dari jurnal akrual Fase 6b.
 *
 *  - Cara bayar dipilih HRD (setelan `cara_bayar_gaji`, di balik brankas, tiap perubahan masuk log brankas):
 *      rincian → HRD menyerahkan daftar per orang (nama, rekening, nominal) yang TERBUKA bagi keuangan;
 *      berkas  → HRD mengunduh berkas transfer (CSV umum) untuk diunggah ke internet banking; keuangan
 *                hanya melihat jumlah orang & total.
 *  - SIAPKAN (HRD, brankas terbuka, paket Disetujui): baris transfer dari slip; ditolak bila ada gaji bersih
 *    minus / rekening belum lengkap, atau totalnya tak sama dengan Utang Gaji di ringkasan jurnal.
 *  - BAYAR (keuangan, tanpa brankas): D Utang Gaji / K rekening bank sebesar total; paket → Dibayar.
 *    Penyiap tak boleh mencatat pembayarannya sendiri.
 *  - BATAL BAYAR: jurnal dibalik, pembayaran kembali Siap, paket kembali Disetujui. TARIK (HRD, selagi Siap):
 *    pembayaran gugur (rincian terbuka dihapus) — mis. untuk membetulkan rekening lalu menyiapkan ulang.
 */
final class BayarGaji
{
    public const KUNCI_CARA = 'cara_bayar_gaji';

    public static function cara(): ?string
    {
        $c = PengaturanHrd::nilai(self::KUNCI_CARA);

        return isset(PembayaranGaji::CARA[$c]) ? $c : null;
    }

    public static function aturCara(string $cara, User $oleh): bool
    {
        if (! isset(PembayaranGaji::CARA[$cara])) {
            throw new AppException(422, 'Cara bayar tidak dikenal.');
        }
        $lama = self::cara();
        if ($lama === $cara) {
            return false;
        }
        PengaturanHrd::updateOrCreate(['kunci' => self::KUNCI_CARA], ['nilai' => $cara, 'diubah_oleh' => $oleh->id_pengguna]);
        BrankasHrd::catatPengaturan('Cara bayar gaji: '.($lama ? PembayaranGaji::CARA[$lama] : 'belum dipilih').' → '.PembayaranGaji::CARA[$cara]);

        return true;
    }

    /**
     * Baris transfer dari slip paket (butuh brankas): satu baris per karyawan bergaji bersih > 0.
     *
     * @return array{baris:list<array{kode:string,nama:string,bank:string,no_rekening:string,atas_nama:string,nominal:int}>, kurang:list<string>}
     */
    public static function baris(PaketGaji $paket): array
    {
        $slip = $paket->slip()->with('karyawan')->get();
        $rahasia = KaryawanRahasia::whereIn('kode_karyawan', $slip->pluck('kode_karyawan'))->get()->keyBy('kode_karyawan');
        $baris = [];
        $kurang = [];
        foreach ($slip as $s) {
            $nama = $s->karyawan?->nama ?? $s->kode_karyawan;
            $bersih = (int) ($s->dataRincian()['bersih'] ?? 0);
            if ($bersih < 0) {
                $kurang[] = "{$nama}: gaji bersih minus.";

                continue;
            }
            if ($bersih === 0) {
                continue;
            }
            $r = $rahasia[$s->kode_karyawan] ?? null;
            $rek = preg_replace('/[\s.\-]/', '', (string) $r?->no_rekening);
            if (! $r || $rek === '' || trim((string) $r->nama_bank) === '') {
                $kurang[] = "{$nama}: bank / nomor rekening belum diisi.";

                continue;
            }
            $baris[] = ['kode' => $s->kode_karyawan, 'nama' => $nama, 'bank' => trim($r->nama_bank), 'no_rekening' => $rek,
                'atas_nama' => trim((string) $r->atas_nama_rekening) ?: $nama, 'nominal' => $bersih];
        }
        usort($baris, fn ($a, $b) => strcasecmp($a['nama'], $b['nama']));

        return ['baris' => $baris, 'kurang' => $kurang];
    }

    /** Berkas transfer CSV umum (kolom: No, Nama, Bank, No Rekening, Atas Nama, Nominal, Keterangan). */
    public static function csv(PaketGaji $paket, array $baris): string
    {
        $h = fopen('php://temp', 'r+');
        fputcsv($h, ['No', 'Nama', 'Bank', 'No Rekening', 'Atas Nama', 'Nominal', 'Keterangan'], ',', '"', '');
        foreach (array_values($baris) as $i => $b) {
            fputcsv($h, [$i + 1, $b['nama'], $b['bank'], $b['no_rekening'], $b['atas_nama'], $b['nominal'], 'Gaji '.$paket->namaPeriode()], ',', '"', '');
        }
        rewind($h);
        $isi = stream_get_contents($h);
        fclose($h);

        return $isi;
    }

    public static function siapkan(PaketGaji $paket, User $oleh): PembayaranGaji
    {
        if ($paket->status !== 'disetujui') {
            throw new AppException(422, 'Pembayaran hanya bisa disiapkan untuk paket yang sudah disetujui keuangan.');
        }
        if ($paket->pembayaran()->exists()) {
            throw new AppException(422, 'Pembayaran paket ini sudah disiapkan.');
        }
        $cara = self::cara();
        if (! $cara) {
            throw new AppException(422, 'Pilih dulu cara bayar gaji di HRD → Pembayaran Gaji.');
        }
        ['baris' => $baris, 'kurang' => $kurang] = self::baris($paket);
        if ($kurang) {
            throw new AppException(422, 'Belum bisa disiapkan: '.implode(' ', $kurang));
        }
        if (! $baris) {
            throw new AppException(422, 'Tidak ada gaji bersih yang perlu ditransfer.');
        }
        $total = array_sum(array_column($baris, 'nominal'));
        $utang = (int) ($paket->ringkasan_jurnal['total']['bersih'] ?? -1);
        if ($total !== $utang) {
            throw new AppException(422, 'Total transfer Rp '.number_format($total, 0, ',', '.').' tidak sama dengan Utang Gaji di jurnal Rp '
                .number_format($utang, 0, ',', '.').'. Batalkan persetujuan lalu proses ulang paketnya.');
        }

        return DB::transaction(function () use ($paket, $oleh, $cara, $baris, $total) {
            $p = new PembayaranGaji([
                'id_paket' => $paket->id, 'cara' => $cara, 'status' => 'siap', 'jumlah_orang' => count($baris), 'total' => $total,
                'rincian' => $cara === 'rincian' ? $baris : null,
                'sidik' => $cara === 'berkas' ? hash('sha256', self::csv($paket, $baris)) : null,
                'disiapkan_oleh' => $oleh->id_pengguna, 'disiapkan_pada' => now(),
            ]);
            $p->catat('disiapkan', $oleh, PembayaranGaji::CARA[$cara]);
            $p->save();
            $paket->catat('pembayaran disiapkan', $oleh, PembayaranGaji::CARA[$cara]);
            $paket->save();
            JurnalGaji::kabari(JurnalGaji::penyetuju()->reject(fn ($id) => $id === $oleh->id_pengguna)->all(), $paket,
                'Gaji siap dibayar', 'Gaji '.$paket->namaPeriode().' siap ditransfer ('.count($baris).' orang) — catat pembayarannya.');

            return $p;
        });
    }

    /** Isi berkas transfer (cara berkas) — dibangun ulang dari slip, ditolak bila berbeda dari saat disiapkan. */
    public static function berkas(PembayaranGaji $p): string
    {
        if ($p->cara !== 'berkas' || $p->status === 'batal') {
            throw new AppException(422, 'Pembayaran ini tidak memakai berkas transfer.');
        }
        $paket = $p->paket;
        ['baris' => $baris, 'kurang' => $kurang] = self::baris($paket);
        $isi = self::csv($paket, $baris);
        if ($kurang || ! hash_equals((string) $p->sidik, hash('sha256', $isi))) {
            throw new AppException(409, 'Data rekening atau gaji berubah sejak pembayaran disiapkan. Tarik pembayaran ini lalu siapkan ulang.');
        }
        BrankasHrd::catatUnduh('Berkas transfer gaji '.$paket->namaPeriode().' — '.$p->jumlah_orang.' orang');

        return $isi;
    }

    public static function tarik(PembayaranGaji $p, User $oleh): void
    {
        if ($p->status !== 'siap') {
            throw new AppException(422, 'Hanya pembayaran yang belum dicatat keuangan yang bisa ditarik.');
        }
        DB::transaction(function () use ($p, $oleh) {
            $p->fill(['status' => 'batal', 'rincian' => null]);
            $p->catat('ditarik HRD', $oleh);
            $p->save();
            $p->paket->catat('pembayaran ditarik', $oleh);
            $p->paket->save();
        });
    }

    public static function bayar(PembayaranGaji $p, User $oleh, string $kodeBank, string $tanggal): PembayaranGaji
    {
        if ($p->status !== 'siap') {
            throw new AppException(422, 'Pembayaran ini tidak sedang menunggu dicatat.');
        }
        if ($p->disiapkan_oleh === $oleh->id_pengguna) {
            throw new AppException(403, 'Pembayaran yang Anda siapkan sendiri harus dicatat orang lain.');
        }
        $paket = $p->paket;
        if ($paket->status !== 'disetujui') {
            throw new AppException(422, 'Paket gaji ini tidak dalam status Disetujui.');
        }
        $bank = BankAccount::where('status', 'aktif')->find($kodeBank);
        if (! $bank) {
            throw new AppException(422, 'Pilih rekening kas/bank yang aktif.');
        }
        $utangGaji = AkunPenggajian::peta()['utang_gaji'];
        if (! $utangGaji) {
            throw new AppException(422, 'Akun Utang Gaji belum diisi di HRD → Akun Penggajian.');
        }

        return DB::transaction(function () use ($p, $paket, $oleh, $bank, $tanggal, $utangGaji) {
            $nama = CoaDetail::whereIn('kode_coa', [$utangGaji, $bank->kode_coa])->pluck('nama_coa', 'kode_coa');
            $ket = 'Bayar gaji '.$paket->namaPeriode().' ('.$p->jumlah_orang.' karyawan)';
            $entry = PostingService::postJournal([
                'referensi' => 'BG-'.$paket->periode->format('Y-m'), 'tanggal' => $tanggal,
                'sumber_modul' => JurnalGaji::SUMBER, 'id_sumber' => (string) $paket->id, 'id_pengguna' => $oleh->id_pengguna,
                'keterangan' => $ket,
                'lines' => [
                    ['kode_coa' => $utangGaji, 'nama_coa' => $nama[$utangGaji] ?? null, 'debet' => (string) $p->total, 'kredit' => '0', 'keterangan' => $ket],
                    ['kode_coa' => $bank->kode_coa, 'nama_coa' => $nama[$bank->kode_coa] ?? null, 'debet' => '0', 'kredit' => (string) $p->total, 'keterangan' => $ket],
                ],
            ]);
            $p->fill(['status' => 'dibayar', 'kode_coa_bank' => $bank->kode_coa, 'tanggal_bayar' => $tanggal, 'journal_entry_id' => $entry->id,
                'dibayar_oleh' => $oleh->id_pengguna, 'dibayar_pada' => now()]);
            $p->catat('dibayar', $oleh, ($bank->nama_rekening ?: $bank->kode_coa).' · '.$tanggal);
            $p->save();
            $paket->status = 'dibayar';
            $paket->catat('dibayar', $oleh);
            $paket->save();
            JurnalGaji::kabari(array_filter([$p->disiapkan_oleh]), $paket, 'Gaji sudah dibayar', 'Pembayaran gaji '.$paket->namaPeriode().' dicatat keuangan.');

            return $p;
        });
    }

    public static function batalBayar(PembayaranGaji $p, User $oleh, string $alasan): PembayaranGaji
    {
        if ($p->status !== 'dibayar') {
            throw new AppException(422, 'Hanya pembayaran yang sudah dicatat yang bisa dibatalkan.');
        }

        return DB::transaction(function () use ($p, $oleh, $alasan) {
            if ($p->journal_entry_id) {
                ReversalService::reverseJournalEntry($p->journal_entry_id, ['id_pengguna' => $oleh->id_pengguna, 'keteranganPrefix' => 'Batal — ']);
            }
            $p->fill(['status' => 'siap', 'kode_coa_bank' => null, 'tanggal_bayar' => null, 'journal_entry_id' => null,
                'dibayar_oleh' => null, 'dibayar_pada' => null]);
            $p->catat('pembayaran dibatalkan', $oleh, $alasan);
            $p->save();
            $paket = $p->paket;
            $paket->status = 'disetujui';
            $paket->catat('pembayaran dibatalkan', $oleh, $alasan);
            $paket->save();
            JurnalGaji::kabari(array_filter([$p->disiapkan_oleh]), $paket, 'Pembayaran gaji dibatalkan',
                'Pembayaran gaji '.$paket->namaPeriode().' dibatalkan keuangan (jurnal dibalik): '.$alasan);

            return $p;
        });
    }
}
