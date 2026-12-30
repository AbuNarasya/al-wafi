<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CompanySettings;
use App\Models\JournalEntry;
use App\Models\SettlementGateway as Batch;
use App\Models\TransaksiGateway;
use App\Services\Ledger\Authorization;
use App\Services\Ledger\DocNumber;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use App\Support\Audit\Jejak;
use App\Support\Import\BacaXlsx;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SETTLEMENT DOKU DARI LAPORAN XLSX (keputusan user 17 Des 2026).
 *
 * Staf mengunggah laporan settlement DOKU, dan SATU jurnal terbit per batch. Dua cara pembukuan saat lunas
 * bisa bercampur dalam satu batch (lihat JurnalGateway):
 *
 *  • POTONGAN SUDAH DIJURNAL saat lunas (`potongan_lunas`, sejak 21 Des 2026 — DOKU memotong fee seketika):
 *    Rekening DOKU berisi amount − potongan_lunas. Selisih = potongan_lunas − fee aktual (tarif terlambat diubah).
 *  • CARA TITIPAN (potongan_lunas null): Rekening DOKU berisi amount, biaya di Titipan Biaya Admin.
 *    Selisih = biaya − fee aktual.
 *
 *     D Bank penerima          Σ dana cair (PAY TO MERCHANT)
 *     D Titipan Biaya Admin    Σ biaya (cara titipan saja)
 *     K Rekening DOKU          Σ yang tercatat di Rekening DOKU
 *     K Pendapatan Selisih     Σ selisih   — DEBET bila fee lebih besar
 *
 * Penjaga: invoice harus dikenal, lunas, nominalnya sama, belum pernah di-settle, dan tidak dibukukan dengan
 * cara lama (potongan sudah dijurnal saat lunas — transaksi sebelum 17 Des sore). Batch ID yang sama tak bisa
 * diimpor dua kali selama batch-nya aktif. Refund belum didukung (dicatat manual).
 */
final class SettlementGateway
{
    public const SUMBER = 'SettlementDoku';

    private const KOLOM = ['invoice' => 'DOKU INVOICE', 'amount' => 'AMOUNT', 'fee' => 'FEE', 'cair' => 'PAY TO MERCHANT',
        'tanggal' => 'PAY OUT DATE', 'tipe' => 'TRANSACTION TYPE', 'kanal' => 'PAYMENT CHANNEL NAME'];

    /**
     * Baca laporan settlement DOKU.
     *
     * @return array{batch_id:string, baris:list<array{invoice:string,amount:string,fee:string,cair:string,tanggal:string,tipe:string,kanal:string}>, ringkasan:array<string,string>}
     */
    public static function baca(string $path): array
    {
        $baris = BacaXlsx::baris($path);
        $ringkasan = [];
        $kepala = null;
        $data = [];
        foreach ($baris as $sel) {
            if ($kepala === null) {
                if (in_array(self::KOLOM['invoice'], $sel, true)) {
                    $kepala = [];
                    foreach (self::KOLOM as $kunci => $judul) {
                        $huruf = array_search($judul, $sel, true);
                        if ($huruf === false) {
                            throw new AppException(422, "Kolom \"{$judul}\" tidak ada di laporan. Unggah laporan settlement asli dari DOKU.");
                        }
                        $kepala[$kunci] = $huruf;
                    }

                    continue;
                }
                // Bagian ringkasan di atas tabel: kolom A = judul, B = nilai.
                if (isset($sel['A'], $sel['B'])) {
                    $ringkasan[$sel['A']] = $sel['B'];
                }

                continue;
            }
            $invoice = $sel[$kepala['invoice']] ?? '';
            if ($invoice === '') {
                continue;
            }
            $data[] = [
                'invoice' => $invoice,
                'amount' => self::angka($sel[$kepala['amount']] ?? ''),
                'fee' => self::angka($sel[$kepala['fee']] ?? ''),
                'cair' => self::angka($sel[$kepala['cair']] ?? ''),
                'tanggal' => self::tanggal($sel[$kepala['tanggal']] ?? ''),
                'tipe' => $sel[$kepala['tipe']] ?? '',
                'kanal' => $sel[$kepala['kanal']] ?? '',
            ];
        }
        if ($kepala === null) {
            throw new AppException(422, 'Tabel transaksi (kolom "DOKU INVOICE") tidak ditemukan. Unggah laporan settlement asli dari DOKU.');
        }
        $batch = trim((string) ($ringkasan['Batch ID'] ?? ''));
        if ($batch === '') {
            throw new AppException(422, 'Batch ID tidak ada di laporan settlement.');
        }
        if ($data === []) {
            throw new AppException(422, 'Laporan settlement tidak berisi transaksi.');
        }

        return ['batch_id' => $batch, 'baris' => $data, 'ringkasan' => $ringkasan];
    }

