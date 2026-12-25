<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Models\Dana;
use App\Models\Donasi;
use App\Models\DompetWali;
use App\Models\KabarPenggunaanDonasi;
use App\Models\MutasiDompet;
use App\Models\ProgramDonasi;
use App\Models\TransaksiGateway;
use App\Models\Wali;
use App\Services\Ledger\DocNumber;
use App\Services\Ledger\PostingService;
use App\Services\PortalWali\PinTransaksi;
use App\Services\Ppsb\DompetPolicy;
use App\Support\Audit\Jejak;
use App\Support\Money;
use App\Support\SaldoAtomik;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PROGRAM DONASI (18 Des 2026).
 *
 *  • Donasi UMUM  → K akun `kode_coa_donasi_umum` (Infaq dan Sedekah), tanpa dana.
 *  • Donasi SPESIFIK → K akun `kode_coa_donasi_spesifik` (Titipan Donasi Spesifik) bertanda dana program.
 *    Penggunaannya dicatat staf lewat Kas Keluar: D Titipan Donasi Spesifik (dana program) / K Kas.
 *  • Pencapaian = jumlah KREDIT akun titipan bertanda dana program; terpakai = jumlah DEBETnya — dari buku
 *    besar, sehingga donasi tunai yang dicatat lewat Kas Masuk ikut terhitung. Jurnal void dan pembaliknya
 *    tak dihitung sama sekali (keduanya akan terbaca sebagai masuk + pakai).
 */
class ProgramDonasiService
{
    public const SUMBER = 'Donasi';

    public const MIN_DOMPET = 1000;

    // ---- Akun ----

    public static function akunUmum(): ?string
    {
        return CompanySettings::query()->value('kode_coa_donasi_umum') ?: null;
    }

    public static function akunSpesifik(): ?string
    {
        return CompanySettings::query()->value('kode_coa_donasi_spesifik') ?: null;
    }

    /** @return array{0:string,1:?string} [akun kredit, kode dana] — melempar bila akunnya belum diatur. */
    public static function tujuan(ProgramDonasi $p): array
    {
        $akun = $p->umum() ? self::akunUmum() : self::akunSpesifik();
        if (! $akun || ! CoaDetail::whereKey($akun)->exists()) {
            throw new AppException(422, __('Donasi untuk program ini belum bisa diterima. Silakan hubungi pesantren.'));
        }

        return [$akun, $p->umum() ? null : $p->kode_dana];
    }

    // ---- Angka dari buku besar ----

    /**
     * @param  list<string>  $kodeDana
     * @return array<string,array{masuk:string,pakai:string}>
     */
    public static function gerakTitipan(array $kodeDana, ?string $from = null, ?string $to = null): array
    {
        $akun = self::akunSpesifik();
        if (! $akun || $kodeDana === []) {
            return [];
        }

        return DB::table('journal_lines as jl')->join('journal_entries as je', 'jl.entry_id', '=', 'je.id')
            ->where('jl.kode_coa', $akun)->whereIn('jl.kode_dana', $kodeDana)
            ->where('je.status', 'aktif')->whereNull('je.reversal_of')
            ->when($from, fn ($q) => $q->where('je.tanggal', '>=', $from))->when($to, fn ($q) => $q->where('je.tanggal', '<=', $to))
            ->groupBy('jl.kode_dana')->selectRaw('jl.kode_dana, SUM(jl.kredit) as k, SUM(jl.debet) as d')->get()
            ->mapWithKeys(fn ($r) => [$r->kode_dana => ['masuk' => Money::of($r->k), 'pakai' => Money::of($r->d)]])->all();
    }

    /**
     * @param  iterable<ProgramDonasi>  $program
     * @return array<int,array{terkumpul:string,terpakai:string,sisa:string,persen:?int,kabar:string}>
     */
    public static function angka(iterable $program): array
    {
        $program = collect($program)->filter(fn ($p) => ! $p->umum());
        $gerak = self::gerakTitipan($program->pluck('kode_dana')->filter()->values()->all());
        $kabar = KabarPenggunaanDonasi::whereIn('id_program', $program->pluck('id'))->groupBy('id_program')
            ->selectRaw('id_program, SUM(nominal) as n')->pluck('n', 'id_program');

        return $program->mapWithKeys(function (ProgramDonasi $p) use ($gerak, $kabar) {
            $masuk = $gerak[$p->kode_dana]['masuk'] ?? '0.00';
            $pakai = $gerak[$p->kode_dana]['pakai'] ?? '0.00';
            $target = Money::of($p->target);

            return [$p->id => [
                'terkumpul' => $masuk, 'terpakai' => $pakai, 'sisa' => Money::sub($masuk, $pakai),
                'persen' => Money::gtZero($target) ? (int) min(100, floor((float) $masuk / (float) $target * 100)) : null,
                'kabar' => Money::of($kabar[$p->id] ?? 0),
            ]];
        })->all();
    }

