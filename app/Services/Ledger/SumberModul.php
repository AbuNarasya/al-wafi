<?php

namespace App\Services\Ledger;

/**
 * Daftar nilai `sumber_modul` yang sah pada journal_entries — satu sumber
 * kebenaran untuk validasi peta default unit bisnis & pilihan UI.
 * TAMBAHKAN modul baru di sini saat mulai memanggil postJournal.
 */
final class SumberModul
{
    public const ALL = [
        'JurnalUmum',
        'KasMasuk',
        'KasKeluar',
        'Invoice',
        'Accrue',
        'Depresiasi',
        'PenyelesaianUangMuka',
        'UangMukaOperasional',
        'SaldoAwal',
        'TutupBuku',
        'RekonsiliasiBank',
        'PinjamanBank',
        'PindahBuku',
        // Settlement DOKU dari laporan XLSX (17 Des 2026): D Bank, D Titipan Biaya Admin, K Rekening DOKU, K/D Selisih.
        'SettlementDoku',
        // Pencairan VA BSI (24 Des 2026): D Bank, D Titipan Biaya Admin, K penampung VA BSI, K/D Selisih.
        'PencairanVaBsi',
        'PengakuanPendapatan',
        'PengajuanPembayaran',
        'PembayaranSantri',
        'MutasiDompet',
        // Program Donasi (18 Des 2026): donasi wali dari Dompet Wali & VA DOKU.
        'Donasi',
        'TagihanSpp',
        // Akrual tagihan lain-lain. Dulu menumpang 'TagihanSpp', sehingga jurnal
        // laundry & kegiatan tak bisa dibedakan dari jurnal SPP saat ditelusuri
        // per modul — dan unit bawaannya pun terpaksa ikut aturan SPP.
        'TagihanLain',
        // Pencairan & cicilan pinjaman karyawan. Keduanya memanggil postJournal
        // TANPA mengoper kode_unit sama sekali, jadi selama ia tak terdaftar di
        // sini, `resolveDefaultUnit` tak punya baris untuk ditemukan dan seluruh
        // baris jurnalnya lahir tanpa unit — tanpa cara membetulkannya dari layar.
        'PinjamanKaryawan',
        // Jurnal penyesuaian hasil koreksi nominal tagihan. Ia mengoper kode_unit
        // sendiri dari jenis biayanya, jadi ketiadaannya di sini tak pernah
        // berakibat pada angka — tapi layar Unit Default jadi tak mengenalnya.
        'KoreksiTagihan',
        // Harga pokok & penyesuaian persediaan: pemakaian barang, harga pokok
        // penjualan, dan selisih opname. Dipisah dari modul asalnya (KasMasuk,
        // Kas Keluar) supaya satu dokumen bisa melahirkan BEBERAPA jurnal
        // persediaan tanpa saling menimpa saat dibatalkan.
        'Persediaan',
        // Pelepasan aset tetap: jual, hibah, hapus. Dulu aset hanya bisa
        // dihapus dari daftar tanpa jurnal sama sekali, sehingga register aset
        // dan buku besar bercerai diam-diam.
        'PelepasanAset',
        // Wafi Mart: barang diterima gudang (D Persediaan / K Barang Diterima Belum
        // Ditagih), jurnal ringkas shift kasir (kas, pendapatan, HPP, selisih kas),
        // dan setoran laci kasir ke kas keuangan. Opname dokumen & kehilangan transfer
        // menumpang 'Persediaan' lewat PersediaanService::sesuaikan().
        'PenerimaanBarang',
        'Penjualan',
        'SetoranKasir',
        // Audit 10 Nov 2026: beda modal awal vs sisa laci (disetujui pengawas, Kas Laci ↔ Selisih Kas) dan transfer
        // persediaan ke lokasi BEDA unit bisnis (D Persediaan unit tujuan / K Persediaan unit asal).
        'ModalKasir',
        'TransferPersediaan',
        // Stok awal barang dari Impor Data Awal (D Persediaan / K akun perantara).
        'ImporDataAwal',
        // Kantin mitra Wafi Mart (9 Nov 2026): penjualan kartu (D Piutang ke Al Wafi / K Hutang ke Mitra) & penarikan.
        'PenjualanMitra',
        'PenarikanMitra',
        // Penarikan tunai kegiatan: ambil dana (D Kas Kegiatan / K Bank) & penutup sesi.
        'SesiTarikTunai',
        // Belanja kartu santri di Wafi Mart lewat penghubung (instans lain): jurnal ringkas tiap malam,
        // D Titipan Uang Saku / K Hutang ke Wafi Mart.
        'DompetToko',
        // Pencairan antar-entitas belanja kartu (Fase 3c-3): Al Wafi membayar (D Hutang ke Wafi Mart / K Bank),
        // Wafi Mart menerima (D Bank / K Piutang ke Al Wafi).
        'PencairanToko',
        'PenerimaanAlWafi',
        // Kasir Wafi Mart (3 Des 2026): pelunasan tagihan tempo bulanan (D Kas/Bank / K Piutang Tempo).
        'TagihanTempo',
        // HRD Fase 6b: jurnal akrual paket gaji bulanan (disetujui keuangan) — beban per komponen & bagian,
        // utang PPh 21 / BPJS / gaji, cicilan pinjaman potong gaji.
        'Penggajian',
    ];

    public static function isValid(string $v): bool
    {
        return in_array($v, self::ALL, true);
    }
}
