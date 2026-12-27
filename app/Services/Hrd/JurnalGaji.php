<?php

namespace App\Services\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\SetoranGaji;
use App\Models\PinjamanKaryawan;
use App\Models\User;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use App\Services\Modules\NotificationService;
use App\Services\Modules\PinjamanKaryawanService;
use App\Support\Akses;
use Illuminate\Support\Facades\DB;

/**
 * JURNAL PENGGAJIAN (HRD Fase 6b) — Draf → Diajukan → Disetujui keuangan (jurnal diposting).
 *
 *  - AJUKAN (HRD, brankas terbuka): hitung ulang semua slip, tolak bila masih ada peringatan / pemetaan akun
 *    belum lengkap, lalu simpan RINGKASAN JURNAL yang sudah dijumlah per akun & bagian & unit. Ringkasan
 *    ini TERBUKA (tanpa nama, tanpa angka per orang) — itulah yang dilihat dan disetujui keuangan.
 *  - SETUJUI (keuangan, tanpa brankas): posting PERSIS ringkasan itu (sumber `Penggajian`, tanggal akhir
 *    bulan, taat kunci periode) + mencatat cicilan potong gaji pada pinjaman & potongan terhubung (tagihan
 *    anak, daycare, laundry — PotonganTerhubung) tanpa jurnal kedua.
 *    Pengaju tak boleh menyetujui paketnya sendiri.
 *  - TOLAK: kembali Draf dengan catatan. BATALKAN (sesudah disetujui): jurnal dibalik, cicilan dibatalkan,
 *    kembali Draf — koreksi = jurnal balik + proses ulang, tak pernah menyunting jurnal.
 *
 * Akrual: D Beban gaji per komponen (per bagian) & D Beban BPJS yayasan / K Utang PPh 21, K Utang BPJS,
 * K akun potongan, K Piutang karyawan, K Utang gaji (= Σ gaji bersih, dilunasi saat transfer — Fase 7).
 */
final class JurnalGaji
{
    public const SUMBER = 'Penggajian';

    public const MODUL_PERSETUJUAN = 'hrd-persetujuan-gaji';

    /** Komponen bernominal tanpa akun & akun tetap yang kosong / salah golongan. @return list<string> */
    public static function kekuranganAkun(): array
    {
        $kurang = [];
        foreach (AkunPenggajian::peta() as $kunci => $kode) {
            [$label, $awalan] = AkunPenggajian::KUNCI[$kunci];
            if (! $kode) {
                if (in_array($kunci, AkunPenggajian::OPSIONAL, true)) {
                    continue;
                }
                $kurang[] = "Akun \"{$label}\" belum diisi.";
            } elseif (! str_starts_with($kode, $awalan)) {
                $kurang[] = "Akun \"{$label}\" harus berawalan {$awalan}.";
            }
        }
        foreach (KomponenGaji::where('aktif', true)->orWhereNotNull('kode_coa')->get() as $c) {
            if (! $c->kode_coa) {
                $kurang[] = "Komponen \"{$c->nama}\" belum punya akun.";
            } elseif ($c->jenis === 'pendapatan' && ! str_starts_with($c->kode_coa, '5')) {
                $kurang[] = "Komponen \"{$c->nama}\" (pendapatan) harus memakai akun beban (berawalan 5).";
            } elseif ($c->cara_hitung === 'absensi' && ! str_starts_with($c->kode_coa, '5')) {
                $kurang[] = "Komponen \"{$c->nama}\" (potongan absensi) mengurangi beban gaji, jadi harus memakai akun beban (berawalan 5).";
            }
        }

        return $kurang;
    }

