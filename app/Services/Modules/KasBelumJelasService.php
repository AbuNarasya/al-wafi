<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Models\Donasi;
use App\Models\JenisBiaya;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\KasBelumJelas;
use App\Models\MutasiKasBelumJelas;
use App\Models\PembayaranSantri;
use App\Models\ProgramDonasi;
use App\Models\User;
use App\Services\Ledger\Authorization;
use App\Services\Ledger\DocNumber;
use App\Services\Ledger\PeriodService;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use App\Services\PembayaranOnline\AkunTransit;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\Ppsb\DompetPolicy;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * KAS MASUK BELUM TERIDENTIFIKASI (rancangan disetujui user 2 Jan 2027).
 *
 * Uang yang sudah di bank tetapi pemiliknya belum diketahui dicatat seketika, supaya saldo ERP = rekening koran:
 *     D Bank / K akun penampung (kewajiban, `kode_coa_kas_belum_jelas`).
 * Begitu pemiliknya jelas, uangnya DIMUTASIKAN: D akun penampung / K tujuan. Bank tak disentuh lagi, kecuali dikembalikan
 * ke pengirim. Σ `sisa` di sini = saldo akun penampungnya; layar memperingatkan bila berbeda.
 */
class KasBelumJelasService
{
    public const SUMBER = 'KasBelumJelas';

    public const MODUL = 'kas-belum-jelas';

    // ---- Akun penampung ----

    public static function akun(): ?string
    {
        return CompanySettings::query()->value('kode_coa_kas_belum_jelas') ?: null;
    }

    private static function pastikanAkun(): string
    {
        $akun = self::akun();
        if (! $akun || CoaDetail::whereKey($akun)->value('status') !== 'aktif') {
            throw new AppException(422, 'Akun penampungnya belum dipilih. Atur di KEUANGAN › Transaksi › Kas Masuk Belum Teridentifikasi.');
        }

        return $akun;
    }

    /** @return array<string,string> akun kewajiban yang boleh jadi penampung */
    public static function pilihanAkun(): array
    {
        return CoaDetail::where('kode_coa', 'like', '2%')->where('status', 'aktif')->whereNotIn('kode_coa', self::akunBerbukuSendiri(false))
            ->orderBy('kode_coa')->get()->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all();
    }

    public function simpanAkun(string $kode, int $idPengguna): void
    {
        if (! array_key_exists($kode, self::pilihanAkun())) {
            throw new AppException(422, 'Pilih akun kewajiban yang aktif.');
        }
        $s = CompanySettings::query()->firstOrFail();
        Jejak::catat('atur_akun_kas_belum_jelas', ['modul' => self::MODUL, 'ref_jenis' => 'CompanySettings', 'ref_id' => $s->getKey(),
            'id_pengguna' => $idPengguna, 'detail' => ['lama' => $s->kode_coa_kas_belum_jelas, 'baru' => $kode]]);
        $s->update(['kode_coa_kas_belum_jelas' => $kode]);
    }

    /** Selisih saldo akun penampung dengan daftar di layar; null = cocok. */
    public static function selisihBuku(): ?string
    {
        $akun = self::akun();
        if (! $akun) {
            return null;
        }
        $buku = JournalLine::where('kode_coa', $akun)->selectRaw('COALESCE(SUM(kredit - debet), 0) AS s')->value('s');
        $beda = Money::sub($buku, KasBelumJelas::where('status', 'aktif')->where('kode_coa_penampung', $akun)->sum('sisa'));

        return Money::isZero($beda) ? null : $beda;
    }

    // ---- Mencatat uang masuk ----

