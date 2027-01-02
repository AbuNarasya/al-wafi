<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Mitra;
use App\Models\PenjualanMitra;
use App\Models\RelaxKursi;
use App\Models\RelaxLayanan;
use App\Models\RelaxSesi;
use App\Services\Penghubung\KlienDompetToko;
use App\Services\Penghubung\PenghubungTakPasti;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * KASIR RELAX — sesi kursi pijat dibayar dari dompet santri (instans Wafi Mart, penghubung ke ERP Al Wafi).
 *
 * Penjualannya TETAP tercatat di `penjualan_mitra` (nomor `RX-…`): saldo mitra, penarikan, laporan, jurnal
 * malam (`mitra:jurnal-penjualan`), rekonsiliasi (`toko:rekonsiliasi-dompet`), dan rincian belanja portal wali
 * ikut jalur yang sama dengan kantin mitra. `relax_sesi` hanya menambah kursi, layanan, & hitung mundurnya.
 *
 * Pengaman jaringannya sama dengan kasir mitra kantin:
 *  • Penjualan disimpan `menunggu` SEBELUM memanggil penghubung (nomornya = nomor rujukan potongan).
 *  • Penghubung menolak → `gagal`, tak ada yang terpotong. Jawaban hilang → dipastikan / `belum_pasti` (Cek lagi).
 *  • Batal hanya di hari yang sama, dengan alasan; nomor pengembaliannya tetap (`<nomor>-B`).
 */
class KasirRelaxService
{
    public const PESAN_BELUM_PASTI = 'Status pembayaran kartu BELUM PASTI — JANGAN mulai pijat dulu. Tekan "Cek lagi" sebentar lagi.';

    public const PESAN_TIDAK_TERJADI = 'Pembayaran kartu TIDAK terjadi (penghubung tak menjawab tepat waktu) — aman: ulangi bayar kartu.';

    public const PESAN_BATAL_BELUM_PASTI = 'Status pengembalian ke dompet santri BELUM PASTI (penghubung tak menjawab) — ulangi sebentar lagi: aman, tidak akan dikembalikan dua kali.';

    public function __construct(private readonly KlienDompetToko $klien) {}

    /** Info kartu sebelum bayar (nama, sisa batas harian, perlu PIN?) — aturan dompet diperiksa ERP Al Wafi. */
    public function cekKartu(Mitra $mitra, string $uid, string|int|float $total): array
    {
        $this->pastikanPenyedia($mitra);
        $uid = KartuSantriService::bersihkanUid($uid) ?? throw new AppException(422, 'Tempelkan kartu santri dulu.');

        return $this->klien->cekKartu($uid, Money::of($total), 'relax');
    }

