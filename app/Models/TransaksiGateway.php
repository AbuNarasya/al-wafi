<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pesanan pembayaran online (DOKU Checkout, Virtual Account) dari Portal Wali.
 * Pesanan sendiri tak pernah menyentuh buku besar — lihat App\Services\PembayaranOnline\PembayaranOnline.
 */
class TransaksiGateway extends Model
{
    protected $table = 'transaksi_gateway';

    protected $guarded = ['id'];

    public const LABEL_STATUS = [
        'menunggu' => 'Menunggu pembayaran', 'lunas' => 'Lunas', 'kedaluwarsa' => 'Kedaluwarsa',
        'gagal' => 'Gagal', 'batal' => 'Dibatalkan',
    ];

    public const LABEL_BANK = [
        'bca' => 'BCA', 'bni' => 'BNI', 'bri' => 'BRI', 'mandiri' => 'Mandiri', 'permata' => 'Permata',
        'bsi' => 'BSI', 'cimb' => 'CIMB Niaga', 'danamon' => 'Danamon', 'btn' => 'BTN', 'doku' => 'DOKU',
        'bjb' => 'BJB',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'decimal:2', 'biaya' => 'decimal:2', 'total' => 'decimal:2', 'potongan' => 'decimal:2',
            'potongan_lunas' => 'decimal:2', 'kedaluwarsa_pada' => 'datetime', 'dibayar_pada' => 'datetime', 'notifikasi_pada' => 'datetime',
        ];
    }

    public function wali(): BelongsTo
    {
        return $this->belongsTo(Wali::class, 'id_wali');
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(TagihanSantri::class, 'id_tagihan');
    }

    /** Rincian tagihan untuk pesanan `bayar_kelompok`. */
    public function programDonasi(): BelongsTo
    {
        return $this->belongsTo(ProgramDonasi::class, 'id_program_donasi');
    }

    public function rincian(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TransaksiGatewayTagihan::class, 'id_transaksi')->orderBy('id');
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(PembayaranSantri::class, 'id_pembayaran');
    }

    public function mutasi(): BelongsTo
    {
        return $this->belongsTo(MutasiDompet::class, 'id_mutasi');
    }

    public function labelStatus(): string
    {
        return self::LABEL_STATUS[$this->status] ?? $this->status;
    }

    /** Nomor yang diketik wali: untuk VA BSI didahului kode institusi (bila diatur), yang tak ikut dikirim ke Maja. */
    public function nomorVaTampil(): ?string
    {
        return $this->penyedia === 'bsi' && $this->nomor_va ? PengaturanVaBsi::kini()->awalan_tampil.$this->nomor_va : $this->nomor_va;
    }

    /**
     * Nomor tujuan untuk transfer dari bank LAIN ke VA BSI: 900 + kode institusi + nomor VA (terbukti lewat transfer
     * sungguhan 30 Des 2026). Kode institusi BPI selalu 4 angka; belum diatur → tak ditampilkan.
     */
    public function nomorVaBankLain(): ?string
    {
        $kode = $this->penyedia === 'bsi' && $this->nomor_va ? (string) PengaturanVaBsi::kini()->awalan_tampil : '';

        return strlen($kode) === 4 ? '900'.$kode.$this->nomor_va : null;
    }

    public function labelBank(): ?string
    {
        return $this->bank ? (self::LABEL_BANK[$this->bank] ?? strtoupper($this->bank)) : null;
    }
}