    // ---- Staf: program ----

    public function simpan(array $d, ?ProgramDonasi $p, int $idPengguna): ProgramDonasi
    {
        return DB::transaction(function () use ($d, $p, $idPengguna) {
            $baru = $p === null;
            $p ??= new ProgramDonasi(['jenis' => 'spesifik']);
            $statusLama = $p->status;
            $p->fill(array_intersect_key($d, array_flip(['judul', 'deskripsi', 'target', 'tanggal_mulai', 'tanggal_selesai', 'status', 'urutan', 'gambar_path'])));
            if ($p->umum()) {
                // Donasi umum selalu terbuka — tanpa target, tanpa batas waktu.
                $p->fill(['target' => null, 'tanggal_mulai' => null, 'tanggal_selesai' => null, 'status' => 'aktif']);
            }
            // Saat terbit (pertama kali aktif). Mulai di masa depan → lonceng menyala pada tanggal mulainya.
            if ($p->status === 'aktif' && $statusLama !== 'aktif' && ! $p->diterbitkan_pada) {
                $mulai = $p->tanggal_mulai ? \Illuminate\Support\Carbon::parse($p->tanggal_mulai)->startOfDay() : null;
                $p->diterbitkan_pada = $mulai && $mulai->isFuture() ? $mulai : now();
            }
            if (! $p->umum() && ! $p->kode_dana) {
                $p->kode_dana = $this->kodeDanaBaru();
                Dana::create(['kode_dana' => $p->kode_dana, 'nama_dana' => mb_substr('Donasi: '.$p->judul, 0, 255),
                    'jenis' => 'terikat_temporer', 'status' => 'aktif', 'peruntukan' => 'Program donasi spesifik (portal wali).']);
            }
            $p->save();
            if ($p->kode_dana) {
                Dana::whereKey($p->kode_dana)->update([
                    'nama_dana' => mb_substr('Donasi: '.$p->judul, 0, 255), 'target_nominal' => $p->target ?? 0,
                    'tanggal_mulai' => $p->tanggal_mulai, 'tanggal_selesai' => $p->tanggal_selesai,
                    'status' => $p->status === 'selesai' ? 'selesai' : 'aktif',
                ]);
            }
            Jejak::catat($baru ? 'buat_program_donasi' : 'ubah_program_donasi', ['modul' => 'program-donasi',
                'ref_jenis' => 'ProgramDonasi', 'ref_id' => (string) $p->id, 'id_pengguna' => $idPengguna,
                'detail' => $p->judul.' — '.$p->status]);

            return $p;
        });
    }

    public function hapus(ProgramDonasi $p, int $idPengguna): void
    {
        if ($p->umum()) {
            throw new AppException(422, 'Donasi umum tidak bisa dihapus.');
        }
        if ($p->donasi()->exists() || TransaksiGateway::where('id_program_donasi', $p->id)->exists()
            || DB::table('journal_lines')->where('kode_dana', $p->kode_dana)->exists()) {
            throw new AppException(422, 'Program ini sudah menerima donasi atau sudah ada jurnal bertanda dananya — ubah statusnya menjadi Selesai, jangan dihapus.');
        }
        DB::transaction(function () use ($p, $idPengguna) {
            $dana = $p->kode_dana;
            $p->delete();
            Dana::whereKey($dana)->delete();
            Jejak::catat('hapus_program_donasi', ['modul' => 'program-donasi', 'ref_jenis' => 'ProgramDonasi',
                'ref_id' => (string) $p->id, 'id_pengguna' => $idPengguna, 'detail' => $p->judul]);
        });
    }

