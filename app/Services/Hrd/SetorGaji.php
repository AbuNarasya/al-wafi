<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\SetoranGaji;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use Illuminate\Support\Facades\DB;

/**
 * SETORAN PPh 21 & IURAN BPJS (HRD Fase 7b) — melunasi Utang PPh 21 / Utang BPJS dari jurnal gaji Fase 6b.
 *
 *  - Baris setoran dibuat saat paket disetujui: PPh 21 (langsung Siap), BPJS Kesehatan & Ketenagakerjaan
 *    (menunggu tagihan). Angkanya total per bulan dari ringkasan jurnal — tak ada angka per orang.
 *  - TAGIHAN (HRD, brankas terbuka): nominal tagihan asli BPJS. Sama dengan hasil payroll → Siap; berbeda →
 *    jurnal penyesuaian yang harus DISETUJUI keuangan (bukan pengisi tagihan): selisih lebih → D Beban BPJS
 *    (dibagi ke bagian & unit sebanding beban BPJS bulan itu) / K Utang BPJS; selisih kurang → kebalikannya.
 *  - SETOR (keuangan): D Utang PPh 21 / Utang BPJS, K rekening kas/bank, sebesar tagihan (BPJS) / utang (PPh 21),
 *    dengan bukti (NTPN / nomor bukti bayar). Batal setor & batal penyesuaian = jurnal dibalik.
 */
final class SetorGaji
{
    public const AKUN_UTANG = ['pph21' => 'utang_pph21', 'bpjs_kesehatan' => 'utang_bpjs', 'bpjs_ketenagakerjaan' => 'utang_bpjs'];

    private const KODE_REF = ['pph21' => 'PPH', 'bpjs_kesehatan' => 'KES', 'bpjs_ketenagakerjaan' => 'TK'];

    private const KET_BEBAN_BPJS = '— BPJS bagian yayasan';

    /**
     * Pastikan setiap paket Disetujui/Dibayar punya baris setorannya. Paket lama tanpa total BPJS per badan
     * dilengkapi dari slip hanya bila dipanggil dari halaman HRD ber-brankas ($denganBrankas); selain itu baris
     * BPJS-nya menyusul. Halaman keuangan tak menyentuh brankas sama sekali.
     */
    public static function sinkron(bool $denganBrankas = false): void
    {
        $paket = PaketGaji::whereIn('status', ['disetujui', 'dibayar'])->whereNotNull('ringkasan_jurnal')->get();
        $ada = SetoranGaji::whereIn('id_paket', $paket->pluck('id'))->get()->groupBy('id_paket');
        foreach ($paket as $p) {
            if (count($ada[$p->id] ?? []) < 3) {
                self::buatUntuk($p, $denganBrankas);
            }
        }
    }

    public static function buatUntuk(PaketGaji $paket, bool $denganBrankas = false): void
    {
        $r = $paket->ringkasan_jurnal ?? [];
        $baris = [];
        if (($pph = (int) ($r['total']['pph'] ?? 0)) > 0) {
            $baris['pph21'] = $pph;
        }
        $badan = $r['bpjs_badan'] ?? ($denganBrankas ? self::lengkapiBadan($paket) : null);
        foreach ($badan ?? [] as $jenis => $nilai) {
            if ((int) $nilai > 0) {
                $baris[$jenis] = (int) $nilai;
            }
        }
        foreach ($baris as $jenis => $utang) {
            SetoranGaji::firstOrCreate(['id_paket' => $paket->id, 'jenis' => $jenis],
                ['status' => $jenis === 'pph21' ? 'siap' : 'tagihan', 'utang' => $utang]);
        }
    }

