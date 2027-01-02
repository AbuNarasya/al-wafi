<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationIsian;
use App\Models\BankReconciliationItem;
use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\KasBelumJelas;
use App\Models\SettlementGateway;
use App\Models\TransaksiGateway;
use App\Services\Ledger\BagianPolicy;
use App\Services\Ledger\DocNumber;
use App\Services\Ledger\PeriodService;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use App\Services\PembayaranOnline\AkunTransit;
use App\Services\PembayaranOnline\PencairanBsi;
use App\Services\PembayaranOnline\SettlementGateway as SettlementDoku;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Modul Rekonsiliasi Bank (buku vs rekening koran). Item = baris jurnal akun bank; cleared = muncul di koran.
 *
 * Alur yang disetujui user 2 Jan 2027: yang hanya ada di rekening koran — kas masuk belum dikenali & penyesuaian (biaya admin,
 * pajak, bagi hasil) — ditampung sebagai ISIAN draf. Isian ikut menghitung selisih tetapi belum berjurnal; begitu selisih nol,
 * "Simpan & posting" menjurnal semuanya serentak, masing-masing pada tanggal di rekening koran.
 */
class BankReconciliationService
{
    private const SUMBER = 'RekonsiliasiBank';

    /**
     * Saldo buku (orientasi debet — akun bank debet-normal) s/d tanggal.
     * Saldo awal termasuk di dalamnya lewat jurnal pembuka; tabel draf
     * `opening_balances` tidak lagi ditambahkan (dulu terhitung dua kali).
     */
    private function saldoBukuAsOf(string $kodeCoa, string $tanggal): string
    {
        $sumDebet = JournalLine::where('kode_coa', $kodeCoa)
            ->whereHas('entry', fn ($q) => $q->where('tanggal', '<=', $tanggal))->sum('debet');
        $sumKredit = JournalLine::where('kode_coa', $kodeCoa)
            ->whereHas('entry', fn ($q) => $q->where('tanggal', '<=', $tanggal))->sum('kredit');

        return Money::sub($sumDebet, $sumKredit);
    }

    /** Nilai item orientasi debet. */
    private function itemNormal($i): string
    {
        return Money::sub($i->debet, $i->kredit);
    }

    /**
     * selisih = saldo_bank − (saldo_buku + Σadj + Σisian belum diposting) + Σ(item reguler belum cleared).
     *
     * @return array{efektifBuku:string,selisih:string,clearedCount:int}
     */
    private function computeTotals(BankReconciliation $rec): array
    {
        $sumAdj = $rec->isian->whereNull('journal_entry_id')->reduce(fn (string $s, $i) => Money::add($s, $i->pengaruh()), '0');
        $sumUnclearedReg = '0';
        $clearedCount = 0;
        foreach ($rec->items as $i) {
            if ($i->is_adjustment) {
                $sumAdj = Money::add($sumAdj, $this->itemNormal($i));
            } elseif (! $i->cleared) {
                $sumUnclearedReg = Money::add($sumUnclearedReg, $this->itemNormal($i));
            }
            if ($i->cleared) {
                $clearedCount++;
            }
        }
        $efektifBuku = Money::add($rec->saldo_buku, $sumAdj);
        $selisih = Money::add(Money::sub($rec->saldo_bank, $efektifBuku), $sumUnclearedReg);

        return ['efektifBuku' => $efektifBuku, 'selisih' => $selisih, 'clearedCount' => $clearedCount];
    }

    /** Baris jurnal bank s/d cut-off yang belum ada di draf ini dan belum selesai di rekonsiliasi lain. */
    private function barisBaru(BankReconciliation $rec): Collection
    {
        $selesai = BankReconciliationItem::select('journal_line_id')->where('cleared', true)
            ->whereHas('rekonsiliasi', fn ($q) => $q->where('status', 'selesai')->where('kode_coa', $rec->kode_coa));

        return JournalLine::where('kode_coa', $rec->kode_coa)
            ->whereHas('entry', fn ($q) => $q->where('tanggal', '<=', $rec->tanggal->toDateString()))
            ->whereNotIn('id', $selesai)
            ->whereNotIn('id', BankReconciliationItem::select('journal_line_id')->where('id_rekonsiliasi', $rec->id))
            ->with(['entry:id,tanggal,referensi,keterangan'])->get()
            ->sortBy([fn ($a, $b) => $a->entry->tanggal <=> $b->entry->tanggal, fn ($a, $b) => $a->id <=> $b->id]);
    }

