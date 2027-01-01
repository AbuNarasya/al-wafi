<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Buku besar mutasi dompet. Perpindahan antar-dompet = 2 baris (id_pasangan). */
class MutasiDompet extends Model
{
    use Concerns\DicatatStafAtauWali;

    protected $table = 'mutasi_dompet';

    protected $guarded = ['id'];

    /**
     * Nomor mutasi berikutnya, mis. DMP-2701-0661. Angkanya dari penghitung database yang menerus antar bulan: tak pernah
     * habis, tak pernah berebut antar transaksi, dan tak membuat kasir saling menunggu. Transaksi yang batal
     * meninggalkan nomor kosong — wajar.
     */
    public static function nomorBaru(string|\Carbon\CarbonInterface $tanggal): string
    {
        $urut = (string) \Illuminate\Support\Facades\DB::scalar("SELECT nextval('nomor_mutasi_dompet_seq')");

        return \App\Services\Ledger\DocNumber::docBase('DMP', $tanggal).str_pad($urut, 4, '0', STR_PAD_LEFT);
    }

    protected static function booted(): void
    {
        // Kabar & push ke keluarga atas mutasi uang saku anak (kategori "dompet") — SESUDAH transaksinya tersimpan,
        // sehingga mutasi yang tergulung tak pernah dikabarkan, dan kegagalan kabar tak menggagalkan uangnya.
        static::saved(function (self $m) {
            // Saldo pindahan masuk serentak untuk ratusan keluarga; cukup terbaca di riwayat, tanpa kabar satu-satu.
            if ($m->jenis === 'saldo_awal' || $m->pemilik !== 'santri' || $m->status !== 'terverifikasi' || ! ($m->wasRecentlyCreated || $m->wasChanged('status'))) {
                return;
            }
            \Illuminate\Support\Facades\DB::afterCommit(function () use ($m) {
                try {
                    \App\Services\PortalWali\KabarKeluarga::mutasiDompet($m);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        });
    }

    public function pemverifikasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh', 'id_pengguna');
    }

    protected function casts(): array
    {
        return [
            'saldo_awal' => 'boolean',
            'nominal' => 'decimal:2',
            'saldo_setelah' => 'decimal:2',
            'tanggal' => 'date',
            'diverifikasi_pada' => 'datetime',
        ];
    }
}
