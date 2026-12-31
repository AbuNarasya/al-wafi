<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\CompanySettings;
use App\Models\DokumenTitipan;
use App\Models\Inventory;
use App\Models\LokasiPersediaan;
use App\Models\MutasiPersediaan;
use App\Models\SetoranKonsinyasi;
use App\Models\Vendor;
use App\Services\Ledger\DocNumber;
use App\Services\Ledger\InventoryMovement;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * KONSINYASI Wafi Mart (keputusan user 30 Nov 2026) — lihat migrasi 000125 untuk alur jurnalnya.
 *
 *   barang titipan  — akun persediaannya DIPAKSA = Hutang Konsinyasi; penitip & harga titip tetap per barang.
 *                     Status titipan, penitip, & harga titip tak boleh diubah selama stoknya masih ada.
 *   terima/kembali  — dokumen titipan: stok masuk/keluar pada harga titip, TANPA jurnal.
 *   setoran         — mutasi BERJURNAL barang titipan penitip itu yang belum disetor, s.d. tanggal tertentu:
 *                     keluar (terjual, hilang, dipakai) menambah, masuk (retur pembeli, lebih opname) mengurangi.
 *                     Disusun otomatis pada hari setor penitip (jadwalnya per vendor) ATAU manual; satu draf per penitip.
 *   terbitkan       — draf → invoice vendor (D Hutang Konsinyasi / K Hutang Usaha), lalu dibayar lewat Kas Keluar.
 *                     Invoice di-void → setoran batal & penjualannya kembali bisa disetor.
 */
class KonsinyasiService
{
    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Ahad'];

    public static function akunHutang(): string
    {
        return CompanySettings::query()->value('kode_coa_hutang_konsinyasi')
            ?: throw new AppException(422, 'Akun Hutang Konsinyasi belum diatur di Pengaturan Perusahaan.');
    }

