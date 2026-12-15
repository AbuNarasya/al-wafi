<?php

namespace App\Models\Hrd;

use App\Models\BankAccount;
use App\Models\JournalEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Setoran PPh 21 / iuran BPJS satu paket gaji (HRD Fase 7b). Diolah lewat App\Services\Hrd\SetoranGaji.
 * Angkanya total sebulan (tanpa angka per orang) — terbuka bagi keuangan.
 */
class SetoranGaji extends Model
{
    protected $table = 'hrd_setoran_gaji';

    public const JENIS = [
        'pph21' => 'PPh 21',
        'bpjs_kesehatan' => 'BPJS Kesehatan',
        'bpjs_ketenagakerjaan' => 'BPJS Ketenagakerjaan',
    ];

    /** Tanggal jatuh tempo di bulan sesudah masa gaji. */
    public const JATUH_TEMPO = ['pph21' => 15, 'bpjs_kesehatan' => 10, 'bpjs_ketenagakerjaan' => 15];

    public const STATUS = [
        'tagihan' => 'Menunggu tagihan dari HRD',
        'penyesuaian' => 'Selisih menunggu persetujuan',
        'siap' => 'Siap disetor',
        'disetor' => 'Disetor',
    ];

    protected $fillable = ['id_paket', 'jenis', 'status', 'utang', 'tagihan', 'tagihan_oleh', 'tagihan_pada', 'catatan_tagihan',
        'penyesuaian_journal_id', 'penyesuaian_oleh', 'penyesuaian_pada', 'kode_coa_bank', 'tanggal_setor', 'bukti',
        'journal_entry_id', 'disetor_oleh', 'disetor_pada', 'riwayat'];

    protected $casts = [
        'utang' => 'integer', 'tagihan' => 'integer', 'riwayat' => 'array',
        'tagihan_pada' => 'datetime', 'penyesuaian_pada' => 'datetime', 'disetor_pada' => 'datetime', 'tanggal_setor' => 'date:Y-m-d',
    ];

    /** Program BPJS (AturanBpjs::PROGRAM) → badan penagihnya. */
    public static function badan(string $program): string
    {
        return $program === 'kesehatan' ? 'bpjs_kesehatan' : 'bpjs_ketenagakerjaan';
    }

    public function paket(): BelongsTo
    {
        return $this->belongsTo(PaketGaji::class, 'id_paket');
    }

    public function pengisiTagihan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tagihan_oleh', 'id_pengguna');
    }

    public function penyetor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetor_oleh', 'id_pengguna');
    }

    public function rekening(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'kode_coa_bank', 'kode_coa');
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function jurnalPenyesuaian(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'penyesuaian_journal_id');
    }

    public function bpjs(): bool
    {
        return $this->jenis !== 'pph21';
    }

    /** Selisih tagihan asli − hasil payroll (null bila tagihan belum diisi). */
    public function selisih(): ?int
    {
        return $this->tagihan === null ? null : $this->tagihan - $this->utang;
    }

    /** Nominal yang disetor: tagihan asli (BPJS) atau utang (PPh 21). */
    public function nominalSetor(): int
    {
        return $this->tagihan ?? $this->utang;
    }

    public function jatuhTempo(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->paket->periode)->startOfMonth()->addMonth()->day(self::JATUH_TEMPO[$this->jenis]);
    }

    public function terlambat(): bool
    {
        return $this->status !== 'disetor' && now()->startOfDay()->gt($this->jatuhTempo());
    }

    /** Tambah satu peristiwa ke riwayat (tanpa menyimpan). */
    public function catat(string $aksi, ?User $oleh, ?string $catatan = null): void
    {
        $r = $this->riwayat ?? [];
        $r[] = ['waktu' => now()->toDateTimeString(), 'aksi' => $aksi, 'oleh' => $oleh?->nama, 'catatan' => $catatan];
        $this->riwayat = $r;
    }
}
