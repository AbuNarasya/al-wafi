<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu struk penjualan kasir. Stok sudah keluar FIFO saat struk disimpan; jurnalnya
 * menyusul RINGKAS saat shift ditutup. Tak memakai MencatatJejak: ribuan struk sehari
 * akan membanjiri log audit — riwayatnya sudah utuh di tabel ini & kartu stok.
 */
class Penjualan extends Model
{
    public const SUMBER = 'Penjualan';

    protected $table = 'penjualan';

    protected $primaryKey = 'id_penjualan';

    protected $fillable = [
        'nomor', 'id_shift', 'kode_lokasi', 'waktu', 'metode', 'total', 'bayar', 'kembalian', 'hpp',
        'status', 'id_kasir', 'alasan_batal', 'dibatalkan_oleh', 'dibatalkan_pada',
        'diskon_struk', 'disetujui_oleh', 'alasan_diskon',
        'id_santri', 'uid_kartu', 'id_mutasi_dompet',
        // Kartu lewat penghubung (instans Wafi Mart): snapshot dari ERP Al Wafi.
        'nama_kartu', 'ref_dompet', 'sisa_saldo_kartu', 'ref_dompet_batal', 'kunci_klien',
        // 3 Des 2026: QRIS (nomor referensi), tempo (pelanggan + pengambil + tagihan), saldo pelanggan (karyawan).
        'ref_bayar', 'kode_customer', 'nama_pengambil', 'id_tagihan_tempo', 'id_mutasi_saldo',
    ];

    /** Label cara bayar untuk layar & struk. */
    public const METODE = ['tunai' => 'Tunai', 'dompet' => 'Kartu santri', 'qris' => 'QRIS', 'tempo' => 'Tempo', 'saldo' => 'Kartu saldo'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'kode_customer', 'kode_customer');
    }

    public function retur(): HasMany
    {
        return $this->hasMany(ReturPenjualan::class, 'id_penjualan', 'id_penjualan');
    }

    /**
     * Siapa pembelinya, untuk rekap per pelanggan: santri (kartu) dikenali dari uid kartunya, sisanya
     * "pembeli umum". Butuh relasi `santri` dimuat bila struknya dari kartu mode lokal.
     *
     * @return array{kunci:string, nama:string, jenis:string}
     */
    public function pelanggan(): array
    {
        if ($this->metode === 'dompet') {
            $nama = $this->santri?->nama ?? $this->nama_kartu;

            return ['kunci' => 'santri:'.($this->id_santri ?: $this->uid_kartu), 'nama' => $nama ?: 'Kartu '.$this->uid_kartu, 'jenis' => 'Santri'];
        }
        if ($this->kode_customer) {
            // Pelanggan terdaftar (kartu saldo karyawan / tempo): jenisnya dari jenis customer.
            $c = $this->customer;

            return ['kunci' => 'customer:'.$this->kode_customer, 'nama' => $c?->nama_customer ?? $this->kode_customer,
                'jenis' => $c?->jenis?->nama ?? 'Pelanggan'];
        }

        return ['kunci' => 'umum', 'nama' => 'Pembeli umum (tunai)', 'jenis' => 'Umum'];
    }

    /**
     * Rekap per pelanggan dari sekumpulan struk (yang batal dilewati) dan retur atasnya.
     *
     * @param  iterable<Penjualan>  $struk
     * @param  iterable<ReturPenjualan>  $retur  retur dengan relasi `penjualan` dimuat
     * @return list<array{nama:string, jenis:string, struk:int, total:float, retur:float, bersih:float}>
     */
    public static function rekapPelanggan(iterable $struk, iterable $retur = []): array
    {
        $rekap = [];
        foreach ($struk as $j) {
            if ($j->status === 'batal') {
                continue;
            }
            $p = $j->pelanggan();
            $rekap[$p['kunci']] ??= ['nama' => $p['nama'], 'jenis' => $p['jenis'], 'struk' => 0, 'total' => 0.0, 'retur' => 0.0];
            $rekap[$p['kunci']]['struk']++;
            $rekap[$p['kunci']]['total'] += (float) $j->total;
        }
        foreach ($retur as $r) {
            if (! $r->penjualan) {
                continue;
            }
            $p = $r->penjualan->pelanggan();
            $rekap[$p['kunci']] ??= ['nama' => $p['nama'], 'jenis' => $p['jenis'], 'struk' => 0, 'total' => 0.0, 'retur' => 0.0];
            $rekap[$p['kunci']]['retur'] += (float) $r->total;
        }
        $rekap = array_map(fn ($b) => $b + ['bersih' => $b['total'] - $b['retur']], array_values($rekap));
        // Pembeli umum di bawah; sisanya menurut nilai belanja terbesar.
        usort($rekap, fn ($a, $b) => [$a['jenis'] === 'Umum', -$a['bersih'], $a['nama']] <=> [$b['jenis'] === 'Umum', -$b['bersih'], $b['nama']]);

        return $rekap;
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'id_santri', 'id');
    }

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime', 'dibatalkan_pada' => 'datetime',
            'total' => 'decimal:2', 'bayar' => 'decimal:2', 'kembalian' => 'decimal:2', 'hpp' => 'decimal:2',
            'diskon_struk' => 'decimal:2',
        ];
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh', 'id_pengguna');
    }

    public function details(): HasMany
    {
        return $this->hasMany(PenjualanDetail::class, 'id_penjualan', 'id_penjualan')->orderBy('id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(ShiftKasir::class, 'id_shift', 'id_shift');
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_kasir', 'id_pengguna');
    }
}