    /** Total BPJS per badan untuk paket lama (butuh brankas) — disimpan ke ringkasan jurnalnya. */
    private static function lengkapiBadan(PaketGaji $paket): ?array
    {
        if (! BrankasHrd::terbuka()) {
            return null;
        }
        $badan = ['bpjs_kesehatan' => 0, 'bpjs_ketenagakerjaan' => 0];
        foreach ($paket->slip()->get() as $s) {
            foreach ($s->dataRincian()['bpjs']['program'] ?? [] as $program => $v) {
                $badan[SetoranGaji::badan($program)] += (int) $v['yayasan'] + (int) $v['pegawai'];
            }
        }
        $t = $paket->ringkasan_jurnal['total'] ?? [];
        if (array_sum($badan) !== (int) ($t['bpjs_pegawai'] ?? 0) + (int) ($t['bpjs_yayasan'] ?? 0)) {
            return null; // slip sudah tak cocok dengan jurnal — jangan menebak
        }
        $r = $paket->ringkasan_jurnal;
        $r['bpjs_badan'] = $badan;
        $paket->ringkasan_jurnal = $r;
        $paket->save();

        return $badan;
    }

    /** Membatalkan persetujuan paket: ditolak bila ada setoran/penyesuaian yang sudah berjurnal; sisanya dihapus. */
    public static function lepasDariPaket(PaketGaji $paket): void
    {
        $berjurnal = SetoranGaji::where('id_paket', $paket->id)
            ->where(fn ($q) => $q->where('status', 'disetor')->orWhereNotNull('penyesuaian_journal_id'))->get();
        if ($berjurnal->isNotEmpty()) {
            throw new AppException(422, 'Batalkan dulu setoran / penyesuaian yang sudah dicatat: '
                .$berjurnal->map(fn ($s) => SetoranGaji::JENIS[$s->jenis])->implode(', ').'.');
        }
        SetoranGaji::where('id_paket', $paket->id)->delete();
    }

    // ── Tagihan BPJS (HRD) ───────────────────────────────────────────────

    public static function isiTagihan(SetoranGaji $s, User $oleh, int $tagihan, ?string $catatan): SetoranGaji
    {
        if (! $s->bpjs()) {
            throw new AppException(422, 'Tagihan hanya diisi untuk BPJS.');
        }
        if (! in_array($s->status, ['tagihan', 'penyesuaian', 'siap'], true) || $s->penyesuaian_journal_id) {
            throw new AppException(422, 'Tagihan ini sudah dipakai jurnal (penyesuaian / setoran). Minta keuangan membatalkannya dulu.');
        }
        if ($tagihan < 0) {
            throw new AppException(422, 'Nominal tagihan tidak boleh minus.');
        }

        return DB::transaction(function () use ($s, $oleh, $tagihan, $catatan) {
            $s->fill(['tagihan' => $tagihan, 'tagihan_oleh' => $oleh->id_pengguna, 'tagihan_pada' => now(),
                'catatan_tagihan' => $catatan ?: null, 'status' => $tagihan === $s->utang ? 'siap' : 'penyesuaian']);
            $s->catat('tagihan diisi', $oleh, 'Rp '.number_format($tagihan, 0, ',', '.').($catatan ? " — {$catatan}" : ''));
            $s->save();
            $nama = SetoranGaji::JENIS[$s->jenis].' '.$s->paket->namaPeriode();
            JurnalGaji::kabari(JurnalGaji::penyetuju()->reject(fn ($id) => $id === $oleh->id_pengguna)->all(), $s->paket,
                $s->status === 'siap' ? 'Iuran BPJS siap disetor' : 'Selisih tagihan BPJS',
                $s->status === 'siap' ? "Tagihan {$nama} cocok dengan payroll — siap disetor."
                    : "Tagihan {$nama} berbeda Rp ".number_format(abs($s->selisih()), 0, ',', '.').' dari payroll — periksa jurnal penyesuaiannya.');

            return $s;
        });
    }

    // ── Penyesuaian selisih BPJS (keuangan) ──────────────────────────────