    /** @param  array{kode_rekening:string,tanggal:string,nominal:string|int|float,pengirim?:?string,keterangan?:?string,ft_bank?:?string}  $d */
    public function catat(array $d, int $idPengguna): KasBelumJelas
    {
        $akun = self::pastikanAkun();
        $nominal = Money::of($d['nominal']);
        if (! Money::gtZero($nominal)) {
            throw new AppException(422, 'Nominalnya harus lebih dari nol.');
        }
        if (! BankAccount::whereKey($d['kode_rekening'])->where('status', 'aktif')->exists()) {
            throw new AppException(422, 'Pilih rekening penerima yang aktif.');
        }
        Authorization::authorizeByUser($idPengguna, $nominal);

        return DB::transaction(function () use ($d, $idPengguna, $akun, $nominal) {
            $nomor = $this->nomor('KBT', $d['tanggal'], KasBelumJelas::class);
            $pengirim = mb_substr(trim((string) ($d['pengirim'] ?? '')), 0, 200) ?: null;
            $entry = PostingService::postJournal([
                'referensi' => $nomor, 'tanggal' => $d['tanggal'], 'sumber_modul' => self::SUMBER, 'id_pengguna' => $idPengguna,
                'keterangan' => 'Kas masuk belum teridentifikasi'.($pengirim ? " dari {$pengirim}" : ''),
                'lines' => [
                    ['kode_coa' => $d['kode_rekening'], 'debet' => $nominal, 'kredit' => '0'],
                    ['kode_coa' => $akun, 'debet' => '0', 'kredit' => $nominal],
                ],
            ]);
            $kas = KasBelumJelas::create(['nomor' => $nomor, 'tanggal' => $d['tanggal'], 'kode_rekening' => $d['kode_rekening'], 'kode_coa_penampung' => $akun,
                'nominal' => $nominal, 'sisa' => $nominal, 'pengirim' => $pengirim, 'keterangan' => $d['keterangan'] ?? null,
                'ft_bank' => $d['ft_bank'] ?? null, 'journal_entry_id' => $entry->id, 'dicatat_oleh' => $idPengguna]);
            $entry->update(['id_sumber' => (string) $kas->id]);

            return $kas;
        });
    }

    /** Void pencatatannya. Dibalik pada tanggal aslinya, supaya saldo bank hari itu ikut benar. */
    public function void(int $id, string $alasan, int $idPengguna): KasBelumJelas
    {
        $this->assertTimKeuangan($idPengguna);

        return DB::transaction(function () use ($id, $alasan, $idPengguna) {
            $kas = $this->ambil($id);
            if (! Money::eq($kas->sisa, $kas->nominal)) {
                throw new AppException(422, 'Sebagian uangnya sudah dimutasikan. Batalkan mutasinya dulu.');
            }
            Authorization::authorizeByUser($idPengguna, $kas->nominal);
            $this->balik($kas->journal_entry_id, $alasan, $idPengguna, true);
            $kas->update(['status' => 'void', 'alasan_void' => $alasan, 'sisa' => 0]);
            Jejak::catat('void_kas_belum_jelas', ['modul' => self::MODUL, 'ref_jenis' => 'KasBelumJelas', 'ref_id' => $kas->id,
                'id_pengguna' => $idPengguna, 'detail' => ['nomor' => $kas->nomor, 'alasan' => $alasan]]);

            return $kas;
        });
    }

    // ---- Mutasikan ----

