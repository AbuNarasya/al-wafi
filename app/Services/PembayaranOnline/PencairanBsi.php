<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\JournalEntry;
use App\Models\SettlementGateway as Batch;
use App\Models\TransaksiGateway;
use App\Services\Ledger\Authorization;
use App\Services\Ledger\DocNumber;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PENCAIRAN VA BSI (24 Des 2026) — dana VA lunas berpindah dari penampung "VA BSI dalam proses" ke rekening bank.
 *
 * Bentuk laporan Maja belum diketahui, jadi staf MENCENTANG transaksi yang cair dan mengetik dana yang masuk
 * menurut mutasi bank; potongannya = total − dana masuk. Satu jurnal per pencairan:
 *
 *     D Bank penerima          dana masuk
 *     D Titipan Biaya Admin    Σ biaya layanan yang dipungut dari wali
 *     K Penampung VA BSI       Σ total VA
 *     K/D Pendapatan Selisih   Σ biaya − potongan
 */
final class PencairanBsi
{
    public const SUMBER = 'PencairanVaBsi';

    /** VA BSI lunas yang belum dicairkan, terlama dulu. */
    public static function belumCair(): Collection
    {
        return TransaksiGateway::with('wali')->where('penyedia', 'bsi')->where('status', 'lunas')
            ->whereNull('id_settlement')->orderBy('dibayar_pada')->orderBy('id')->get();
    }

