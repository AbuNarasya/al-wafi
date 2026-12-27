<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\Hrd\JenisPiutang;
use App\Models\Karyawan;
use App\Models\PembayaranPinjamanKaryawan;
use App\Models\PinjamanKaryawan;
use App\Services\Ledger\DocNumber;
use App\Services\Ledger\PostingService;
use App\Services\Ledger\ReversalService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * PINJAMAN KARYAWAN — piutang kepada pegawai, dicicil lewat dua jalur.
 *
 * JURNALNYA:
 *   Pencairan       D Piutang Karyawan   / K Kas-Rekening
 *   Cicilan tunai   D Kas-Rekening       / K Piutang Karyawan
 *   Potong gaji     D Beban Gaji         / K Piutang Karyawan     (TANPA kas)
 *
 * Kenapa potong gaji begitu: gaji bruto 10jt dengan potongan 1jt seharusnya
 * menghasilkan D Beban Gaji 10jt / K Kas 9jt / K Piutang 1jt. Gajinya sendiri
 * dibayar NETTO 9jt lewat Kas Keluar (D Beban Gaji 9jt / K Kas 9jt); jurnal
 * potongan di sini melengkapi sisanya. Digabung, hasilnya persis benar.
 *
 * Modul ini menerbitkan jurnalnya SENDIRI dan tidak lewat Kas Masuk/Kas Keluar
 * — pola yang sama dengan PembayaranSantriService. Karena itu register Kas
 * Masuk memang tidak memuat cicilan karyawan, sama seperti ia tak memuat
 * pembayaran santri.
 *
 * Cara bayar dipilih per pinjaman (keputusan user 27 Des 2026):
 *   potong_gaji  cukup "berapa kali" dan "mulai gaji bulan apa"; tiap paket gaji memotong satu bagian
 *                (Hrd\PotonganTerhubung) dan jurnalnya menyatu dengan jurnal gaji. Tanpa jadwal.
 *   tunai        boleh berjadwal termin. Termin = KESEPAKATAN: tidak berjurnal, tidak berstatus per baris;
 *                Σ termin wajib = pokok. Tak pernah ikut slip gaji.
 * Yang mengurangi hutang hanyalah pembayaran.
 *
 * PIUTANG KARYAWAN LAIN (`id_jenis_piutang` terisi) memakai tabel & aturan yang sama; bedanya hanya jurnal awalnya:
 * D akun piutang jenis itu / K akun lawan jenis itu, bukan kas.
 */
class PinjamanKaryawanService
{
    public const SUMBER = 'PinjamanKaryawan';

    public const CARA = ['tunai' => 'Tunai / transfer', 'potong_gaji' => 'Potong gaji'];

    /** Paling lama dipotong 10 tahun. */
    public const MAKS_KALI = 120;

