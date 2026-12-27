<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PembayaranGaji;
use App\Models\Hrd\PembayaranGajiOrang;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\SlipGaji;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PEMBAYARAN GAJI BERSIH BERTAHAP (HRD Fase 7a, tahap D) — melunasi Utang Gaji dari jurnal akrual Fase 6b.
 *
 *  - Satu paket boleh punya banyak GELOMBANG. HRD memilih siapa yang didahulukan dan berapa (penuh atau sebagian); sisanya
 *    masuk gelombang berikutnya. Jumlah seorang karyawan di semua gelombang yang berlaku (siap + dibayar) tak pernah
 *    melebihi gaji bersihnya; paketnya dikunci selama menyusun, jadi dua orang yang menyiapkan bersamaan tak membayar dobel.
 *  - Cara bayar dipilih HRD (setelan `cara_bayar_gaji`, di balik brankas, tiap perubahan masuk log brankas):
 *      rincian → HRD menyerahkan daftar per orang (nama, rekening, nominal) yang TERBUKA bagi keuangan;
 *      berkas  → HRD mengunduh berkas transfer (CSV umum) untuk diunggah ke internet banking; keuangan
 *                hanya melihat jumlah orang & total.
 *  - Metode per gelombang: transfer (rekening karyawan wajib lengkap, dibayar dari rekening bank) atau tunai (dari kas,
 *    dengan tanda terima per orang).
 *  - BAYAR (keuangan, tanpa brankas): D Utang Gaji / K bank atau kas sebesar total gelombang. Penyiap tak boleh mencatat
 *    pembayarannya sendiri. BATAL BAYAR: jurnal dibalik, gelombang kembali Siap. TARIK (HRD, selagi Siap): gelombang gugur.
 *  - Status paket mengikuti jumlah yang sudah dibayar: disetujui → sebagian → dibayar (aturStatus).
 */
final class BayarGaji
{
    public const KUNCI_CARA = 'cara_bayar_gaji';

    public const STATUS_ORANG = ['belum' => 'Belum', 'sebagian' => 'Dibayar sebagian', 'lunas' => 'Lunas', 'nihil' => 'Tidak ada yang dibayar'];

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

    // ── Posisi per orang (butuh brankas) ─────────────────────────────────

    /**
     * Gaji bersih, yang sudah dibayar, yang masih disiapkan, dan sisanya, per slip (urut nama).
     *
     * @return Collection<int,array{slip:SlipGaji,nama:string,bersih:int,dibayar:int,disiapkan:int,sisa:int,status:string,rekening:bool}>
     */
    public static function posisi(PaketGaji $paket): Collection
    {
        $slip = $paket->slip()->with(['karyawan', 'bagian'])->get();
        $orang = self::orangAktif($paket->id)->groupBy('id_slip');
        $rahasia = KaryawanRahasia::whereIn('kode_karyawan', $slip->pluck('kode_karyawan'))->get()->keyBy('kode_karyawan');

        return $slip->mapWithKeys(function (SlipGaji $s) use ($orang, $rahasia) {
            $bersih = (int) ($s->dataRincian()['bersih'] ?? 0);
            $jumlah = ['dibayar' => 0, 'siap' => 0];
            foreach ($orang[$s->id] ?? [] as $o) {
                $jumlah[$o->pembayaran->status] += $o->rupiah($bersih);
            }
            $sisa = max(0, $bersih - $jumlah['dibayar'] - $jumlah['siap']);

            return [$s->id => [
                'slip' => $s, 'nama' => $s->karyawan?->nama ?? $s->kode_karyawan, 'bersih' => $bersih,
                'dibayar' => $jumlah['dibayar'], 'disiapkan' => $jumlah['siap'], 'sisa' => $sisa,
                'status' => $bersih <= 0 ? 'nihil' : ($jumlah['dibayar'] >= $bersih ? 'lunas' : ($jumlah['dibayar'] > 0 ? 'sebagian' : 'belum')),
                'rekening' => self::rekening($rahasia[$s->kode_karyawan] ?? null) !== null,
            ]];
        })->sort(fn ($a, $b) => strcasecmp($a['nama'], $b['nama']) ?: $a['slip']->id <=> $b['slip']->id);
    }

