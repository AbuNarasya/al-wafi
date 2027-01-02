<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu berkas rekening koran yang diunggah — lihat App\Services\Modules\RekeningKoranService. */
class RekeningKoran extends Model
{
    protected $table = 'rekening_koran';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dari' => 'date', 'sampai' => 'date', 'saldo_awal' => 'decimal:2', 'saldo_akhir' => 'decimal:2'];
    }

    public function rekening(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'kode_rekening', 'kode_coa');
    }

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh', 'id_pengguna');
    }

    /** Baris rekening ini dalam rentang tanggal berkasnya — termasuk yang pertama kali masuk lewat berkas lain. */
    public function baris()
    {
        return RekeningKoranBaris::where('kode_rekening', $this->kode_rekening)
            ->whereDate('waktu', '>=', $this->dari->toDateString())->whereDate('waktu', '<=', $this->sampai->toDateString());
    }
}