    /**
     * Baris jurnal penyesuaian (pratinjau & posting). Beban dibagi ke bagian & unit sebanding beban BPJS
     * yayasan di jurnal gaji bulan itu (pembagian sisa terbesar, jumlahnya pasti sama dengan selisih).
     *
     * @return list<array{kode_coa:string,nama_coa:string,debet:int,kredit:int,kode_bagian:?string,kode_unit:?string,keterangan:string}>
     */
    public static function barisPenyesuaian(SetoranGaji $s): array
    {
        $selisih = (int) $s->selisih();
        if ($selisih === 0) {
            return [];
        }
        $utang = AkunPenggajian::peta()['utang_bpjs'];
        if (! $utang) {
            throw new AppException(422, 'Akun Utang BPJS belum diisi di HRD → Akun Penggajian.');
        }
        $dasar = [];
        foreach ($s->paket->ringkasan_jurnal['baris'] ?? [] as $l) {
            if (str_ends_with($l['keterangan'], self::KET_BEBAN_BPJS) && $l['debet'] > 0) {
                $k = $l['kode_coa'].'|'.$l['kode_bagian'].'|'.$l['kode_unit'];
                $dasar[$k] = ['kode_coa' => $l['kode_coa'], 'kode_bagian' => $l['kode_bagian'], 'kode_unit' => $l['kode_unit'],
                    'nama_bagian' => $l['nama_bagian'] ?? null, 'nama_unit' => $l['nama_unit'] ?? null,
                    'nilai' => ($dasar[$k]['nilai'] ?? 0) + (int) $l['debet']];
            }
        }
        $jumlah = array_sum(array_column($dasar, 'nilai'));
        if ($jumlah <= 0) {
            throw new AppException(422, 'Jurnal gaji bulan ini tak punya beban BPJS yayasan untuk dibagi — catat selisihnya lewat jurnal umum.');
        }
        $besar = abs($selisih);
        $bagi = [];
        $sisa = $besar;
        foreach ($dasar as $k => $d) {
            $bagi[$k] = intdiv($besar * $d['nilai'], $jumlah);
            $sisa -= $bagi[$k];
        }
        $urut = array_keys($dasar);
        usort($urut, fn ($a, $b) => (($besar * $dasar[$b]['nilai']) % $jumlah) <=> (($besar * $dasar[$a]['nilai']) % $jumlah));
        for ($i = 0; $sisa > 0; $i++, $sisa--) {
            $bagi[$urut[$i % count($urut)]]++;
        }

        $ket = 'Selisih tagihan '.SetoranGaji::JENIS[$s->jenis].' '.$s->paket->namaPeriode();
        $nama = CoaDetail::whereIn('kode_coa', array_merge([$utang], array_column($dasar, 'kode_coa')))->pluck('nama_coa', 'kode_coa');
        $lebih = $selisih > 0;
        $baris = [];
        foreach ($dasar as $k => $d) {
            if ($bagi[$k] > 0) {
                $baris[] = ['kode_coa' => $d['kode_coa'], 'nama_coa' => $nama[$d['kode_coa']] ?? $d['kode_coa'],
                    'debet' => $lebih ? $bagi[$k] : 0, 'kredit' => $lebih ? 0 : $bagi[$k],
                    'kode_bagian' => $d['kode_bagian'], 'kode_unit' => $d['kode_unit'], 'nama_bagian' => $d['nama_bagian'], 'nama_unit' => $d['nama_unit'], 'keterangan' => $ket];
            }
        }
        $baris[] = ['kode_coa' => $utang, 'nama_coa' => $nama[$utang] ?? $utang, 'debet' => $lebih ? 0 : $besar, 'kredit' => $lebih ? $besar : 0,
            'kode_bagian' => null, 'kode_unit' => null, 'nama_bagian' => null, 'nama_unit' => null, 'keterangan' => $ket];

        return $baris;
    }

