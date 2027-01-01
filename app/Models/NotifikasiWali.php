<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kabar untuk SATU orang di sebuah keluarga (ayah/ibu/wali) — lihat KabarWali. */
class NotifikasiWali extends Model
{
    public const UPDATED_AT = null;

    /**
     * Kategori push yang bisa dipilih wali (keputusan user 21 Okt 2026). Urutan = urutan di layar Akun.
     * Laundry, akademik, pengumuman & kesehatan belum punya sumber kabar — pilihannya sudah tersedia supaya begitu fiturnya
     * ada, kabarnya langsung mengikuti pilihan wali.
     */
    public const KATEGORI = [
        'tagihan' => 'Tagihan dan pembayaran',
        'dompet' => 'Mutasi dompet santri',
        'laundry' => 'Progress laundry',
        'akademik' => 'Akademik dan kepengasuhan',
        'pengajuan' => 'Status pengajuan (perizinan, penarikan tabungan, kepulangan, dll.)',
        'pengumuman' => 'Pengumuman dan berita',
        'kesehatan' => 'Klinik dan kesehatan', // ditambahkan 21 Okt 2026; belum punya sumber kabar
        'lainnya' => 'Lainnya',
    ];

    /** Jenis kabar → kategori. Jenis yang tak terdaftar masuk "lainnya". */
    public const JENIS_KATEGORI = [
        'pembayaran_santri_ditolak' => 'tagihan', 'pembayaran_santri_diverifikasi' => 'tagihan',
        'online_lunas' => 'tagihan', 'midtrans_lunas' => 'tagihan', 'tagihan_terbit' => 'tagihan', 'pengingat_tagihan' => 'tagihan', 'va_dibatalkan' => 'tagihan', 'auto_debet' => 'tagihan',
        'donasi_diterima' => 'tagihan', 'donasi_ditolak' => 'tagihan',
        'topup_dompet_ditolak' => 'dompet', 'mutasi_dompet' => 'dompet',
        'tarik_tunai' => 'pengajuan', 'tarik_tabungan' => 'pengajuan', 'pengunduran_diri' => 'pengajuan', 'perizinan' => 'pengajuan', 'absensi_asrama' => 'akademik', 'klinik' => 'kesehatan',
        'laundry_selesai' => 'laundry', 'laundry_diserahkan' => 'laundry', 'laundry_kuota' => 'laundry', 'laundry_tertahan' => 'laundry',
    ];

    protected $table = 'notifikasi_wali';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (self $n) {
            // Mode terbatas masa uji coba (12 Nov 2026): wali biasa hanya menerima kabar berkas & data; kabar lain
            // TIDAK disimpan (berarti juga tak didorong ke HP). Akun uji tetap menerima semuanya.
            if (! \App\Services\PortalWali\PortalTerbatas::kabarBoleh($n->id_wali ? (int) $n->id_wali : null, $n->jenis)) {
                return false;
            }
            if (! $n->kategori || $n->kategori === 'lainnya') {
                $n->kategori = self::JENIS_KATEGORI[$n->jenis] ?? ($n->kategori ?: 'lainnya');
            }
        });
    }

    protected function casts(): array
    {
        return ['dibaca_pada' => 'datetime', 'didorong_pada' => 'datetime'];
    }
}