    /**
     * @param  array{tujuan:string,nominal?:string|int|float|null,tanggal:string,catatan?:?string,id_tagihan?:int|string|null,id_wali?:int|string|null,
     *               id_program?:int|string|null,kode_coa?:?string,kode_unit?:?string,kode_rekening?:?string,bukti?:?string}  $d
     */
    public function mutasikan(int $id, array $d, int $idPengguna): MutasiKasBelumJelas
    {
        $this->assertTimKeuangan($idPengguna);

        return DB::transaction(function () use ($id, $d, $idPengguna) {
            $kas = $this->ambil($id);
            $bukti = $d['tujuan'] === 'bukti' ? AntreanTransfer::daftar()->get((string) ($d['bukti'] ?? '')) : null;
            if ($d['tujuan'] === 'bukti' && ! $bukti) {
                throw new AppException(422, 'Bukti transfernya tidak ditemukan atau sudah diproses. Muat ulang layar.');
            }
            $nominal = Money::of($bukti['jumlah'] ?? $d['nominal'] ?? 0);
            if (! Money::gtZero($nominal) || Money::gt($nominal, $kas->sisa)) {
                throw new AppException(422, 'Nominal harus lebih dari nol dan tidak melebihi sisa '.$this->rp($kas->sisa).'.');
            }
            if ($d['tanggal'] < $kas->tanggal->toDateString()) {
                throw new AppException(422, 'Tanggal mutasi tidak boleh sebelum uangnya masuk ('.$kas->tanggal->format('d/m/Y').').');
            }
            Authorization::authorizeByUser($idPengguna, $nominal);

            $mutasi = MutasiKasBelumJelas::create(['id_kas' => $kas->id, 'nomor' => $this->nomor('MKB', $d['tanggal'], MutasiKasBelumJelas::class),
                'tanggal' => $d['tanggal'], 'tujuan' => $d['tujuan'], 'nominal' => $nominal, 'uraian' => '-',
                'catatan' => trim((string) ($d['catatan'] ?? '')) ?: null, 'dicatat_oleh' => $idPengguna]);
            $hasil = match ($d['tujuan']) {
                'tagihan' => $this->keTagihan($kas, $mutasi, (int) ($d['id_tagihan'] ?? 0), $idPengguna),
                'dompet' => $this->keDompet($kas, $mutasi, (int) ($d['id_wali'] ?? 0), $idPengguna),
                'bukti' => $this->keBukti($kas, $bukti, $idPengguna),
                'donasi' => $this->keDonasi($kas, $mutasi, (int) ($d['id_program'] ?? 0), $idPengguna),
                'akun' => $this->keAkun($kas, $mutasi, (string) ($d['kode_coa'] ?? ''), $d['kode_unit'] ?? null, $idPengguna),
                'kembali' => $this->kembalikan($kas, $mutasi, (string) ($d['kode_rekening'] ?? '') ?: $kas->kode_rekening, $idPengguna),
                default => throw new AppException(422, 'Pilih tujuan mutasinya.'),
            };
            $mutasi->update(['uraian' => mb_substr($hasil['uraian'], 0, 255)] + $hasil);
            $kas->update(['sisa' => Money::sub($kas->sisa, $nominal)]);
            Jejak::catat('mutasi_kas_belum_jelas', ['modul' => self::MODUL, 'ref_jenis' => 'KasBelumJelas', 'ref_id' => $kas->id,
                'id_pengguna' => $idPengguna, 'detail' => ['nomor' => $mutasi->nomor, 'tujuan' => $mutasi->uraian, 'nominal' => $nominal]]);

            return $mutasi;
        });
    }

