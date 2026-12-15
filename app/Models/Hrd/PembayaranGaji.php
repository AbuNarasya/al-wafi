<?php

namespace App\Models\Hrd;

use App\Models\BankAccount;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pembayaran gaji bersih satu paket (HRD Fase 7a) — disiapkan HRD, dicatat keuangan.
 * Diolah lewat App\Services\Hrd\BayarGaji. `rincian` (cara rincian saja) TERBUKA bagi keuangan.
 */
class PembayaranGaji extends Model
{
    protected $table = 'hrd_pembayaran_gaji';

    public const CARA = [
        'rincian' => 'Cara A — rincian per orang ke bendahara',
        'berkas' => 'Cara B — berkas transfer dari HRD (keuangan melihat total)',
    ];

    public const STATUS = ['siap' => 'Siap dibayar', 'dibayar' => 'Dibayar', 'batal' => 'Ditarik'];

    protected $fillable = ['id_paket', 'cara', 'status', 'jumlah_orang', 'total', 'rincian', 'sidik', 'disiapkan_oleh',
        'disiapkan_pada', 'kode_coa_bank', 'tanggal_bayar', 'journal_entry_id', 'dibayar_oleh', 'dibayar_pada', 'riwayat'];

    protected $casts = [
        'rincian' => 'array', 'riwayat' => 'array', 'total' => 'integer', 'jumlah_orang' => 'integer',
        'disiapkan_pada' => 'datetime', 'dibayar_pada' => 'datetime', 'tanggal_bayar' => 'date:Y-m-d',
    ];

    public function paket(): BelongsTo
    {
        return $this->belongsTo(PaketGaji::class, 'id_paket');
    }

    public function penyiap(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disiapkan_oleh', 'id_pengguna');
    }

    public function pembayar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibayar_oleh', 'id_pengguna');
    }

    public function rekening(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'kode_coa_bank', 'kode_coa');
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** Tambah satu peristiwa ke riwayat (tanpa menyimpan). */
    public function catat(string $aksi, ?User $oleh, ?string $catatan = null): void
    {
        $r = $this->riwayat ?? [];
        $r[] = ['waktu' => now()->toDateTimeString(), 'aksi' => $aksi, 'oleh' => $oleh?->nama, 'catatan' => $catatan];
        $this->riwayat = $r;
    }
}
