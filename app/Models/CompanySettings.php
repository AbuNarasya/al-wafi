<?php

namespace App\Models;

use App\Support\Audit\MencatatJejak;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan perusahaan — baris tunggal (singleton, id=1).
 * Hanya punya kolom updated_at (tanpa created_at).
 */
class CompanySettings extends Model
{
    // Perubahan pengaturan (akun DOKU, akun kasir, dll.) meninggalkan jejak lama → baru (16 Des 2026).
    use MencatatJejak;

    protected $jejakModul = 'company-settings';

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
        'auto_debet_aktif',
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
        // Pembayaran online DOKU (16 Des 2026): kosong = pengaturan server.
        'kode_coa_doku',
        'kode_coa_pencairan_doku',
        'kode_coa_titipan_biaya_va',
        'kode_coa_selisih_biaya_va',
        'menit_kedaluwarsa_va',
        // Program Donasi (18 Des 2026): umum = Infaq dan Sedekah, spesifik = Titipan Donasi Spesifik.
        'kode_coa_donasi_umum',
        'kode_coa_donasi_spesifik',
        // Penampung kas masuk yang pemiliknya belum diketahui (2 Jan 2027).
        'kode_coa_kas_belum_jelas',
        // Pilihan cepat Tambah Penyesuaian di Rekonsiliasi Bank (2 Jan 2027).
        'kode_coa_rekon_admin',
        'kode_coa_rekon_pajak',
        'kode_coa_rekon_bagi_hasil',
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
            'auto_debet_aktif' => 'boolean',
        ];
    }
}