    /** Potret saldo buku & tambahkan baris yang belum dimuat; centang lama tidak disentuh. */
    private function muat(BankReconciliation $rec): int
    {
        $baru = $this->barisBaru($rec);
        foreach ($baru as $l) {
            $rec->items()->create([
                'journal_line_id' => $l->id, 'entry_id' => $l->entry_id, 'tanggal' => $l->entry->tanggal,
                'keterangan' => $l->keterangan ?? $l->entry->keterangan ?? $l->entry->referensi,
                'debet' => $l->debet, 'kredit' => $l->kredit, 'cleared' => false, 'is_adjustment' => false,
            ]);
        }
        // Penyesuaian cara lama (langsung berjurnal) sudah ada di buku besar; dikeluarkan supaya tak terhitung dua kali.
        $adj = $rec->items()->where('is_adjustment', true)->get()->reduce(fn (string $s, $i) => Money::add($s, $this->itemNormal($i)), '0');
        $rec->update(['saldo_buku' => Money::sub($this->saldoBukuAsOf($rec->kode_coa, $rec->tanggal->toDateString()), $adj)]);

        return $baru->count();
    }

    private function ambilDraf(int $id): BankReconciliation
    {
        $rec = BankReconciliation::whereKey($id)->lockForUpdate()->first() ?? throw new AppException(404, 'Rekonsiliasi tidak ditemukan.');
        if ($rec->status !== 'draft') {
            throw new AppException(409, 'Rekonsiliasi sudah diselesaikan.');
        }

        return $rec;
    }

    /** Buat rekonsiliasi baru: snapshot saldo buku + muat baris bank belum ter-rekonsiliasi. */
    public function create(array $input, ?int $idPengguna): array
    {
        if (! BankAccount::find($input['kode_coa'])) {
            throw new AppException(400, 'Akun bank tidak ditemukan.');
        }
        // Dua draf untuk rekening yang sama = uang yang sama bisa diisi, lalu diposting, dua kali.
        $draf = BankReconciliation::where('kode_coa', $input['kode_coa'])->where('status', 'draft')->first();
        if ($draf) {
            throw new AppException(422, 'Rekening ini masih punya draf rekonsiliasi per '.$draf->tanggal->format('d/m/Y').'. Selesaikan atau hapus draf itu dulu.');
        }

        $rec = DB::transaction(function () use ($input, $idPengguna) {
            $recon = BankReconciliation::create([
                'kode_coa' => $input['kode_coa'], 'tanggal' => $input['tanggal'], 'saldo_bank' => Money::of($input['saldo_bank']),
                'saldo_buku' => '0', 'status' => 'draft', 'keterangan' => $input['keterangan'] ?? null, 'id_pengguna' => $idPengguna,
            ]);
            $this->muat($recon);

            return $recon;
        });

        return $this->get($rec->id);
    }

    /** Ikutkan jurnal yang dicatat sesudah draf dibuat. */
    public function muatUlang(int $id): int
    {
        return DB::transaction(fn () => $this->muat($this->ambilDraf($id)));
    }