    private function kodeDanaBaru(): string
    {
        $n = 1;
        foreach (Dana::where('kode_dana', 'like', 'DON-%')->pluck('kode_dana') as $k) {
            $n = max($n, (int) substr($k, 4) + 1);
        }

        return 'DON-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    // ---- Wali: donasi dari Dompet Wali ----

    /**
     * PIN diperiksa LEBIH DULU dan DI LUAR transaksi (pola PembayaranPortal::bayarDariDompet).
     *
     * @param  array{id:int,peran:string}  $pencatat
     */
    public function dariDompet(Wali $wali, array $pencatat, ProgramDonasi $p, string $nominal, ?string $pin): Donasi
    {
        $nominal = Money::of($nominal);
        $this->assertBisaDonasi($p, $nominal, self::MIN_DOMPET);
        [$akun, $dana] = self::tujuan($p);
        (new PinTransaksi($wali, $pencatat['peran']))->periksa($pin);

        return DB::transaction(function () use ($wali, $pencatat, $p, $nominal, $akun, $dana) {
            $dompet = DompetWali::where('id_wali', $wali->id)->lockForUpdate()->first();
            if (! $dompet || Money::lt($dompet->saldo, $nominal)) {
                throw new AppException(422, __('Saldo Dompet Wali tidak cukup. Isi dompet terlebih dahulu.'));
            }
            $tanggal = now()->toDateString();
            $saldo = SaldoAtomik::kurangi($dompet, $nominal, 'Saldo Dompet Wali');
            $ket = 'Donasi: '.$p->judul;
            $mutasi = MutasiDompet::create([
                'nomor' => $this->nomor('DMP', $tanggal, MutasiDompet::class), 'pemilik' => 'wali', 'id_dompet' => $dompet->id,
                'jenis' => 'donasi', 'nominal' => $nominal, 'saldo_setelah' => $saldo, 'tanggal' => $tanggal,
                'keterangan' => $ket, 'status' => 'terverifikasi', 'diverifikasi_pada' => now(),
            ] + \App\Services\PortalWali\Pencatat::kolom(null, $pencatat));
            $donasi = Donasi::create([
                'nomor' => $this->nomor('DNS', $tanggal, Donasi::class), 'id_program' => $p->id, 'id_wali' => $wali->id,
                'peran' => $pencatat['peran'], 'nominal' => $nominal, 'metode' => 'dompet', 'tanggal' => $tanggal,
                'id_mutasi' => $mutasi->id,
            ]);
            [$entry] = PostingService::postJournals([[
                'referensi' => $donasi->nomor, 'tanggal' => $tanggal, 'keterangan' => $ket.' (Dompet Wali)',
                'sumber_modul' => self::SUMBER, 'id_sumber' => (string) $donasi->id, 'id_pengguna' => null,
                'lines' => [
                    ['kode_coa' => DompetPolicy::COA_TITIPAN['wali'], 'debet' => $nominal, 'kredit' => '0'],
                    ['kode_coa' => $akun, 'debet' => '0', 'kredit' => $nominal, 'kode_dana' => $dana],
                ],
            ]]);
            $mutasi->update(['journal_entry_id' => $entry->id]);
            $donasi->update(['journal_entry_id' => $entry->id]);

            return $donasi;
        });
    }

    /** Dipanggil PembayaranOnline::bukukan() di dalam transaksinya — VA donasi lunas. */
    public function catatDariVa(TransaksiGateway $t, string $tanggal, int $idEntry): Donasi
    {
        return Donasi::create([
            'nomor' => $this->nomor('DNS', $tanggal, Donasi::class), 'id_program' => $t->id_program_donasi,
            'id_wali' => $t->id_wali, 'peran' => $t->peran, 'nominal' => Money::of($t->nominal), 'metode' => 'va',
            'tanggal' => $tanggal, 'id_transaksi_gateway' => $t->id, 'journal_entry_id' => $idEntry,
        ]);
    }

    public function assertBisaDonasi(ProgramDonasi $p, string $nominal, int $min): void
    {
        if (! $p->terbuka()) {
            throw new AppException(422, __('Program donasi ini sudah ditutup.'));
        }
        if (Money::lt($nominal, (string) $min)) {
            throw new AppException(422, __('Donasi minimal :nominal.', ['nominal' => 'Rp '.number_format($min, 0, ',', '.')]));
        }
    }

    private function nomor(string $awalan, string $tanggal, string $model): string
    {
        $base = DocNumber::docBase($awalan, $tanggal);

        return DocNumber::nextDocNumber($base, $model::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor'));
    }

    // ---- Lonceng portal ----

    /** Ada program spesifik yang terbit sesudah wali terakhir membuka menu Donasi? */
    public static function adaBaru(Wali $wali): bool
    {
        return ProgramDonasi::where('jenis', 'spesifik')->where('status', 'aktif')->whereNotNull('diterbitkan_pada')
            ->where(fn ($q) => $q->whereNull('tanggal_mulai')->orWhere('tanggal_mulai', '<=', now()->toDateString()))
            ->when($wali->donasi_dilihat_pada, fn ($q, $t) => $q->where('diterbitkan_pada', '>', $t))
            ->exists();
    }

    /** @return Collection<int,Donasi> */
    public static function riwayat(int $idWali): Collection
    {
        return Donasi::with('program')->where('id_wali', $idWali)->orderByDesc('tanggal')->orderByDesc('id')->get();
    }
}