    public static function ajukan(PaketGaji $paket, User $oleh): PaketGaji
    {
        if (! $paket->draf()) {
            throw new AppException(422, 'Hanya paket Draf yang bisa diajukan.');
        }

        return DB::transaction(function () use ($paket, $oleh) {
            Penggajian::hitungUlang($paket);
            $paket->refresh();
            $slip = $paket->slip()->get();
            if ($slip->isEmpty()) {
                throw new AppException(422, 'Paket tanpa slip tak bisa diajukan.');
            }
            if ($n = \App\Models\Hrd\Rapel::where('id_paket', $paket->id)->where('status', 'usulan')->count()) {
                throw new AppException(422, "Ada {$n} usulan rapel yang belum diputus. Tekan Hitung ulang, lalu terima atau tolak di Rapel.");
            }
            if ($n = $slip->sum('jumlah_peringatan')) {
                throw new AppException(422, "Masih ada {$n} peringatan pada slip — selesaikan dulu sebelum diajukan.");
            }
            TundaPotongan::pastikanSudahDiputus($paket);
            if ($kurang = self::kekuranganAkun()) {
                throw new AppException(422, 'Pemetaan akun penggajian belum lengkap (diisi keuangan di HRD → Akun Penggajian): '.implode(' ', $kurang));
            }

            $paket->fill([
                'status' => 'diajukan', 'ringkasan_jurnal' => self::susun($paket, $slip),
                'diajukan_oleh' => $oleh->id_pengguna, 'diajukan_pada' => now(),
                'diputus_oleh' => null, 'diputus_pada' => null, 'catatan_keuangan' => null,
            ]);
            $paket->catat('diajukan', $oleh);
            $paket->save();
            foreach ($slip as $s) { // terbuka: slip bernilai 0 tak ikut dihitung "belum dibayar"
                $s->update(['nihil' => (int) ($s->dataRincian()['bersih'] ?? 0) <= 0]);
            }

            self::kabari(self::penyetuju()->reject(fn ($id) => $id === $oleh->id_pengguna)->all(), $paket,
                'Paket gaji menunggu persetujuan', 'Gaji '.$paket->namaPeriode().' diajukan HRD — periksa ringkasan jurnalnya.');

            return $paket;
        });
    }