    public function get(int $id): array
    {
        $rec = BankReconciliation::with(['isian', 'items' => fn ($q) => $q->orderBy('tanggal')->orderBy('id')])->find($id);
        if (! $rec) {
            throw new AppException(404, 'Rekonsiliasi tidak ditemukan.');
        }
        $bank = BankAccount::find($rec->kode_coa);
        $totals = $this->computeTotals($rec);
        $rincian = $this->rincianSettlement($rec->items);

        return [
            'id' => $rec->id,
            'kode_coa' => $rec->kode_coa,
            'nama_rekening' => $bank?->nama_rekening ?? $rec->kode_coa,
            'tanggal' => $rec->tanggal,
            'saldo_bank' => Money::of($rec->saldo_bank),
            'saldo_buku' => Money::of($rec->saldo_buku),
            'saldo_buku_efektif' => $totals['efektifBuku'],
            'selisih' => $totals['selisih'],
            'jumlah_cleared' => $totals['clearedCount'],
            'status' => $rec->status,
            'keterangan' => $rec->keterangan,
            'items' => $rec->items->map(fn ($i) => [
                'id' => $i->id,
                'journal_line_id' => $i->journal_line_id,
                'tanggal' => $i->tanggal,
                'keterangan' => $i->keterangan,
                'debet' => Money::of($i->debet),
                'kredit' => Money::of($i->kredit),
                'cleared' => $i->cleared,
                'is_adjustment' => $i->is_adjustment,
                'rincian' => $rincian[$i->id] ?? [],
            ])->all(),
            'isian' => $rec->isian->whereNull('journal_entry_id')->values(),
            'baris_baru' => $rec->status === 'draft' ? $this->barisBaru($rec)->count() : 0,
        ];
    }

    /**
     * Pencairan VA BSI yang dijurnal sebagai SATU baris total (sebelum 2 Jan 2027): rincian per transaksi seperti di rekening koran.
     *
     * @return array<int,list<array{ft:string,nama:string,nominal:string}>> id item → rinciannya
     */
    private function rincianSettlement($items): array
    {
        $batch = SettlementGateway::where('kanal', 'bsi')->where('jumlah_transaksi', '>', 1)->whereIn('journal_entry_id', $items->pluck('entry_id')->unique())
            ->get()->keyBy('journal_entry_id');
        if ($batch->isEmpty()) {
            return [];
        }
        $tx = TransaksiGateway::with('wali')->whereIn('id_settlement', $batch->pluck('id'))->whereNotNull('ft_bank')->whereNotNull('potongan')
            ->orderBy('ft_bank')->get()->groupBy('id_settlement');

        return $items->filter(fn ($i) => ($b = $batch->get($i->entry_id)) && Money::eq($i->debet, $b->total_cair) && $tx->has($b->id))
            ->mapWithKeys(fn ($i) => [$i->id => $tx[$batch[$i->entry_id]->id]->map(fn ($t) => [
                'ft' => $t->ft_bank, 'nama' => (string) $t->wali?->nama, 'nominal' => Money::sub((string) $t->total, (string) $t->potongan),
            ])->all()])->all();
    }

    /** Yang mungkin menjelaskan selisih: bukti belum diverifikasi, kas belum dimutasikan, VA belum cair. */
    public function ringkasan(string $kodeCoa, string $sampai): array
    {
        $bukti = AntreanTransfer::daftar($kodeCoa)->filter(fn ($a) => $a['tanggal'] <= $sampai);
        $kas = KasBelumJelas::terbuka()->where('kode_rekening', $kodeCoa)->get();
        $bsi = PencairanBsi::belumCair();
        $doku = SettlementDoku::belumCair();

        return [
            'bukti' => [$bukti->count(), $bukti->reduce(fn (string $s, $a) => Money::add($s, $a['jumlah']), '0')],
            'kas' => [$kas->count(), Money::of($kas->sum('sisa'))],
            'bsi' => [$bsi->count(), Money::of($bsi->sum('total'))],
            'doku' => [$doku->count(), SettlementDoku::saldoDitahan()],
        ];
    }

    public function toggleItem(int $id, int $itemId, bool $cleared): array
    {
        $rec = BankReconciliation::find($id);
        if (! $rec) {
            throw new AppException(404, 'Rekonsiliasi tidak ditemukan.');
        }
        if ($rec->status !== 'draft') {
            throw new AppException(409, 'Rekonsiliasi sudah diselesaikan.');
        }
        $item = BankReconciliationItem::find($itemId);
        if (! $item || $item->id_rekonsiliasi !== $id) {
            throw new AppException(404, 'Item tidak ditemukan.');
        }
        $item->update(['cleared' => $cleared]);

        return $this->get($id);
    }

