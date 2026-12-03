<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan perusahaan — baris tunggal (singleton, id=1).
 * Hanya punya kolom updated_at (tanpa created_at).
 */
class CompanySettings extends Model
{
    protected $table = 'company_settings';

    public $incrementing = false;

    protected $keyType = 'int';

    public const CREATED_AT = null;

    protected $fillable = [
        'id',
        'nama_perusahaan',
        'jenis_perusahaan',
        'alamat',
        'telepon',
        'email',
        'npwp',
        'mata_uang',
        'periode_awal_pembukuan',
        'kupon_makan_orang',
        'perhatian_kartu_ujian',
        'bulan_awal_anggaran',
        'topup_tunai_dompet_santri',
        'kode_unit_neraca',
        'kode_coa_grni',
        'kode_coa_hutang_toko',
        'kode_coa_kartu_santri',
        'kode_coa_hutang_mitra',
        'kode_coa_hutang_konsinyasi',
        // Kasir (3 Des 2026): penampung QRIS, piutang tempo (cadangan), titipan saldo pelanggan.
        'kode_coa_qris',
        'kode_coa_piutang_tempo',
        'kode_coa_saldo_pelanggan',
        'batas_hari_pencairan_toko',
        'batas_jajan_harian',
        'kode_unit_wafimart',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'periode_awal_pembukuan' => 'date',
            'bulan_awal_anggaran' => 'integer',
            'topup_tunai_dompet_santri' => 'boolean',
        ];
    }
}
