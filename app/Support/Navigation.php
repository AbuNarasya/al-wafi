<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/**
 * Struktur SIDEBAR — meniru persis `frontend/src/components/AppShell.tsx` (NAV,
 * GROUP_ORDER, SUB_ORDER) dari aplikasi asli. Ini BERBEDA dari [[ModulRegistry]]
 * yang dipakai matriks hak akses; sidebar punya urutan, label, dan item sendiri
 * (mis. tiap laporan jadi link terpisah, ada "Buat Pengajuan", grup "Kontrol").
 *
 * `url` = tautan tujuan (memakai path aplikasi ini; sebagian modul belum dibangun
 * sehingga 404 sampai dibuat). `modul` = kode hak akses (sumbu `menu`).
 * Flag khusus: adminOnly, staffOnly, direktoratOrAdmin — sama seperti asli;
 * staffOrMudirBagian ditambahkan di konversi ini untuk Pengajuan Anggaran.
 */
final class Navigation
{
    /**
     * @var list<array{url:string,label:string,group:string,sub?:string,modul?:string,adminOnly?:bool,staffOnly?:bool,staffOrMudirBagian?:bool,direktoratOrAdmin?:bool}>
     */
    public const ITEMS = [
        // Beranda (4 Nov 2026): tanpa modul — semua pengguna yang login melihatnya.
        ['url' => '/beranda', 'label' => 'Beranda', 'group' => ''],
        // Cukup berhak atas SALAH SATU tab untuk melihat menunya.
        ['url' => '/dashboard', 'label' => 'Dashboard', 'group' => '', 'modulAny' => ['dashboard', 'dashboard-ppsb', 'dashboard-anggaran', 'dashboard-kesantrian']],

        // ---- 1. Setting Awal ----
        // Dipecah dua sub: yang menyetel LEMBAGA & ORANGNYA (Setting Umum) vs yang
        // menyetel BIAYA (Setting Biaya). Urutan di dalam Setting Biaya = urutan
        // pengisiannya: jenjang → tipe → jenis → tarif.
        ['url' => '/company-settings', 'label' => 'Pengaturan Perusahaan', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'company-settings'],
        ['url' => '/pengaturan/metode-pembayaran', 'label' => 'Metode Pembayaran Portal', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'metode-pembayaran'],
        ['url' => '/pengaturan/asisten-wali', 'label' => 'Asisten Bantuan', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'asisten-wali'],
        ['url' => '/bagian', 'label' => 'Bagian / Struktur Organisasi', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'bagian'],
        ['url' => '/users', 'label' => 'Pengguna', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'users'],
        ['url' => '/levels', 'label' => 'Level Otorisasi Keuangan', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'levels'],
        ['url' => '/level-pengajuan', 'label' => 'Level Pengajuan', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'level-pengajuan'],
        ['url' => '/hak-akses', 'label' => 'Hak Akses Modul', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'adminOnly' => true],
        // Sekelompok dengan Hak Akses: keduanya soal SIAPA — yang satu menentukan
        // siapa boleh apa, yang satu merekam siapa melakukan apa.
        ['url' => '/jejak-audit', 'label' => 'Jejak Audit', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'adminOnly' => true],
        // Khusus admin, sekelompok dengan Impor Data Awal: sama-sama alat
        // pindahan sistem, bedanya satu berkas vs satu orang.
        ['url' => '/santri-manual', 'label' => 'Input Manual Santri Aktif', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'santri-manual'],
        ['url' => '/karyawan', 'label' => 'Data Karyawan', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'karyawan'],
        ['url' => '/impor-data-awal', 'label' => 'Impor Data Awal', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'impor-data-awal'],
        // Menumpang modul yang sama: pekerjaannya sama-sama pemindahan sistem,
        // hanya satuannya berbeda (satu dokumen vs satu berkas). Tak ada kode
        // modul baru, jadi tak ada kotak baru yang harus dicentangi.
        ['url' => '/pengajuan-saldo-awal', 'label' => 'Hutang Belum Dibayar (Saldo Awal)', 'group' => 'SETTING AWAL', 'sub' => 'Setting Umum', 'modul' => 'impor-data-awal'],

        ['url' => '/jenjang', 'label' => 'Jenjang Pendidikan', 'group' => 'SETTING AWAL', 'sub' => 'Setting Biaya', 'modul' => 'jenjang'],
        // Tipe Biaya mendahului Jenis Biaya: jenis biaya memilih tipenya dari sini.
        ['url' => '/tipe-biaya', 'label' => 'Tipe Biaya', 'group' => 'SETTING AWAL', 'sub' => 'Setting Biaya', 'modul' => 'tipe-biaya'],
        ['url' => '/ppsb/jenis-biaya', 'label' => 'Jenis Biaya', 'group' => 'SETTING AWAL', 'sub' => 'Setting Biaya', 'modul' => 'jenis-biaya'],
        // Tarif menyusul Jenis Biaya: selnya baru bisa dipakai kalau baris akunnya ada.
        ['url' => '/tarif', 'label' => 'Tarif', 'group' => 'SETTING AWAL', 'sub' => 'Setting Biaya', 'modul' => 'tarif'],
        ['url' => '/reminder-tagihan', 'label' => 'Reminder Tagihan Jatuh Tempo', 'group' => 'SETTING AWAL', 'sub' => 'Setting Biaya', 'modul' => 'reminder-tagihan'],

        // ---- 2. Anggaran ----
        ['url' => '/budget', 'label' => 'Input Anggaran', 'group' => 'ANGGARAN', 'modul' => 'budget'],
        // Pengajuan anggaran = jalur penyusun bagian. Yang boleh MENGAJUKAN hanya
        // level bertanda "boleh mengajukan anggaran" (ditegakkan
        // BudgetPengajuanService), jadi menunya pun hanya muncul bagi mereka —
        // daripada mengantar orang ke pesan 403.
        ['url' => '/budget/pengajuan/buat', 'label' => 'Ajukan Anggaran', 'group' => 'ANGGARAN', 'modul' => 'budget', 'staffOrMudirBagian' => true],
        ['url' => '/budget/pengajuan', 'label' => 'Status Pengajuan Anggaran', 'group' => 'ANGGARAN', 'modul' => 'budget'],
        ['url' => '/budget/realisasi', 'label' => 'Realisasi Anggaran', 'group' => 'ANGGARAN', 'direktoratOrAdmin' => true],

        // ---- 3. Pengajuan Pembayaran ----
        ['url' => '/pengajuan-pembayaran/buat', 'label' => 'Buat Pengajuan Pembayaran', 'group' => 'PENGAJUAN PEMBAYARAN', 'sub' => 'Buat Pengajuan', 'modul' => 'pengajuan-pembayaran', 'staffOnly' => true],
        ['url' => '/pengajuan-pembayaran/buat/uang-muka', 'label' => 'Buat Pengajuan Uang Muka', 'group' => 'PENGAJUAN PEMBAYARAN', 'sub' => 'Buat Pengajuan', 'modul' => 'pengajuan-pembayaran', 'staffOnly' => true],
        ['url' => '/pengajuan-pembayaran/buat/penyelesaian', 'label' => 'Buat Penyelesaian Uang Muka', 'group' => 'PENGAJUAN PEMBAYARAN', 'sub' => 'Buat Pengajuan', 'modul' => 'pengajuan-pembayaran', 'staffOnly' => true],
        ['url' => '/pengajuan-pembayaran', 'label' => 'Status Pengajuan', 'group' => 'PENGAJUAN PEMBAYARAN', 'sub' => 'Pengajuan', 'modul' => 'pengajuan-pembayaran'],
        ['url' => '/pengajuan-pembayaran/outstanding-uang-muka', 'label' => 'Outstanding Uang Muka', 'group' => 'PENGAJUAN PEMBAYARAN', 'sub' => 'Pengajuan', 'modul' => 'pengajuan-pembayaran'],

        // ---- 4. Keuangan ----
        ['url' => '/vendor-types', 'label' => 'Jenis Vendor', 'group' => 'KEUANGAN', 'sub' => 'Vendor & Customer', 'modul' => 'vendor-types'],
        ['url' => '/vendors', 'label' => 'Vendor', 'group' => 'KEUANGAN', 'sub' => 'Vendor & Customer', 'modul' => 'vendors'],
        ['url' => '/customer-types', 'label' => 'Jenis Customer', 'group' => 'KEUANGAN', 'sub' => 'Vendor & Customer', 'modul' => 'customer-types'],
        ['url' => '/customers', 'label' => 'Customer', 'group' => 'KEUANGAN', 'sub' => 'Vendor & Customer', 'modul' => 'customers'],

        ['url' => '/inventory', 'label' => 'Persediaan', 'group' => 'KEUANGAN', 'sub' => 'Aset & Persediaan', 'modul' => 'inventory'],
        ['url' => '/transfer-persediaan', 'label' => 'Transfer Antar Lokasi', 'group' => 'KEUANGAN', 'sub' => 'Aset & Persediaan', 'modul' => 'transfer-persediaan'],
        ['url' => '/opname-persediaan', 'label' => 'Stok Opname', 'group' => 'KEUANGAN', 'sub' => 'Aset & Persediaan', 'modul' => 'opname-persediaan'],
        ['url' => '/lokasi-persediaan', 'label' => 'Lokasi Persediaan', 'group' => 'KEUANGAN', 'sub' => 'Aset & Persediaan', 'modul' => 'lokasi-persediaan'],
        ['url' => '/asset-categories', 'label' => 'Kategori Aset', 'group' => 'KEUANGAN', 'sub' => 'Aset & Persediaan', 'modul' => 'asset-categories'],
        ['url' => '/assets', 'label' => 'Aset Tetap', 'group' => 'KEUANGAN', 'sub' => 'Aset & Persediaan', 'modul' => 'assets'],
        // Menyusul Aset Tetap: ia pintu keluarnya, dan sejak ada di sini tombol
        // Hapus tak lagi boleh dipakai untuk aset yang nilainya sudah dibukukan.
        ['url' => '/assets/pelepasan', 'label' => 'Pelepasan Aset', 'group' => 'KEUANGAN', 'sub' => 'Aset & Persediaan', 'modul' => 'assets'],

        ['url' => '/purchase-orders', 'label' => 'Purchase Order', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'purchase-orders'],
        ['url' => '/tarik-tunai', 'label' => 'Penarikan Tunai Kegiatan', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'sesi-tarik-tunai'],
        // Sisi DOMPET SANTRI (milik Al Wafi): pencairan belanja kartu ke Wafi Mart — tetap di sini walau
        // fungsi toko sudah dipisah ke instans Wafi Mart (20 Okt 2026). "Pencairan Belanja Kartu" lama (kasir di
        // instans yang sama) DIHAPUS 10 Nov 2026 — tak terpakai sejak Wafi Mart terpisah.
        ['url' => '/pencairan-toko', 'label' => 'Pencairan ke Wafi Mart', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'pencairan-toko'],
        ['url' => '/penerimaan-barang', 'label' => 'Penerimaan Barang', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'penerimaan-barang'],
        ['url' => '/perintah-pembayaran', 'label' => 'Perintah Pembayaran', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'perintah-pembayaran'],
        ['url' => '/cash-in', 'label' => 'Kas Masuk', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'cash-in'],
        ['url' => '/cash-out', 'label' => 'Kas Keluar', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'cash-out'],
        ['url' => '/operational-advance', 'label' => 'Uang Muka Operasional', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'operational-advance'],
        ['url' => '/advance-settlement', 'label' => 'Penyelesaian Uang Muka', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'advance-settlement'],
        ['url' => '/accrue', 'label' => 'Accrue & Prepaid', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'accrue'],
        ['url' => '/book-transfer', 'label' => 'Pindah Buku', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'book-transfer'],
        // Settlement DOKU (17 Des 2026): impor laporan settlement → jurnal fee aktual. Hak ikut Pindah Buku.
        ['url' => '/settlement-doku', 'label' => 'Settlement DOKU', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'book-transfer'],
        ['url' => '/pencairan-va-bsi', 'label' => 'Pencairan VA BSI', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'book-transfer'],
        ['url' => '/pinjaman-karyawan', 'label' => 'Pinjaman Karyawan', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'pinjaman-karyawan'],
        ['url' => '/bank-reconciliation', 'label' => 'Rekonsiliasi Bank', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'bank-reconciliation'],
        ['url' => '/journal', 'label' => 'Jurnal Umum', 'group' => 'KEUANGAN', 'sub' => 'Transaksi', 'modul' => 'journal'],

        // Sub Kewajiban (16 Des 2026): register hutang berangsur + pengingat cicilannya, hutang vendor,
        // dan dua laporan kontrolnya — DIPINDAH (bukan disalin) dari Transaksi & Kontrol.
        ['url' => '/bank-loans', 'label' => 'Register Kewajiban', 'group' => 'KEUANGAN', 'sub' => 'Kewajiban', 'modul' => 'bank-loans'],
        ['url' => '/cicilan-bulanan', 'label' => 'Pengingat Cicilan Bulanan', 'group' => 'KEUANGAN', 'sub' => 'Kewajiban', 'modul' => 'bank-loans', 'lonceng' => true],
        ['url' => '/invoices', 'label' => 'Invoice Vendor', 'group' => 'KEUANGAN', 'sub' => 'Kewajiban', 'modul' => 'invoices'],
        ['url' => '/kontrol/aging-ap', 'label' => 'Aging AP', 'group' => 'KEUANGAN', 'sub' => 'Kewajiban', 'modul' => 'outstanding'],
        ['url' => '/kontrol/rekap-pembiayaan', 'label' => 'Rekap Kewajiban', 'group' => 'KEUANGAN', 'sub' => 'Kewajiban', 'modul' => 'outstanding'],

        ['url' => '/reports/neraca', 'label' => 'Laporan Posisi Keuangan', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],
        ['url' => '/reports/laba-rugi', 'label' => 'Penghasilan Komprehensif', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],
        // Format nirlaba (ISAK 35) mendahului format perusahaan: yayasan yang
        // memakainya membacanya lebih dulu. Yang lama DIPERTAHANKAN selama masa
        // peralihan — mencabutnya sekaligus membuat pengguna kehilangan laporan
        // yang dikenalnya.
        ['url' => '/reports/perubahan-aset-neto', 'label' => 'Perubahan Aset Neto', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],
        ['url' => '/reports/perubahan-modal', 'label' => 'Perubahan Modal (format perusahaan)', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],
        ['url' => '/reports/arus-kas', 'label' => 'Arus Kas', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],
        // Neraca Saldo mendahului Buku Besar: ia yang memperlihatkan ADA selisih,
        // buku besar yang memperlihatkan DI MANA — jadi urutan menunya mengikuti
        // urutan orang menelusurinya.
        ['url' => '/reports/neraca-saldo', 'label' => 'Neraca Saldo', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],
        ['url' => '/reports/buku-besar', 'label' => 'Buku Besar', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],
        ['url' => '/reports/aset', 'label' => 'Aset & Depresiasi', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],
        ['url' => '/reports/persediaan', 'label' => 'Persediaan', 'group' => 'KEUANGAN', 'sub' => 'Laporan', 'modul' => 'reports'],

        // Paling atas di Kontrol: ia yang menjawab "apakah bukunya masih bisa
        // dipercaya" — pertanyaan yang mendahului semua rincian di bawahnya.
        // Memakai modul `outstanding` yang sudah ada, bukan kode modul baru:
        // kode baru berarti tak seorang pun punya haknya sampai dicentang satu
        // per satu, dan layar sepenting ini tak boleh lahir tak terlihat.
        ['url' => '/kontrol/rekonsiliasi', 'label' => 'Rekonsiliasi Buku Pembantu', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'outstanding'],
        ['url' => '/kontrol/ringkasan', 'label' => 'Ringkasan Outstanding', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'outstanding'],
        ['url' => '/kontrol/uang-muka-customer', 'label' => 'Uang Muka Customer', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'outstanding'],
        ['url' => '/kontrol/uang-muka-operasional', 'label' => 'Outstanding Uang Muka Operasional', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'outstanding'],
        ['url' => '/kontrol/accrue-prepaid', 'label' => 'Outstanding Accrue & Prepaid', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'outstanding'],
        ['url' => '/coa', 'label' => 'Chart of Account', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'coa-detail'],
        ['url' => '/business-units', 'label' => 'Unit Bisnis', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'business-units'],
        ['url' => '/unit-default', 'label' => 'Default Unit Bisnis', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'unit-default'],
        ['url' => '/bank-accounts', 'label' => 'Kas & Rekening', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'bank-accounts'],
        ['url' => '/rekening-portal', 'label' => 'Rekening Portal Wali', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'bank-accounts'],
        ['url' => '/opening-balance', 'label' => 'Saldo Awal', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'opening-balance'],
        // Master dulu, laporannya menyusul — urutan pengisiannya memang begitu.
        ['url' => '/dana', 'label' => 'Dana Terikat', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'dana'],
        ['url' => '/dana/laporan', 'label' => 'Laporan Pertanggungjawaban Dana', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'dana'],
        // Sub Pengaturan Payment Gateway (17 Des 2026): satu modul per penyedia (DOKU; PG lain kelak menyusul di sini).
        ['url' => '/payment-gateway/doku', 'label' => 'DOKU', 'group' => 'KEUANGAN', 'sub' => 'Pengaturan Payment Gateway', 'modul' => 'pg-doku'],
        ['url' => '/payment-gateway/bsi', 'label' => 'BSI', 'group' => 'KEUANGAN', 'sub' => 'Pengaturan Payment Gateway', 'modul' => 'pg-bsi'],
        ['url' => '/period-close', 'label' => 'Tutup Buku Periode', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'period-close'],
        ['url' => '/export', 'label' => 'Export Data', 'group' => 'KEUANGAN', 'sub' => 'Kontrol', 'modul' => 'reports'],

        // ---- Wafi Mart (keputusan user 19 Okt 2026) ----
        // Satu grup untuk seluruh pekerjaan toko, supaya Wafi Mart terasa usaha tersendiri.
        // Layar persediaan, PO, dan Kartu Santri dipakai BERSAMA Al Wafi, jadi tampil di dua
        // grup — URL sama, grup yang terbuka mengikuti grup terakhir yang dipakai (lihat
        // activeItem). Bukunya tetap satu: laporan di sini hanya tersaring unit Wafi Mart
        // (`company_settings.kode_unit_wafimart`); neraca terpisah baru ada di instans sendiri.
        ['url' => '/lokasi-persediaan', 'label' => 'Toko & Gudang (Lokasi)', 'group' => 'WAFI MART', 'sub' => 'Setting Awal', 'modul' => 'lokasi-persediaan'],
        ['url' => '/kategori-barang', 'label' => 'Kategori Barang', 'group' => 'WAFI MART', 'sub' => 'Setting Awal', 'modul' => 'kategori-barang'],
        ['url' => '/merk-barang', 'label' => 'Merk Barang', 'group' => 'WAFI MART', 'sub' => 'Setting Awal', 'modul' => 'merk-barang'],
        ['url' => '/impor-data-awal', 'href' => '/impor-data-awal?jenis=barang-toko', 'label' => 'Impor Barang & Stok Awal', 'group' => 'WAFI MART', 'sub' => 'Setting Awal', 'modul' => 'impor-data-awal'],
        ['url' => '/kartu-santri', 'label' => 'Kartu Santri (RFID)', 'group' => 'WAFI MART', 'sub' => 'Setting Awal', 'modul' => 'kartu-santri'],

        ['url' => '/inventory', 'label' => 'Data Barang & Stok', 'group' => 'WAFI MART', 'sub' => 'Persediaan', 'modul' => 'inventory'],
        ['url' => '/purchase-orders', 'label' => 'Purchase Order', 'group' => 'WAFI MART', 'sub' => 'Persediaan', 'modul' => 'purchase-orders'],
        ['url' => '/penerimaan-barang', 'label' => 'Penerimaan Barang', 'group' => 'WAFI MART', 'sub' => 'Persediaan', 'modul' => 'penerimaan-barang'],
        ['url' => '/transfer-persediaan', 'label' => 'Transfer Antar Gudang', 'group' => 'WAFI MART', 'sub' => 'Persediaan', 'modul' => 'transfer-persediaan'],
        ['url' => '/opname-persediaan', 'label' => 'Stok Opname', 'group' => 'WAFI MART', 'sub' => 'Persediaan', 'modul' => 'opname-persediaan'],
        ['url' => '/konsinyasi', 'label' => 'Konsinyasi (Titipan)', 'group' => 'WAFI MART', 'sub' => 'Persediaan', 'modul' => 'konsinyasi'],

        ['url' => '/pos', 'label' => 'Kasir (POS)', 'group' => 'WAFI MART', 'sub' => 'Transaksi', 'modul' => 'pos'],
        ['url' => '/shift-kasir', 'label' => 'Shift Kasir & Setoran', 'group' => 'WAFI MART', 'sub' => 'Transaksi', 'modul' => 'shift-kasir'],
        ['url' => '/tagihan-tempo', 'label' => 'Tagihan Tempo Pelanggan', 'group' => 'WAFI MART', 'sub' => 'Transaksi', 'modul' => 'tagihan-tempo'],
        ['url' => '/rekonsiliasi-kartu', 'label' => 'Rekonsiliasi Kartu Santri', 'group' => 'WAFI MART', 'sub' => 'Transaksi', 'modul' => 'rekonsiliasi-kartu'],
        ['url' => '/mitra-kantin', 'label' => 'Mitra Kantin', 'group' => 'WAFI MART', 'sub' => 'Transaksi', 'modul' => 'mitra-kantin'],
        ['url' => '/penerimaan-al-wafi', 'label' => 'Penerimaan dari Al Wafi', 'group' => 'WAFI MART', 'sub' => 'Transaksi', 'modul' => 'penerimaan-al-wafi'],

        ['url' => '/laporan-toko', 'label' => 'Laporan Toko', 'group' => 'WAFI MART', 'sub' => 'Laporan', 'modul' => 'laporan-toko'],
        ['url' => '/reports/laba-rugi', 'label' => 'Laba Rugi Wafi Mart', 'group' => 'WAFI MART', 'sub' => 'Laporan', 'modul' => 'reports', 'unitWafiMart' => true],
        ['url' => '/reports/neraca-saldo', 'label' => 'Neraca Saldo Wafi Mart', 'group' => 'WAFI MART', 'sub' => 'Laporan', 'modul' => 'reports', 'unitWafiMart' => true],
        ['url' => '/reports/arus-kas', 'label' => 'Arus Kas Wafi Mart', 'group' => 'WAFI MART', 'sub' => 'Laporan', 'modul' => 'reports', 'unitWafiMart' => true],
        ['url' => '/reports/buku-besar', 'label' => 'Buku Besar Wafi Mart', 'group' => 'WAFI MART', 'sub' => 'Laporan', 'modul' => 'reports', 'unitWafiMart' => true],
        ['url' => '/reports/persediaan', 'label' => 'Laporan Persediaan', 'group' => 'WAFI MART', 'sub' => 'Laporan', 'modul' => 'reports'],

        // ---- HRD ---- (tersembunyi selama HRD_AKTIF mati: Instans::modulHidup menutup modul hrd-*)
        // Lima sub-grup menurut permintaan user 27 Des 2026; Data Karyawan & Pinjaman Karyawan disisipkan items().
        ['url' => '/hrd/pola-kerja', 'label' => 'Pola Kerja & Hari Libur', 'group' => 'HRD', 'sub' => 'Pengaturan', 'modul' => 'hrd-komponen-gaji'],
        ['url' => '/hrd/aturan-absensi', 'label' => 'Aturan Absensi', 'group' => 'HRD', 'sub' => 'Pengaturan', 'modul' => 'hrd-komponen-gaji'],
        ['url' => '/hrd/aturan-pajak', 'label' => 'Aturan Pajak', 'group' => 'HRD', 'sub' => 'Pengaturan', 'modul' => 'hrd-aturan-pajak'],
        ['url' => '/hrd/aturan-bpjs', 'label' => 'Aturan BPJS', 'group' => 'HRD', 'sub' => 'Pengaturan', 'modul' => 'hrd-aturan-pajak'],
        ['url' => '/hrd/komponen-gaji', 'label' => 'Komponen Gaji', 'group' => 'HRD', 'sub' => 'Pengaturan', 'modul' => 'hrd-komponen-gaji'],
        ['url' => '/hrd/jabatan', 'label' => 'Jabatan', 'group' => 'HRD', 'sub' => 'Pengaturan', 'modul' => 'hrd-kepegawaian'],
        ['url' => '/hrd/lowongan', 'label' => 'Lowongan & Pelamar', 'group' => 'HRD', 'sub' => 'Rekrutmen', 'modul' => 'hrd-rekrutmen'],
        ['url' => '/hrd/persetujuan-lowongan', 'label' => 'Persetujuan Lowongan', 'group' => 'HRD', 'sub' => 'Rekrutmen', 'modul' => 'hrd-setuju-lowongan'],
        ['url' => '/hrd/penilaian-pelamar', 'label' => 'Penilaian Pelamar', 'group' => 'HRD', 'sub' => 'Rekrutmen', 'modul' => 'hrd-nilai-pelamar'],
        ['url' => '/hrd/kontrak', 'label' => 'Kontrak Karyawan', 'group' => 'HRD', 'sub' => 'Karyawan', 'modul' => 'hrd-kepegawaian'],
        ['url' => '/hrd/piutang', 'label' => 'Piutang Karyawan Lain', 'group' => 'HRD', 'sub' => 'Karyawan', 'modul' => 'hrd-piutang'],
        ['url' => '/hrd/potongan', 'label' => 'Potongan Gaji Karyawan', 'group' => 'HRD', 'sub' => 'Karyawan', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/penundaan', 'label' => 'Penundaan Potong Gaji', 'group' => 'HRD', 'sub' => 'Karyawan', 'modul' => 'hrd-penundaan'],
        ['url' => '/hrd/daycare', 'label' => 'Daycare', 'group' => 'HRD', 'sub' => 'Karyawan', 'modul' => 'hrd-daycare'],
        ['url' => '/hrd/bpjs', 'label' => 'BPJS Karyawan', 'group' => 'HRD', 'sub' => 'Karyawan', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/gaji', 'label' => 'Gaji Karyawan', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/templat-gaji', 'label' => 'Templat Gaji', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/pengalihan', 'label' => 'Pengalihan Tunjangan', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/penggajian', 'label' => 'Proses Gaji', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/persetujuan-gaji', 'label' => 'Persetujuan Gaji', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-persetujuan-gaji'],
        ['url' => '/hrd/pembayaran-gaji', 'label' => 'Pembayaran Gaji', 'group' => 'HRD', 'sub' => 'Payroll', 'modulAny' => ['hrd-gaji', 'hrd-persetujuan-gaji']],
        ['url' => '/hrd/tagihan-bpjs', 'label' => 'Tagihan BPJS', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/setoran-gaji', 'label' => 'Setoran PPh 21 & BPJS', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-persetujuan-gaji'],
        ['url' => '/hrd/pph21', 'label' => 'Simulasi PPh 21', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/laporan-gaji', 'label' => 'Laporan Gaji', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/akun-penggajian', 'label' => 'Akun Penggajian', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-persetujuan-gaji'],
        ['url' => '/hrd/brankas', 'label' => 'Brankas Gaji', 'group' => 'HRD', 'sub' => 'Payroll', 'modul' => 'hrd-gaji'],
        ['url' => '/hrd/absensi', 'label' => 'Absensi Karyawan', 'group' => 'HRD', 'sub' => 'Administrasi', 'modul' => 'hrd-absensi'],
        ['url' => '/hrd/izin', 'label' => 'Izin & Cuti', 'group' => 'HRD', 'sub' => 'Administrasi', 'modul' => 'hrd-izin'],
        ['url' => '/hrd/persetujuan-izin', 'label' => 'Persetujuan Izin', 'group' => 'HRD', 'sub' => 'Administrasi', 'modul' => 'hrd-setuju-izin'],

        // ---- 5. Data Siswa/Santri ----
        // Satu grup untuk SELURUH daftar orangnya, dari wali sampai alumni.
        // Sebelumnya tercecer di dua grup: calon di PPSB, yang aktif & arsip di
        // KEPENDIDIKAN — padahal orangnya sama, cuma beda tahap, dan yang mencari
        // "di mana daftar santrinya" harus menebak dulu tahap mana yang dimaksud.
        // URL & kode modul hak akses SENGAJA tak ikut pindah: kode modul tersimpan
        // di `hak_akses_modul`, jadi menggantinya memutus hak yang sudah diberikan.
        // Urutannya mengikuti perjalanan santri: keluarganya → calon (diproses →
        // siap aktivasi → mundur) → aktif → dua daftar arsip.
        ['url' => '/datawali', 'label' => 'Wali / Keluarga', 'group' => 'DATA SISWA/SANTRI', 'modul' => 'wali'],
        ['url' => '/ppsb/calon-santri', 'label' => 'Calon Santri', 'group' => 'DATA SISWA/SANTRI', 'modulAny' => ['santri', 'santri-data']],
        // Berkasnya tuntas, tinggal menunggu tahun ajarannya dimulai. Dipisah dari
        // Calon Santri supaya jumlah yang MASIH diproses tak bercampur dengan yang
        // sudah selesai diurus — dan supaya aktivasi massalnya punya satu tempat.
        ['url' => '/ppsb/siap-aktivasi', 'label' => 'Calon Santri Siap Aktivasi', 'group' => 'DATA SISWA/SANTRI', 'modulAny' => ['santri', 'santri-data']],
        // Arsip, sejajar dengan Alumni & Santri Keluar: calon yang mundur bukan
        // lagi pekerjaan berjalan, dan membiarkannya di daftar Calon membuat
        // jumlah pendaftar di layar tak pernah sama dengan yang ditunggu.
        ['url' => '/ppsb/calon-mundur', 'label' => 'Calon Mengundurkan Diri', 'group' => 'DATA SISWA/SANTRI', 'modulAny' => ['santri', 'santri-data']],
        // SATU daftar untuk seluruh jenjang. Penyaring jenjang ada DI HALAMANNYA
        // (`?jenjang=…`), bukan dipecah jadi menu sendiri-sendiri seperti dulu:
        // sidebar jadi memanjang seiring bertambahnya jenjang, padahal isinya
        // halaman yang sama dengan satu penyaring berbeda.
        ['url' => '/kesantrian/santri', 'label' => 'Santri Aktif', 'group' => 'DATA SISWA/SANTRI', 'modulAny' => ['santri', 'santri-data']],
        // Alumni & santri keluar berdaftar SENDIRI: dulu keduanya ikut nongol di
        // daftar Santri, sehingga jumlah di layar tak pernah sama dengan jumlah
        // santri yang benar-benar bersekolah. Modul hak aksesnya tetap `santri`.
        ['url' => '/kesantrian/alumni', 'label' => 'Alumni', 'group' => 'DATA SISWA/SANTRI', 'modulAny' => ['santri', 'santri-data']],
        ['url' => '/kesantrian/santri-keluar', 'label' => 'Santri Keluar', 'group' => 'DATA SISWA/SANTRI', 'modulAny' => ['santri', 'santri-data']],
        ['url' => '/kesantrian/absensi-asrama', 'label' => 'Absensi Asrama (ISE)', 'group' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan', 'modul' => 'absensi-asrama'],
        ['url' => '/kesantrian/kalender-libur', 'label' => 'Kalender Libur', 'group' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan', 'modul' => 'kalender-libur'],
        ['url' => '/kesantrian/perizinan', 'label' => 'Perizinan Insidental', 'group' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan', 'modulAny' => ['perizinan', 'perizinan-tingkat-1', 'perizinan-tingkat-2']],
        ['url' => '/kesantrian/perizinan-rutin', 'label' => 'Perizinan Rutin', 'group' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan', 'modulAny' => ['perizinan', 'perizinan-tingkat-1', 'perizinan-tingkat-2', 'perizinan-jadwal']],
        ['url' => '/kesantrian/perizinan-rutin/jadwal', 'label' => 'Jadwal Perizinan Rutin', 'group' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan', 'modul' => 'perizinan-jadwal'],
        ['url' => '/kesantrian/perizinan/pos', 'label' => 'Pos Keluar/Masuk Santri', 'group' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan', 'modul' => 'perizinan'],
        ['url' => '/kesantrian/perizinan/pengaturan', 'label' => 'Pengaturan Perizinan', 'group' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan', 'modul' => 'perizinan-pengaturan'],
        ['url' => '/kesantrian/pengunduran-diri', 'label' => 'Pengunduran Diri', 'group' => 'DATA SISWA/SANTRI', 'modul' => 'pengunduran-diri'],
        ['url' => '/kesantrian/kelas', 'label' => 'Kelas', 'group' => 'DATA SISWA/SANTRI', 'modul' => 'kelas'],
        ['url' => '/kesantrian/kelas/penempatan', 'label' => 'Penempatan Kelas', 'group' => 'DATA SISWA/SANTRI', 'modul' => 'kelas'],
        ['url' => '/kartu-santri', 'label' => 'Kartu Santri (RFID)', 'group' => 'DATA SISWA/SANTRI', 'modul' => 'kartu-santri'],
        ['url' => '/kartu-santri/belanja-kantin', 'label' => 'Belanja Kartu di Kantin', 'group' => 'DATA SISWA/SANTRI', 'modul' => 'belanja-kantin'],

        // ---- 6. PPSB & Kependidikan ----
        // CATATAN: label grupnya "KEPENDIDIKAN", tetapi URL (/kesantrian/…) dan
        // kode modul (`pembayaran-kesantrian`) sengaja TIDAK ikut diganti —
        // kode modul tersimpan di `hak_akses_modul`, jadi menggantinya akan
        // memutus hak akses yang sudah diberikan ke pengguna.
        ['url' => '/ppsb/tahun-ajaran', 'label' => 'Tahun Ajaran', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'tahun-ajaran'],
        // Jalur mendahului Jenis Biaya: tarif dibedakan per jalur, jadi jalurnya
        // harus sudah ada sebelum jenis biaya diisi.
        ['url' => '/ppsb/jalur-pendaftaran', 'label' => 'Jalur Pendaftaran', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'jalur-pendaftaran'],
        ['url' => '/ppsb/berkas-pendaftaran', 'label' => 'Berkas Pendaftaran', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'berkas-pendaftaran'],
        ['url' => '/ppsb/sumber-informasi', 'label' => 'Sumber Informasi', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'sumber-informasi'],
        ['url' => '/ppsb/surat-pernyataan', 'label' => 'Surat Pernyataan Wali', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'surat-pernyataan'],
        ['url' => '/ppsb/gelombang', 'label' => 'Gelombang', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'potongan-gelombang'],
        ['url' => '/ppsb/gelombang/potongan', 'label' => 'Potongan Gelombang', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'potongan-gelombang'],
        ['url' => '/ppsb/target-santri', 'label' => 'Target Santri', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'target-santri'],
        ['url' => '/ppsb/termin-filter', 'label' => 'Setting Filter Termin Jatuh Tempo', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'termin-filter'],
        ['url' => '/ppsb/jadwal-ujian', 'label' => 'Jadwal Ujian & Kartu Peserta', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'jadwal-ujian'],
        ['url' => '/ppsb/template-wawancara', 'label' => 'Template Wawancara', 'group' => 'PPSB', 'sub' => 'Setting Awal', 'modul' => 'template-wawancara'],
        ['url' => '/ppsb/wawancara', 'label' => 'Wawancara', 'group' => 'PPSB', 'sub' => 'Proses Seleksi', 'modul' => 'wawancara-ppsb'],
        ['url' => '/ppsb/daftar-hadir-ujian', 'label' => 'Daftar Hadir Ujian', 'group' => 'PPSB', 'sub' => 'Transaksi', 'modul' => 'absensi-ujian'],
        // Sub "Data Master" grup ini sudah kosong: daftar orangnya (wali, calon,
        // siap aktivasi, mundur) pindah ke grup DATA SISWA/SANTRI, dan Angsuran
        // Uang Pangkal turun ke Transaksi — ia memang urusan uang, bukan master.
        // Jadwal angsurannya disusun DULU, pembayarannya menyusul, jadi ia
        // mendahului Pembayaran Tagihan PPSB.
        ['url' => '/ppsb/angsuran-uang-pangkal', 'label' => 'Angsuran Uang Pangkal', 'group' => 'PPSB', 'sub' => 'Transaksi', 'modul' => 'angsuran-uang-pangkal'],
        ['url' => '/ppsb/pembayaran', 'label' => 'Pembayaran Tagihan PPSB', 'group' => 'PPSB', 'sub' => 'Transaksi', 'modul' => 'pembayaran-ppsb'],
        // URL-nya BEDA dari kembarannya di Kependidikan: yang ini hanya memuat
        // santri yang masih punya kewajiban uang pangkal / perlengkapan. Dulu
        // keduanya menunjuk /rekap-pembayaran yang sama persis, sehingga menu
        // PPSB menampilkan seluruh santri — termasuk yang sudah lama lunas.
        ['url' => '/ppsb/rekap-pembayaran', 'label' => 'Rekap Pembayaran Santri', 'group' => 'PPSB', 'sub' => 'Transaksi', 'modul' => 'rekap-pembayaran'],
        // Sub "Master" grup ini sudah kosong — Santri Aktif, Alumni, & Santri
        // Keluar pindah ke grup DATA SISWA/SANTRI. Yang tersisa di sini adalah
        // pekerjaannya, bukan daftar orangnya.

        // Administrasi = pekerjaan BERKALA yang MENERBITKAN sesuatu (tagihan,
        // tingkat baru, nomor induk) — dipisah dari Transaksi yang menerima uang
        // harian. PERINGATAN URUTAN KERJA (bukan urutan menu): kenaikan tingkat
        // harus DIJALANKAN LEBIH DULU daripada penagihan daftar ulang, karena
        // tarif daftar ulang mengikuti tingkat yang BARU.
        ['url' => '/kesantrian/spp', 'label' => 'Penagihan SPP', 'group' => 'KEPENDIDIKAN', 'sub' => 'Administrasi', 'modul' => 'spp'],
        ['url' => '/kesantrian/tagihan-massal', 'label' => 'Penagihan Daftar Ulang', 'group' => 'KEPENDIDIKAN', 'sub' => 'Administrasi', 'modul' => 'tagihan-massal'],
        ['url' => '/kesantrian/batch-tagihan', 'label' => 'Batch Tagihan', 'group' => 'KEPENDIDIKAN', 'sub' => 'Administrasi', 'modul' => 'batch-tagihan'],
        ['url' => '/kesantrian/kenaikan-tingkat', 'label' => 'Kenaikan Tingkat & Kelulusan', 'group' => 'KEPENDIDIKAN', 'sub' => 'Administrasi', 'modul' => 'kenaikan-tingkat'],
        // Penerbitan NIS: sengaja manual & massal, karena nomornya berurut
        // menurut abjad satu angkatan jenjang — bukan urutan kedatangan.
        ['url' => '/kesantrian/nis', 'label' => 'Generate NIS', 'group' => 'KEPENDIDIKAN', 'sub' => 'Administrasi', 'modul' => 'nis'],

        ['url' => '/kesantrian/pembayaran', 'label' => 'Pembayaran SPP & Tagihan Lain', 'group' => 'KEPENDIDIKAN', 'sub' => 'Transaksi', 'modul' => 'pembayaran-kesantrian'],
        ['url' => '/kesantrian/dompet', 'label' => 'Dompet & Tabungan', 'group' => 'KEPENDIDIKAN', 'sub' => 'Transaksi', 'modul' => 'dompet'],
        ['url' => '/kesantrian/tarik-tunai', 'label' => 'Persetujuan Tarik Tunai Kegiatan', 'group' => 'KEPENDIDIKAN', 'sub' => 'Transaksi', 'modul' => 'penarikan-tunai'],
        ['url' => '/rekap-pembayaran', 'label' => 'Rekap Pembayaran Santri', 'group' => 'KEPENDIDIKAN', 'sub' => 'Transaksi', 'modul' => 'rekap-pembayaran'],
        // Kontrol = memeriksa yang MASIH menggantung, bukan menerbitkan yang baru.
        // Sejajar dengan sub "Kontrol" di KEUANGAN, dan sengaja dipisah dari menu
        // Penagihan SPP: yang satu pekerjaan bulanan, yang ini pekerjaan harian.
        // Penerimaan mendahului dua daftar outstanding: yang pertama ditanyakan
        // pengurus adalah "bulan ini masuk berapa", baru sesudahnya "siapa yang
        // belum bayar".
        // Kebijakan khusus mendahului daftar outstanding: keringanan yang belum
        // diputuskan mempengaruhi angka yang akan muncul di sana.
        // Bebas Tanggungan sekelompok dengan kontrol kesantrian lain: sama-sama
        // memeriksa yang masih menggantung, bukan menerbitkan yang baru.
        ['url' => '/kesantrian/bebas-tanggungan', 'label' => 'Bebas Tanggungan', 'group' => 'KEPENDIDIKAN', 'sub' => 'Kontrol', 'modul' => 'rekap-pembayaran'],
        ['url' => '/kesantrian/kebijakan-khusus', 'label' => 'Kebijakan Khusus Santri', 'group' => 'KEPENDIDIKAN', 'sub' => 'Kontrol', 'modul' => 'kebijakan-khusus'],
        ['url' => '/kesantrian/penerimaan', 'label' => 'Laporan Penerimaan per Periode', 'group' => 'KEPENDIDIKAN', 'sub' => 'Kontrol', 'modul' => 'rekap-pembayaran'],
        ['url' => '/kesantrian/outstanding-spp', 'label' => 'Daftar Outstanding SPP', 'group' => 'KEPENDIDIKAN', 'sub' => 'Kontrol', 'modul' => 'outstanding-spp'],
        ['url' => '/kesantrian/outstanding-lain', 'label' => 'Daftar Outstanding Tagihan Lain', 'group' => 'KEPENDIDIKAN', 'sub' => 'Kontrol', 'modul' => 'outstanding-lain'],
        ['url' => '/kesantrian/penagihan-tunggakan', 'label' => 'Penagihan Tunggakan', 'group' => 'KEPENDIDIKAN', 'sub' => 'Kontrol', 'modul' => 'penagihan-tunggakan'],
        // Baca saja, dan MENUMPANG hak `dompet` — tetangganya di Transaksi yang
        // menggerakkan saldo, sedangkan yang ini hanya mencocokkan angkanya.
        ['url' => '/kesantrian/saldo-dompet', 'label' => 'Daftar Saldo Dompet', 'group' => 'KEPENDIDIKAN', 'sub' => 'Kontrol', 'modul' => 'dompet'],

        // ---- 7. Tagihan Lain-lain ----
        // Sampai sekarang modul ini SAMA SEKALI tak punya item sidebar — satu-
        // satunya jalan masuk adalah mengetik URL-nya. Grupnya sendiri sekaligus
        // menutup lubang itu.
        // Matriks tarif mendahului peserta: santri hanya bisa didaftarkan pada
        // jenjang yang selnya sudah terisi, jadi urutan menunya mengikuti urutan
        // kerjanya.
        ['url' => '/kesantrian/tagihan-lain/tarif', 'label' => 'Matriks Tarif Kegiatan', 'group' => 'TAGIHAN LAIN-LAIN', 'sub' => 'Setting Tagihan Lain Lain', 'modul' => 'tarif-kepesertaan'],
        ['url' => '/kesantrian/tagihan-lain/peserta', 'label' => 'Peserta Kegiatan', 'group' => 'TAGIHAN LAIN-LAIN', 'sub' => 'Setting Tagihan Lain Lain', 'modul' => 'tagihan-lain'],
        ['url' => '/kesantrian/tagihan-lain', 'label' => 'Daftar & Terbitkan', 'group' => 'TAGIHAN LAIN-LAIN', 'sub' => 'Transaksi', 'modul' => 'tagihan-lain'],

        // ---- Klinik (grup sendiri, permintaan user 21 Okt 2026). Catat kunjungan = santri TAP KARTU RFID. ----
        // Klinik dipecah ikhwan/akhwat (17 Des 2026): menu tampil bila berhak atas salah satu klinik.
        ['url' => '/klinik/dashboard', 'label' => 'Dashboard Klinik', 'group' => 'KLINIK', 'modulAny' => ['klinik-ikhwan', 'klinik-akhwat']],
        ['url' => '/klinik', 'label' => 'Klinik Hari Ini', 'group' => 'KLINIK', 'modulAny' => ['klinik-ikhwan', 'klinik-akhwat']],
        ['url' => '/klinik/catat', 'label' => 'Catat Kunjungan (tap kartu)', 'group' => 'KLINIK', 'modulAny' => ['klinik-ikhwan', 'klinik-akhwat']],
        ['url' => '/klinik/rekap', 'label' => 'Rekap Klinik', 'group' => 'KLINIK', 'modulAny' => ['klinik-ikhwan', 'klinik-akhwat']],
        ['url' => '/klinik/obat', 'label' => 'Persediaan Obat', 'group' => 'KLINIK', 'modulAny' => ['klinik-ikhwan', 'klinik-akhwat']],

        // ---- Laundry (grup sendiri, permintaan user 26 Okt 2026). Terima & serahkan = santri TAP KARTU RFID. ----
        // Ikhwan / akhwat dipisah (3 Nov 2026): dua papan berhak sendiri; terima/serahkan/riwayat satu menu
        // yang isinya tersaring menurut hak petugas.
        ['url' => '/laundry/dashboard', 'label' => 'Dashboard Laundry', 'group' => 'LAUNDRY', 'modul' => 'laundry-dashboard'],
        ['url' => '/laundry/monitor', 'label' => 'Monitor Kelebihan Laundry', 'group' => 'LAUNDRY', 'modul' => 'laundry-monitor'],
        // Satu menu (1 Des 2026, permintaan user): /laundry membuka papan bagian pertama yang berhak; pilihan Ikhwan/Akhwat
        // ada di dalam halaman dan hanya menampilkan bagian yang berhak (hak tetap per bagian).
        ['url' => '/laundry', 'label' => 'Papan Laundry', 'group' => 'LAUNDRY', 'modulAny' => ['laundry-ikhwan', 'laundry-akhwat']],
        ['url' => '/laundry/terima', 'label' => 'Terima Cucian (tap kartu)', 'group' => 'LAUNDRY', 'modulAny' => ['laundry-ikhwan', 'laundry-akhwat'], 'tahapLaundry' => 'penerimaan'],
        ['url' => '/laundry/pemeriksaan', 'label' => 'Pemeriksaan Cucian', 'group' => 'LAUNDRY', 'modulAny' => ['laundry-ikhwan', 'laundry-akhwat'], 'tahapLaundry' => 'pemeriksaan'],
        ['url' => '/laundry/serahkan', 'label' => 'Serahkan Cucian (tap kartu)', 'group' => 'LAUNDRY', 'modulAny' => ['laundry-ikhwan', 'laundry-akhwat'], 'tahapLaundry' => 'penyerahan'],
        ['url' => '/laundry/riwayat', 'label' => 'Riwayat Laundry', 'group' => 'LAUNDRY', 'modulAny' => ['laundry-ikhwan', 'laundry-akhwat']],
        ['url' => '/laundry/tagihan', 'label' => 'Kuota & Tagihan', 'group' => 'LAUNDRY', 'modul' => 'laundry-tagihan'],
        ['url' => '/laundry/jenis-pakaian', 'label' => 'Jenis Pakaian', 'group' => 'LAUNDRY', 'modul' => 'laundry-master'],
        ['url' => '/laundry/pengaturan', 'label' => 'Pengaturan Laundry (tarif & kuota)', 'group' => 'LAUNDRY', 'modul' => 'laundry-master'],

        // ---- Lain-lain (18 Des 2026): modul di luar grup yang sudah ada ----
        ['url' => '/program-donasi', 'label' => 'Program Donasi', 'group' => 'LAIN-LAIN', 'modul' => 'program-donasi'],

        // ---- 8. Sistem ----
        ['url' => '/approvals', 'label' => 'Persetujuan Saya', 'group' => 'SISTEM'],
        // "Outstanding Approval" (/void-approvals) dibuang 2026-07-28 — tak ada
        // rutenya (404) & fiturnya belum diport. Lihat catatan di ModulRegistry.
    ];

    // DATA SISWA/SANTRI mendahului PPSB & KEPENDIDIKAN: isinya orang yang jadi
    // rujukan kedua grup itu, dan itu pula yang paling sering dibuka.
    public const GROUP_ORDER = ['', 'SETTING AWAL', 'ANGGARAN', 'PENGAJUAN PEMBAYARAN', 'KEUANGAN', 'WAFI MART', 'HRD', 'DATA SISWA/SANTRI', 'PPSB', 'KEPENDIDIKAN', 'KLINIK', 'LAUNDRY', 'TAGIHAN LAIN-LAIN', 'LAIN-LAIN', 'SISTEM'];

    public const SUB_ORDER = [
        'SETTING AWAL' => ['Setting Umum', 'Setting Biaya'],
        'PENGAJUAN PEMBAYARAN' => ['Buat Pengajuan', 'Pengajuan'],
        'KEUANGAN' => ['Vendor & Customer', 'Aset & Persediaan', 'Transaksi', 'Kewajiban', 'Laporan', 'Pengaturan Payment Gateway', 'Kontrol'],
        'WAFI MART' => ['Setting Awal', 'Persediaan', 'Transaksi', 'Laporan'],
        'HRD' => ['Pengaturan', 'Rekrutmen', 'Karyawan', 'Payroll', 'Administrasi'],
        // DATA SISWA/SANTRI sengaja TANPA sub: tujuh menunya satu deret menurut
        // perjalanan santri, dan memecahnya jadi sub cuma menambah satu ketukan
        // untuk daftar yang justru paling sering dibuka.
        'PPSB' => ['Setting Awal', 'Proses Seleksi', 'Transaksi'],
        'KEPENDIDIKAN' => ['Administrasi', 'Transaksi', 'Absensi dan Perizinan', 'Kontrol'],
        // "Setting Tagihan Lain Lain" belum punya item: layar jenis & cara tagih
        // serta matriks tarifnya baru lahir di langkah 4 rancangan v2. Sub tanpa
        // item memang tidak dirender (lihat groups()), jadi menyebutnya di sini
        // aman — urutannya sudah terpasang saat layarnya menyusul.
        'TAGIHAN LAIN-LAIN' => ['Setting Tagihan Lain Lain', 'Transaksi'],
    ];

    /**
     * Daftar item menu.
     *
     * Dulu fungsi ini menyisipkan item yang lahir dari DATA: satu menu Santri per
     * baris master Jenjang. Sejak daftar santri digabung jadi SATU menu "Santri
     * Aktif" — penyaring jenjangnya pindah ke halamannya — tak ada lagi item
     * dinamis, dan sidebar tak lagi ikut memanjang tiap kali jenjang bertambah.
     * Pembungkusnya dipertahankan karena seluruh berkas ini memanggilnya.
     *
     * @return list<array<string,mixed>>
     */
    public static function items(): array
    {
        if (! config('hrd.aktif')) {
            return self::ITEMS;
        }

        // HRD Fase 2: Karyawan & Pinjaman Karyawan "pindah rumah" ke grup HRD — kode hak & URL tetap.
        // Keduanya mengapit Kontrak Karyawan di sub Karyawan. Karyawan dipecah dua daftar (aktif / nonaktif)
        // seperti Santri Aktif & Santri Keluar; modul haknya tetap satu, `karyawan`.
        $pindah = [];
        foreach (self::ITEMS as $n) {
            if (in_array($n['modul'] ?? null, ModulRegistry::PINDAH_KE_HRD, true)) {
                $pindah[$n['url']] = ['group' => 'HRD', 'sub' => 'Karyawan'] + $n;
            }
        }
        $items = [];
        foreach (self::ITEMS as $n) {
            if (isset($pindah[$n['url']])) {
                continue;
            }
            $items = $n['url'] === '/hrd/kontrak'
                ? [...$items, ['label' => 'Karyawan Aktif'] + $pindah['/karyawan'],
                    ['url' => '/karyawan/nonaktif', 'label' => 'Karyawan Nonaktif'] + $pindah['/karyawan'],
                    $n, $pindah['/pinjaman-karyawan']]
                : [...$items, $n];
        }

        return $items;
    }

    /**
     * URL item menu yang sedang dibuka; sidebar menyalakan item dengan
     * `$item['url'] === $aktif`. String kosong = tak ada yang disorot.
     */
    public static function activeUrl(): string
    {
        return self::activeItem()['url'] ?? '';
    }

    /**
     * Item yang paling cocok dengan permintaan sekarang: prefix path TERPANJANG
     * yang menang (`/ppsb/jenis-biaya` mengalahkan `/ppsb`).
     *
     * Query string TIDAK ikut dinilai — tak ada lagi item menu yang membawa
     * penyaring. `/kesantrian/santri?jenjang=SMP` tetap menyalakan menu Santri
     * Aktif, apa pun penyaring yang sedang dipakai di halamannya.
     *
     * @return array<string,mixed>|null
     */
    private static function activeItem(): ?array
    {
        $path = '/'.trim(request()->path(), '/');
        $calon = [];
        $skorTerbaik = -1;

        foreach (self::items() as $n) {
            $url = $n['url'];

            // Dashboard tak ikut bersaing lewat prefix; ia hanya dipakai sebagai
            // cadangan terakhir di bawah.
            if ($url === '/dashboard' || ! str_starts_with($path, $url)) {
                continue;
            }

            if (strlen($url) > $skorTerbaik) {
                $skorTerbaik = strlen($url);
                $calon = [$n];
            } elseif (strlen($url) === $skorTerbaik) {
                $calon[] = $n;
            }
        }

        // URL yang sama di dua grup (layar persediaan dipakai Al Wafi & Wafi Mart):
        // pilih grup terakhir yang dipakai pengguna — membuka Persediaan dari grup
        // WAFI MART tetap membuka grup itu. Hanya grup yang boleh dilihat yang ikut.
        // Penanda `?nav=` (dibawa tautan sidebar item kembar) menang atas ingatan sesi.
        $terbaik = $calon[0] ?? null;
        if (count($calon) > 1) {
            $terlihat = array_values(array_filter($calon, fn ($n) => self::canSee($n)));
            $diminta = (string) request()->query('nav', '');
            $terakhir = request()->hasSession() ? request()->session()->get('nav.grup') : null;
            $terbaik = collect($terlihat)->first(fn ($n) => $diminta !== '' && \Illuminate\Support\Str::slug($n['group']) === $diminta)
                ?? collect($terlihat)->firstWhere('group', $terakhir) ?? $terlihat[0] ?? $terbaik;
        }
        if ($terbaik !== null && request()->hasSession()) {
            request()->session()->put('nav.grup', $terbaik['group']);
        }

        if ($terbaik === null && str_starts_with($path, '/dashboard')) {
            foreach (self::items() as $n) {
                if ($n['url'] === '/dashboard') {
                    return $n;
                }
            }
        }

        return $terbaik;
    }

    /** Label menu sebuah URL (dipakai lonceng menyebut asal pekerjaan). */
    public static function labelUrl(string $url): ?string
    {
        foreach (self::items() as $n) {
            if ($n['url'] === $url) {
                return $n['label'];
            }
        }

        return null;
    }

    /** Grup yang memuat item aktif (untuk membuka accordion secara default). */
    public static function activeGroup(): string
    {
        return self::activeItem()['group'] ?? '';
    }

    /** Sub-grup yang memuat item aktif (untuk membuka sub-accordion default). */
    public static function activeSub(): ?string
    {
        return self::activeItem()['sub'] ?? null;
    }

    /** Apakah item terlihat untuk pengguna login (replika filter AppShell). */
    private static function canSee(array $n): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }
        // Penyaring per instans (config/instans.php): alamat yang ditutup, menu kembar yang
        // disembunyikan, dan laporan "… Wafi Mart" di instans yang seluruh bukunya Wafi Mart.
        if (Instans::alamatMati($n['url']) || Instans::menuSembunyi($n['group'], $n['url']) || Instans::grupMenuSembunyi($n['group'])
            || (($n['unitWafiMart'] ?? false) && ! Instans::fitur('laporan_unit_toko'))) {
            return false;
        }

        if ($n['adminOnly'] ?? false) {
            return (bool) $user->is_admin;
        }
        if ($n['direktoratOrAdmin'] ?? false) {
            if ($user->is_admin) {
                return true;
            }
            $level = $user->bagian?->level;
            if ($level !== null && $level <= 2) {
                return true;
            }

            return $user->kode_bagian && $user->berperanPengajuan('terikat_bagian');
        }
        if (($n['staffOnly'] ?? false) && ! ($user->is_admin || $user->berperanPengajuan('boleh_ajukan_pembayaran'))) {
            return false;
        }
        // Pengajuan anggaran: level bertanda "boleh mengajukan anggaran"
        // (bawaannya Staff & Mudir Bagian; yang juga pemegang tahap pertama
        // otomatis melewati tahapnya sendiri). SENGAJA tidak meloloskan is_admin
        // seperti staffOnly: admin lazimnya tanpa peringkat & tanpa bagian, jadi
        // menunya akan mengantar ke form yang tak bisa dipakai. Admin punya
        // jalurnya sendiri (Input Anggaran, simpan langsung). Admin yang MEMANG
        // berperan mengajukan tetap melihatnya lewat pemeriksaan ini.
        if (($n['staffOrMudirBagian'] ?? false) && ! $user->berperanPengajuan('boleh_ajukan_anggaran')) {
            return false;
        }
        // Menu tahap laundry (1 Des 2026): selain hak bagian, butuh hak tahapnya (App\Support\TahapLaundry).
        if (! empty($n['tahapLaundry']) && ! \App\Support\TahapLaundry::boleh($n['tahapLaundry'], $user)) {
            return false;
        }
        // Menu yang isinya beberapa bagian berhak-akses sendiri (mis. Dashboard
        // ber-tab): tampil bila berhak atas salah satunya.
        if (! empty($n['modulAny'])) {
            foreach ($n['modulAny'] as $kode) {
                if (Akses::bolehMenu($kode)) {
                    return true;
                }
            }

            return false;
        }
        if (empty($n['modul'])) {
            return true;
        }

        return Akses::bolehMenu($n['modul']);
    }

    /**
     * Pohon sidebar terurut: grup → sub → item. Grup '' tampil tanpa header.
     *
     * @return list<array{group:string,subs:list<array{sub:?string,items:list<array{url:string,label:string}>}>}>
     */
    public static function tree(): array
    {
        $tampil = array_values(array_filter(self::items(), fn ($n) => self::canSee($n)));

        $hasil = [];
        foreach (self::GROUP_ORDER as $group) {
            $anggota = array_values(array_filter($tampil, fn ($n) => $n['group'] === $group));
            if ($anggota === []) {
                continue;
            }

            $subs = [];
            $tanpaSub = array_values(array_filter($anggota, fn ($n) => empty($n['sub'])));
            if ($tanpaSub !== []) {
                $subs[] = ['sub' => null, 'items' => self::petakan($tanpaSub)];
            }
            foreach (self::SUB_ORDER[$group] ?? [] as $sub) {
                $isi = array_values(array_filter($anggota, fn ($n) => ($n['sub'] ?? null) === $sub));
                if ($isi !== []) {
                    $subs[] = ['sub' => $sub, 'items' => self::petakan($isi)];
                }
            }

            $hasil[] = ['group' => $group, 'subs' => $subs];
        }

        return $hasil;
    }

    /**
     * @param  list<array<string,mixed>>  $items
     * @return list<array{url:string,label:string}>
     */
    private static function petakan(array $items): array
    {
        $aktif = self::activeItem();

        return array_map(fn ($n) => [
            'url' => $n['url'], 'label' => $n['label'], 'href' => self::href($n),
            // Ikon lonceng di samping angka tugas (Pengingat Cicilan Bulanan).
            'lonceng' => ! empty($n['lonceng']),
            // Disorot hanya di grup yang terbuka — URL yang sama di dua grup tak menyala dua kali.
            'aktif' => $aktif !== null && $n['url'] === $aktif['url'] && $n['group'] === $aktif['group'],
        ], $items);
    }

    /**
     * Tautan item: `href` bila ada; laporan Wafi Mart membawa saringan unitnya; item yang
     * URL-nya ada di dua grup membawa `?nav=<grup>` supaya grup tempat ia diklik yang terbuka.
     */
    private static function href(array $n): string
    {
        $href = $n['href'] ?? $n['url'];
        if ($n['unitWafiMart'] ?? false) {
            $unit = once(fn () => \App\Models\CompanySettings::query()->value('kode_unit_wafimart'));
            // Unit belum dipilih: arahkan ke Pengaturan, jangan menampilkan angka seluruh yayasan
            // di bawah judul "Wafi Mart".
            if (! $unit) {
                return '/company-settings';
            }
            $href .= '?'.http_build_query(['kode_unit' => $unit]);
        }
        if (in_array($n['url'], self::urlKembar(), true)) {
            $href .= (str_contains($href, '?') ? '&' : '?').'nav='.\Illuminate\Support\Str::slug($n['group']);
        }

        return $href;
    }

    /** URL yang muncul di lebih dari satu grup. */
    private static function urlKembar(): array
    {
        return once(function () {
            $grup = [];
            foreach (self::items() as $n) {
                $grup[$n['url']][$n['group']] = true;
            }

            return array_keys(array_filter($grup, fn ($g) => count($g) > 1));
        });
    }
}