    /**
     * Cocokkan laporan dengan pembayaran VA di ERP.
     *
     * @return array{baris:list<array<string,mixed>>, total:array<string,string>, galat:list<string>, tanggal_cair:?string}
     */
    public static function periksa(array $laporan): array
    {
        $galat = [];
        if (Batch::where('kanal', 'doku')->where('batch_id', $laporan['batch_id'])->where('status', 'aktif')->exists()) {
            $galat[] = 'Batch ini sudah pernah diimpor.';
        }
        $tx = TransaksiGateway::where('penyedia', 'doku')->whereIn('order_id', array_column($laporan['baris'], 'invoice'))->get()->keyBy('order_id');
        $total = ['amount' => '0', 'fee' => '0', 'cair' => '0', 'biaya' => '0', 'selisih' => '0', 'rekening' => '0'];
        $perAkun = [];   // akun penampung asal => yang dikeluarkan dari sana
        $beda = [];   // potongan_lunas ≠ fee aktual → tarif potongan perlu diperbarui
        $tanggal = null;
        $dilihat = [];
        $hasil = [];
        foreach ($laporan['baris'] as $b) {
            $t = $tx[$b['invoice']] ?? null;
            $masalah = match (true) {
                isset($dilihat[$b['invoice']]) => 'Invoice ganda di laporan.',
                strcasecmp($b['tipe'], 'Purchase') !== 0 => "Jenis \"{$b['tipe']}\" belum didukung — catat manual dengan Jurnal Umum.",
                $t === null => 'Invoice tidak dikenal di ERP.',
                $t->status !== 'lunas' => 'Pembayaran belum tercatat lunas di ERP.',
                $t->id_settlement !== null => 'Sudah pernah di-settle.',
                $t->potongan !== null => 'Dibukukan dengan cara lama (potongan sudah dijurnal saat lunas) — catat settlement-nya manual dengan Jurnal Umum.',
                ! Money::isZero(Money::sub($b['amount'], (string) $t->total)) => 'Nominal berbeda dengan pembayaran di ERP (Rp '.number_format((float) $t->total, 0, ',', '.').').',
                ! Money::isZero(Money::sub(Money::sub($b['amount'], $b['fee']), $b['cair'])) => 'Amount − Fee tidak sama dengan Pay To Merchant.',
                $b['tanggal'] === null => 'Pay Out Date tidak terbaca.',
                default => null,
            };
            $dilihat[$b['invoice']] = true;
            $dijurnal = $t?->potongan_lunas !== null ? Money::of($t->potongan_lunas) : null;
            // Cara potongan: titipan tak dipakai (biaya 0 di jurnal settlement), Rekening DOKU = amount − potongan.
            $biaya = $t && $dijurnal === null ? Money::of($t->biaya) : '0';
            $selisih = $dijurnal !== null ? Money::sub($dijurnal, $b['fee']) : Money::sub($biaya, $b['fee']);
            $rekening = $dijurnal !== null ? Money::sub($b['amount'], $dijurnal) : $b['amount'];
            $hasil[] = $b + ['biaya' => $biaya, 'potongan_lunas' => $dijurnal, 'selisih' => $selisih, 'masalah' => $masalah, 'id_transaksi' => $t?->id,
                'nama_bank' => $t ? (TransaksiGateway::LABEL_BANK[$t->bank] ?? $t->bank) : null];
            if ($masalah !== null) {
                $galat[] = "{$b['invoice']}: {$masalah}";

                continue;
            }
            foreach (['amount', 'fee', 'cair'] as $k) {
                $total[$k] = Money::add($total[$k], $b[$k]);
            }
            $total['biaya'] = Money::add($total['biaya'], $biaya);
            $total['selisih'] = Money::add($total['selisih'], $selisih);
            $total['rekening'] = Money::add($total['rekening'], $rekening);
            $asal = AkunTransit::asal($t);
            $perAkun[$asal] = Money::add($perAkun[$asal] ?? '0', $rekening);
            if ($dijurnal !== null && ! Money::isZero(Money::sub($dijurnal, $b['fee']))) {
                $k = $dijurnal.'|'.$b['fee'];
                $beda[$k] ??= ['dijurnal' => $dijurnal, 'fee' => $b['fee'], 'jumlah' => 0, 'sejak' => $t->dibayar_pada?->toDateString()];
                $beda[$k]['jumlah']++;
                $beda[$k]['sejak'] = min($beda[$k]['sejak'] ?? '9999', $t->dibayar_pada?->toDateString() ?? '9999');
            }
            $tanggal = max($tanggal ?? $b['tanggal'], $b['tanggal']);
        }
        if (! Money::isZero($total['selisih']) && self::akunSelisih() === null) {
            $galat[] = 'Akun Pendapatan Selisih Biaya Layanan belum dipilih di KEUANGAN › Pengaturan Payment Gateway › DOKU.';
        }

        return ['baris' => $hasil, 'total' => $total, 'galat' => $galat, 'tanggal_cair' => $tanggal, 'beda_tarif' => array_values($beda),
            'per_akun' => $perAkun];
    }

