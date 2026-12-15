<?php

namespace App\Models\Hrd;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jejak pengiriman slip gaji lewat email (HRD Fase 8b) — alamat hanya disimpan tersamar. */
class KirimanSlip extends Model
{
    protected $table = 'hrd_kiriman_slip';

    public $timestamps = false;

    protected $fillable = ['id_slip', 'kode_karyawan', 'email_samaran', 'status', 'pesan', 'dikirim_oleh', 'dikirim_pada'];

    protected $casts = ['dikirim_pada' => 'datetime'];

    public function slip(): BelongsTo
    {
        return $this->belongsTo(SlipGaji::class, 'id_slip');
    }

    public function pengirim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikirim_oleh', 'id_pengguna');
    }
}
