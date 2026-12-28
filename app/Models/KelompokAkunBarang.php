<?php

namespace App\Models;

use App\Support\Audit\MencatatJejak;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kelompok akun barang (28 Des 2026): tiga akun pembukuan yang diatur keuangan SEKALI, lalu dipakai banyak barang.
 * Petugas yang memasukkan barang hanya memilih kelompoknya. Akunnya disalin ke tiap barang (kasir/PO/opname membaca
 * dari barang), dan ikut diperbarui bila kelompoknya diubah — [[App\Http\Controllers\KelompokAkunBarangController]].
 */
class KelompokAkunBarang extends Model
{
    use MencatatJejak;

    protected $jejakModul = 'kelompok-akun-barang';

    protected $table = 'kelompok_akun_barang';

    protected $primaryKey = 'kode';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['kode', 'nama', 'kode_coa', 'kode_coa_beban', 'kode_coa_selisih', 'bawaan', 'status'];

    protected function casts(): array
    {
        return ['bawaan' => 'boolean'];
    }

    public function barang(): HasMany
    {
        return $this->hasMany(Inventory::class, 'kode_kelompok', 'kode');
    }

    public function akunPersediaan(): BelongsTo
    {
        return $this->belongsTo(CoaDetail::class, 'kode_coa', 'kode_coa');
    }

    public function akunBeban(): BelongsTo
    {
        return $this->belongsTo(CoaDetail::class, 'kode_coa_beban', 'kode_coa');
    }

    public function akunSelisih(): BelongsTo
    {
        return $this->belongsTo(CoaDetail::class, 'kode_coa_selisih', 'kode_coa');
    }

    /** Kode kelompok yang terpilih sendiri di barang baru. */
    public static function kodeBawaan(): ?string
    {
        return self::where('bawaan', true)->where('status', 'aktif')->value('kode');
    }

    /** kode => nama, untuk dropdown. `$dipakai` = kelompok nonaktif yang masih dipakai barang yang sedang diubah. */
    public static function pilihan(?string $dipakai = null): array
    {
        return self::where(fn ($q) => $q->where('status', 'aktif')->when($dipakai, fn ($w) => $w->orWhere('kode', $dipakai)))
            ->orderByDesc('bawaan')->orderBy('nama')->pluck('nama', 'kode')->all();
    }

    /** Kolom barang yang ditentukan kelompok ini. */
    public function kolomBarang(): array
    {
        return ['kode_kelompok' => $this->kode, 'kode_coa' => $this->kode_coa,
            'kode_coa_beban' => $this->kode_coa_beban, 'kode_coa_selisih' => $this->kode_coa_selisih];
    }
}