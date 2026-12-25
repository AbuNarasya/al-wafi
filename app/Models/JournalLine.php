<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BARIS jurnal. debet/kredit Decimal(18,2), kuantiti Decimal(18,4). Tanpa
 * timestamps. Dimensi kode_bagian, kode_unit & kode_dana melekat di baris —
 * satu dokumen bisa membebani dua bagian, dua unit, atau dua dana sekaligus.
 */
class JournalLine extends Model
{
    protected $table = 'journal_lines';

    public $timestamps = false;

    protected $fillable = [
        'entry_id',
        'kode_coa',
        'nama_coa',
        'debet',
        'kredit',
        'keterangan',
        'kode_persediaan',
        'kuantiti',
        'kode_bagian',
        'kode_unit',
        'kode_dana',
    ];

    protected function casts(): array
    {
        return [
            'debet' => 'decimal:2',
            'kredit' => 'decimal:2',
            'kuantiti' => 'decimal:4',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'entry_id', 'id');
    }

    public function coa(): BelongsTo
    {
        return $this->belongsTo(CoaDetail::class, 'kode_coa', 'kode_coa');
    }

    /**
     * Nama akun untuk tampilan: salinan saat posting (`nama_coa`) bila ada,
     * kalau kosong diambil dari daftar akun. Banyak jurnal otomatis (DOKU,
     * dompet, dll.) dulu diposting tanpa salinan nama. Muat `lines.coa`.
     */
    public function namaAkun(): ?string
    {
        $nama = trim((string) $this->nama_coa);

        return $nama !== '' ? $nama : $this->coa?->nama_coa;
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'kode_unit', 'kode_unit');
    }

    public function bagian(): BelongsTo
    {
        return $this->belongsTo(Bagian::class, 'kode_bagian', 'kode_bagian');
    }
}