    /**
     * Ringkasan jurnal TERBUKA dari slip (butuh brankas). Baris dijumlah bertanda (+ debet, − kredit) per
     * akun & bagian & unit, lalu dipecah ke debet/kredit — PPh lebih dipotong (negatif) jadi bisa mendebit.
     *
     * @return array<string,mixed>
     */
    public static function susun(PaketGaji $paket, $slip): array
    {
        $akun = AkunPenggajian::peta();
        $komponenAkun = KomponenGaji::pluck('kode_coa', 'kode')->all();
        $periode = $paket->namaPeriode();
        $peta = [];
        $tambah = function (string $kodeCoa, int $nilai, ?string $bagian, ?string $unit, string $ket) use (&$peta) {
            if ($nilai === 0) {
                return;
            }
            $k = implode('|', [$kodeCoa, $bagian ?? '', $unit ?? '', $ket]);
            $peta[$k] ??= ['kode_coa' => $kodeCoa, 'kode_bagian' => $bagian, 'kode_unit' => $unit, 'keterangan' => $ket, 'nilai' => 0];
            $peta[$k]['nilai'] += $nilai;
        };
        $total = ['pendapatan' => 0, 'potongan' => 0, 'bpjs_pegawai' => 0, 'bpjs_yayasan' => 0, 'pph' => 0, 'cicilan' => 0, 'terhubung' => 0, 'bersih' => 0];
        $cicilan = [];
        $terhubung = [];
        $badan = ['bpjs_kesehatan' => 0, 'bpjs_ketenagakerjaan' => 0];
        foreach ($slip as $s) {
            $r = $s->dataRincian();
            foreach ($r['komponen'] as $c) {
                $kode = $komponenAkun[$c['kode']] ?? null;
                if (! $kode) {
                    throw new AppException(422, "Komponen \"{$c['nama']}\" belum punya akun.");
                }
                // Potongan ke akun beban (mis. absensi) mengurangi beban bagian karyawan itu juga.
                $beban = $c['jenis'] === 'pendapatan' || str_starts_with($kode, '5');
                $tambah($kode, $c['jenis'] === 'pendapatan' ? $c['nominal'] : -$c['nominal'], $beban ? $s->kode_bagian : null, $beban ? $s->kode_unit : null, $c['nama']);
            }
            $tambah($akun['beban_bpjs'], $r['bpjs']['beban_yayasan'], $s->kode_bagian, $s->kode_unit, 'BPJS bagian yayasan');
            $tambah($akun['utang_bpjs'], -($r['bpjs']['beban_yayasan'] + $r['bpjs']['potongan_gaji']), null, null, 'Iuran BPJS');
            $tambah($akun['utang_pph21'], -$r['pph']['pph'], null, null, 'PPh 21');
            foreach ($r['cicilan'] as $c) {
                if ($c['nominal'] > 0) {
                    $cicilan[$c['id']] = ['id' => $c['id'], 'nomor' => $c['nomor'], 'nominal' => ($cicilan[$c['id']]['nominal'] ?? 0) + $c['nominal']];
                }
            }
            foreach ($r['terhubung'] ?? [] as $t) {
                if ($t['nominal'] > 0) {
                    // Ringkasan ini terbuka bagi keuangan: hanya jenisnya, tanpa nama karyawan maupun anaknya.
                    [$kodeCoa, $unitCoa] = PotonganTerhubung::akun($t);
                    $tambah($kodeCoa, -$t['nominal'], null, $unitCoa, PotonganTerhubung::JENIS[$t['jenis']]);
                    $terhubung[] = ['jenis' => $t['jenis'], 'id' => $t['id'], 'nominal' => $t['nominal'], 'kode_coa' => $kodeCoa];
                    $total['terhubung'] += $t['nominal'];
                }
            }
            $tambah($akun['utang_gaji'], -$r['bersih'], null, null, 'Gaji bersih');
            $total['pendapatan'] += $r['pendapatan'];
            $total['potongan'] += $r['potongan'];
            $total['bpjs_pegawai'] += $r['bpjs']['potongan_gaji'];
            $total['bpjs_yayasan'] += $r['bpjs']['beban_yayasan'];
            foreach ($r['bpjs']['program'] ?? [] as $program => $v) {
                $badan[SetoranGaji::badan($program)] += (int) $v['yayasan'] + (int) $v['pegawai'];
            }
            $total['pph'] += $r['pph']['pph'];
            $total['bersih'] += $r['bersih'];
        }
        foreach (PinjamanKaryawan::with('jenisPiutang')->whereIn('id', array_keys($cicilan))->get() as $p) {
            $tambah($p->kode_coa_piutang, -$cicilan[$p->id]['nominal'], null, null, $p->jenisPiutang?->nama ?? 'Cicilan pinjaman karyawan');
            $total['cicilan'] += $cicilan[$p->id]['nominal'];
        }

        $nama = CoaDetail::whereIn('kode_coa', array_column($peta, 'kode_coa'))->pluck('nama_coa', 'kode_coa');
        $bagian = Bagian::whereIn('kode_bagian', array_filter(array_column($peta, 'kode_bagian')))->pluck('nama_bagian', 'kode_bagian');
        $unit = BusinessUnit::whereIn('kode_unit', array_filter(array_column($peta, 'kode_unit')))->pluck('nama_unit', 'kode_unit');
        $baris = [];
        foreach ($peta as $l) {
            if ($l['nilai'] === 0) {
                continue;
            }
            $baris[] = [
                'kode_coa' => $l['kode_coa'], 'nama_coa' => $nama[$l['kode_coa']] ?? $l['kode_coa'],
                'debet' => max(0, $l['nilai']), 'kredit' => max(0, -$l['nilai']),
                'kode_bagian' => $l['kode_bagian'], 'nama_bagian' => $l['kode_bagian'] ? ($bagian[$l['kode_bagian']] ?? $l['kode_bagian']) : null,
                'kode_unit' => $l['kode_unit'], 'nama_unit' => $l['kode_unit'] ? ($unit[$l['kode_unit']] ?? $l['kode_unit']) : null,
                'keterangan' => "Gaji {$periode} — {$l['keterangan']}",
            ];
        }
        usort($baris, fn ($a, $b) => [$a['kredit'] > 0, $a['kode_coa'], $a['nama_bagian'] ?? ''] <=> [$b['kredit'] > 0, $b['kode_coa'], $b['nama_bagian'] ?? '']);
        $d = array_sum(array_column($baris, 'debet'));
        $k = array_sum(array_column($baris, 'kredit'));
        if ($d !== $k) {
            throw new AppException(500, "Ringkasan jurnal gaji tidak seimbang ({$d} ≠ {$k}).");
        }

        return ['baris' => $baris, 'total' => $total, 'jumlah_slip' => count($slip), 'cicilan' => array_values($cicilan), 'terhubung' => $terhubung, 'total_debet' => $d,
            'bpjs_badan' => $badan];
    }