    /**
     * Mulai satu sesi: pilih layanan + kursi, tempel kartu (UID) & PIN bila diminta.
     * Kunci klien membuat kiriman ulang keranjang yang sama tak pernah memotong dua kali.
     */
    public function mulai(Mitra $mitra, int $idKasir, int $idLayanan, int $idKursi, ?string $uid, ?string $pin, ?string $kunci = null): RelaxSesi
    {
        $this->pastikanPenyedia($mitra);
        $kunci = ($kunci = trim((string) $kunci)) !== '' ? mb_substr($kunci, 0, 64) : null;
        if ($kunci && ($ada = PenjualanMitra::where('id_kasir', $idKasir)->where('kunci_klien', $kunci)->first())) {
            $sesi = RelaxSesi::where('id_penjualan_mitra', $ada->id)->first();
            if (! $sesi) {
                throw new AppException(409, 'Kunci transaksi ini sudah dipakai transaksi lain.');
            }
            if ($ada->status !== 'gagal') {
                return in_array($ada->status, ['menunggu', 'belum_pasti'], true) ? $this->pastikan($sesi) : $sesi->load('penjualan', 'kursi');
            }
            // Percobaan sebelumnya ditolak (mis. minta PIN) — kunci dilepas, coba lagi dengan nomor baru.
            $ada->update(['kunci_klien' => null]);
        }
        $uid = KartuSantriService::bersihkanUid($uid) ?? throw new AppException(422, 'Tempelkan kartu santri dulu.');
        $layanan = RelaxLayanan::where('id_mitra', $mitra->id)->where('aktif', true)->find($idLayanan)
            ?? throw new AppException(422, 'Pilih layanan yang tersedia.');
        $kursi = RelaxKursi::where('id_mitra', $mitra->id)->where('aktif', true)->find($idKursi)
            ?? throw new AppException(422, 'Pilih kursi yang tersedia.');
        $total = Money::of($layanan->harga);

        $sesi = DB::transaction(function () use ($mitra, $idKasir, $layanan, $kursi, $total, $uid, $kunci) {
            RelaxKursi::whereKey($kursi->id)->lockForUpdate()->first();
            $terpakai = RelaxSesi::where('id_kursi', $kursi->id)->whereNull('dihentikan_pada')
                ->where('selesai_rencana', '>', now())
                ->whereHas('penjualan', fn ($q) => $q->where('status', 'berhasil'))->exists();
            if ($terpakai) {
                throw new AppException(422, "{$kursi->nama} sedang dipakai — pilih kursi lain atau tunggu sesinya selesai.");
            }
            $j = PenjualanMitra::create([
                'nomor' => 'RX-'.now()->format('ymd').'-'.strtoupper(Str::random(10)), 'id_mitra' => $mitra->id, 'id_kasir' => $idKasir,
                'waktu' => now(), 'total' => $total, 'uid_kartu' => $uid, 'status' => 'menunggu', 'kunci_klien' => $kunci,
            ]);
            $j->rincian()->create(['id_menu' => null, 'nama' => 'Relax — '.mb_substr($layanan->nama, 0, 93), 'harga' => $total,
                'jumlah' => 1, 'subtotal' => $total]);
            $mulai = now();

            return RelaxSesi::create([
                'id_penjualan_mitra' => $j->id, 'id_layanan' => $layanan->id, 'id_kursi' => $kursi->id,
                'nama_layanan' => $layanan->nama, 'durasi_menit' => $layanan->durasi_menit,
                'mulai' => $mulai, 'selesai_rencana' => $mulai->copy()->addMinutes((int) $layanan->durasi_menit),
            ]);
        });

        try {
            $h = $this->klien->potong($sesi->penjualan->nomor, $uid, $total, $pin, $mitra->kode,
                mb_substr('Relax '.$mitra->nama, 0, 100), $this->rincianPortal($sesi, $mitra, $layanan), 'relax');
        } catch (PenghubungTakPasti) {
            $sesi = $this->pastikan($sesi);
            if ($sesi->penjualan->status === 'gagal') {
                throw new AppException(503, self::PESAN_TIDAK_TERJADI);
            }

            return $sesi;
        } catch (AppException $e) {
            // Penolakan pasti dari ERP Al Wafi: tak ada yang terpotong.
            $sesi->penjualan->update(['status' => 'gagal', 'pesan' => mb_substr($e->getMessage(), 0, 250)]);
            throw $e;
        }
        $this->tandaiBerhasil($sesi, $h);

        return $sesi->fresh(['penjualan', 'kursi']);
    }

    /** Tanyakan nasib nomornya ke ERP Al Wafi (beberapa kali, berjeda). Jawaban Al Wafi FINAL. */
    public function pastikan(RelaxSesi $sesi): RelaxSesi
    {
        $sesi->loadMissing('penjualan');
        $j = $sesi->penjualan;
        if (! in_array($j->status, ['menunggu', 'belum_pasti'], true)) {
            return $sesi->load('penjualan', 'kursi');
        }
        $jeda = (int) config('penghubung.jeda_pastikan_ms', 1000);
        for ($i = 0; $i < 3; $i++) {
            if ($i > 0 && $jeda > 0) {
                usleep($jeda * 1000);
            }
            try {
                $h = $this->klien->pastikan($j->nomor, 'potong', Money::of($j->total));
            } catch (AppException) {
                continue;
            }
            // Ditulis BERSYARAT: rekonsiliasi malam bisa sudah menutup baris ini.
            if (($h['status'] ?? '') === 'berhasil') {
                $this->tandaiBerhasil($sesi, $h);
            } else {
                PenjualanMitra::whereKey($j->id)->whereIn('status', ['menunggu', 'belum_pasti'])
                    ->update(['status' => 'gagal', 'pesan' => 'Dipastikan tidak terjadi di ERP Al Wafi.', 'updated_at' => now()]);
            }

            return $sesi->fresh(['penjualan', 'kursi']);
        }
        PenjualanMitra::whereKey($j->id)->whereIn('status', ['menunggu', 'belum_pasti'])
            ->update(['status' => 'belum_pasti', 'pesan' => self::PESAN_BELUM_PASTI, 'updated_at' => now()]);

        return $sesi->fresh(['penjualan', 'kursi']);
    }