    // ---- Isian draf ----

    /** Kas masuk yang belum dikenali — baru masuk modul Kas Masuk Belum Teridentifikasi saat diposting. */
    public function kasMasuk(int $id, array $input, int $idPengguna, ?int $idIsian = null): BankReconciliationIsian
    {
        return DB::transaction(function () use ($id, $input, $idPengguna, $idIsian) {
            $rec = $this->ambilDraf($id);
            $this->pastikanTanggal($rec, $input['tanggal']);
            $d = KasBelumJelasService::periksa(['kode_rekening' => $rec->kode_coa] + $input, $idPengguna);
            if ($d['no_referensi'] && $rec->isian()->where('no_referensi', $d['no_referensi'])->when($idIsian, fn ($q) => $q->whereKeyNot($idIsian))->exists()) {
                throw new AppException(422, "Nomor referensi {$d['no_referensi']} sudah diisi di draf ini.");
            }
            unset($d['kode_rekening']);

            return $this->simpanIsian($rec, $idIsian, $d + ['jenis' => BankReconciliationIsian::KAS, 'arah' => 'tambah', 'dicatat_oleh' => $idPengguna]);
        });
    }

    /**
     * Penyesuaian atas transaksi yang hanya ada di bank. Dijurnal pada TANGGAL-nya sendiri, bukan pada cut-off.
     *
     * @param  array{kode_coa_lawan:string,nominal:string|int|float,arah:string,tanggal?:?string,kode_bagian?:?string,keterangan?:?string}  $input
     */
    public function adjustment(int $id, array $input, ?int $idPengguna, ?int $idIsian = null): array
    {
        DB::transaction(function () use ($id, $input, $idPengguna, $idIsian) {
            $rec = $this->ambilDraf($id);
            $tanggal = ($input['tanggal'] ?? null) ?: $rec->tanggal->toDateString();
            $this->pastikanTanggal($rec, $tanggal);
            PeriodService::assertPeriodPostable($tanggal);
            $lawan = CoaDetail::find($input['kode_coa_lawan']) ?? throw new AppException(400, 'Akun lawan tidak ditemukan.');
            if ($alasan = self::akunTertutup($rec->kode_coa)[$lawan->kode_coa] ?? null) {
                throw new AppException(422, $alasan);
            }
            $nominal = Money::of($input['nominal']);
            if (! Money::gtZero($nominal)) {
                throw new AppException(422, 'Nominalnya harus lebih dari nol.');
            }
            $wajib = BagianPolicy::wajibBagian(self::SUMBER, $lawan->kode_coa);
            $bagian = $wajib ? (($input['kode_bagian'] ?? null) ?: null) : null;
            if ($wajib && ! Bagian::whereKey((string) $bagian)->where('status', 'aktif')->exists()) {
                throw new AppException(422, 'Pilih Bagian yang menanggung beban ini.');
            }
            $this->simpanIsian($rec, $idIsian, ['jenis' => BankReconciliationIsian::PENYESUAIAN, 'tanggal' => $tanggal, 'arah' => $input['arah'],
                'nominal' => $nominal, 'kode_coa_lawan' => $lawan->kode_coa, 'kode_bagian' => $bagian,
                'keterangan' => trim((string) ($input['keterangan'] ?? '')) ?: null, 'dicatat_oleh' => $idPengguna]);
        });

        return $this->get($id);
    }

    public function hapusIsian(int $id, int $idIsian): void
    {
        DB::transaction(fn () => $this->isianDraf($this->ambilDraf($id), $idIsian)->delete());
    }

    private function simpanIsian(BankReconciliation $rec, ?int $idIsian, array $d): BankReconciliationIsian
    {
        if (! $idIsian) {
            return $rec->isian()->create($d);
        }
        $isian = $this->isianDraf($rec, $idIsian);
        if ($isian->jenis !== $d['jenis']) {
            throw new AppException(422, 'Isian tidak ditemukan.');
        }
        $isian->update($d);

        return $isian;
    }