    /** Bukukan satu batch — diperiksa ULANG di dalam transaksi dengan baris dikunci. */
    public static function simpan(array $laporan, string $rekeningTujuan, int $idPengguna, ?string $namaBerkas = null): Batch
    {
        $tujuan = BankAccount::where('kode_coa', $rekeningTujuan)->where('status', 'aktif')->first();
        if (! $tujuan) {
            throw new AppException(422, 'Pilih rekening bank penerima yang aktif.');
        }
        if ($rekeningTujuan === PembayaranOnline::kodeRekening()) {
            throw new AppException(422, 'Rekening penerima tidak boleh sama dengan akun penampung DOKU.');
        }

        return DB::transaction(function () use ($laporan, $rekeningTujuan, $idPengguna, $namaBerkas) {
            TransaksiGateway::whereIn('order_id', array_column($laporan['baris'], 'invoice'))->lockForUpdate()->get();
            $cek = self::periksa($laporan);
            if ($cek['galat'] !== []) {
                throw new AppException(422, 'Settlement tidak bisa dibukukan: '.implode(' ', $cek['galat']));
            }
            $t = $cek['total'];
            $tanggal = $cek['tanggal_cair'];
            // Batas nominal per level berlaku seperti Pindah Buku.
            Authorization::authorizeByUser($idPengguna, $t['cair']);
            $akunBiaya = PembayaranOnline::akunBiaya();
            $akunSelisih = self::akunSelisih();

            $baris = [['kode_coa' => $rekeningTujuan, 'debet' => $t['cair'], 'kredit' => '0']];
            if (Money::gtZero($t['biaya'])) {
                $baris[] = ['kode_coa' => $akunBiaya, 'debet' => $t['biaya'], 'kredit' => '0'];
            }
            foreach ($cek['per_akun'] as $akun => $n) {
                $baris[] = ['kode_coa' => (string) $akun, 'debet' => '0', 'kredit' => $n];
            }
            if (Money::gtZero($t['selisih'])) {
                $baris[] = ['kode_coa' => $akunSelisih, 'debet' => '0', 'kredit' => $t['selisih']];
            } elseif (Money::isNegative($t['selisih'])) {
                $baris[] = ['kode_coa' => $akunSelisih, 'debet' => Money::sub('0', $t['selisih']), 'kredit' => '0'];
            }
            $jumlah = count($cek['baris']);
            $entry = PostingService::postJournal([
                'referensi' => DocNumber::nextJournalRef('STL', $tanggal),
                'tanggal' => $tanggal,
                'keterangan' => "Settlement DOKU {$jumlah} transaksi — fee Rp ".number_format((float) $t['fee'], 0, ',', '.')
                    .' — batch '.$laporan['batch_id'],
                'sumber_modul' => self::SUMBER,
                'id_pengguna' => $idPengguna,
                'lines' => $baris,
            ]);

            $batch = Batch::create([
                'kanal' => 'doku', 'batch_id' => $laporan['batch_id'], 'tanggal_cair' => $tanggal, 'jumlah_transaksi' => $jumlah,
                'total_amount' => $t['amount'], 'total_fee' => $t['fee'], 'total_cair' => $t['cair'], 'total_biaya' => $t['biaya'],
                'total_selisih' => $t['selisih'], 'kode_rekening_tujuan' => $rekeningTujuan, 'journal_entry_id' => $entry->id,
                'nama_berkas' => $namaBerkas, 'status' => 'aktif', 'dicatat_oleh' => $idPengguna,
            ]);
            $entry->update(['id_sumber' => (string) $batch->id]);
            foreach ($cek['baris'] as $b) {
                TransaksiGateway::whereKey($b['id_transaksi'])->update(['id_settlement' => $batch->id, 'potongan' => $b['fee']]);
            }
            Jejak::catat('settlement_doku', ['modul' => 'book-transfer', 'ref_jenis' => 'SettlementGateway', 'ref_id' => $batch->id,
                'id_pengguna' => $idPengguna, 'detail' => ['batch' => $laporan['batch_id'], 'transaksi' => $jumlah, 'cair' => $t['cair'], 'fee' => $t['fee']]]);
            if ($cek['beda_tarif'] !== []) {
                DB::afterCommit(fn () => self::kabariBedaTarif($cek['beda_tarif'], $idPengguna));
            }

            return $batch;
        });
    }