    /** Uang dari mutasi ini kembali ke daftar belum teridentifikasi. */
    public function voidMutasi(int $idMutasi, string $alasan, int $idPengguna): MutasiKasBelumJelas
    {
        $this->assertTimKeuangan($idPengguna);

        return DB::transaction(function () use ($idMutasi, $alasan, $idPengguna) {
            $idKas = MutasiKasBelumJelas::whereKey($idMutasi)->value('id_kas');
            $kas = $this->ambil((int) $idKas);
            $m = MutasiKasBelumJelas::whereKey($idMutasi)->lockForUpdate()->first();
            if ($m->status !== 'aktif') {
                throw new AppException(422, 'Mutasi ini sudah dibatalkan.');
            }
            Authorization::authorizeByUser($idPengguna, $m->nominal);
            match ($m->ref_jenis) {
                'PembayaranSantri' => (new PembayaranSantriService)->batalkanDariPenampung((int) $m->ref_id, $alasan, $idPengguna),
                'KelompokBayar' => PembayaranSantri::where('kelompok_bayar', $m->ref_id)->where('status', 'terverifikasi')->orderBy('id')->pluck('id')
                    ->each(fn ($id) => (new PembayaranSantriService)->batalkanDariPenampung($id, $alasan, $idPengguna)),
                'MutasiDompet' => (new DompetService)->batalkanTopUpPenampung((int) $m->ref_id, $alasan, $idPengguna),
                default => collect($m->entry_ids)->each(fn ($e) => $this->balik($e, $alasan, $idPengguna, $m->tujuan === 'kembali')),
            };
            if ($m->ref_jenis === 'Donasi') {
                Donasi::whereKey($m->ref_id)->update(['status' => 'ditolak', 'alasan_tolak' => $alasan]);
            }
            $m->update(['status' => 'void', 'alasan_void' => $alasan]);
            $kas->update(['sisa' => Money::add($kas->sisa, $m->nominal)]);
            Jejak::catat('void_mutasi_kas_belum_jelas', ['modul' => self::MODUL, 'ref_jenis' => 'KasBelumJelas', 'ref_id' => $kas->id,
                'id_pengguna' => $idPengguna, 'detail' => ['nomor' => $m->nomor, 'alasan' => $alasan]]);

            return $m;
        });
    }

    private function keTagihan(KasBelumJelas $kas, MutasiKasBelumJelas $m, int $idTagihan, int $idPengguna): array
    {
        if (! $idTagihan) {
            throw new AppException(422, 'Pilih tagihannya.');
        }
        $p = (new PembayaranSantriService)->bayarDariPenampung($idTagihan, ['tanggal' => $m->tanggal->toDateString(), 'nominal' => $m->nominal,
            'kode_rekening' => $kas->kode_rekening, 'catatan' => $this->asalUang($kas, $m)], $idPengguna, $kas->kode_coa_penampung);

        return ['uraian' => "{$p->tagihan?->jenis?->nama} — {$p->santri?->nama}", 'ref_jenis' => 'PembayaranSantri', 'ref_id' => (string) $p->id,
            'entry_ids' => [$p->journal_entry_id]];
    }

    private function keDompet(KasBelumJelas $kas, MutasiKasBelumJelas $m, int $idWali, int $idPengguna): array
    {
        if (! $idWali) {
            throw new AppException(422, 'Pilih Dompet Wali-nya.');
        }
        $s = new DompetService;
        $topup = $s->topUp(['id_wali' => $idWali, 'kode_rekening' => $kas->kode_rekening, 'nominal' => $m->nominal, 'tanggal' => $m->tanggal->toDateString(),
            'keterangan' => 'Top-up Dompet Wali. '.$this->asalUang($kas, $m), 'tanpa_kabar' => true], $idPengguna);
        $topup = $s->verifikasiTopUp($topup->id, $idPengguna, $kas->kode_coa_penampung);

        return ['uraian' => 'Dompet Wali '.(AntreanTransfer::namaDompet(collect([$topup]))[$topup->id][0] ?? ''), 'ref_jenis' => 'MutasiDompet',
            'ref_id' => (string) $topup->id, 'entry_ids' => [$topup->journal_entry_id]];
    }

    /** Wali sudah mengirim buktinya: buktinya diverifikasi dengan uang ini, jadi bank tak terdebet dua kali. */
    private function keBukti(KasBelumJelas $kas, array $bukti, int $idPengguna): array
    {
        [$jenis, $ref] = explode(':', $bukti['kunci'], 2);
        $akun = $kas->kode_coa_penampung;
        $entri = match ($jenis) {
            'PembayaranSantri' => [(new PembayaranSantriService)->verifikasi((int) $ref, $idPengguna, $akun)->journal_entry_id],
            'KelompokBayar' => (new PembayaranSantriService)->verifikasiKelompok($ref, $idPengguna, $akun)->pluck('journal_entry_id')->all(),
            'MutasiDompet' => [(new DompetService)->verifikasiTopUp((int) $ref, $idPengguna, $akun)->journal_entry_id],
            'Donasi' => [(new ProgramDonasiService)->verifikasiTransfer((int) $ref, $idPengguna, $akun)->journal_entry_id],
        };

        return ['uraian' => "{$bukti['nomor']} — {$bukti['label']}", 'ref_jenis' => $jenis, 'ref_id' => $ref, 'entry_ids' => $entri];
    }

