<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CompanySettings;
use App\Models\DompetSantri;
use App\Models\DompetWali;
use App\Models\MutasiDompet;
use App\Models\Santri;
use App\Models\TabunganSantri;
use App\Models\User;
use App\Models\Wali;
use App\Services\Ledger\PostingService;
use App\Services\Ppsb\DompetPolicy;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * DOMPET & TABUNGAN (wadi'ah). Saldo & mutasi SELALU bergerak bersama (satu
 * transaksi). Top-up butuh verifikasi keuangan (uang dari luar); pemindahan
 * antar-dompet tidak (reklasifikasi antar-liabilitas, kas tak bergerak).
 */
class DompetService
{
    private const SUMBER = 'MutasiDompet';

    /**
     * Hasil auto-debet susulan dari verifikasi top-up terakhir — dibaca controller
     * untuk pesan di layar. Sengaja properti, bukan nilai kembalian:
     * `verifikasiTopUp()` dipakai beberapa pemanggil yang tak peduli auto-debet,
     * dan mengubah tipe kembaliannya akan menyeret mereka semua.
     *
     * @var array{tagihan:int,total:string,galat:?string}|array<string,mixed>
     */
    public array $autoDebetTerakhir = ['tagihan' => 0, 'total' => '0', 'galat' => null];

    public function ringkasanWali(int $idWali): Wali
    {
        $wali = Wali::with(['dompet', 'santri' => fn ($q) => $q->whereIn('status', ['aktif', 'lolos_kesehatan', 'siap_aktivasi'])->with(['dompet', 'tabungan'])->orderBy('nama')])->find($idWali);
        if (! $wali) {
            throw new AppException(404, __('Wali tidak ditemukan.'));
        }

        return $wali;
    }