    public static function setujui(PaketGaji $paket, User $oleh): PaketGaji
    {
        self::pastikanDiajukan($paket);
        if ($paket->diajukan_oleh === $oleh->id_pengguna) {
            throw new AppException(403, 'Paket yang Anda ajukan sendiri harus disetujui orang lain.');
        }

        return DB::transaction(function () use ($paket, $oleh) {
            $r = $paket->ringkasan_jurnal;
            $tanggal = $paket->periode->copy()->endOfMonth()->toDateString();
            $entry = PostingService::postJournal([
                'referensi' => 'GJ-'.$paket->periode->format('Y-m'), 'tanggal' => $tanggal,
                'sumber_modul' => self::SUMBER, 'id_sumber' => (string) $paket->id, 'id_pengguna' => $oleh->id_pengguna,
                'keterangan' => 'Gaji '.$paket->namaPeriode().' ('.$r['jumlah_slip'].' karyawan)',
                'lines' => array_map(fn ($l) => [
                    'kode_coa' => $l['kode_coa'], 'nama_coa' => $l['nama_coa'], 'debet' => (string) $l['debet'], 'kredit' => (string) $l['kredit'],
                    'kode_bagian' => $l['kode_bagian'], 'kode_unit' => $l['kode_unit'], 'keterangan' => $l['keterangan'],
                ], $r['baris']),
            ]);
            $pinjaman = app(PinjamanKaryawanService::class);
            $utangGaji = AkunPenggajian::peta()['utang_gaji'];
            foreach ($r['cicilan'] as $c) {
                $pinjaman->catatPotongGaji($c['id'], $tanggal, $c['nominal'], $entry->id, $paket->id, $utangGaji,
                    'Potong gaji '.$paket->namaPeriode(), $oleh->id_pengguna);
            }
            PotonganTerhubung::catat($paket, $r['terhubung'] ?? [], $tanggal, $entry->id, $utangGaji, $oleh);

            $paket->fill(['status' => 'disetujui', 'journal_entry_id' => $entry->id, 'diputus_oleh' => $oleh->id_pengguna, 'diputus_pada' => now()]);
            $paket->catat('disetujui', $oleh);
            $paket->save();
            SetorGaji::buatUntuk($paket); // Fase 7b: baris setoran PPh 21 & BPJS
            self::kabari(array_filter([$paket->diajukan_oleh]), $paket, 'Paket gaji disetujui', 'Gaji '.$paket->namaPeriode().' disetujui keuangan; jurnal sudah diposting.');

            return $paket;
        });
    }