    /**
     * Buat pinjaman. `posting_pencairan` sengaja OPT-IN (pola BankLoanService):
     * saat memindahkan saldo lama, uangnya cair bertahun lalu dan tak boleh
     * dicatat keluar hari ini.
     *
     * @param  array{kode_karyawan:string,tanggal:string,pokok:string,kode_coa_piutang:string,kode_rekening?:?string,keterangan?:?string,posting_pencairan?:bool,cara_bayar?:string,kali_potong?:int,mulai_potong?:string,id_jenis_piutang?:?int,termin?:array<int,array{nominal:string,jatuh_tempo:string,keterangan?:?string}>}  $input
     */
    public function create(array $input, ?int $idPengguna): PinjamanKaryawan
    {
        $karyawan = Karyawan::find($input['kode_karyawan']);
        if (! $karyawan) {
            throw new AppException(400, 'Karyawan tidak ditemukan.');
        }
        if ($karyawan->status !== 'aktif') {
            throw new AppException(422, "Karyawan \"{$karyawan->nama}\" berstatus nonaktif.");
        }

        $piutang = CoaDetail::find($input['kode_coa_piutang']);
        if (! $piutang) {
            throw new AppException(400, 'Akun Piutang Karyawan tidak ditemukan.');
        }

        $pokok = Money::of($input['pokok']);
        if (! Money::gtZero($pokok)) {
            throw new AppException(422, 'Pokok pinjaman harus lebih dari nol.');
        }

        $jenis = empty($input['id_jenis_piutang']) ? null : JenisPiutang::with(['piutang', 'lawan'])->where('aktif', true)->find($input['id_jenis_piutang']);
        if (! empty($input['id_jenis_piutang']) && ! $jenis) {
            throw new AppException(422, 'Jenis piutang tidak ditemukan atau sudah dinonaktifkan.');
        }
        $jurnal = ! empty($input['posting_pencairan']);
        if ($jenis && $jurnal && str_starts_with($jenis->kode_coa_lawan, '5') && ! $karyawan->kode_bagian) {
            throw new AppException(422, "Bagian {$karyawan->nama} belum diisi di data karyawan, padahal akun lawannya akun beban.");
        }

        $rek = null;
        if ($jurnal && ! $jenis) {
            $rek = BankAccount::with('coa')->find($input['kode_rekening'] ?? '');
            if (! $rek) {
                throw new AppException(400, 'Kas/Rekening pencairan tidak ditemukan.');
            }
        }

        $cara = $this->kolomCara($input, $pokok);
        $termin = $cara['cara_bayar'] === 'tunai' ? ($input['termin'] ?? []) : [];
        if ($termin !== []) {
            $this->periksaJumlahTermin($termin, $pokok);
        }

        return DB::transaction(function () use ($input, $idPengguna, $karyawan, $piutang, $pokok, $rek, $termin, $jenis, $jurnal, $cara) {
            $base = DocNumber::docBase($jenis ? 'PTK' : 'PKJ', $input['tanggal']);
            $last = PinjamanKaryawan::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor');

            $pinjaman = PinjamanKaryawan::create([
                'nomor' => DocNumber::nextDocNumber($base, $last),
                'kode_karyawan' => $karyawan->kode,
                'tanggal' => $input['tanggal'],
                'pokok' => $pokok,
                'terbayar' => '0',
                'kode_coa_piutang' => $piutang->kode_coa,
                'kode_rekening' => $input['kode_rekening'] ?? null,
                'status' => 'aktif',
                'keterangan' => $input['keterangan'] ?? null,
                // Tanpa pencairan berjurnal = uangnya diserahkan sebelum pindah
                // sistem; piutangnya belum pernah masuk buku besar dari sini.
                'saldo_awal' => ! $jurnal,
                'id_jenis_piutang' => $jenis?->id,
                'id_pengguna' => $idPengguna,
            ] + $cara);

            foreach ($this->barisTermin($termin) as $t) {
                $pinjaman->termin()->create($t);
            }

            if ($jurnal) {
                $ket = ($jenis ? "Piutang {$jenis->nama}" : 'Pencairan pinjaman')." karyawan {$karyawan->nama} ({$pinjaman->nomor})";
                $kredit = $jenis ? ['kode_coa' => $jenis->kode_coa_lawan, 'nama_coa' => $jenis->lawan->nama_coa,
                    'kode_bagian' => str_starts_with($jenis->kode_coa_lawan, '5') ? $karyawan->kode_bagian : null, 'kode_unit' => $karyawan->kode_unit]
                    : ['kode_coa' => $rek->kode_coa, 'nama_coa' => $rek->coa?->nama_coa];
                $entry = PostingService::postJournal([
                    'referensi' => $pinjaman->nomor, 'tanggal' => $input['tanggal'],
                    'sumber_modul' => self::SUMBER, 'id_sumber' => (string) $pinjaman->id,
                    'id_pengguna' => $idPengguna, 'keterangan' => $ket,
                    'lines' => [
                        ['kode_coa' => $piutang->kode_coa, 'nama_coa' => $piutang->nama_coa, 'debet' => $pokok, 'kredit' => '0', 'keterangan' => $ket],
                        $kredit + ['debet' => '0', 'kredit' => $pokok, 'keterangan' => $ket],
                    ],
                ]);
                $pinjaman->update(['journal_entry_id' => $entry->id]);
            }

            return $pinjaman->refresh();
        });
    }

