<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pemindahan (sebagian) uang yang belum teridentifikasi ke pemiliknya. */
class MutasiKasBelumJelas extends Model
{
    protected $table = 'mutasi_kas_belum_jelas';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'aktif', 'entry_ids' => '[]'];

    public const TUJUAN = ['tagihan' => 'Tagihan santri', 'dompet' => 'Dompet Wali', 'donasi' => 'Program Donasi',
        'akun' => 'Akun lain', 'kembali' => 'Dikembalikan ke pengirim', 'bukti' => 'Bukti transfer wali'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'nominal' => 'decimal:2', 'entry_ids' => 'array'];
    }

    public function kas(): BelongsTo
    {
        return $this->belongsTo(KasBelumJelas::class, 'id_kas');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh', 'id_pengguna');
    }
}