    public static function tolak(PaketGaji $paket, User $oleh, string $catatan): PaketGaji
    {
        self::pastikanDiajukan($paket);
        $paket->fill(['status' => 'draf', 'ringkasan_jurnal' => null, 'diputus_oleh' => $oleh->id_pengguna, 'diputus_pada' => now(), 'catatan_keuangan' => $catatan]);
        $paket->catat('ditolak', $oleh, $catatan);
        $paket->save();
        self::kabari(array_filter([$paket->diajukan_oleh]), $paket, 'Paket gaji ditolak', 'Gaji '.$paket->namaPeriode().' dikembalikan keuangan: '.$catatan);

        return $paket;
    }

    /** Sesudah disetujui (belum dibayar): jurnal dibalik, cicilan dibatalkan, paket kembali Draf. */
    public static function batalkan(PaketGaji $paket, User $oleh, string $alasan): PaketGaji
    {
        if ($paket->status !== 'disetujui') {
            throw new AppException(422, in_array($paket->status, ['sebagian', 'dibayar'], true)
                ? 'Sudah ada gaji yang dibayar. Batalkan dulu semua pembayarannya, baru persetujuannya.'
                : 'Hanya paket yang sudah disetujui (dan belum dibayar) yang bisa dibatalkan.');
        }

        return DB::transaction(function () use ($paket, $oleh, $alasan) {
            if (PaketGaji::whereKey($paket->id)->lockForUpdate()->value('status') !== 'disetujui') {
                throw new AppException(422, 'Status paket ini baru saja berubah. Muat ulang halamannya.');
            }
            SetorGaji::lepasDariPaket($paket);
            if ($paket->journal_entry_id) {
                ReversalService::reverseJournalEntry($paket->journal_entry_id, ['id_pengguna' => $oleh->id_pengguna, 'keteranganPrefix' => 'Batal — ']);
            }
            app(PinjamanKaryawanService::class)->batalkanPotongGaji($paket->id);
            PotonganTerhubung::batalkan($paket);
            // Gelombang yang baru dipilih / disiapkan (belum dibayar) ikut ditarik — paket kembali Draf.
            \App\Models\Hrd\PembayaranGaji::where("id_paket", $paket->id)->whereIn("status", ["diminta", "siap"])->update(["status" => "batal", "rincian" => null]);
            $paket->fill(['status' => 'draf', 'ringkasan_jurnal' => null, 'journal_entry_id' => null, 'catatan_keuangan' => $alasan,
                'daftar_bayar' => null, 'diserahkan_oleh' => null, 'diserahkan_pada' => null,
                'diputus_oleh' => $oleh->id_pengguna, 'diputus_pada' => now()]);
            $paket->catat('dibatalkan', $oleh, $alasan);
            $paket->save();
            self::kabari(array_filter([$paket->diajukan_oleh]), $paket, 'Paket gaji dibatalkan', 'Gaji '.$paket->namaPeriode().' dibatalkan (jurnal dibalik): '.$alasan);

            return $paket;
        });
    }

    /** id pengguna aktif yang boleh memutus paket gaji. */
    public static function penyetuju()
    {
        return User::where('status', 'aktif')->get()
            ->filter(fn ($u) => Akses::bolehUntuk($u, self::MODUL_PERSETUJUAN, 'ubah'))
            ->pluck('id_pengguna')->values();
    }

    private static function pastikanDiajukan(PaketGaji $paket): void
    {
        if ($paket->status !== 'diajukan' || ! $paket->ringkasan_jurnal) {
            throw new AppException(422, 'Paket ini tidak sedang menunggu persetujuan.');
        }
    }

    /** @param  list<int>  $penerima */
    public static function kabari(array $penerima, PaketGaji $paket, string $judul, string $pesan): void
    {
        app(NotificationService::class)->kirim(array_map(fn ($id) => [
            'id_pengguna' => $id, 'judul' => $judul, 'pesan' => $pesan, 'jenis' => 'paket_gaji',
            'ref_jenis' => self::SUMBER, 'ref_id' => (string) $paket->id,
        ], array_values($penerima)));
    }
}