    /** Pembayaran satu slip untuk layar slip & cetakan (butuh brankas). @return array{dibayar:int,sisa:int,daftar:list<array{tanggal:string,metode:string,nominal:int}>} */
    public static function untukSlip(SlipGaji $s): array
    {
        $bersih = max(0, (int) ($s->dataRincian()['bersih'] ?? 0));
        $daftar = PembayaranGajiOrang::where('id_slip', $s->id)->whereHas('pembayaran', fn ($q) => $q->where('status', 'dibayar'))
            ->with('pembayaran')->get()->sortBy(fn ($o) => [$o->pembayaran->tanggal_bayar?->toDateString(), $o->id])
            ->map(fn ($o) => ['tanggal' => $o->pembayaran->tanggal_bayar?->format('d/m/Y'), 'metode' => $o->pembayaran->metode, 'nominal' => $o->rupiah($bersih)])
            ->values()->all();
        $dibayar = array_sum(array_column($daftar, 'nominal'));

        return ['dibayar' => $dibayar, 'sisa' => max(0, $bersih - $dibayar), 'daftar' => $daftar];
    }

    /** @return Collection<int,PembayaranGajiOrang> baris gelombang yang masih berlaku (siap / dibayar) */
    private static function orangAktif(int $idPaket): Collection
    {
        return PembayaranGajiOrang::whereHas('pembayaran', fn ($q) => $q->where('id_paket', $idPaket)->where('status', '!=', 'batal'))
            ->with('pembayaran')->orderBy('id')->get();
    }

    /** @return array{0:string,1:string}|null [bank, nomor tanpa tanda baca] bila lengkap */
    private static function rekening(?KaryawanRahasia $r): ?array
    {
        $no = preg_replace('/[\s.\-]/', '', (string) $r?->no_rekening);

        return $no === '' || trim((string) $r?->nama_bank) === '' ? null : [trim($r->nama_bank), $no];
    }

    // ── Status tanpa brankas ─────────────────────────────────────────────

    /**
     * Status tiap slip dari kolom terbuka saja. Lunas = ada pembayaran pelunas yang sudah dibayar dan tak ada lagi yang
     * masih disiapkan (menarik satu gelombang menghapus tanda pelunas orang-orangnya, karena sisanya terbuka lagi).
     *
     * @return array<int,array{status:string,siap:bool,gelombang:list<int>}>
     */
    public static function statusOrang(PaketGaji $paket): array
    {
        $orang = DB::table('hrd_pembayaran_gaji_orang as o')->join('hrd_pembayaran_gaji as p', 'p.id', '=', 'o.id_pembayaran')
            ->where('p.id_paket', $paket->id)->where('p.status', '!=', 'batal')->orderBy('p.gelombang')
            ->get(['o.id_slip', 'o.pelunas', 'p.status', 'p.gelombang'])->groupBy('id_slip');
        $hasil = [];
        foreach (DB::table('hrd_slip_gaji')->where('id_paket', $paket->id)->get(['id', 'nihil']) as $s) {
            $b = $orang[$s->id] ?? collect();
            $dibayar = $b->where('status', 'dibayar');
            $siap = $b->contains('status', 'siap');
            $hasil[$s->id] = [
                'status' => $s->nihil ? 'nihil' : ($dibayar->isEmpty() ? 'belum' : (! $siap && $dibayar->contains('pelunas', true) ? 'lunas' : 'sebagian')),
                'siap' => $siap, 'gelombang' => $b->pluck('gelombang')->all(),
            ];
        }

        return $hasil;
    }