    /** @param  list<int|string>  $ids */
    public static function simpan(array $ids, string $danaMasuk, string $tanggal, string $rekeningTujuan, ?string $catatan, int $idPengguna): Batch
    {
        $penampung = PembayaranOnline::kodeRekening('bsi');
        if ($penampung === '') {
            throw new AppException(422, 'Rekening penampung VA BSI belum dipilih di KEUANGAN › Pengaturan Payment Gateway › BSI.');
        }
        if (! BankAccount::where('kode_coa', $rekeningTujuan)->where('status', 'aktif')->exists()) {
            throw new AppException(422, 'Pilih rekening bank penerima yang aktif.');
        }
        if ($rekeningTujuan === $penampung) {
            throw new AppException(422, 'Rekening penerima tidak boleh sama dengan rekening penampung VA BSI.');
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return DB::transaction(function () use ($ids, $danaMasuk, $tanggal, $rekeningTujuan, $catatan, $idPengguna, $penampung) {
            $daftar = TransaksiGateway::whereIn('id', $ids)->where('penyedia', 'bsi')->where('status', 'lunas')
                ->whereNull('id_settlement')->orderBy('id')->lockForUpdate()->get();
            if ($daftar->isEmpty() || $daftar->count() !== count($ids)) {
                throw new AppException(422, 'Sebagian transaksi sudah dicairkan atau tidak ditemukan. Muat ulang layar lalu pilih lagi.');
            }
            if ($tanggal < Carbon::parse($daftar->max('dibayar_pada'))->timezone('Asia/Jakarta')->toDateString()) {
                throw new AppException(422, 'Tanggal cair tidak boleh sebelum pembayaran terakhir yang dipilih.');
            }
            $total = $daftar->reduce(fn (string $s, $t) => Money::add($s, (string) $t->total), '0');
            $biaya = $daftar->reduce(fn (string $s, $t) => Money::add($s, (string) $t->biaya), '0');
            $cair = Money::of($danaMasuk);
            if (Money::lte($cair, '0') || Money::gt($cair, $total)) {
                throw new AppException(422, 'Dana masuk harus lebih dari nol dan tidak melebihi total VA yang dipilih (Rp '.number_format((float) $total, 0, ',', '.').').');
            }
            $potongan = Money::sub($total, $cair);
            $selisih = Money::sub($biaya, $potongan);
            $akunSelisih = PembayaranOnline::akunSelisih('bsi');
            if (! Money::isZero($selisih) && $akunSelisih === null) {
                throw new AppException(422, 'Akun Pendapatan Selisih Biaya Layanan belum dipilih di KEUANGAN › Pengaturan Payment Gateway › BSI.');
            }
            // Batas nominal per level berlaku seperti Pindah Buku.
            Authorization::authorizeByUser($idPengguna, $cair);

            $baris = [['kode_coa' => $rekeningTujuan, 'debet' => $cair, 'kredit' => '0']];
            if (Money::gtZero($biaya)) {
                $baris[] = ['kode_coa' => PembayaranOnline::akunBiaya('bsi'), 'debet' => $biaya, 'kredit' => '0'];
            }
            $baris[] = ['kode_coa' => $penampung, 'debet' => '0', 'kredit' => $total];
            if (Money::gtZero($selisih)) {
                $baris[] = ['kode_coa' => $akunSelisih, 'debet' => '0', 'kredit' => $selisih];
            } elseif (Money::isNegative($selisih)) {
                $baris[] = ['kode_coa' => $akunSelisih, 'debet' => Money::sub('0', $selisih), 'kredit' => '0'];
            }
            $ref = DocNumber::nextJournalRef('STL', $tanggal);
            $entry = PostingService::postJournal([
                'referensi' => $ref, 'tanggal' => $tanggal, 'sumber_modul' => self::SUMBER, 'id_pengguna' => $idPengguna, 'lines' => $baris,
                'keterangan' => "Pencairan VA BSI {$daftar->count()} transaksi — potongan Rp ".number_format((float) $potongan, 0, ',', '.')
                    .(trim((string) $catatan) !== '' ? ' — '.trim($catatan) : ''),
            ]);
            $batch = Batch::create([
                'kanal' => 'bsi', 'batch_id' => $ref, 'tanggal_cair' => $tanggal, 'jumlah_transaksi' => $daftar->count(),
                'total_amount' => $total, 'total_fee' => $potongan, 'total_cair' => $cair, 'total_biaya' => $biaya, 'total_selisih' => $selisih,
                'kode_rekening_tujuan' => $rekeningTujuan, 'journal_entry_id' => $entry->id, 'status' => 'aktif', 'dicatat_oleh' => $idPengguna,
            ]);
            $entry->update(['id_sumber' => (string) $batch->id]);
            TransaksiGateway::whereIn('id', $ids)->update(['id_settlement' => $batch->id]);
            Jejak::catat('pencairan_va_bsi', ['modul' => 'book-transfer', 'ref_jenis' => 'SettlementGateway', 'ref_id' => $batch->id,
                'id_pengguna' => $idPengguna, 'detail' => ['transaksi' => $daftar->count(), 'cair' => $cair, 'potongan' => $potongan]]);

            return $batch;
        });
    }

    /** Batalkan pencairan: jurnalnya dibalik, transaksinya kembali "belum cair". */
    public static function void(int $id, string $alasan, int $idPengguna): Batch
    {
        return DB::transaction(function () use ($id, $alasan, $idPengguna) {
            $batch = Batch::whereKey($id)->where('kanal', 'bsi')->lockForUpdate()->first();
            if (! $batch || $batch->status !== 'aktif') {
                throw new AppException(422, 'Pencairan tidak ditemukan atau sudah dibatalkan.');
            }
            if ($batch->journal_entry_id && JournalEntry::whereKey($batch->journal_entry_id)->value('status') === 'aktif') {
                ReversalService::reverseJournalEntry($batch->journal_entry_id, [
                    'keteranganPrefix' => "Void Pencairan VA BSI ({$alasan}) — ", 'id_pengguna' => $idPengguna,
                ]);
            }
            TransaksiGateway::where('id_settlement', $batch->id)->update(['id_settlement' => null]);
            $batch->update(['status' => 'void']);
            Jejak::catat('void_pencairan_va_bsi', ['modul' => 'book-transfer', 'ref_jenis' => 'SettlementGateway', 'ref_id' => $batch->id,
                'id_pengguna' => $idPengguna, 'detail' => ['alasan' => $alasan]]);

            return $batch;
        });
    }
}