    private function keDonasi(KasBelumJelas $kas, MutasiKasBelumJelas $m, int $idProgram, int $idPengguna): array
    {
        $p = ProgramDonasi::find($idProgram) ?? throw new AppException(422, 'Pilih program donasinya.');
        [$akun, $dana] = ProgramDonasiService::tujuan($p);

        return ['uraian' => "Donasi: {$p->judul}", 'entry_ids' => [$this->jurnal($kas, $m, "Donasi: {$p->judul}", $idPengguna, ['kode_coa' => $akun, 'kode_dana' => $dana])]];
    }

    private function keAkun(KasBelumJelas $kas, MutasiKasBelumJelas $m, string $kode, ?string $unit, int $idPengguna): array
    {
        $nama = self::pilihanAkunTujuan()[$kode] ?? throw new AppException(422, 'Akun itu tidak bisa dipilih. Uang tagihan santri dimutasikan ke tagihannya, dan uang dompet ke Dompet Wali.');
        if ($unit && ! BusinessUnit::whereKey($unit)->exists()) {
            throw new AppException(422, 'Unit bisnis tidak ditemukan.');
        }

        return ['uraian' => $nama, 'entry_ids' => [$this->jurnal($kas, $m, $nama, $idPengguna, ['kode_coa' => $kode, 'kode_unit' => $unit ?: null])]];
    }

    private function kembalikan(KasBelumJelas $kas, MutasiKasBelumJelas $m, string $rekening, int $idPengguna): array
    {
        $r = BankAccount::whereKey($rekening)->where('status', 'aktif')->first() ?? throw new AppException(422, 'Pilih rekening yang dipakai mengembalikan uangnya.');
        if (! $m->catatan) {
            throw new AppException(422, 'Isi Catatan: ke siapa dan ke rekening mana uangnya dikembalikan.');
        }

        return ['uraian' => "Dikembalikan dari {$r->nama_rekening}",
            'entry_ids' => [$this->jurnal($kas, $m, 'Pengembalian dana ke pengirim', $idPengguna, ['kode_coa' => $r->kode_coa])]];
    }

    private function jurnal(KasBelumJelas $kas, MutasiKasBelumJelas $m, string $uraian, int $idPengguna, array $kredit): int
    {
        return PostingService::postJournal([
            'referensi' => $m->nomor, 'tanggal' => $m->tanggal->toDateString(), 'sumber_modul' => self::SUMBER, 'id_sumber' => (string) $kas->id,
            'id_pengguna' => $idPengguna, 'keterangan' => "Mutasi {$kas->nomor} ke {$uraian}".($kas->pengirim ? " — dari {$kas->pengirim}" : '').($m->catatan ? " — {$m->catatan}" : ''),
            'lines' => [
                ['kode_coa' => $kas->kode_coa_penampung, 'debet' => $m->nominal, 'kredit' => '0'],
                $kredit + ['debet' => '0', 'kredit' => $m->nominal],
            ],
        ])->id;
    }

    // ---- Pilihan & bantuan ----

    /**
     * Akun tujuan langsung. Yang punya catatan sendiri per orang / per dokumen ditutup: uangnya akan masuk buku besar tetapi
     * tagihan, dompet, atau dananya tetap terlihat belum terbayar.
     *
     * @return array<string,string>
     */
    public static function pilihanAkunTujuan(): array
    {
        return once(fn () => CoaDetail::where('status', 'aktif')->where('kode_coa', 'not like', '5%')->whereNotIn('kode_coa', self::akunBerbukuSendiri())
            ->orderBy('kode_coa')->get()->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all());
    }