    private function isianDraf(BankReconciliation $rec, int $idIsian): BankReconciliationIsian
    {
        return $rec->isian()->whereKey($idIsian)->whereNull('journal_entry_id')->first() ?? throw new AppException(404, 'Isian tidak ditemukan.');
    }

    private function pastikanTanggal(BankReconciliation $rec, string $tanggal): void
    {
        if ($tanggal > $rec->tanggal->toDateString()) {
            throw new AppException(422, 'Tanggalnya tidak boleh melewati tanggal rekonsiliasi ('.$rec->tanggal->format('d/m/Y').').');
        }
    }

    /**
     * Akun yang punya daftar sendiri; bila diisi lewat penyesuaian, saldonya tak lagi sama dengan daftarnya.
     *
     * @return array<string,string> kode akun → petunjuk layar yang benar
     */
    public static function akunTertutup(?string $kodeBank = null): array
    {
        $kas = array_filter([KasBelumJelasService::akun(), ...KasBelumJelas::distinct()->pluck('kode_coa_penampung')->all()]);

        return array_fill_keys(AkunTransit::semua(), 'Akun ini menampung uang VA. Bukukan pencairannya lewat KEUANGAN › Settlement MIT.')
            + array_fill_keys($kas, 'Kas masuk yang belum dikenal diisi di bagian Kas masuk belum dikenali, bukan lewat penyesuaian.')
            + ($kodeBank ? [$kodeBank => 'Akun lawan tidak boleh rekening yang sedang direkonsiliasi.'] : []);
    }

    // ---- Pilihan cepat ----

    /** @return array<string,array{label:string,arah:string,kolom:string}> */
    public const CEPAT = [
        'admin' => ['label' => 'Biaya admin bank', 'arah' => 'kurang', 'kolom' => 'kode_coa_rekon_admin'],
        'pajak' => ['label' => 'Pajak bagi hasil', 'arah' => 'kurang', 'kolom' => 'kode_coa_rekon_pajak'],
        'bagi_hasil' => ['label' => 'Bagi hasil / bonus', 'arah' => 'tambah', 'kolom' => 'kode_coa_rekon_bagi_hasil'],
    ];

    /** @param  array<string,?string>  $akun  kunci CEPAT → kode akun */
    public function simpanCepat(array $akun, int $idPengguna): void
    {
        $s = CompanySettings::query()->firstOrFail();
        $baru = [];
        foreach (self::CEPAT as $k => $c) {
            $kode = ($akun[$k] ?? null) ?: null;
            if ($kode !== null && (isset(self::akunTertutup()[$kode]) || ! CoaDetail::whereKey($kode)->where('status', 'aktif')->exists())) {
                throw new AppException(422, "Akun untuk {$c['label']} tidak bisa dipakai. Pilih akun lain.");
            }
            $baru[$c['kolom']] = $kode;
        }
        $s->update($baru); // jejak lama → baru dicatat oleh MencatatJejak
    }

    // ---- Simpan & posting ----

