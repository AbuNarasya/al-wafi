<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Uang masuk yang pemiliknya belum diketahui — lihat App\Services\Modules\KasBelumJelasService. */
class KasBelumJelas extends Model
{
    protected $table = 'kas_belum_jelas';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'aktif'];

    /** Lebih lama dari ini, barisnya ditandai di layar. */
    public const HARI_LAMA = 7;

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'nominal' => 'decimal:2', 'sisa' => 'decimal:2'];
    }

    /** Masih ada uang yang belum bertuan. */
    public function scopeTerbuka($q)
    {
        return $q->where('status', 'aktif')->where('sisa', '>', 0);
    }

    public function mutasi(): HasMany
    {
        return $this->hasMany(MutasiKasBelumJelas::class, 'id_kas')->orderBy('id');
    }

    public function rekening(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'kode_rekening', 'kode_coa');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_pengguna');
    }

    /** "02/01/2027 14:05:33" — waktunya teks bebas, ditampilkan seperti disalin dari rekening koran. */
    public function waktuMasuk(): string
    {
        return $this->tanggal->format('d/m/Y').($this->waktu ? " {$this->waktu}" : '');
    }

    /** Deskripsi bank secukupnya, untuk kalimat jurnal & peringatan. */
    public function ringkas(): string
    {
        return \Illuminate\Support\Str::limit((string) $this->deskripsi, 120);
    }

    public function umur(): int
    {
        return (int) $this->tanggal->diffInDays(now()->startOfDay());
    }

    public function keadaan(): string
    {
        return match (true) {
            $this->status === 'void' => 'Void',
            Money::isZero($this->sisa) => 'Selesai',
            Money::eq($this->sisa, $this->nominal) => 'Belum dimutasikan',
            default => 'Sebagian',
        };
    }
}