    /** @return list<string> */
    private static function akunBerbukuSendiri(bool $denganPenampung = true): array
    {
        $biaya = JenisBiaya::get(['kode_coa_pendapatan', 'kode_coa_piutang']);

        return array_values(array_unique(array_filter([
            ...BankAccount::pluck('kode_coa')->all(), ...AkunTransit::semua(), ...array_values(DompetPolicy::COA_TITIPAN),
            ...$biaya->pluck('kode_coa_pendapatan')->all(), ...$biaya->pluck('kode_coa_piutang')->all(),
            PembayaranOnline::akunBiaya(), PembayaranOnline::akunBiaya('bsi'), ProgramDonasiService::akunSpesifik(),
            $denganPenampung ? self::akun() : null,
        ])));
    }

    /**
     * Uang yang sudah dicatat di sini dan besarnya sama dengan sebuah bukti transfer → kemungkinan uang yang sama.
     *
     * @return array<string,KasBelumJelas> kunci AntreanTransfer → kasnya
     */
    public static function kembaran(): array
    {
        $kas = KasBelumJelas::terbuka()->orderBy('tanggal')->orderBy('id')->get()->groupBy(fn ($k) => $k->kode_rekening.'|'.Money::of($k->sisa));
        if ($kas->isEmpty()) {
            return [];
        }

        return AntreanTransfer::daftar()->map(fn ($a) => $kas->get($a['rekening'].'|'.$a['jumlah'])?->sortByDesc(fn ($k) => Pencocok::skor("{$k->pengirim} {$k->keterangan}", $a['nama']))->first())
            ->filter()->all();
    }

    private function asalUang(KasBelumJelas $kas, MutasiKasBelumJelas $m): string
    {
        return "Transfer masuk {$kas->tanggal->format('d/m/Y')}".($kas->pengirim ? " dari {$kas->pengirim}" : '')." ({$kas->nomor})".($m->catatan ? ". {$m->catatan}" : '');
    }

    private function ambil(int $id): KasBelumJelas
    {
        $kas = KasBelumJelas::whereKey($id)->lockForUpdate()->first();
        if (! $kas || $kas->status !== 'aktif') {
            throw new AppException(422, 'Kas masuk ini tidak ditemukan atau sudah di-void.');
        }

        return $kas;
    }

    private function balik(int $idEntry, string $alasan, int $idPengguna, bool $tanggalAsli): void
    {
        $opsi = ['keteranganPrefix' => "Void ({$alasan}) — ", 'id_pengguna' => $idPengguna];
        if ($tanggalAsli) {
            $opsi['tanggal'] = (string) JournalEntry::whereKey($idEntry)->value('tanggal');
            try {
                PeriodService::assertPeriodPostable($opsi['tanggal']);
            } catch (AppException) {
                unset($opsi['tanggal']); // bulannya sudah ditutup → dibalik hari ini
            }
        }
        ReversalService::reverseJournalEntry($idEntry, $opsi);
    }

    private function nomor(string $awalan, string $tanggal, string $model): string
    {
        DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('nomor-'.$awalan)]);
        $base = DocNumber::docBase($awalan, $tanggal);

        return DocNumber::nextDocNumber($base, $model::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor'));
    }

    private function assertTimKeuangan(int $idPengguna): void
    {
        $u = User::find($idPengguna);
        if (! $u || (! $u->tim_keuangan && ! $u->is_admin)) {
            throw new AppException(403, 'Hanya tim keuangan yang boleh memutasikan atau membatalkan kas masuk ini.');
        }
    }

    private function rp(string $n): string
    {
        return 'Rp '.number_format((float) $n, 0, ',', '.');
    }
}