    /** Selisih nol → semua isian dijurnal serentak, lalu rekonsiliasinya dikunci. Gagal satu = tak ada yang terposting. */
    public function finalize(int $id, int $idPengguna): array
    {
        DB::transaction(function () use ($id, $idPengguna) {
            $rec = $this->ambilDraf($id)->load(['items', 'isian']);
            if ($n = $this->barisBaru($rec)->count()) {
                throw new AppException(422, "Ada {$n} transaksi baru di buku besar yang belum dimuat. Tekan Muat ulang dulu.");
            }
            $selisih = $this->computeTotals($rec)['selisih'];
            if (! Money::isZero($selisih)) {
                throw new AppException(422, "Belum balance — selisih {$selisih}. Centang transaksi yang ada di rekening koran, atau isi kas masuk / penyesuaian, hingga selisih 0.");
            }
            foreach ($rec->isian->whereNull('journal_entry_id') as $i) {
                $entry = $i->jenis === BankReconciliationIsian::KAS ? $this->postingKas($rec, $i, $idPengguna) : $this->postingPenyesuaian($rec, $i, $idPengguna);
                $baris = $entry->lines->firstWhere('kode_coa', $rec->kode_coa);
                $rec->items()->create([
                    'journal_line_id' => $baris->id, 'entry_id' => $entry->id, 'tanggal' => $i->tanggal,
                    'keterangan' => $i->jenis === BankReconciliationIsian::KAS ? "[Kas masuk belum dikenali {$entry->referensi}] {$i->deskripsi}" : "[Penyesuaian] {$entry->keterangan}",
                    'debet' => $baris->debet, 'kredit' => $baris->kredit, 'cleared' => true, 'is_adjustment' => true,
                ]);
                $i->update(['journal_entry_id' => $entry->id]);
            }
            $rec->update(['status' => 'selesai']);
        });

        return $this->get($id);
    }

    private function postingKas(BankReconciliation $rec, BankReconciliationIsian $i, int $idPengguna): JournalEntry
    {
        $kas = (new KasBelumJelasService)->catat(['kode_rekening' => $rec->kode_coa, 'tanggal' => $i->tanggal->toDateString(), 'waktu' => $i->waktu,
            'nominal' => $i->nominal, 'deskripsi' => $i->deskripsi, 'keterangan' => $i->keterangan, 'no_referensi' => $i->no_referensi], $idPengguna);

        return JournalEntry::with('lines')->findOrFail($kas->journal_entry_id);
    }

    private function postingPenyesuaian(BankReconciliation $rec, BankReconciliationIsian $i, int $idPengguna): JournalEntry
    {
        $ket = $i->keterangan ?: 'Penyesuaian rekonsiliasi '.(BankAccount::find($rec->kode_coa)?->nama_rekening ?? $rec->kode_coa);
        $tambah = $i->arah === 'tambah';
        $bank = ['kode_coa' => $rec->kode_coa, 'debet' => $tambah ? $i->nominal : '0', 'kredit' => $tambah ? '0' : $i->nominal, 'keterangan' => $ket];
        $lawan = ['kode_coa' => $i->kode_coa_lawan, 'debet' => $tambah ? '0' : $i->nominal, 'kredit' => $tambah ? $i->nominal : '0', 'keterangan' => $ket, 'kode_bagian' => $i->kode_bagian];

        return PostingService::postJournal([
            'referensi' => DocNumber::nextJournalRef('REK', $i->tanggal), 'tanggal' => $i->tanggal->toDateString(), 'keterangan' => $ket,
            'sumber_modul' => self::SUMBER, 'id_sumber' => (string) $rec->id, 'id_pengguna' => $idPengguna, 'lines' => $tambah ? [$bank, $lawan] : [$lawan, $bank],
        ]);
    }

    /** Hapus draft: balik jurnal penyesuaian lalu hapus (items cascade). */
    public function remove(int $id, ?int $idPengguna): array
    {
        $rec = BankReconciliation::with('items')->find($id);
        if (! $rec) {
            throw new AppException(404, 'Rekonsiliasi tidak ditemukan.');
        }
        if ($rec->status !== 'draft') {
            throw new AppException(409, 'Hanya draft yang bisa dihapus.');
        }
        DB::transaction(function () use ($rec, $idPengguna, $id) {
            foreach ($rec->items as $it) {
                if ($it->is_adjustment) {
                    $entry = JournalEntry::where('id', $it->entry_id)->where('status', 'aktif')->first();
                    if ($entry) {
                        ReversalService::reverseJournalEntry($entry->id, [
                            'id_pengguna' => $idPengguna, 'keteranganPrefix' => 'Batal penyesuaian rekonsiliasi — ',
                        ]);
                    }
                }
            }
            BankReconciliation::destroy($id);
        });

        return ['ok' => true];
    }
}