    /** Batalkan batch: jurnalnya dibalik, transaksinya kembali "belum di-settle" (bisa diimpor ulang). */
    public static function void(int $id, string $alasan, int $idPengguna): Batch
    {
        return DB::transaction(function () use ($id, $alasan, $idPengguna) {
            $batch = Batch::whereKey($id)->where('kanal', 'doku')->lockForUpdate()->first();
            if (! $batch || $batch->status !== 'aktif') {
                throw new AppException(422, 'Settlement tidak ditemukan atau sudah dibatalkan.');
            }
            if ($batch->journal_entry_id && JournalEntry::whereKey($batch->journal_entry_id)->value('status') === 'aktif') {
                ReversalService::reverseJournalEntry($batch->journal_entry_id, [
                    'keteranganPrefix' => "Void Settlement DOKU ({$alasan}) — ", 'id_pengguna' => $idPengguna,
                ]);
            }
            TransaksiGateway::where('id_settlement', $batch->id)->update(['id_settlement' => null, 'potongan' => null]);
            $batch->update(['status' => 'void']);
            Jejak::catat('void_settlement_doku', ['modul' => 'book-transfer', 'ref_jenis' => 'SettlementGateway', 'ref_id' => $batch->id,
                'id_pengguna' => $idPengguna, 'detail' => ['alasan' => $alasan]]);

            return $batch;
        });
    }

    /** VA lunas yang belum di-settle (dibukukan dengan cara baru) — dana yang masih ditahan DOKU. */
    public static function belumCair(): \Illuminate\Support\Collection
    {
        return TransaksiGateway::where('penyedia', 'doku')->where('status', 'lunas')->whereNull('id_settlement')->whereNull('potongan')
            ->orderBy('dibayar_pada')->get();
    }

    /** Saldo yang semestinya ada di DOKU (Ready to Settle) menurut ERP: total − potongan yang sudah dijurnal. */
    public static function saldoDitahan(): string
    {
        return self::belumCair()->reduce(fn (string $s, $t) => Money::add($s, Money::sub((string) $t->total, $t->potongan_lunas !== null ? (string) $t->potongan_lunas : '0')), '0');
    }

    /** Lonceng untuk pemegang hak ubah pg-doku: fee di laporan ≠ tarif potongan di ERP. */
    private static function kabariBedaTarif(array $beda, int $idPengguna): void
    {
        $b = $beda[0];
        try {
            $ids = \App\Models\HakAksesModul::where('kode_modul', 'pg-doku')->where('ubah', true)->pluck('id_pengguna')->all();
            $penerima = \App\Models\User::where('status', 'aktif')->where(fn ($q) => $q->whereIn('id_pengguna', $ids)->orWhere('is_admin', true))
                ->pluck('id_pengguna');
            $pesan = 'Laporan settlement memotong Rp '.number_format((float) $b['fee'], 0, ',', '.').' per transaksi, tarif potongan di ERP Rp '
                .number_format((float) $b['dijurnal'], 0, ',', '.').'. Selisihnya sudah dikoreksi otomatis; perbarui tarif potongan supaya saldo akun penampung DOKU tetap sama dengan DOKU.';
            (new \App\Services\Modules\NotificationService)->kirim($penerima->map(fn ($id) => [
                'id_pengguna' => (int) $id, 'judul' => 'Potongan DOKU berubah?', 'pesan' => $pesan,
                'jenis' => 'tarif_potongan_doku', 'ref_jenis' => 'TarifPotonganDoku', 'ref_id' => (string) $idPengguna.'-'.now()->timestamp,
            ])->all());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function akunSelisih(): ?string
    {
        return CompanySettings::whereKey(1)->value('kode_coa_selisih_biaya_va') ?: null;
    }

    /** "15,000" / "15,000.50" / "15.000" / 15000 → "15000.00" */
    private static function angka(string $teks): string
    {
        $t = preg_replace('/[^\d.,-]/', '', $teks);
        if (str_contains($t, ',') && str_contains($t, '.')) {
            $t = str_replace(',', '', $t);
        } elseif (str_contains($t, ',')) {
            $t = preg_match('/,\d{3}(,|$)/', $t) ? str_replace(',', '', $t) : str_replace(',', '.', $t);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $t)) {
            $t = str_replace('.', '', $t);
        }

        return Money::of($t === '' ? '0' : $t);
    }

    /** "17-12-2026" (DOKU) / "2026-12-17" / nomor seri Excel → Y-m-d */
    private static function tanggal(string $teks): ?string
    {
        foreach (['d-m-Y', 'd/m/Y', 'Y-m-d', 'd-m-Y H:i:s', 'Y-m-d H:i:s'] as $f) {
            $d = \DateTime::createFromFormat('!'.$f, $teks);
            if ($d !== false && $d->format($f) === $teks) {
                return $d->format('Y-m-d');
            }
        }
        if (is_numeric($teks) && (float) $teks > 40000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $teks)->toDateString();
        }

        return null;
    }
}