    /** Jumlah orang per status & rupiah paket (tanpa brankas). @return array{orang:array<string,int>,bersih:int,dibayar:int,disiapkan:int,sisa:int} */
    public static function ringkasan(PaketGaji $paket): array
    {
        $orang = array_fill_keys(array_keys(self::STATUS_ORANG), 0);
        foreach (self::statusOrang($paket) as $s) {
            $orang[$s['status']]++;
        }
        $bersih = (int) ($paket->ringkasan_jurnal['total']['bersih'] ?? 0);
        $jumlah = PembayaranGaji::where('id_paket', $paket->id)->where('status', '!=', 'batal')
            ->selectRaw('status, sum(total) as n')->groupBy('status')->pluck('n', 'status');
        $dibayar = (int) ($jumlah['dibayar'] ?? 0);

        return ['orang' => $orang, 'bersih' => $bersih, 'dibayar' => $dibayar, 'disiapkan' => (int) ($jumlah['siap'] ?? 0), 'sisa' => $bersih - $dibayar];
    }

    /** Akun Utang Gaji yang DIKREDIT jurnal paket ini (pemetaan akun bisa saja sudah diganti sesudahnya). */
    private static function akunUtang(PaketGaji $paket): ?string
    {
        foreach ($paket->ringkasan_jurnal['baris'] ?? [] as $l) {
            if (str_ends_with((string) $l['keterangan'], '— Gaji bersih')) {
                return $l['kode_coa'];
            }
        }

        return AkunPenggajian::peta()['utang_gaji'] ?? null;
    }

    /** Pemeriksa silang: sisa Utang Gaji paket ini menurut jurnal yang berlaku. Harus sama dengan ringkasan()['sisa']. */
    public static function sisaUtangJurnal(PaketGaji $paket): int
    {
        $entri = PembayaranGaji::where('id_paket', $paket->id)->where('status', 'dibayar')->pluck('journal_entry_id')
            ->push($paket->journal_entry_id)->filter()->all();
        $b = JournalLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_lines.entry_id')
            ->whereIn('e.id', $entri)->where('e.status', '!=', 'void')->where('journal_lines.kode_coa', self::akunUtang($paket))
            ->selectRaw('coalesce(sum(journal_lines.kredit - journal_lines.debet), 0) as n')->value('n');

        return (int) round((float) $b);
    }

    // ── Baris transfer / tanda terima (butuh brankas) ────────────────────

    /**
     * @param  Collection<int,array{slip:SlipGaji,nama:string,nominal:int}>  $orang
     * @return array{baris:list<array{kode:string,nama:string,bank:string,no_rekening:string,atas_nama:string,nominal:int}>, kurang:list<string>}
     */
    private static function susunBaris(Collection $orang, string $metode): array
    {
        $rahasia = $metode === 'tunai' ? collect()
            : KaryawanRahasia::whereIn('kode_karyawan', $orang->map(fn ($o) => $o['slip']->kode_karyawan))->get()->keyBy('kode_karyawan');
        $baris = [];
        $kurang = [];
        foreach ($orang as $o) {
            $r = $rahasia[$o['slip']->kode_karyawan] ?? null;
            $rek = self::rekening($r);
            if ($metode === 'transfer' && ! $rek) {
                $kurang[] = "{$o['nama']}: bank / nomor rekening belum diisi.";

                continue;
            }
            $baris[] = ['kode' => $o['slip']->kode_karyawan, 'nama' => $o['nama'], 'bank' => $rek[0] ?? '', 'no_rekening' => $rek[1] ?? '',
                'atas_nama' => $metode === 'tunai' ? '' : (trim((string) $r->atas_nama_rekening) ?: $o['nama']), 'nominal' => $o['nominal']];
        }
        usort($baris, fn ($a, $b) => strcasecmp($a['nama'], $b['nama']) ?: strcmp($a['kode'], $b['kode']));

        return ['baris' => $baris, 'kurang' => $kurang];
    }

