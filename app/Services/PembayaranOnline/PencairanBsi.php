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
 * Jalan utama: rekening koran BSI diunggah (RekeningKoranBsi) → satu pencairan per tanggal masuk bank. Cadangannya:
 * staf MENCENTANG transaksi yang cair dan mengetik dana masuk. Potongan = total − dana masuk. Jurnalnya:
 *
 *     D Bank penerima          dana masuk — dari rekening koran: SATU BARIS PER TRANSAKSI bernomor FT (2 Jan 2027), supaya
 *                              rekonsiliasi bank bisa dicentang baris demi baris; yang dicatat manual tetap satu baris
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

    /** Penampung sudah dipilih dan rekening penerimanya sah. */
    private static function pastikanTujuan(string $rekeningTujuan): void
    {
        $penampung = PembayaranOnline::kodeRekening('bsi');
        if ($penampung === '') {
            throw new AppException(422, 'Akun penampung VA BSI belum dipilih di KEUANGAN › Pengaturan Payment Gateway › BSI.');
        }
        if (! BankAccount::where('kode_coa', $rekeningTujuan)->where('status', 'aktif')->exists()) {
            throw new AppException(422, 'Pilih rekening bank penerima yang aktif.');
        }
        if ($rekeningTujuan === $penampung) {
            throw new AppException(422, 'Rekening penerima tidak boleh sama dengan akun penampung VA BSI.');
        }
    }

    /** Dana yang mestinya masuk menurut tarif potongan Maja; null bila tarifnya belum diisi. */
    public static function perkiraanMasuk(Collection $daftar): ?string
    {
        $s = '0';
        foreach ($daftar as $t) {
            $p = TarifVaBsi::berlaku(TarifVaBsi::POTONGAN, $t->dibayar_pada);
            if ($p === null) {
                return null;
            }
            $s = Money::add($s, Money::sub((string) $t->total, $p));
        }

        return $s;
    }

    /**
     * Bukukan baris rekening koran yang cocok — dicocokkan ULANG di dalam transaksi. Satu pencairan per tanggal bank.
     *
     * @return list<Batch>
     */
    public static function imporKoran(array $koran, string $rekeningTujuan, int $idPengguna, ?string $namaBerkas = null): array
    {
        self::pastikanTujuan($rekeningTujuan);
        // Nomor rekening di koran dikenal ERP → uangnya memang masuk ke sana, bukan ke rekening lain.
        $asli = RekeningKoranBsi::rekeningErp($koran);
        if ($asli !== null && $asli !== $rekeningTujuan) {
            throw new AppException(422, 'Rekening penerima berbeda dengan nomor rekening di rekening koran.');
        }

        return DB::transaction(function () use ($koran, $rekeningTujuan, $idPengguna, $namaBerkas) {
            TransaksiGateway::where('penyedia', 'bsi')->where('status', 'lunas')->whereNull('id_settlement')->orderBy('id')->lockForUpdate()->get();
            $cocok = collect(RekeningKoranBsi::periksa($koran)['baris'])->where('status', 'cocok');
            if ($cocok->isEmpty()) {
                throw new AppException(422, 'Tidak ada baris baru yang bisa dibukukan.');
            }
            $hasil = [];
            foreach ($cocok->groupBy(fn ($b) => substr($b['waktu'], 0, 10))->sortKeys() as $tanggal => $baris) {
                $daftar = TransaksiGateway::whereIn('id', $baris->pluck('id_transaksi'))->orderBy('id')->get();
                $cair = $baris->reduce(fn (string $s, $b) => Money::add($s, $b['jumlah']), '0');
                $rincian = $baris->map(fn ($b) => ['nominal' => $b['jumlah'], 'keterangan' => mb_substr("{$b['ft']} — VA ".($b['keluarga'] ?? $b['va']), 0, 250)])->values()->all();
                $batch = self::bukukan($daftar, $cair, $tanggal, $rekeningTujuan, 'rekening koran', $idPengguna, $namaBerkas, $rincian);
                foreach ($baris as $b) {
                    TransaksiGateway::whereKey($b['id_transaksi'])->update(['ft_bank' => $b['ft'], 'potongan' => $b['potongan']]);
                }
                $hasil[] = $batch;
            }

            return $hasil;
        });
    }

    /** @param  list<int|string>  $ids */
    public static function simpan(array $ids, string $danaMasuk, string $tanggal, string $rekeningTujuan, ?string $catatan, int $idPengguna): Batch
    {
        self::pastikanTujuan($rekeningTujuan);
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return DB::transaction(function () use ($ids, $danaMasuk, $tanggal, $rekeningTujuan, $catatan, $idPengguna) {
            $daftar = TransaksiGateway::whereIn('id', $ids)->where('penyedia', 'bsi')->where('status', 'lunas')
                ->whereNull('id_settlement')->orderBy('id')->lockForUpdate()->get();
            if ($daftar->isEmpty() || $daftar->count() !== count($ids)) {
                throw new AppException(422, 'Sebagian transaksi sudah dicairkan atau tidak ditemukan. Muat ulang layar lalu pilih lagi.');
            }
            if ($tanggal < Carbon::parse($daftar->max('dibayar_pada'))->timezone('Asia/Jakarta')->toDateString()) {
                throw new AppException(422, 'Tanggal cair tidak boleh sebelum pembayaran terakhir yang dipilih.');
            }
            // Salah centang ikut terhitung sebagai "potongan" — maka yang tak sesuai tarif wajib dijelaskan.
            $harap = self::perkiraanMasuk($daftar);
            if ($harap !== null && ! Money::eq($harap, $danaMasuk) && trim((string) $catatan) === '') {
                throw new AppException(422, 'Dana masuk berbeda dari yang seharusnya (Rp '.number_format((float) $harap, 0, ',', '.')
                    .' menurut tarif potongan Maja). Periksa centangannya, atau isi Catatan dengan alasannya.');
            }

            return self::bukukan($daftar, $danaMasuk, $tanggal, $rekeningTujuan, $catatan, $idPengguna);
        });
    }

    /**
     * Satu jurnal & satu baris pencairan. Dipanggil di dalam transaksi, dengan $daftar sudah dikunci.
     *
     * @param  list<array{nominal:string,keterangan:string}>  $rincian  baris bank per transaksi; kosong = satu baris total
     */
    private static function bukukan(Collection $daftar, string $danaMasuk, string $tanggal, string $rekeningTujuan,
        ?string $catatan, int $idPengguna, ?string $namaBerkas = null, array $rincian = []): Batch
    {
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

        $baris = array_map(fn ($r) => ['kode_coa' => $rekeningTujuan, 'debet' => $r['nominal'], 'kredit' => '0', 'keterangan' => $r['keterangan'] ?? null],
            $rincian ?: [['nominal' => $cair]]);
        if (Money::gtZero($biaya)) {
            $baris[] = ['kode_coa' => PembayaranOnline::akunBiaya('bsi'), 'debet' => $biaya, 'kredit' => '0'];
        }
        // Dikosongkan dari akun tempat tiap pembayaran dulu dicatat (AkunTransit::asal), bukan setelan hari ini.
        foreach ($daftar->groupBy(fn ($t) => AkunTransit::asal($t))->sortKeys() as $penampung => $isi) {
            $baris[] = ['kode_coa' => (string) $penampung, 'debet' => '0', 'kredit' => $isi->reduce(fn (string $s, $t) => Money::add($s, (string) $t->total), '0')];
        }
        if (Money::gtZero($selisih)) {
            $baris[] = ['kode_coa' => $akunSelisih, 'debet' => '0', 'kredit' => $selisih];
        } elseif (Money::isNegative($selisih)) {
            $baris[] = ['kode_coa' => $akunSelisih, 'debet' => Money::sub('0', $selisih), 'kredit' => '0'];
        }
        $ref = DocNumber::nextJournalRef('STL', $tanggal);
        $entry = PostingService::postJournal([
            'referensi' => $ref, 'tanggal' => $tanggal, 'sumber_modul' => self::SUMBER, 'id_pengguna' => $idPengguna, 'lines' => $baris,
            'keterangan' => "Settlement VA BSI {$daftar->count()} transaksi — potongan Rp ".number_format((float) $potongan, 0, ',', '.')
                .(trim((string) $catatan) !== '' ? ' — '.trim($catatan) : ''),
        ]);
        $batch = Batch::create([
            'kanal' => 'bsi', 'batch_id' => $ref, 'tanggal_cair' => $tanggal, 'jumlah_transaksi' => $daftar->count(),
            'total_amount' => $total, 'total_fee' => $potongan, 'total_cair' => $cair, 'total_biaya' => $biaya, 'total_selisih' => $selisih,
            'kode_rekening_tujuan' => $rekeningTujuan, 'journal_entry_id' => $entry->id, 'nama_berkas' => $namaBerkas, 'status' => 'aktif', 'dicatat_oleh' => $idPengguna,
        ]);
        $entry->update(['id_sumber' => (string) $batch->id]);
        TransaksiGateway::whereIn('id', $daftar->pluck('id'))->update(['id_settlement' => $batch->id]);
        Jejak::catat('pencairan_va_bsi', ['modul' => 'book-transfer', 'ref_jenis' => 'SettlementGateway', 'ref_id' => $batch->id,
            'id_pengguna' => $idPengguna, 'detail' => ['transaksi' => $daftar->count(), 'cair' => $cair, 'potongan' => $potongan]]);

        return $batch;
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
                    'keteranganPrefix' => "Void Settlement VA BSI ({$alasan}) — ", 'id_pengguna' => $idPengguna,
                ]);
            }
            TransaksiGateway::where('id_settlement', $batch->id)->update(['id_settlement' => null, 'ft_bank' => null, 'potongan' => null]);
            $batch->update(['status' => 'void']);
            Jejak::catat('void_pencairan_va_bsi', ['modul' => 'book-transfer', 'ref_jenis' => 'SettlementGateway', 'ref_id' => $batch->id,
                'id_pengguna' => $idPengguna, 'detail' => ['alasan' => $alasan]]);

            return $batch;
        });
    }
}