    public static function setujuiPenyesuaian(SetoranGaji $s, User $oleh, string $tanggal): SetoranGaji
    {
        if ($s->status !== 'penyesuaian') {
            throw new AppException(422, 'Setoran ini tidak sedang menunggu persetujuan selisih.');
        }
        if ($s->tagihan_oleh === $oleh->id_pengguna) {
            throw new AppException(403, 'Selisih dari tagihan yang Anda isi sendiri harus disetujui orang lain.');
        }
        $baris = self::barisPenyesuaian($s);

        return DB::transaction(function () use ($s, $oleh, $tanggal, $baris) {
            $paket = $s->paket;
            $entry = PostingService::postJournal([
                'referensi' => 'PB-'.$paket->periode->format('Y-m').'-'.self::KODE_REF[$s->jenis], 'tanggal' => $tanggal,
                'sumber_modul' => JurnalGaji::SUMBER, 'id_sumber' => (string) $paket->id, 'id_pengguna' => $oleh->id_pengguna,
                'keterangan' => $baris[0]['keterangan'],
                'lines' => array_map(fn ($l) => ['kode_coa' => $l['kode_coa'], 'nama_coa' => $l['nama_coa'], 'debet' => (string) $l['debet'],
                    'kredit' => (string) $l['kredit'], 'kode_bagian' => $l['kode_bagian'], 'kode_unit' => $l['kode_unit'], 'keterangan' => $l['keterangan']], $baris),
            ]);
            $s->fill(['status' => 'siap', 'penyesuaian_journal_id' => $entry->id, 'penyesuaian_oleh' => $oleh->id_pengguna, 'penyesuaian_pada' => now()]);
            $s->catat('selisih disetujui', $oleh, 'Rp '.number_format((int) $s->selisih(), 0, ',', '.').' · '.$tanggal);
            $s->save();

            return $s;
        });
    }

    public static function tolakPenyesuaian(SetoranGaji $s, User $oleh, string $catatan): SetoranGaji
    {
        if ($s->status !== 'penyesuaian') {
            throw new AppException(422, 'Setoran ini tidak sedang menunggu persetujuan selisih.');
        }
        $s->status = 'tagihan';
        $s->catat('selisih ditolak', $oleh, $catatan);
        $s->save();
        JurnalGaji::kabari(array_filter([$s->tagihan_oleh]), $s->paket, 'Tagihan BPJS dikembalikan',
            'Tagihan '.SetoranGaji::JENIS[$s->jenis].' '.$s->paket->namaPeriode().' dikembalikan keuangan: '.$catatan);

        return $s;
    }

    public static function batalPenyesuaian(SetoranGaji $s, User $oleh, string $alasan): SetoranGaji
    {
        if ($s->status !== 'siap' || ! $s->penyesuaian_journal_id) {
            throw new AppException(422, 'Tak ada jurnal penyesuaian yang bisa dibatalkan (batalkan setorannya dulu bila sudah disetor).');
        }

        return DB::transaction(function () use ($s, $oleh, $alasan) {
            ReversalService::reverseJournalEntry($s->penyesuaian_journal_id, ['id_pengguna' => $oleh->id_pengguna, 'keteranganPrefix' => 'Batal — ']);
            $s->fill(['status' => 'tagihan', 'penyesuaian_journal_id' => null, 'penyesuaian_oleh' => null, 'penyesuaian_pada' => null]);
            $s->catat('penyesuaian dibatalkan', $oleh, $alasan);
            $s->save();
            JurnalGaji::kabari(array_filter([$s->tagihan_oleh]), $s->paket, 'Penyesuaian BPJS dibatalkan',
                'Penyesuaian '.SetoranGaji::JENIS[$s->jenis].' '.$s->paket->namaPeriode().' dibatalkan keuangan — periksa tagihannya: '.$alasan);

            return $s;
        });
    }

    // ── Setoran (keuangan) ───────────────────────────────────────────────