    /** Batal (hari yang sama, dengan alasan): seluruh nilainya kembali ke dompet santri. */
    public function batal(Mitra $mitra, int $idSesi, string $alasan, int $idPengguna): RelaxSesi
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new AppException(422, 'Tulis alasan pembatalan.');
        }

        return DB::transaction(function () use ($mitra, $idSesi, $alasan, $idPengguna) {
            $sesi = RelaxSesi::whereHas('penjualan', fn ($q) => $q->where('id_mitra', $mitra->id))->lockForUpdate()->findOrFail($idSesi);
            $j = PenjualanMitra::whereKey($sesi->id_penjualan_mitra)->lockForUpdate()->firstOrFail();
            if ($j->status === 'batal') {
                return $sesi->load('penjualan', 'kursi');
            }
            if ($j->status !== 'berhasil') {
                throw new AppException(422, 'Hanya sesi yang pembayarannya berhasil yang bisa dibatalkan.');
            }
            if (! $j->waktu->isSameDay(now())) {
                throw new AppException(422, 'Pembatalan hanya bisa di hari yang sama. Hubungi petugas Wafi Mart.');
            }
            $nomor = $j->nomor.'-B';
            try {
                $this->klien->kembalikan($nomor, $j->nomor, Money::of($j->total),
                    mb_substr("Batal Relax {$mitra->nama} {$j->nomor}: {$alasan}", 0, 250));
            } catch (PenghubungTakPasti) {
                throw new AppException(503, self::PESAN_BATAL_BELUM_PASTI);
            }
            $j->update(['status' => 'batal', 'ref_dompet_batal' => $nomor, 'alasan_batal' => mb_substr($alasan, 0, 255),
                'dibatalkan_pada' => now(), 'dibatalkan_oleh' => $idPengguna]);
            if ($sesi->dihentikan_pada === null) {
                $sesi->update(['dihentikan_pada' => now()]);
            }

            return $sesi->fresh(['penjualan', 'kursi']);
        });
    }

    /** Hentikan sesi lebih awal (kursi bebas dipakai tamu berikutnya; uang tidak dikembalikan). */
    public function hentikan(Mitra $mitra, int $idSesi, int $idPengguna): RelaxSesi
    {
        $sesi = RelaxSesi::whereHas('penjualan', fn ($q) => $q->where('id_mitra', $mitra->id))
            ->with(['penjualan', 'kursi'])->findOrFail($idSesi);
        if ($sesi->sedangBerjalan()) {
            $sesi->update(['dihentikan_pada' => now()]);
        }

        return $sesi->fresh(['penjualan', 'kursi']);
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, RelaxSesi> */
    public function aktif(Mitra $mitra)
    {
        return RelaxSesi::query()
            ->whereHas('penjualan', fn ($q) => $q->where('id_mitra', $mitra->id)->where('status', 'berhasil'))
            ->whereNull('dihentikan_pada')->where('selesai_rencana', '>', now())
            ->with(['penjualan', 'kursi'])->orderBy('selesai_rencana')->get();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, RelaxSesi> */
    public function riwayat(Mitra $mitra, ?string $dari = null, ?string $sampai = null, int $limit = 200)
    {
        return RelaxSesi::query()
            ->whereHas('penjualan', fn ($q) => $q->where('id_mitra', $mitra->id)
                ->when($dari, fn ($q) => $q->whereDate('waktu', '>=', $dari))
                ->when($sampai, fn ($q) => $q->whereDate('waktu', '<=', $sampai)))
            ->with(['penjualan', 'kursi'])->orderByDesc('id')->limit($limit)->get();
    }

    /** @return array{total:string, jumlah:int, batal:int, nilai_batal:string, per_hari:list<array>, per_layanan:list<array>, transaksi:\Illuminate\Support\Collection} */
    public function laporan(Mitra $mitra, string $dari, string $sampai): array
    {
        $mulai = Carbon::parse($dari)->startOfDay();
        $akhir = Carbon::parse($sampai)->endOfDay();
        $semua = RelaxSesi::whereHas('penjualan', fn ($q) => $q->where('id_mitra', $mitra->id)->whereBetween('waktu', [$mulai, $akhir]))
            ->with(['penjualan', 'kursi'])->get();
        $berhasil = $semua->filter(fn ($s) => $s->penjualan?->status === 'berhasil');
        $batal = $semua->filter(fn ($s) => $s->penjualan?->status === 'batal');

        $perHari = $berhasil->groupBy(fn ($s) => $s->penjualan->waktu->toDateString())
            ->map(fn ($g, $tgl) => ['tanggal' => $tgl, 'jumlah' => $g->count(),
                'total' => $g->reduce(fn ($t, $s) => Money::add($t, $s->penjualan->total), '0')])
            ->sortKeys()->values()->all();
        $perLayanan = $berhasil->groupBy('nama_layanan')
            ->map(fn ($g, $nama) => ['nama' => $nama, 'jumlah' => $g->count(),
                'nilai' => $g->reduce(fn ($t, $s) => Money::add($t, $s->penjualan->total), '0')])
            ->sortByDesc('nilai')->values()->all();

        return [
            'total' => $berhasil->reduce(fn ($t, $s) => Money::add($t, $s->penjualan->total), '0'),
            'jumlah' => $berhasil->count(),
            'batal' => $batal->count(),
            'nilai_batal' => $batal->reduce(fn ($t, $s) => Money::add($t, $s->penjualan->total), '0'),
            'per_hari' => $perHari,
            'per_layanan' => $perLayanan,
            'transaksi' => $semua->sortByDesc(fn ($s) => $s->penjualan?->waktu?->getTimestamp() ?? 0)->values(),
        ];
    }

    private function tandaiBerhasil(RelaxSesi $sesi, array $h): void
    {
        $j = $sesi->penjualan;
        $ok = PenjualanMitra::whereKey($j->id)->whereIn('status', ['menunggu', 'belum_pasti'])->update([
            'status' => 'berhasil', 'nama_santri' => $h['nama'] ?? null, 'sisa_saldo' => $h['sisa_saldo'] ?? null,
            'pesan' => null, 'updated_at' => now(),
        ]);
        if ($ok) {
            // Hitung mundur mulai dari saat pembayaran SAH (bisa beberapa detik sesudah dipastikan).
            $mulai = now();
            $sesi->update(['mulai' => $mulai, 'selesai_rencana' => $mulai->copy()->addMinutes((int) $sesi->durasi_menit)]);
        }
        $sesi->unsetRelation('penjualan')->unsetRelation('kursi');
    }

    /** Daftar belanja untuk portal wali — bentuk [[RincianBelanja]]. */
    private function rincianPortal(RelaxSesi $sesi, Mitra $mitra, RelaxLayanan $layanan): array
    {
        $j = $sesi->penjualan;
        $harga = Money::of($j->total);

        return [
            'struk' => $j->nomor, 'toko' => mb_substr('Relax '.$mitra->nama, 0, 100), 'waktu' => $j->waktu?->toIso8601String(),
            'jenis' => 'belanja',
            'barang' => [['nama' => mb_substr('Relax — '.$layanan->nama, 0, 150), 'jumlah' => Money::of(1, 4), 'satuan' => 'paket',
                'harga' => $harga, 'diskon' => '0.00', 'subtotal' => $harga]],
            'diskon_struk' => '0.00', 'total' => $harga,
        ];
    }

    private function pastikanPenyedia(Mitra $mitra): void
    {
        if (! $mitra->aktif()) {
            throw new AppException(403, 'Mitra ini sedang nonaktif — hubungi petugas Wafi Mart.');
        }
        if (! $mitra->penyedia_jasa) {
            throw new AppException(403, 'Mitra ini bukan penyedia jasa Relax — hubungi petugas Wafi Mart.');
        }
    }
}
