<?php

namespace App\Models;

use App\Support\Audit\MencatatJejak;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * HEADER jurnal double-entry. Hanya punya created_at (tanpa updated_at).
 * Void = status 'void' + entry pembalik (reversal_of → entry asal).
 */
class JournalEntry extends Model
{
    use MencatatJejak;

    /** Kode modul hak akses — penyaring di layar Jejak Audit. */
    protected $jejakModul = 'journal';

    protected $table = 'journal_entries';

    // Tabel hanya punya created_at; matikan updated_at.
    public const UPDATED_AT = null;

    protected $fillable = [
        'referensi',
        'tanggal',
        'keterangan',
        'sumber_modul',
        'id_sumber',
        'status',
        'reversal_of',
        'id_pengguna',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    /**
     * Jam jurnal dicatat sampai detik. Bila tanggal jurnalnya bukan hari pencatatan
     * (bertanggal mundur/maju), tanggal catatnya ikut disebut agar jamnya tak menyesatkan.
     */
    public function waktuCatat(): ?string
    {
        if (! $this->created_at) {
            return null;
        }

        return $this->created_at->isSameDay($this->tanggal)
            ? $this->created_at->format('H:i:s')
            : 'dicatat '.$this->created_at->format('d M Y H:i:s');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'entry_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_of', 'id');
    }

    public function reversedBy(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'reversal_of', 'id');
    }
}
