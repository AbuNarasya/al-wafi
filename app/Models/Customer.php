<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Master customer. */
class Customer extends Model
{
    protected $table = 'customers';

    protected $primaryKey = 'kode_customer';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'kode_customer',
        'nama_customer',
        'kode_jenis_customer',
        'kode_coa_pendapatan',
        'kode_coa_piutang',
        'alamat',
        'telepon',
        'email',
        'status',
        // Kasir Wafi Mart (3 Des 2026): tempo & kartu saldo. `saldo`, `pin_hash`, `pin_gagal` sengaja TAK fillable —
        // hanya diubah lewat SaldoPelangganService (di bawah kunci baris).
        'boleh_tempo',
        'batas_tempo',
        'uid_kartu',
        'kartu_diblokir',
        'batas_harian',
    ];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return [
            'boleh_tempo' => 'boolean', 'kartu_diblokir' => 'boolean', 'batas_tempo' => 'decimal:2',
            'saldo' => 'decimal:2', 'batas_harian' => 'decimal:2', 'pin_terkunci_sampai' => 'datetime',
        ];
    }

    public function jenis(): BelongsTo
    {
        return $this->belongsTo(CustomerType::class, 'kode_jenis_customer', 'kode_jenis_customer');
    }
}