    /** Baris satu gelombang, dibangun ulang dari slip & rekening TERKINI (butuh brankas). */
    public static function barisGelombang(PembayaranGaji $p): array
    {
        $orang = $p->orang()->with('slip.karyawan')->get()->map(fn (PembayaranGajiOrang $o) => [
            'slip' => $o->slip, 'nama' => $o->slip->karyawan?->nama ?? $o->slip->kode_karyawan,
            'nominal' => $o->rupiah((int) ($o->slip->dataRincian()['bersih'] ?? 0)),
        ])->filter(fn ($o) => $o['nominal'] > 0);

        return self::susunBaris($orang, $p->metode);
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

    // ── Sisi HRD ─────────────────────────────────────────────────────────

    /**
     * Siapkan satu gelombang.
     *
     * @param  array<int,int|null>|null  $pilihan  id slip => rupiah (null = seluruh sisanya); null = semua yang masih bersisa
     */
    public static function siapkan(PaketGaji $paket, User $oleh, ?array $pilihan = null, string $metode = 'transfer'): PembayaranGaji
    {
        if (! isset(PembayaranGaji::METODE[$metode])) {
            throw new AppException(422, 'Metode pembayaran tidak dikenal.');
        }
        $cara = self::cara();
        if (! $cara) {
            throw new AppException(422, 'Pilih dulu cara bayar gaji di HRD → Pembayaran Gaji.');
        }

        return DB::transaction(function () use ($paket, $oleh, $pilihan, $metode, $cara) {
            $paket = PaketGaji::lockForUpdate()->findOrFail($paket->id);
            if (! in_array($paket->status, ['disetujui', 'sebagian'], true)) {
                throw new AppException(422, $paket->status === 'dibayar' ? 'Gaji paket ini sudah dibayar semua.'
                    : 'Pembayaran hanya bisa disiapkan untuk paket yang sudah disetujui keuangan.');
            }
            $posisi = self::posisi($paket);
            if ($minus = $posisi->firstWhere('bersih', '<', 0)) {
                throw new AppException(422, "Belum bisa disiapkan: gaji bersih {$minus['nama']} minus.");
            }
            $jumlah = $posisi->sum('bersih');
            $utang = (int) ($paket->ringkasan_jurnal['total']['bersih'] ?? -1);
            if ($jumlah !== $utang) {
                throw new AppException(422, 'Total gaji bersih Rp '.self::rp($jumlah).' tidak sama dengan Utang Gaji di jurnal Rp '
                    .self::rp($utang).'. Batalkan persetujuan lalu proses ulang paketnya.');
            }
            SlipGaji::whereIn('id', $posisi->where('bersih', '<=', 0)->keys())->update(['nihil' => true]);

            $pilihan ??= $posisi->where('sisa', '>', 0)->map(fn () => null)->all();
            if (! $pilihan) {
                throw new AppException(422, 'Tidak ada gaji yang masih perlu disiapkan.');
            }
            $orang = collect();
            foreach ($pilihan as $id => $nominal) {
                $o = $posisi[$id] ?? throw new AppException(422, 'Ada karyawan yang bukan bagian paket ini. Muat ulang halamannya.');
                $nominal ??= $o['sisa'];
                if ($o['sisa'] <= 0) {
                    throw new AppException(422, "Gaji {$o['nama']} sudah dibayar atau sudah disiapkan seluruhnya.");
                }
                if ($nominal < 1 || $nominal > $o['sisa']) {
                    throw new AppException(422, "Nominal untuk {$o['nama']} harus antara Rp 1 dan sisanya, Rp ".self::rp($o['sisa']).'.');
                }
                $orang[$id] = ['slip' => $o['slip'], 'nama' => $o['nama'], 'nominal' => $nominal, 'pelunas' => $nominal === $o['sisa']];
            }
            ['baris' => $baris, 'kurang' => $kurang] = self::susunBaris($orang, $metode);
            if ($kurang) {
                throw new AppException(422, 'Belum bisa disiapkan: '.implode(' ', $kurang).' Lengkapi, atau bayar mereka di gelombang lain (misalnya tunai).');
            }

            $p = new PembayaranGaji([
                'id_paket' => $paket->id, 'gelombang' => (int) PembayaranGaji::where('id_paket', $paket->id)->max('gelombang') + 1,
                'metode' => $metode, 'cara' => $cara, 'status' => 'siap', 'jumlah_orang' => count($baris),
                'total' => array_sum(array_column($baris, 'nominal')),
                'rincian' => $cara === 'rincian' ? $baris : null,
                'sidik' => $cara === 'berkas' ? hash('sha256', self::csv($paket, $baris)) : null,
                'disiapkan_oleh' => $oleh->id_pengguna, 'disiapkan_pada' => now(),
            ]);
            $p->catat('disiapkan', $oleh, PembayaranGaji::CARA[$cara]);
            $p->save();
            foreach ($orang as $id => $o) {
                $p->orang()->create(['id_slip' => $id, 'nominal' => (string) $o['nominal'], 'pelunas' => $o['pelunas']]);
            }
            $paket->catat("pembayaran gelombang {$p->gelombang} disiapkan", $oleh, PembayaranGaji::METODE[$metode].', '.count($baris).' orang');
            $paket->save();
            JurnalGaji::kabari(JurnalGaji::penyetuju()->reject(fn ($id) => $id === $oleh->id_pengguna)->all(), $paket, 'Gaji siap dibayar',
                'Gaji '.$paket->namaPeriode()." gelombang {$p->gelombang} siap dibayar ".($metode === 'tunai' ? 'tunai' : 'lewat transfer').' ('.count($baris).' orang) — catat di HRD › Payroll › Pembayaran Gaji.');

            return $p;
        });
    }

    /** Isi berkas transfer (cara berkas) — dibangun ulang dari slip, ditolak bila berbeda dari saat disiapkan. */
    public static function berkas(PembayaranGaji $p): string
    {
        if ($p->cara !== 'berkas' || $p->metode !== 'transfer' || $p->status === 'batal') {
            throw new AppException(422, 'Pembayaran ini tidak memakai berkas transfer.');
        }
        ['baris' => $baris, 'kurang' => $kurang] = self::barisGelombang($p);
        $isi = self::csv($p->paket, $baris);
        if ($kurang || ! hash_equals((string) $p->sidik, hash('sha256', $isi))) {
            throw new AppException(409, 'Data rekening atau gaji berubah sejak pembayaran disiapkan. Tarik pembayaran ini lalu siapkan ulang.');
        }
        BrankasHrd::catatUnduh('Berkas transfer gaji '.$p->paket->namaPeriode()." gelombang {$p->gelombang} — ".$p->jumlah_orang.' orang');

        return $isi;
    }

    public static function tarik(PembayaranGaji $p, User $oleh): void
    {
        self::terkunci($p, function (PembayaranGaji $p, PaketGaji $paket) use ($oleh) {
            if ($p->status !== 'siap') {
                throw new AppException(422, 'Hanya pembayaran yang belum dicatat keuangan yang bisa ditarik.');
            }
            $p->fill(['status' => 'batal', 'rincian' => null]);
            $p->catat('ditarik HRD', $oleh);
            $p->save();
            // Sisa orang-orang ini terbuka lagi, jadi gelombang lain yang tadinya melunasi mereka tak lagi pelunas.
            PembayaranGajiOrang::whereIn('id_slip', $p->orang()->pluck('id_slip'))->update(['pelunas' => false]);
            $paket->catat("pembayaran gelombang {$p->gelombang} ditarik", $oleh);
            $paket->save();
        });
    }

    // ── Sisi keuangan (tanpa brankas) ────────────────────────────────────

    public static function bayar(PembayaranGaji $p, User $oleh, string $kodeBank, string $tanggal): PembayaranGaji
    {
        return self::terkunci($p, function (PembayaranGaji $p, PaketGaji $paket) use ($oleh, $kodeBank, $tanggal) {
            if ($p->status !== 'siap') {
                throw new AppException(422, 'Pembayaran ini tidak sedang menunggu dicatat.');
            }
            if ($p->disiapkan_oleh === $oleh->id_pengguna) {
                throw new AppException(403, 'Pembayaran yang Anda siapkan sendiri harus dicatat orang lain.');
            }
            if (! in_array($paket->status, ['disetujui', 'sebagian'], true)) {
                throw new AppException(422, 'Paket gaji ini tidak dalam status Disetujui.');
            }
            $bank = BankAccount::where('status', 'aktif')->where('jenis_rekening', $p->jenisRekening())->find($kodeBank);
            if (! $bank) {
                throw new AppException(422, $p->metode === 'tunai' ? 'Gaji tunai dibayar dari rekening kas yang aktif.' : 'Transfer gaji dibayar dari rekening bank yang aktif.');
            }
            $utangGaji = self::akunUtang($paket);
            if (! $utangGaji) {
                throw new AppException(422, 'Akun Utang Gaji belum diisi di HRD → Akun Penggajian.');
            }
            $nama = CoaDetail::whereIn('kode_coa', [$utangGaji, $bank->kode_coa])->pluck('nama_coa', 'kode_coa');
            $ket = 'Bayar gaji '.$paket->namaPeriode().($p->gelombang > 1 ? " gelombang {$p->gelombang}" : '')." ({$p->jumlah_orang} karyawan".($p->metode === 'tunai' ? ', tunai' : '').')';
            $entry = PostingService::postJournal([
                'referensi' => 'BG-'.$paket->periode->format('Y-m').($p->gelombang > 1 ? '-'.$p->gelombang : ''), 'tanggal' => $tanggal,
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
            $paket->catat("gelombang {$p->gelombang} dibayar", $oleh, $p->jumlah_orang.' orang');
            self::aturStatus($paket);
            JurnalGaji::kabari(array_filter([$p->disiapkan_oleh]), $paket, 'Gaji sudah dibayar',
                'Pembayaran gaji '.$paket->namaPeriode()." gelombang {$p->gelombang} dicatat keuangan.".($paket->status === 'dibayar' ? ' Semua gaji bulan ini lunas.' : ''));

            return $p;
        });
    }

    public static function batalBayar(PembayaranGaji $p, User $oleh, string $alasan): PembayaranGaji
    {
        return self::terkunci($p, function (PembayaranGaji $p, PaketGaji $paket) use ($oleh, $alasan) {
            if ($p->status !== 'dibayar') {
                throw new AppException(422, 'Hanya pembayaran yang sudah dicatat yang bisa dibatalkan.');
            }
            if ($p->journal_entry_id) {
                ReversalService::reverseJournalEntry($p->journal_entry_id, ['id_pengguna' => $oleh->id_pengguna, 'keteranganPrefix' => 'Batal — ']);
            }
            $p->fill(['status' => 'siap', 'kode_coa_bank' => null, 'tanggal_bayar' => null, 'journal_entry_id' => null,
                'dibayar_oleh' => null, 'dibayar_pada' => null]);
            $p->catat('pembayaran dibatalkan', $oleh, $alasan);
            $p->save();
            $paket->catat("pembayaran gelombang {$p->gelombang} dibatalkan", $oleh, $alasan);
            self::aturStatus($paket);
            JurnalGaji::kabari(array_filter([$p->disiapkan_oleh]), $paket, 'Pembayaran gaji dibatalkan',
                'Pembayaran gaji '.$paket->namaPeriode()." gelombang {$p->gelombang} dibatalkan keuangan (jurnal dibalik): ".$alasan);

            return $p;
        });
    }

    private static function aturStatus(PaketGaji $paket): void
    {
        $r = self::ringkasan($paket);
        $paket->status = $r['dibayar'] <= 0 ? 'disetujui' : ($r['sisa'] <= 0 ? 'dibayar' : 'sebagian');
        $paket->save();
    }

    /** Kunci paket lalu gelombangnya, dan jalankan $f memakai keadaan terkini keduanya. */
    private static function terkunci(PembayaranGaji $p, callable $f): mixed
    {
        return DB::transaction(function () use ($p, $f) {
            $paket = PaketGaji::lockForUpdate()->findOrFail($p->id_paket);
            $p = PembayaranGaji::lockForUpdate()->findOrFail($p->id)->setRelation('paket', $paket);

            return $f($p, $paket);
        });
    }

    private static function rp(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}