    public static function setor(SetoranGaji $s, User $oleh, string $kodeBank, string $tanggal, string $bukti): SetoranGaji
    {
        if ($s->status !== 'siap') {
            throw new AppException(422, $s->status === 'disetor' ? 'Sudah disetor.' : 'Belum siap disetor: '.SetoranGaji::STATUS[$s->status].'.');
        }
        $bank = BankAccount::where('status', 'aktif')->find($kodeBank);
        if (! $bank) {
            throw new AppException(422, 'Pilih rekening kas/bank yang aktif.');
        }
        $utang = AkunPenggajian::peta()[self::AKUN_UTANG[$s->jenis]];
        if (! $utang) {
            throw new AppException(422, 'Akun '.AkunPenggajian::KUNCI[self::AKUN_UTANG[$s->jenis]][0].' belum diisi di HRD → Akun Penggajian.');
        }
        $nominal = $s->nominalSetor();
        if ($nominal <= 0) {
            throw new AppException(422, 'Tidak ada yang perlu disetor.');
        }

        return DB::transaction(function () use ($s, $oleh, $bank, $tanggal, $bukti, $utang, $nominal) {
            $paket = $s->paket;
            $nama = CoaDetail::whereIn('kode_coa', [$utang, $bank->kode_coa])->pluck('nama_coa', 'kode_coa');
            $ket = 'Setor '.SetoranGaji::JENIS[$s->jenis].' '.$paket->namaPeriode().' — '.$bukti;
            $entry = PostingService::postJournal([
                'referensi' => 'SG-'.$paket->periode->format('Y-m').'-'.self::KODE_REF[$s->jenis], 'tanggal' => $tanggal,
                'sumber_modul' => JurnalGaji::SUMBER, 'id_sumber' => (string) $paket->id, 'id_pengguna' => $oleh->id_pengguna,
                'keterangan' => $ket,
                'lines' => [
                    ['kode_coa' => $utang, 'nama_coa' => $nama[$utang] ?? null, 'debet' => (string) $nominal, 'kredit' => '0', 'keterangan' => $ket],
                    ['kode_coa' => $bank->kode_coa, 'nama_coa' => $nama[$bank->kode_coa] ?? null, 'debet' => '0', 'kredit' => (string) $nominal, 'keterangan' => $ket],
                ],
            ]);
            $s->fill(['status' => 'disetor', 'kode_coa_bank' => $bank->kode_coa, 'tanggal_setor' => $tanggal, 'bukti' => $bukti,
                'journal_entry_id' => $entry->id, 'disetor_oleh' => $oleh->id_pengguna, 'disetor_pada' => now()]);
            $s->catat('disetor', $oleh, ($bank->nama_rekening ?: $bank->kode_coa).' · '.$tanggal.' · '.$bukti);
            $s->save();

            return $s;
        });
    }

    public static function batalSetor(SetoranGaji $s, User $oleh, string $alasan): SetoranGaji
    {
        if ($s->status !== 'disetor') {
            throw new AppException(422, 'Hanya setoran yang sudah dicatat yang bisa dibatalkan.');
        }

        return DB::transaction(function () use ($s, $oleh, $alasan) {
            if ($s->journal_entry_id) {
                ReversalService::reverseJournalEntry($s->journal_entry_id, ['id_pengguna' => $oleh->id_pengguna, 'keteranganPrefix' => 'Batal — ']);
            }
            $s->fill(['status' => 'siap', 'kode_coa_bank' => null, 'tanggal_setor' => null, 'bukti' => null, 'journal_entry_id' => null,
                'disetor_oleh' => null, 'disetor_pada' => null]);
            $s->catat('setoran dibatalkan', $oleh, $alasan);
            $s->save();

            return $s;
        });
    }

    /**
     * Saldo buku besar akun Utang PPh 21 & Utang BPJS (kredit − debet) — termasuk utang di luar penggajian.
     *
     * @return array<string,array{kode_coa:?string,nama:string,saldo:int}>
     */
    public static function saldoUtang(): array
    {
        $peta = AkunPenggajian::peta();
        $hasil = [];
        foreach (['utang_pph21', 'utang_bpjs'] as $kunci) {
            $kode = $peta[$kunci];
            $saldo = $kode ? (int) round((float) JournalLine::where('kode_coa', $kode)->selectRaw('COALESCE(SUM(kredit),0) - COALESCE(SUM(debet),0) s')->value('s')) : 0;
            $hasil[$kunci] = ['kode_coa' => $kode, 'nama' => AkunPenggajian::KUNCI[$kunci][0], 'saldo' => $saldo];
        }

        return $hasil;
    }
}