    /**
     * Rapikan isian titipan dari formulir barang (dipanggil InventoryController sebelum menyimpan).
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    public function rapikanBarang(array $data, ?Inventory $lama): array
    {
        $titip = (bool) ($data['konsinyasi'] ?? false);
        if ($lama && Money::gtZero(InventoryMovement::stok($lama->kode_persediaan), 4)) {
            $berubah = $titip !== (bool) $lama->konsinyasi
                || ($titip && (($data['kode_vendor_penitip'] ?? null) !== $lama->kode_vendor_penitip
                    || ! Money::eq($data['harga_titip'] ?? '0', $lama->harga_titip ?? '0')));
            if ($berubah) {
                throw new AppException(422, 'Status titipan, penitip, dan harga titip tak bisa diubah selama barang ini masih berstok — kembalikan/habiskan stoknya dulu.');
            }
        }
        if (! $titip) {
            return [...$data, 'konsinyasi' => false, 'kode_vendor_penitip' => null, 'harga_titip' => null];
        }
        if (empty($data['kode_vendor_penitip']) || ! Vendor::whereKey($data['kode_vendor_penitip'])->exists()) {
            throw new AppException(422, 'Barang titipan wajib menyebut penitipnya (vendor).');
        }
        if (! isset($data['harga_titip']) || ! Money::gtZero($data['harga_titip'])) {
            throw new AppException(422, 'Barang titipan wajib punya harga titip (yang dibayar ke penitip per satuan dasar).');
        }

        return [...$data, 'konsinyasi' => true, 'kode_coa' => self::akunHutang()];
    }

    /**
     * Penerimaan (`terima`) atau pengembalian (`kembali`) titipan.
     *
     * @param  array{jenis:string, kode_vendor:string, kode_lokasi:string, tanggal:string, keterangan?:?string,
     *               details:list<array{kode_persediaan:string, kuantiti:string|int|float}>}  $in
     */
    public function catatDokumen(array $in, int $idPengguna): DokumenTitipan
    {
        $jenis = $in['jenis'];
        if (! isset(DokumenTitipan::JENIS[$jenis])) {
            throw new AppException(422, 'Jenis dokumen titipan tidak dikenal.');
        }
        $vendor = Vendor::find($in['kode_vendor']) ?? throw new AppException(422, 'Penitip tidak ditemukan.');
        if (! LokasiPersediaan::whereKey($in['kode_lokasi'])->where('status', 'aktif')->exists()) {
            throw new AppException(422, 'Lokasi tidak ditemukan atau nonaktif.');
        }
        $baris = [];
        foreach ($in['details'] as $i => $d) {
            $no = $i + 1;
            $item = Inventory::find($d['kode_persediaan'] ?? '') ?? throw new AppException(422, "Baris {$no}: barang tidak ditemukan.");
            if (! $item->konsinyasi) {
                throw new AppException(422, "Baris {$no}: {$item->nama_persediaan} bukan barang titipan.");
            }
            if ($item->kode_vendor_penitip !== $vendor->kode_vendor) {
                throw new AppException(422, "Baris {$no}: {$item->nama_persediaan} dititipkan oleh penitip lain.");
            }
            if (! Money::gtZero($d['kuantiti'] ?? 0, 4)) {
                throw new AppException(422, "Baris {$no}: jumlah harus lebih dari nol.");
            }
            $baris[] = ['item' => $item, 'kuantiti' => Money::of($d['kuantiti'], 4)];
        }
        if ($baris === []) {
            throw new AppException(422, 'Isi minimal satu barang.');
        }

        return DB::transaction(function () use ($in, $jenis, $vendor, $baris, $idPengguna) {
            $awalan = $jenis === 'terima' ? 'TTP' : 'KTP';
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('dokumen-titipan-'.$awalan)]);
            $base = DocNumber::docBase($awalan, $in['tanggal']);
            $dok = DokumenTitipan::create([
                'nomor' => DocNumber::nextDocNumber($base, DokumenTitipan::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor')),
                'jenis' => $jenis, 'kode_vendor' => $vendor->kode_vendor, 'kode_lokasi' => $in['kode_lokasi'], 'tanggal' => $in['tanggal'],
                'keterangan' => trim((string) ($in['keterangan'] ?? '')) ?: null, 'dibuat_oleh' => $idPengguna,
            ]);
            foreach ($baris as $b) {
                $umum = ['kode_persediaan' => $b['item']->kode_persediaan, 'kode_lokasi' => $in['kode_lokasi'], 'kuantiti' => $b['kuantiti'],
                    'tanggal' => $in['tanggal'], 'sumber_modul' => DokumenTitipan::SUMBER, 'sumber_ref' => $dok->nomor,
                    'keterangan' => DokumenTitipan::JENIS[$jenis].' — '.$vendor->nama_vendor, 'id_pengguna' => $idPengguna];
                $mutasi = $jenis === 'terima'
                    ? InventoryMovement::masuk([...$umum, 'alasan' => 'titipan', 'nilai' => Money::kali($b['kuantiti'], $b['item']->harga_titip)])
                    : InventoryMovement::keluar([...$umum, 'alasan' => 'kembali_titipan']);
                $dok->details()->create(['kode_persediaan' => $b['item']->kode_persediaan, 'kuantiti' => $b['kuantiti'],
                    'harga_titip' => $jenis === 'terima' ? $b['item']->harga_titip : bcdiv($mutasi->nilai, $b['kuantiti'], 2),
                    'nilai' => $mutasi->nilai]);
            }

            return $dok->load('details');
        });
    }

    public function batalDokumen(DokumenTitipan $dok, string $alasan, int $idPengguna): void
    {
        if ($dok->status !== 'aktif') {
            throw new AppException(422, "{$dok->nomor} sudah dibatalkan.");
        }
        if (trim($alasan) === '') {
            throw new AppException(422, 'Alasan pembatalan wajib diisi.');
        }
        DB::transaction(function () use ($dok, $alasan, $idPengguna) {
            // Barang titipan yang sudah terjual/berpindah tak bisa ditarik — mesin FIFO menolak dengan pesannya sendiri.
            InventoryMovement::batalkanDokumen(DokumenTitipan::SUMBER, $dok->nomor, $idPengguna);
            $dok->update(['status' => 'batal', 'alasan_batal' => trim($alasan)]);
        });
    }

    /**
     * Mutasi berjurnal barang titipan penitip ini yang belum disetor, s.d. tanggal. Pindah lokasi (`transfer`) dikecualikan:
     * transfer beda unit juga berjurnal, dan dulu barang masuk di toko tujuan terbaca sebagai retur yang mengurangi
     * hak penitip (audit 31 Des 2026). Yang hilang di jalan beralasan `kehilangan`, jadi tetap dibayar.
     */
    private function mutasiBelumDisetor(string $kodeVendor, string $sampai)
    {
        return MutasiPersediaan::query()
            ->whereIn('kode_persediaan', Inventory::where('konsinyasi', true)->where('kode_vendor_penitip', $kodeVendor)->pluck('kode_persediaan'))
            ->whereNotNull('journal_entry_id')->whereNull('id_setoran_konsinyasi')
            ->where('alasan', '!=', 'transfer')->where('tanggal', '<=', $sampai)->orderBy('id');
    }

    /** Pratinjau nilai yang belum disetor (layar Setoran). */
    public function belumDisetor(string $kodeVendor, string $sampai): string
    {
        return Money::of($this->mutasiBelumDisetor($kodeVendor, $sampai)->get(['arah', 'nilai'])
            ->reduce(fn ($s, $m) => $m->arah === 'keluar' ? Money::add($s, $m->nilai) : Money::sub($s, $m->nilai), '0'));
    }

    /** Susun draf setoran. Null bila tak ada yang perlu disetor. */
    public function susunSetoran(string $kodeVendor, string|CarbonInterface $sampai, ?int $idPengguna, bool $otomatis = false): ?SetoranKonsinyasi
    {
        $sampai = Carbon::parse($sampai)->toDateString();
        $vendor = Vendor::find($kodeVendor) ?? throw new AppException(422, 'Penitip tidak ditemukan.');

        return DB::transaction(function () use ($vendor, $sampai, $idPengguna, $otomatis) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('setoran-konsinyasi-'.$vendor->kode_vendor)]);
            if ($ada = SetoranKonsinyasi::where('kode_vendor', $vendor->kode_vendor)->where('status', 'draf')->value('nomor')) {
                throw new AppException(422, "Masih ada draf setoran {$ada} untuk {$vendor->nama_vendor} — terbitkan atau batalkan dulu.");
            }
            $mutasi = $this->mutasiBelumDisetor($vendor->kode_vendor, $sampai)->lockForUpdate()->get();
            $per = [];
            foreach ($mutasi as $m) {
                $p = $per[$m->kode_persediaan] ?? ['kuantiti' => '0', 'nilai' => '0'];
                $per[$m->kode_persediaan] = $m->arah === 'keluar'
                    ? ['kuantiti' => Money::add($p['kuantiti'], $m->kuantiti, 4), 'nilai' => Money::add($p['nilai'], $m->nilai)]
                    : ['kuantiti' => Money::sub($p['kuantiti'], $m->kuantiti, 4), 'nilai' => Money::sub($p['nilai'], $m->nilai)];
            }
            $total = array_reduce($per, fn ($s, $p) => Money::add($s, $p['nilai']), '0');
            if (! Money::gtZero($total)) {
                return null;
            }

            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('setoran-konsinyasi-nomor')]);
            $base = DocNumber::docBase('SKN', $sampai);
            $s = SetoranKonsinyasi::create([
                'nomor' => DocNumber::nextDocNumber($base, SetoranKonsinyasi::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor')),
                'kode_vendor' => $vendor->kode_vendor, 'sampai_tanggal' => $sampai, 'total' => $total, 'status' => 'draf',
                'otomatis' => $otomatis, 'dibuat_oleh' => $idPengguna,
            ]);
            foreach ($per as $kode => $p) {
                if (! Money::isZero($p['nilai']) || ! Money::isZero($p['kuantiti'], 4)) {
                    $s->details()->create(['kode_persediaan' => $kode, 'kuantiti' => $p['kuantiti'], 'nilai' => $p['nilai']]);
                }
            }
            MutasiPersediaan::whereIn('id', $mutasi->pluck('id'))->update(['id_setoran_konsinyasi' => $s->id]);

            return $s;
        });
    }

    /** Draf → invoice vendor: D Hutang Konsinyasi / K Hutang Usaha. */
    public function terbitkan(SetoranKonsinyasi $s, string $tanggal, string $kodeCoaHutang, int $idPengguna): SetoranKonsinyasi
    {
        return DB::transaction(function () use ($s, $tanggal, $kodeCoaHutang, $idPengguna) {
            $s = SetoranKonsinyasi::with('vendor')->lockForUpdate()->findOrFail($s->id);
            if ($s->status !== 'draf') {
                throw new AppException(422, "Setoran {$s->nomor} bukan draf lagi.");
            }
            $unit = CompanySettings::query()->value('kode_unit_neraca') ?: throw new AppException(422, 'Unit Penampung Neraca belum diatur di Pengaturan Perusahaan.');
            $hari = $s->vendor->metode_pembayaran === 'termin' ? (int) $s->vendor->termin_hari : 0;
            $inv = (new InvoiceService)->create([
                'nomor_invoice' => $s->nomor, 'tanggal_invoice' => $tanggal,
                'tanggal_jatuh_tempo' => Carbon::parse($tanggal)->addDays($hari)->toDateString(),
                'kode_vendor' => $s->kode_vendor, 'kode_unit' => $unit, 'kode_coa_hutang' => $kodeCoaHutang,
                'keterangan' => "Setoran konsinyasi {$s->nomor} — {$s->vendor->nama_vendor} s.d. ".$s->sampai_tanggal->format('d/m/Y'),
                'details' => [['kode_coa' => self::akunHutang(), 'kuantiti' => 1, 'harga_satuan' => $s->total,
                    'keterangan' => "Barang titipan laku s.d. ".$s->sampai_tanggal->format('d/m/Y')]],
            ], $idPengguna);
            $s->update(['status' => 'terbit', 'id_invoice' => $inv->id_invoice, 'diterbitkan_oleh' => $idPengguna, 'diterbitkan_pada' => now()]);

            return $s;
        });
    }

    public function batalSetoran(SetoranKonsinyasi $s, string $alasan): void
    {
        DB::transaction(function () use ($s, $alasan) {
            $s = SetoranKonsinyasi::lockForUpdate()->findOrFail($s->id);
            if ($s->status !== 'draf') {
                throw new AppException(422, $s->status === 'terbit'
                    ? "Setoran {$s->nomor} sudah jadi invoice — batalkan lewat void invoicenya." : "Setoran {$s->nomor} sudah dibatalkan.");
            }
            $this->lepas($s, $alasan);
        });
    }

    /** Dipanggil InvoiceService::void. */
    public function lepasDariInvoice(int $idInvoice, string $alasan): void
    {
        $s = SetoranKonsinyasi::where('id_invoice', $idInvoice)->where('status', 'terbit')->lockForUpdate()->first();
        if ($s) {
            $this->lepas($s, 'Invoice di-void: '.$alasan);
        }
    }

    private function lepas(SetoranKonsinyasi $s, string $alasan): void
    {
        MutasiPersediaan::where('id_setoran_konsinyasi', $s->id)->update(['id_setoran_konsinyasi' => null]);
        $s->update(['status' => 'batal', 'alasan_batal' => trim($alasan) ?: null]);
    }

    /** Hari setor penitip jatuh pada tanggal ini? */
    public static function hariSetor(Vendor $v, CarbonInterface $tgl): bool
    {
        return match ($v->konsinyasi_periode) {
            'mingguan' => $tgl->dayOfWeekIso === (int) $v->konsinyasi_hari,
            'bulanan' => $tgl->day === (int) $v->konsinyasi_hari,
            default => false,
        };
    }

    /**
     * Jadwal harian: pada hari setor tiap penitip, susun draf s.d. KEMARIN (penjualan hari ini masih berjalan).
     *
     * @return list<string> nomor setoran yang tersusun
     */
    public function jalankanJadwal(?CarbonInterface $hari = null): array
    {
        $hari ??= now();
        $hasil = [];
        foreach (Vendor::whereNotNull('konsinyasi_periode')->where('status', 'aktif')->get() as $v) {
            if (! self::hariSetor($v, $hari) || SetoranKonsinyasi::where('kode_vendor', $v->kode_vendor)->where('status', 'draf')->exists()) {
                continue;
            }
            if ($s = $this->susunSetoran($v->kode_vendor, $hari->copy()->subDay(), null, true)) {
                $hasil[] = $s->nomor;
            }
        }

        return $hasil;
    }
}