    /** @return array{cara_bayar:string,kali_potong:?int,mulai_potong:?string,dasar_potong:?string} */
    private function kolomCara(array $d, string $dasar): array
    {
        $cara = $d['cara_bayar'] ?? 'tunai';
        if (! array_key_exists($cara, self::CARA)) {
            throw new AppException(422, 'Pilih cara bayarnya: potong gaji atau tunai / transfer.');
        }
        if ($cara === 'tunai') {
            return ['cara_bayar' => 'tunai', 'kali_potong' => null, 'mulai_potong' => null, 'dasar_potong' => null];
        }
        $kali = (int) ($d['kali_potong'] ?? 0);
        if ($kali < 1 || $kali > self::MAKS_KALI) {
            throw new AppException(422, 'Isi berapa kali potong gaji, antara 1 dan '.self::MAKS_KALI.'.');
        }
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])/', (string) ($d['mulai_potong'] ?? ''))) {
            throw new AppException(422, 'Isi mulai dipotong dari gaji bulan apa.');
        }

        return ['cara_bayar' => 'potong_gaji', 'kali_potong' => $kali, 'mulai_potong' => substr($d['mulai_potong'], 0, 7).'-01', 'dasar_potong' => $dasar];
    }

    /** Ganti cara bayar SISA hutangnya. Yang sudah dibayar tak berubah. @param array{cara_bayar:string,kali_potong?:?int,mulai_potong?:?string,termin?:array} $d */
    public function aturCara(int $id, array $d): PinjamanKaryawan
    {
        return DB::transaction(function () use ($id, $d) {
            $pinjaman = PinjamanKaryawan::lockForUpdate()->find($id) ?? throw new AppException(404, 'Pinjaman tidak ditemukan.');
            if ($pinjaman->status !== 'aktif') {
                throw new AppException(422, "{$pinjaman->nomor} berstatus \"{$pinjaman->status}\"; cara bayarnya tak bisa diubah.");
            }
            $cara = $this->kolomCara($d, Money::of($pinjaman->sisa));
            $termin = $cara['cara_bayar'] === 'tunai' ? ($d['termin'] ?? []) : [];
            if ($termin !== []) {
                $this->periksaJumlahTermin($termin, Money::of($pinjaman->sisa), 'sisa yang belum dibayar');
            }
            $pinjaman->update($cara);
            $pinjaman->termin()->delete();
            foreach ($this->barisTermin($termin) as $t) {
                $pinjaman->termin()->create($t);
            }

            return $pinjaman;
        });
    }

    /** Salah catat piutang lain: jurnalnya dibalik. Hanya selama belum ada pembayaran. */
    public function batalkanPiutang(int $id, string $alasan, int $idPengguna): void
    {
        DB::transaction(function () use ($id, $alasan, $idPengguna) {
            $p = PinjamanKaryawan::whereNotNull('id_jenis_piutang')->lockForUpdate()->find($id) ?? throw new AppException(404, 'Piutang tidak ditemukan.');
            if ($p->status !== 'aktif' || $p->pembayaran()->exists()) {
                throw new AppException(422, "{$p->nomor} sudah ada pembayarannya atau sudah dibatalkan, jadi tidak bisa dibatalkan.");
            }
            if ($p->journal_entry_id) {
                ReversalService::reverseJournalEntry($p->journal_entry_id, ['id_pengguna' => $idPengguna, 'keteranganPrefix' => 'Batal — ']);
            }
            $p->update(['status' => 'void', 'void_reason' => mb_substr($alasan, 0, 255)]);
        });
    }

    /**
     * Catat satu cicilan. Jalur `tunai` menerima uang; `potong_gaji` tidak —
     * ia hanya memindahkan beban gaji menjadi pelunasan piutang.
     *
     * @param  array{tanggal:string,nominal:string,cara:string,kode_rekening?:?string,kode_coa_lawan?:?string,keterangan?:?string}  $data
     */
    public function bayar(int $id, array $data, ?int $idPengguna): PembayaranPinjamanKaryawan
    {
        $pinjaman = $this->ambil($id);
        if ($pinjaman->status !== 'aktif') {
            throw new AppException(422, "Pinjaman {$pinjaman->nomor} berstatus \"{$pinjaman->status}\"; tak bisa dibayar.");
        }

        $cara = $data['cara'] ?? '';
        if (! array_key_exists($cara, self::CARA)) {
            throw new AppException(422, 'Cara bayar harus tunai atau potong_gaji.');
        }
        // Dengan modul HRD, potong gaji hanya lahir dari paket gaji. Mencatatnya lagi di sini membuat beban gaji tercatat dua kali.
        if ($cara === 'potong_gaji' && config('hrd.aktif')) {
            throw new AppException(422, 'Potong gaji tercatat otomatis saat keuangan menyetujui paket gaji. Di sini hanya untuk pembayaran tunai / transfer.');
        }

        $nominal = Money::of($data['nominal']);
        if (! Money::gtZero($nominal)) {
            throw new AppException(422, 'Nominal pembayaran harus lebih dari nol.');
        }
        $sisa = Money::of($pinjaman->sisa);
        if (Money::gt($nominal, $sisa)) {
            throw new AppException(422, "Nominal melebihi sisa pinjaman ({$sisa}).");
        }

        // Sisi lawan berbeda per jalur — inilah satu-satunya perbedaan jurnalnya.
        $kodeBagian = null;
        if ($cara === 'tunai') {
            $rek = BankAccount::with('coa')->find($data['kode_rekening'] ?? '');
            if (! $rek) {
                throw new AppException(400, 'Kas/Rekening penerima tidak ditemukan.');
            }
            $lawan = ['kode' => $rek->kode_coa, 'nama' => $rek->coa?->nama_coa];
        } else {
            $akun = CoaDetail::find($data['kode_coa_lawan'] ?? '');
            if (! $akun) {
                throw new AppException(400, 'Akun beban gaji tidak ditemukan. Potong gaji mendebit akun itu, bukan kas.');
            }
            $lawan = ['kode' => $akun->kode_coa, 'nama' => $akun->nama_coa];

            // Baris ke akun Beban WAJIB berbagian (BagianPolicy). Bagian yang
            // benar adalah bagian karyawannya — di situlah beban gajinya memang
            // dipikul. Boleh ditimpa lewat payload bila karyawan pindah bagian.
            $kodeBagian = $data['kode_bagian'] ?? $pinjaman->karyawan?->kode_bagian;
            if (! $kodeBagian) {
                throw new AppException(422, 'Potong gaji mendebit akun beban, jadi bagiannya wajib diketahui. Isi Bagian pada data karyawan lebih dulu.');
            }
        }

        $piutang = CoaDetail::find($pinjaman->kode_coa_piutang);

        return DB::transaction(function () use ($pinjaman, $data, $cara, $nominal, $lawan, $kodeBagian, $piutang, $idPengguna) {
            $base = DocNumber::docBase('BPK', $data['tanggal']);
            $last = PembayaranPinjamanKaryawan::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor');
            $nomor = DocNumber::nextDocNumber($base, $last);

            $ket = $data['keterangan'] ?? ('Cicilan '.($pinjaman->jenisPiutang?->nama ?? 'pinjaman')." {$pinjaman->nomor} — ".self::CARA[$cara]);
            $entry = PostingService::postJournal([
                'referensi' => $nomor, 'tanggal' => $data['tanggal'],
                'sumber_modul' => self::SUMBER, 'id_sumber' => (string) $pinjaman->id,
                'id_pengguna' => $idPengguna, 'keterangan' => $ket,
                'lines' => [
                    ['kode_coa' => $lawan['kode'], 'nama_coa' => $lawan['nama'], 'debet' => $nominal, 'kredit' => '0', 'keterangan' => $ket, 'kode_bagian' => $kodeBagian],
                    ['kode_coa' => $piutang->kode_coa, 'nama_coa' => $piutang->nama_coa, 'debet' => '0', 'kredit' => $nominal, 'keterangan' => $ket],
                ],
            ]);

            $bayar = PembayaranPinjamanKaryawan::create([
                'nomor' => $nomor, 'id_pinjaman' => $pinjaman->id, 'tanggal' => $data['tanggal'],
                'nominal' => $nominal, 'cara' => $cara,
                'kode_rekening' => $cara === 'tunai' ? $lawan['kode'] : null,
                'kode_coa_lawan' => $cara === 'potong_gaji' ? $lawan['kode'] : null,
                'keterangan' => $data['keterangan'] ?? null,
                'journal_entry_id' => $entry->id, 'id_pengguna' => $idPengguna,
            ]);

            $terbayar = Money::add($pinjaman->terbayar, $nominal);
            $pinjaman->update([
                'terbayar' => $terbayar,
                'status' => Money::gte($terbayar, $pinjaman->pokok) ? 'lunas' : 'aktif',
            ]);

            return $bayar;
        });
    }

    /**
     * Cicilan POTONG GAJI dari paket gaji HRD (Fase 6b). TIDAK memposting jurnal: baris kredit Piutang
     * Karyawan sudah ada di jurnal gaji `$journalEntryId`; di sini hanya catatan pembayaran + saldo.
     * Dipanggil di dalam transaksi persetujuan paket — gagal (nonaktif / melebihi sisa) = seluruh
     * persetujuan batal.
     */
    public function catatPotongGaji(int $id, string $tanggal, int $nominal, int $journalEntryId, int $idPaketGaji,
        ?string $kodeCoaLawan, string $keterangan, ?int $idPengguna): PembayaranPinjamanKaryawan
    {
        $pinjaman = PinjamanKaryawan::lockForUpdate()->find($id) ?? throw new AppException(404, 'Pinjaman tidak ditemukan.');
        if ($pinjaman->status !== 'aktif') {
            throw new AppException(422, "Pinjaman {$pinjaman->nomor} berstatus \"{$pinjaman->status}\" — cicilan gaji tak bisa dicatat. Tolak paket agar HRD menghitung ulang.");
        }
        $nominalUang = Money::of((string) $nominal);
        if (Money::gt($nominalUang, Money::of($pinjaman->sisa))) {
            throw new AppException(422, "Cicilan {$pinjaman->nomor} melebihi sisa pinjaman (sudah dibayar lewat jalur lain?). Tolak paket agar HRD menghitung ulang.");
        }

        $base = DocNumber::docBase('BPK', $tanggal);
        $last = PembayaranPinjamanKaryawan::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor');
        $bayar = PembayaranPinjamanKaryawan::create([
            'nomor' => DocNumber::nextDocNumber($base, $last), 'id_pinjaman' => $pinjaman->id, 'tanggal' => $tanggal,
            'nominal' => $nominalUang, 'cara' => 'potong_gaji', 'kode_rekening' => null, 'kode_coa_lawan' => $kodeCoaLawan,
            'keterangan' => $keterangan, 'journal_entry_id' => $journalEntryId, 'id_pengguna' => $idPengguna,
            'id_paket_gaji' => $idPaketGaji,
        ]);
        $terbayar = Money::add($pinjaman->terbayar, $nominalUang);
        $pinjaman->update(['terbayar' => $terbayar, 'status' => Money::gte($terbayar, $pinjaman->pokok) ? 'lunas' : 'aktif']);

        return $bayar;
    }

    /** Batalkan seluruh cicilan potong gaji milik satu paket gaji (jurnalnya dibalik oleh pemanggil). @return int jumlah */
    public function batalkanPotongGaji(int $idPaketGaji): int
    {
        $n = 0;
        foreach (PembayaranPinjamanKaryawan::where('id_paket_gaji', $idPaketGaji)->get() as $b) {
            $pinjaman = PinjamanKaryawan::lockForUpdate()->find($b->id_pinjaman);
            $terbayar = Money::sub($pinjaman->terbayar, $b->nominal);
            $pinjaman->update(['terbayar' => $terbayar, 'status' => $pinjaman->status === 'lunas' && Money::gt($pinjaman->pokok, $terbayar) ? 'aktif' : $pinjaman->status]);
            $b->delete();
            $n++;
        }

        return $n;
    }

    /** Daftar pinjaman + sisa, untuk halaman index. */
    public function list(?string $status = null, ?string $cari = null, bool $lain = false)
    {
        return PinjamanKaryawan::query()->with(['karyawan', 'jenisPiutang'])
            ->when($lain, fn ($q) => $q->whereNotNull('id_jenis_piutang'), fn ($q) => $q->whereNull('id_jenis_piutang'))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($cari, fn ($q) => $q->where(fn ($w) => $w
                ->where('nomor', 'ilike', "%{$cari}%")
                ->orWhereHas('karyawan', fn ($k) => $k->where('nama', 'ilike', "%{$cari}%")->orWhere('kode', 'ilike', "%{$cari}%"))))
            ->orderByDesc('id');
    }

    public function ambil(int $id): PinjamanKaryawan
    {
        $rec = PinjamanKaryawan::with(['karyawan.bagian', 'jenisPiutang', 'piutang', 'termin' => fn ($q) => $q->orderBy('urutan'), 'pembayaran' => fn ($q) => $q->orderBy('tanggal')->orderBy('id')])->find($id);
        if (! $rec) {
            throw new AppException(404, 'Pinjaman tidak ditemukan.');
        }

        return $rec;
    }

    /** Σ termin harus sama persis dengan pokok — jadwal tak boleh menyimpang dari hutangnya. */
    private function periksaJumlahTermin(array $termin, string $pokok, string $sebutan = 'pokok pinjaman'): void
    {
        if ($termin === []) {
            throw new AppException(422, 'Jadwal termin kosong.');
        }
        $total = '0';
        foreach ($termin as $i => $t) {
            $n = Money::of($t['nominal'] ?? '0');
            if (! Money::gtZero($n)) {
                throw new AppException(422, 'Nominal termin ke-'.($i + 1).' harus lebih dari nol.');
            }
            if (empty($t['jatuh_tempo'])) {
                throw new AppException(422, 'Jatuh tempo termin ke-'.($i + 1).' wajib diisi.');
            }
            $total = Money::add($total, $n);
        }
        if (! Money::eq($total, $pokok)) {
            throw new AppException(422, "Jumlah termin ({$total}) harus sama dengan {$sebutan} ({$pokok}).");
        }
    }

    /** @return list<array<string,mixed>> */
    private function barisTermin(array $termin): array
    {
        $hasil = [];
        foreach (array_values($termin) as $i => $t) {
            $hasil[] = [
                'urutan' => $i + 1,
                'nominal' => Money::of($t['nominal']),
                'jatuh_tempo' => $t['jatuh_tempo'],
                'keterangan' => $t['keterangan'] ?? null,
            ];
        }

        return $hasil;
    }
}