    /** TOP-UP Dompet Wali — langkah 1 (belum menyentuh saldo/buku besar). */
    /** @param  array{id:int, peran:string}|null  $wali  pengirim dari Portal Wali (null = dicatat staf) */
    public function topUp(array $data, ?int $idPengguna, ?array $wali = null): MutasiDompet
    {
        $dompet = $this->ambilDompetWali($data['id_wali']);
        $this->assertRekening($data['kode_rekening']);
        $nominal = Money::of($data['nominal']);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, __('Nominal top-up harus lebih dari nol.'));
        }

        $mutasi = MutasiDompet::create([
            'nomor' => $this->nomorMutasi($data['tanggal']), 'pemilik' => 'wali', 'id_dompet' => $dompet->id,
            'jenis' => 'topup', 'nominal' => $nominal, 'saldo_setelah' => $dompet->saldo, 'tanggal' => $data['tanggal'],
            'keterangan' => $data['keterangan'] ?? 'Top-up Dompet Wali', 'status' => 'menunggu_verifikasi',
            'kode_rekening' => $data['kode_rekening'], 'bukti_path' => $data['bukti_path'] ?? null,
        ] + \App\Services\PortalWali\Pencatat::kolom($idPengguna, $wali));

        if (empty($data['tanpa_kabar'])) {
            $this->notifKeuangan("{$mutasi->nomor} — {$nominal}. Pastikan dananya sudah masuk sebelum menyetujui.", (string) $mutasi->id);
        }

        return $mutasi;
    }

    /**
     * Batalkan top-up yang dananya dari akun penampung (Kas Masuk Belum Teridentifikasi): saldo ditarik kembali dan jurnalnya
     * dibalik. Ditolak bila uangnya sudah dipakai. Riwayat dompet menampilkan keduanya, tak ada baris yang hilang.
     */
    public function batalkanTopUpPenampung(int $id, string $alasan, int $idPengguna): MutasiDompet
    {
        $this->assertTimKeuangan($idPengguna);

        return DB::transaction(function () use ($id, $alasan, $idPengguna) {
            $m = MutasiDompet::whereKey($id)->lockForUpdate()->first();
            if (! $m || $m->jenis !== 'topup' || $m->status !== 'terverifikasi') {
                throw new AppException(422, 'Top-up-nya tidak ditemukan atau belum terverifikasi.');
            }
            $saldo = $this->kurangiSaldo($m->pemilik, $m->id_dompet, Money::of($m->nominal));
            $balik = \App\Services\Ledger\ReversalService::reverseJournalEntry($m->journal_entry_id, [
                'keteranganPrefix' => "Batal mutasi ({$alasan}) — ", 'id_pengguna' => $idPengguna,
            ]);

            return MutasiDompet::create(['nomor' => $this->nomorMutasi(now()->toDateString()), 'pemilik' => $m->pemilik, 'id_dompet' => $m->id_dompet,
                'jenis' => 'tarik', 'nominal' => $m->nominal, 'saldo_setelah' => $saldo, 'tanggal' => now()->toDateString(),
                'keterangan' => "Pembatalan top-up {$m->nomor}: {$alasan}", 'status' => 'terverifikasi', 'dicatat_oleh' => $idPengguna,
                'diverifikasi_oleh' => $idPengguna, 'diverifikasi_pada' => Carbon::now(), 'journal_entry_id' => $balik->id]);
        });
    }

    /**
     * TOP-UP lewat payment gateway (DOKU) — LANGSUNG terverifikasi & berjurnal:
     * lunasnya sudah dipastikan ke API DOKU, jadi tak ada yang perlu diperiksa staf.
     * Dipanggil dari dalam transaksi PembayaranOnline. Jurnal: lihat JurnalGateway.
     *
     * @param  array{id_wali:int, nominal:string, biaya:string, tanggal:string, kode_rekening:string,
     *               akun_biaya:string, pencatat:array{id:int,peran:string}, keterangan:string}  $d
     */
    public function topUpGateway(array $d): MutasiDompet
    {
        $dompet = $this->ambilDompetWali($d['id_wali']);
        \App\Services\PembayaranOnline\AkunTransit::pastikan($d['kode_rekening']);
        $nominal = Money::of($d['nominal']);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, __('Nominal top-up harus lebih dari nol.'));
        }

        return DB::transaction(function () use ($d, $dompet, $nominal) {
            $saldo = $this->tambahSaldo('wali', $dompet->id, $nominal);
            $mutasi = MutasiDompet::create([
                'nomor' => $this->nomorMutasi($d['tanggal']), 'pemilik' => 'wali', 'id_dompet' => $dompet->id,
                'jenis' => 'topup', 'nominal' => $nominal, 'saldo_setelah' => $saldo, 'tanggal' => $d['tanggal'],
                'keterangan' => $d['keterangan'], 'status' => 'terverifikasi', 'sumber' => $d['penyedia'] ?? 'doku',
                'kode_rekening' => $d['kode_rekening'], 'diverifikasi_pada' => Carbon::now(),
            ] + \App\Services\PortalWali\Pencatat::kolom(null, $d['pencatat']));

            [$entry] = PostingService::postJournals(\App\Services\PembayaranOnline\JurnalGateway::susun([
                'referensi' => $mutasi->nomor, 'tanggal' => $d['tanggal'], 'keterangan' => $d['keterangan'],
                'sumber_modul' => self::SUMBER, 'id_sumber' => (string) $mutasi->id,
            ], $d['kode_rekening'], DompetPolicy::COA_TITIPAN['wali'], $nominal, Money::of($d['biaya']), $d['akun_biaya'],
                null, $d['potongan'] ?? null, $d['akun_selisih'] ?? null));
            $mutasi->update(['journal_entry_id' => $entry->id]);

            return $mutasi;
        });
    }

    /** TOP-UP Dompet Santri lewat setor tunai (opsional, ada saklar kebijakan). */
    public function topUpSantri(array $data, int $idPengguna): MutasiDompet
    {
        $this->assertTopUpTunaiDiizinkan();
        $dompet = $this->ambilDompetSantri($data['id_santri']);
        $this->assertRekening($data['kode_rekening']);
        $nominal = Money::of($data['nominal']);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, __('Nominal top-up harus lebih dari nol.'));
        }

        $mutasi = MutasiDompet::create([
            'nomor' => $this->nomorMutasi($data['tanggal']), 'pemilik' => 'santri', 'id_dompet' => $dompet->id,
            'jenis' => 'topup', 'nominal' => $nominal, 'saldo_setelah' => $dompet->saldo, 'tanggal' => $data['tanggal'],
            'keterangan' => $data['keterangan'] ?? 'Setor tunai Dompet Santri', 'status' => 'menunggu_verifikasi',
            'kode_rekening' => $data['kode_rekening'], 'bukti_path' => $data['bukti_path'] ?? null, 'dicatat_oleh' => $idPengguna,
        ]);

        $this->notifKeuangan("{$mutasi->nomor} — {$nominal}. Pastikan dananya sudah masuk sebelum menyetujui.", (string) $mutasi->id);

        return $mutasi;
    }

    /**
     * TOP-UP langkah 2 — verifikasi: saldo bertambah + jurnal (D Kas / K Titipan).
     *
     * @param  string|null  $akunDebet  uangnya sudah tercatat di akun ini (Kas Masuk Belum Teridentifikasi), jadi bank tak didebet lagi
     */
    public function verifikasiTopUp(int $id, int $idPengguna, ?string $akunDebet = null): MutasiDompet
    {
        $this->assertTimKeuangan($idPengguna);
        $mutasi = MutasiDompet::find($id);
        if (! $mutasi) {
            throw new AppException(404, 'Mutasi tidak ditemukan.');
        }
        if ($mutasi->jenis !== 'topup') {
            throw new AppException(422, 'Hanya top-up yang perlu diverifikasi.');
        }
        if ($mutasi->status !== 'menunggu_verifikasi') {
            throw new AppException(422, "Top-up ini sudah berstatus \"{$mutasi->status}\".");
        }
        if (! $mutasi->kode_rekening) {
            throw new AppException(422, 'Top-up ini tidak menyebut kas/rekening penerima.');
        }
        $nominal = Money::of($mutasi->nominal);

        $mutasi = DB::transaction(function () use ($mutasi, $nominal, $idPengguna, $akunDebet) {
            // Periksa ulang di bawah kunci: dua klik "Verifikasi" serentak dulu menambah saldo dua kali.
            $mutasi = MutasiDompet::whereKey($mutasi->id)->lockForUpdate()->first();
            if ($mutasi->status !== 'menunggu_verifikasi') {
                throw new AppException(422, "Top-up ini sudah berstatus \"{$mutasi->status}\".");
            }
            $saldo = $this->tambahSaldo($mutasi->pemilik, $mutasi->id_dompet, $nominal);
            $entry = PostingService::postJournal([
                'referensi' => $mutasi->nomor, 'tanggal' => $mutasi->tanggal, 'sumber_modul' => self::SUMBER,
                'id_sumber' => (string) $mutasi->id, 'id_pengguna' => $idPengguna,
                'keterangan' => $mutasi->keterangan ?? 'Top-up '.DompetPolicy::labelDompet($mutasi->pemilik),
                'lines' => [
                    ['kode_coa' => $akunDebet ?? $mutasi->kode_rekening, 'debet' => $nominal, 'kredit' => '0'],
                    ['kode_coa' => DompetPolicy::COA_TITIPAN[$mutasi->pemilik], 'debet' => '0', 'kredit' => $nominal],
                ],
            ]);
            $mutasi->update([
                'status' => 'terverifikasi', 'saldo_setelah' => $saldo, 'diverifikasi_oleh' => $idPengguna,
                'diverifikasi_pada' => Carbon::now(), 'journal_entry_id' => $entry->id,
            ]);

            return $mutasi;
        });

        // Saldo baru saja bertambah — inilah saat tagihan yang tadi tak
        // terjangkau bisa terpotong. Terutama SPP, yang sengaja dibiarkan
        // menggantung utuh selama saldonya kurang (tak boleh dicicil dari
        // dompet); tanpa panggilan ini, pelunasannya menunggu jadwal harian
        // berikutnya padahal uangnya sudah ada.
        //
        // DI LUAR transaksi & tak boleh menjatuhkan verifikasinya: top-upnya
        // sendiri sudah sah dan sudah berjurnal. Bila pemotongannya gagal,
        // sebabnya dilaporkan ke layar dan jadwal harian akan mencobanya lagi.
        $this->autoDebetTerakhir = ['tagihan' => 0, 'total' => '0', 'galat' => null];
        if ($mutasi->pemilik === 'wali') {
            try {
                $dompet = DompetWali::find($mutasi->id_dompet);
                if ($dompet) {
                    $this->autoDebetTerakhir = (new AutoDebetService)
                        ->jalankan($idPengguna, $mutasi->tanggal, [$dompet->id_wali]) + $this->autoDebetTerakhir;
                    $this->autoDebetTerakhir['galat'] = $this->autoDebetTerakhir['gagal'][0]['sebab'] ?? null;
                }
            } catch (AppException $e) {
                $this->autoDebetTerakhir['galat'] = $e->getMessage();
            }
        }

        return $mutasi;
    }

    public function tolakTopUp(int $id, string $alasan, int $idPengguna): MutasiDompet
    {
        $this->assertTimKeuangan($idPengguna);
        $mutasi = MutasiDompet::find($id);
        if (! $mutasi) {
            throw new AppException(404, 'Mutasi tidak ditemukan.');
        }
        if ($mutasi->status !== 'menunggu_verifikasi') {
            throw new AppException(422, "Top-up ini sudah berstatus \"{$mutasi->status}\".");
        }
        $mutasi = DB::transaction(function () use ($id, $alasan, $idPengguna) {
            $mutasi = MutasiDompet::whereKey($id)->lockForUpdate()->first();
            if ($mutasi->status !== 'menunggu_verifikasi') {
                throw new AppException(422, "Top-up ini sudah berstatus \"{$mutasi->status}\".");
            }
            $mutasi->update(['status' => 'ditolak', 'alasan_tolak' => $alasan, 'diverifikasi_oleh' => $idPengguna, 'diverifikasi_pada' => Carbon::now()]);

            return $mutasi;
        });
        // Ke PENCATATNYA — staf atau wali yang mengirim dari portal.
        \App\Services\PortalWali\KabarWali::kePencatat($mutasi, [
            'judul' => \App\Support\Teks::k('Top-up dompet ditolak keuangan'),
            'pesan' => \App\Support\Teks::k(':nomor ditolak: :alasan', ['nomor' => $mutasi->nomor, 'alasan' => $alasan]), 'jenis' => 'topup_dompet_ditolak',
            'ref_jenis' => 'MutasiDompet', 'ref_id' => (string) $id,
        ]);

        return $mutasi;
    }

    /**
     * PEMINDAHAN antar-dompet (distribusi jajan / isi tabungan / tarik balik ke wali). Tanpa verifikasi.
     *
     * @param  array{id:int, peran:string}|null  $wali  pengirim dari Portal Wali (null = dicatat staf)
     * @param  bool  $disetujui  pengajuan yang sudah disetujui keuangan (membuka Tabungan → Wali)
     */
    public function pindah(array $data, ?int $idPengguna, ?array $wali = null, bool $disetujui = false): array
    {
        DompetPolicy::assertArahSah($data['dari'], $data['ke'], $disetujui);
        $pencatat = \App\Services\PortalWali\Pencatat::kolom($wali ? null : $idPengguna, $wali);
        $nominal = Money::of($data['nominal']);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, __('Nominal pemindahan harus lebih dari nol.'));
        }
        $asal = $this->ambilDompet($data['dari'], $data['id_santri'] ?? null, $data['id_wali'] ?? null);
        $tujuan = $this->ambilDompet($data['ke'], $data['id_santri'] ?? null, $data['id_wali'] ?? null);
        if (Money::lt($asal->saldo, $nominal)) {
            throw new AppException(422, __('Saldo :dompet tidak cukup (tersedia :saldo).', [
                'dompet' => __(DompetPolicy::labelDompet($data['dari'])), 'saldo' => $asal->saldo,
            ]));
        }
        if ($data['dari'] === 'santri') {
            PenarikanTunaiService::pastikanTersedia($asal->id_santri, $asal->saldo, $nominal);
        }

        return DB::transaction(function () use ($data, $nominal, $asal, $tujuan, $pencatat) {
            if ($data['dari'] === 'santri') {
                // Cadangan tarik tunai diperiksa ulang atas saldo yang dikunci, bukan bacaan sebelum transaksi.
                $segar = DompetSantri::whereKey($asal->id)->lockForUpdate()->first();
                PenarikanTunaiService::pastikanTersedia($segar->id_santri, $segar->saldo, $nominal);
            }
            $saldoAsal = $this->kurangiSaldo($data['dari'], $asal->id, $nominal);
            $saldoTujuan = $this->tambahSaldo($data['ke'], $tujuan->id, $nominal);
            $nomorKeluar = $this->nomorMutasi($data['tanggal']);

            $entry = PostingService::postJournal([
                'referensi' => $nomorKeluar, 'tanggal' => $data['tanggal'], 'sumber_modul' => self::SUMBER, 'id_pengguna' => $pencatat['dicatat_oleh'],
                'keterangan' => $data['keterangan'] ?? DompetPolicy::labelDompet($data['dari']).' → '.DompetPolicy::labelDompet($data['ke']),
                'lines' => [
                    ['kode_coa' => DompetPolicy::COA_TITIPAN[$data['dari']], 'debet' => $nominal, 'kredit' => '0'],
                    ['kode_coa' => DompetPolicy::COA_TITIPAN[$data['ke']], 'debet' => '0', 'kredit' => $nominal],
                ],
            ]);

            $keluar = MutasiDompet::create([
                'nomor' => $nomorKeluar, 'pemilik' => $data['dari'], 'id_dompet' => $asal->id,
                'jenis' => $data['ke'] === 'tabungan' ? 'tabung_keluar' : 'distribusi_keluar',
                'nominal' => Money::sub('0', $nominal), 'saldo_setelah' => $saldoAsal, 'tanggal' => $data['tanggal'],
                'keterangan' => $data['keterangan'] ?? null, 'journal_entry_id' => $entry->id,
            ] + $pencatat);
            $masuk = MutasiDompet::create([
                'nomor' => $this->nomorMutasi($data['tanggal']), 'pemilik' => $data['ke'], 'id_dompet' => $tujuan->id,
                'jenis' => $data['ke'] === 'tabungan' ? 'tabung_masuk' : 'distribusi_masuk',
                'nominal' => $nominal, 'saldo_setelah' => $saldoTujuan, 'tanggal' => $data['tanggal'],
                'keterangan' => $data['keterangan'] ?? null, 'id_pasangan' => $keluar->id, 'journal_entry_id' => $entry->id,
            ] + $pencatat);
            $keluar->update(['id_pasangan' => $masuk->id]);

            return ['keluar' => $keluar, 'masuk' => $masuk];
        });
    }

    /**
     * PINDAH UANG SAKU ANTAR ANAK sekeluarga (keputusan user 13 Okt 2026): Dompet Santri A →
     * Dompet Santri B. TANPA JURNAL — keduanya di akun buku besar yang sama (Titipan Dompet
     * Santri), jadi yang bergerak hanya buku pembantunya; total & rekonsiliasinya tak berubah.
     * Tetap tercatat sepasang mutasi yang saling menaut. `kunci_tarik` tak menghalangi
     * (sama seperti arah santri → wali): kunci itu untuk tarik tunai.
     *
     * @param  array{id_santri_asal:int, id_santri_tujuan:int, nominal:string, tanggal:string, keterangan:string}  $data
     * @param  array{id:int,peran:string}|null  $wali
     * @return array{keluar:MutasiDompet, masuk:MutasiDompet}
     */
    public function pindahAntarSantri(array $data, ?int $idPengguna, ?array $wali = null): array
    {
        if ($data['id_santri_asal'] === $data['id_santri_tujuan']) {
            throw new AppException(422, __('Pilih anak tujuan yang berbeda.'));
        }
        $pencatat = \App\Services\PortalWali\Pencatat::kolom($wali ? null : $idPengguna, $wali);
        $nominal = Money::of($data['nominal']);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, __('Nominal pemindahan harus lebih dari nol.'));
        }
        $asal = $this->ambilDompetSantri($data['id_santri_asal']);
        $tujuan = $this->ambilDompetSantri($data['id_santri_tujuan']);
        if (Santri::whereKey($data['id_santri_asal'])->value('id_wali') !== Santri::whereKey($data['id_santri_tujuan'])->value('id_wali')) {
            throw new AppException(422, __('Uang saku hanya bisa dipindah antar anak dari keluarga yang sama.'));
        }

        return DB::transaction(function () use ($data, $nominal, $asal, $tujuan, $pencatat) {
            // Kunci keduanya berurutan id: dua pemindahan berlawanan arah tak saling menunggu.
            DompetSantri::whereIn('id', [$asal->id, $tujuan->id])->orderBy('id')->lockForUpdate()->get();
            $asal->refresh();
            if (Money::lt($asal->saldo, $nominal)) {
                throw new AppException(422, __('Saldo uang saku tidak cukup (tersedia :saldo).', ['saldo' => $asal->saldo]));
            }
            PenarikanTunaiService::pastikanTersedia($asal->id_santri, $asal->saldo, $nominal);
            $saldoAsal = $this->kurangiSaldo('santri', $asal->id, $nominal);
            $saldoTujuan = $this->tambahSaldo('santri', $tujuan->id, $nominal);

            $keluar = MutasiDompet::create([
                'nomor' => $this->nomorMutasi($data['tanggal']), 'pemilik' => 'santri', 'id_dompet' => $asal->id,
                'jenis' => 'distribusi_keluar', 'nominal' => Money::sub('0', $nominal), 'saldo_setelah' => $saldoAsal,
                'tanggal' => $data['tanggal'], 'keterangan' => $data['keterangan'],
            ] + $pencatat);
            $masuk = MutasiDompet::create([
                'nomor' => $this->nomorMutasi($data['tanggal']), 'pemilik' => 'santri', 'id_dompet' => $tujuan->id,
                'jenis' => 'distribusi_masuk', 'nominal' => $nominal, 'saldo_setelah' => $saldoTujuan,
                'tanggal' => $data['tanggal'], 'keterangan' => $data['keterangan'], 'id_pasangan' => $keluar->id,
            ] + $pencatat);
            $keluar->update(['id_pasangan' => $masuk->id]);

            return ['keluar' => $keluar, 'masuk' => $masuk];
        });
    }

    /** SALDO AWAL pindahan sistem lama: saldo bertambah TANPA jurnal, diakui lewat jurnal pembuka (SaldoAwalTurunan). */
    public function saldoAwalSantri(int $idSantri, string|int|float $nominal, string $tanggal, string $keterangan, int $idPengguna): MutasiDompet
    {
        $nominal = Money::of($nominal);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, 'Saldo awal harus lebih dari nol.');
        }

        return DB::transaction(function () use ($idSantri, $nominal, $tanggal, $keterangan, $idPengguna) {
            $dompet = $this->ambilDompetSantri($idSantri);
            if (MutasiDompet::where('pemilik', 'santri')->where('id_dompet', $dompet->id)->where('jenis', 'saldo_awal')->exists()) {
                throw new AppException(409, 'Santri ini sudah punya saldo awal dompet.');
            }

            return MutasiDompet::create([
                'nomor' => $this->nomorMutasi($tanggal), 'pemilik' => 'santri', 'id_dompet' => $dompet->id,
                'jenis' => 'saldo_awal', 'saldo_awal' => true, 'nominal' => $nominal,
                'saldo_setelah' => $this->tambahSaldo('santri', $dompet->id, $nominal), 'tanggal' => $tanggal,
                'keterangan' => $keterangan, 'status' => 'terverifikasi', 'dicatat_oleh' => $idPengguna,
            ]);
        });
    }

    /**
     * Padanan saldoAwalSantri() untuk Dompet Wali. `$tambahkan` = dompet ini sudah punya saldo awal dari ERP (top-up
     * sebelum pembukuan dimulai) dan saldo pindahannya DITAMBAHKAN ke baris itu — satu dompet tetap satu saldo awal.
     * Hanya sah bila belum ada mutasi lain sesudahnya: saldo berjalan baris-baris berikutnya akan jadi salah.
     */
    public function saldoAwalWali(int $idWali, string|int|float $nominal, string $tanggal, string $keterangan, int $idPengguna, bool $tambahkan = false): MutasiDompet
    {
        $nominal = Money::of($nominal);
        if (Money::lte($nominal, '0')) {
            throw new AppException(422, 'Saldo awal harus lebih dari nol.');
        }

        return DB::transaction(function () use ($idWali, $nominal, $tanggal, $keterangan, $idPengguna, $tambahkan) {
            $dompet = $this->ambilDompetWali($idWali);
            $lama = MutasiDompet::where('pemilik', 'wali')->where('id_dompet', $dompet->id)->where('jenis', 'saldo_awal')->lockForUpdate()->first();
            if ($lama && ! $tambahkan) {
                throw new AppException(409, 'Keluarga ini sudah punya saldo awal dompet.');
            }
            if ($lama) {
                if (MutasiDompet::where('pemilik', 'wali')->where('id_dompet', $dompet->id)->where('id', '!=', $lama->id)->exists()) {
                    throw new AppException(409, 'Dompet keluarga ini sudah punya mutasi lain, saldo awalnya tak bisa ditambah.');
                }
                $lama->update([
                    'nominal' => Money::add($lama->nominal, $nominal), 'saldo_setelah' => $this->tambahSaldo('wali', $dompet->id, $nominal),
                    'keterangan' => $keterangan.' '.number_format((float) $nominal, 0, ',', '.').' + saldo di ERP '.number_format((float) $lama->nominal, 0, ',', '.'),
                ]);

                return $lama;
            }

            return MutasiDompet::create([
                'nomor' => $this->nomorMutasi($tanggal), 'pemilik' => 'wali', 'id_dompet' => $dompet->id,
                'jenis' => 'saldo_awal', 'saldo_awal' => true, 'nominal' => $nominal,
                'saldo_setelah' => $this->tambahSaldo('wali', $dompet->id, $nominal), 'tanggal' => $tanggal,
                'keterangan' => $keterangan, 'status' => 'terverifikasi', 'dicatat_oleh' => $idPengguna,
            ]);
        });
    }

    public function setKunciTarik(int $idSantri, bool $kunci): DompetSantri
    {
        $dompet = $this->ambilDompetSantri($idSantri);
        $dompet->update(['kunci_tarik' => $kunci]);

        return $dompet;
    }

    // ---- pembantu ----

    private function ambilDompetWali(int $idWali): DompetWali
    {
        if (! Wali::find($idWali)) {
            throw new AppException(404, __('Wali tidak ditemukan.'));
        }

        return DompetWali::firstOrCreate(['id_wali' => $idWali], ['saldo' => '0']);
    }

    private function ambilDompetSantri(int $idSantri): DompetSantri
    {
        $santri = Santri::find($idSantri);
        if (! $santri) {
            throw new AppException(404, __('Santri tidak ditemukan.'));
        }
        if ($santri->status !== 'aktif') {
            throw new AppException(422, __('Dompet hanya untuk santri aktif. Selesaikan daftar ulang terlebih dahulu.'));
        }

        return DompetSantri::firstOrCreate(['id_santri' => $idSantri], ['saldo' => '0']);
    }

    private function ambilTabungan(int $idSantri): TabunganSantri
    {
        $this->ambilDompetSantri($idSantri); // pagar status sama

        return TabunganSantri::firstOrCreate(['id_santri' => $idSantri], ['saldo' => '0']);
    }

    private function ambilDompet(string $pemilik, ?int $idSantri, ?int $idWali)
    {
        if ($pemilik === 'wali') {
            if (! $idWali) {
                throw new AppException(400, 'Wali wajib dipilih.');
            }

            return $this->ambilDompetWali($idWali);
        }
        if (! $idSantri) {
            throw new AppException(400, 'Santri wajib dipilih.');
        }

        return $pemilik === 'santri' ? $this->ambilDompetSantri($idSantri) : $this->ambilTabungan($idSantri);
    }

    /**
     * PENARIKAN / PENGEMBALIAN saldo dompet — kebalikan top-up.
     *
     *   D  Titipan (liabilitas)     K  Kas/Rekening
     *
     * Sebelum ini modul dompet hanya bisa DIISI: ada `topUp`, `pindah`, dan
     * `setKunciTarik` — tetapi tak ada satu pun jalan keluar. Akibatnya saldo
     * santri yang sudah lulus atau keluar menggantung di neraca selamanya
     * sebagai liabilitas yang tak pernah bisa diselesaikan. Bahkan kolom
     * `kunci_tarik` dan nilai enum `tarik` sudah disiapkan sejak awal —
     * pintunya ada, kodenya yang tak pernah ditulis.
     *
     * Berjurnal seketika (tanpa antre verifikasi): uangnya keluar saat itu juga
     * dan bukti tanda tangan penerimanya dicetak dari sini, berbeda dari top-up
     * yang baru berjurnal setelah keuangan melihat bukti transfernya.
     *
     * @param  array{pemilik:string,id_dompet:int,nominal:string|int|float,tanggal:string,kode_rekening:string,keterangan?:?string,penerima?:?string}  $data
     */
    public function tarik(array $data, int $idPengguna): MutasiDompet
    {
        $this->assertTimKeuangan($idPengguna);

        $pemilik = $data['pemilik'];
        if (! isset(DompetPolicy::COA_TITIPAN[$pemilik])) {
            throw new AppException(422, 'Jenis dompet tidak dikenal.');
        }

        $nominal = Money::of($data['nominal'] ?? 0);
        if (! Money::gtZero($nominal)) {
            throw new AppException(422, 'Nominal penarikan harus lebih besar dari nol.');
        }

        $rekening = BankAccount::find($data['kode_rekening'] ?? '');
        if (! $rekening) {
            throw new AppException(422, 'Pilih kas/rekening sumber penarikan.');
        }

        $model = match ($pemilik) {
            'wali' => DompetWali::find($data['id_dompet']),
            'santri' => DompetSantri::find($data['id_dompet']),
            default => TabunganSantri::find($data['id_dompet']),
        };
        if (! $model) {
            throw new AppException(404, DompetPolicy::labelDompet($pemilik).' tidak ditemukan.');
        }

        // Kunci tarik dihormati — kolomnya sudah ada sejak awal justru untuk ini.
        if ($pemilik === 'santri' && $model->kunci_tarik) {
            throw new AppException(422,
                'Dompet santri ini sedang dikunci dari penarikan. Buka kuncinya dulu lewat menu Dompet & Tabungan.');
        }

        if (Money::gt($nominal, $model->saldo)) {
            throw new AppException(422,
                'Saldo '.DompetPolicy::labelDompet($pemilik).' tidak cukup: diminta '
                .Money::of($nominal).', tersedia '.Money::of($model->saldo).'.');
        }
        if ($pemilik === 'santri') {
            PenarikanTunaiService::pastikanTersedia($model->id_santri, $model->saldo, $nominal, 'Saldo Dompet Santri tidak cukup');
        }

        return DB::transaction(function () use ($data, $pemilik, $nominal, $rekening, $model, $idPengguna) {
            if ($pemilik === 'santri') {
                $segar = DompetSantri::whereKey($model->getKey())->lockForUpdate()->first();
                PenarikanTunaiService::pastikanTersedia($segar->id_santri, $segar->saldo, $nominal, 'Saldo Dompet Santri tidak cukup');
            }
            $nomor = $this->nomorMutasi($data['tanggal']);
            $saldo = $this->kurangiSaldo($pemilik, $model->getKey(), $nominal);
            $penerima = trim((string) ($data['penerima'] ?? ''));
            $ket = ($data['keterangan'] ?? '') ?: 'Penarikan '.DompetPolicy::labelDompet($pemilik)
                .($penerima !== '' ? " — diterima {$penerima}" : '');

            $entry = PostingService::postJournal([
                'referensi' => $nomor, 'tanggal' => $data['tanggal'], 'sumber_modul' => self::SUMBER,
                'id_sumber' => $nomor, 'id_pengguna' => $idPengguna, 'keterangan' => $ket,
                'lines' => [
                    ['kode_coa' => DompetPolicy::COA_TITIPAN[$pemilik], 'debet' => $nominal, 'kredit' => '0'],
                    ['kode_coa' => $rekening->kode_coa, 'debet' => '0', 'kredit' => $nominal],
                ],
            ]);

            $mutasi = MutasiDompet::create([
                'nomor' => $nomor,
                'pemilik' => $pemilik,
                'id_dompet' => $model->getKey(),
                'jenis' => 'tarik',
                'nominal' => $nominal,
                'saldo_setelah' => $saldo,
                'tanggal' => $data['tanggal'],
                'keterangan' => $ket,
                // Penarikan tak mengantre verifikasi: uangnya sudah keluar.
                'status' => 'terverifikasi',
                'kode_rekening' => $rekening->kode_coa,
                'dicatat_oleh' => $idPengguna,
                'diverifikasi_oleh' => $idPengguna,
                'diverifikasi_pada' => Carbon::now(),
                'journal_entry_id' => $entry->id,
            ]);

            Jejak::catat('tarik_dompet', [
                'modul' => 'dompet',
                'ref_jenis' => 'MutasiDompet',
                'ref_id' => $mutasi->id,
                'detail' => [
                    'pemilik' => $pemilik, 'nominal' => $nominal,
                    'penerima' => $data['penerima'] ?? null, 'saldo_setelah' => $saldo,
                ],
                'id_pengguna' => $idPengguna,
            ]);

            return $mutasi;
        });
    }

    private function tambahSaldo(string $pemilik, int $id, string $nominal): string
    {
        return $this->ubahSaldo($pemilik, $id, $nominal, true);
    }

    private function kurangiSaldo(string $pemilik, int $id, string $nominal): string
    {
        return $this->ubahSaldo($pemilik, $id, $nominal, false);
    }

    private function ubahSaldo(string $pemilik, int $id, string $nominal, bool $tambah): string
    {
        $model = match ($pemilik) {
            'wali' => DompetWali::find($id),
            'santri' => DompetSantri::find($id),
            default => TabunganSantri::find($id),
        };

        // Atomik di database: dua mutasi serentak tak saling menimpa (audit 22 Okt 2026).
        return $tambah
            ? \App\Support\SaldoAtomik::tambah($model, $nominal)
            : \App\Support\SaldoAtomik::kurangi($model, $nominal, 'Saldo '.DompetPolicy::labelDompet($pemilik));
    }

    private function nomorMutasi(string $tanggal): string
    {
        return MutasiDompet::nomorBaru($tanggal);
    }

    private function assertTopUpTunaiDiizinkan(): void
    {
        $setelan = CompanySettings::query()->value('topup_tunai_dompet_santri');
        if ($setelan !== null && ! $setelan) {
            throw new AppException(422, 'Setor tunai langsung ke Dompet Santri sedang dinonaktifkan. Isi lewat Dompet Wali lalu distribusikan, atau nyalakan kembali di Dompet & Tabungan › Pengaturan.');
        }
    }

    private function assertRekening(string $kodeRekening): void
    {
        $rek = BankAccount::find($kodeRekening);
        if (! $rek) {
            throw new AppException(400, 'Kas/rekening penerima tidak ditemukan.');
        }
        if ($rek->status !== 'aktif') {
            throw new AppException(422, "Rekening \"{$rek->nama_rekening}\" berstatus nonaktif.");
        }
    }

    private function assertTimKeuangan(int $idPengguna): void
    {
        $user = User::find($idPengguna);
        if (! $user || (! $user->tim_keuangan && ! $user->is_admin)) {
            throw new AppException(403, 'Hanya tim keuangan yang boleh memverifikasi top-up dompet.');
        }
    }

    private function notifKeuangan(string $pesan, string $refId): void
    {
        $keuangan = User::where('tim_keuangan', true)->where('status', 'aktif')->get(['id_pengguna']);
        (new NotificationService)->kirim($keuangan->map(fn ($u) => [
            'id_pengguna' => $u->id_pengguna, 'judul' => 'Top-up dompet menunggu verifikasi',
            'pesan' => $pesan, 'jenis' => 'topup_dompet_menunggu', 'ref_jenis' => 'MutasiDompet', 'ref_id' => $refId,
        ])->all());
    }
}
