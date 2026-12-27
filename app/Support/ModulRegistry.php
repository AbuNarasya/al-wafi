<?php

namespace App\Support;

/**
 * REGISTRI MODUL — sumber kebenaran hak akses per modul (port modul-registry.ts).
 *
 * `kode` sama dengan segmen pertama rute web. Modul yang TIDAK terdaftar di sini
 * DITOLAK oleh middleware hak akses (deny by default). Registri ada di KODE
 * (bukan database) karena rutenya memang kode.
 */
final class ModulRegistry
{
    /**
     * @var list<array{kode:string,nama:string,grup:string,sub?:string}>
     */
    public const MODUL = [
        // Dua tab pada satu halaman Dashboard, haknya terpisah: panitia PPSB bisa
        // diberi 'dashboard-ppsb' saja tanpa melihat angka keuangan.
        ['kode' => 'dashboard', 'nama' => 'Dashboard — tab Keuangan', 'grup' => 'UMUM'],
        ['kode' => 'dashboard-ppsb', 'nama' => 'Dashboard — tab PPSB', 'grup' => 'UMUM'],
        // Dipisah dari tab Keuangan supaya mudir/kepala bagian bisa memantau
        // anggaran & pengajuannya tanpa ikut melihat kas dan laba rugi.
        ['kode' => 'dashboard-anggaran', 'nama' => 'Dashboard — tab Anggaran & Pengajuan', 'grup' => 'UMUM'],
        // Dipisah dari tab Keuangan: bagian kesantrian perlu melihat keadaan
        // piutang santri tanpa ikut melihat kas, hutang, dan laba rugi.
        ['kode' => 'dashboard-kesantrian', 'nama' => 'Dashboard — tab Tagihan Santri Aktif', 'grup' => 'UMUM'],

        // ---- Setting Awal ----
        // Sub-nya mengikuti sidebar (lihat Navigation::SUB_ORDER): Setting Umum =
        // lembaga & orangnya, Setting Biaya = besaran yang ditagihkan.
        ['kode' => 'company-settings', 'nama' => 'Pengaturan Perusahaan', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        // Saklar cara bayar portal wali (VA, transfer + bukti) — 9 Nov 2026.
        ['kode' => 'metode-pembayaran', 'nama' => 'Metode Pembayaran Portal', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        // Asisten bantuan AI (portal wali + staf) & artikel panduannya — 11 Nov 2026. Bertanya tak butuh hak;
        // hak ini untuk MENGELOLA saklar, penyedia, dan artikel.
        ['kode' => 'asisten-wali', 'nama' => 'Asisten Bantuan', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        ['kode' => 'bagian', 'nama' => 'Bagian / Struktur Organisasi', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        ['kode' => 'users', 'nama' => 'Pengguna', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        ['kode' => 'levels', 'nama' => 'Level Otorisasi Keuangan', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        ['kode' => 'level-pengajuan', 'nama' => 'Level Pengajuan', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        // 'hak-akses' TIDAK didaftarkan di sini: ia adminOnly & masuk MODUL_BEBAS,
        // jadi tak punya baris di matriks walau menunya ada di sub yang sama.
        ['kode' => 'karyawan', 'nama' => 'Data Karyawan', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        // Alat pindahan, bukan pemasukan harian. 'buat' = boleh menulis hasil
        // impor; sebaiknya dicabut lagi setelah migrasi selesai.
        ['kode' => 'santri-manual', 'nama' => 'Input Manual Santri Aktif (tanpa PPSB; tagihan tanpa jurnal khusus admin)', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],
        ['kode' => 'impor-data-awal', 'nama' => 'Impor Data Awal (pindahan sistem)', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Umum'],

        ['kode' => 'jenjang', 'nama' => 'Jenjang Pendidikan', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Biaya'],
        ['kode' => 'tipe-biaya', 'nama' => 'Tipe Biaya (perilaku alur biaya)', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Biaya'],
        ['kode' => 'jenis-biaya', 'nama' => 'Jenis Biaya (akun & unit tiap biaya)', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Biaya'],
        // Dipisah dari jenis-biaya: yang boleh mengubah BESARAN tarif belum tentu
        // sama dengan yang boleh mengubah pemetaan akunnya.
        ['kode' => 'tarif', 'nama' => 'Tarif (besaran biaya per T.A / jenjang / jalur)', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Biaya'],
        ['kode' => 'reminder-tagihan', 'nama' => 'Reminder Tagihan Jatuh Tempo', 'grup' => 'SETTING AWAL', 'sub' => 'Setting Biaya'],

        // ---- Anggaran ----
        // 'buat' pada modul ini = boleh MENGAJUKAN anggaran lewat rantai approval
        // (menulis langsung ke tabel anggaran tetap khusus admin).
        ['kode' => 'budget', 'nama' => 'Anggaran (Input, Pengajuan & Realisasi)', 'grup' => 'ANGGARAN'],

        // ---- Pengajuan Pembayaran ----
        ['kode' => 'pengajuan-pembayaran', 'nama' => 'Pengajuan Pembayaran', 'grup' => 'PENGAJUAN PEMBAYARAN', 'sub' => 'Pengajuan'],

        // ---- Keuangan ----
        ['kode' => 'vendor-types', 'nama' => 'Jenis Vendor', 'grup' => 'KEUANGAN', 'sub' => 'Vendor & Customer'],
        ['kode' => 'vendors', 'nama' => 'Vendor', 'grup' => 'KEUANGAN', 'sub' => 'Vendor & Customer'],
        ['kode' => 'customer-types', 'nama' => 'Jenis Customer', 'grup' => 'KEUANGAN', 'sub' => 'Vendor & Customer'],
        ['kode' => 'customers', 'nama' => 'Customer', 'grup' => 'KEUANGAN', 'sub' => 'Vendor & Customer'],

        ['kode' => 'inventory', 'nama' => 'Persediaan', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],
        ['kode' => 'lokasi-persediaan', 'nama' => 'Lokasi Persediaan (gudang / toko)', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],
        ['kode' => 'kategori-barang', 'nama' => 'Kategori Barang', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],
        ['kode' => 'merk-barang', 'nama' => 'Merk Barang', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],
        // buat = kirim, ubah = terima di tujuan, hapus = batalkan kiriman yang belum diterima.
        ['kode' => 'transfer-persediaan', 'nama' => 'Transfer Antar Lokasi (kirim / terima / batal)', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],
        // buat = membuat lembar, menghitung, mengajukan; hapus = membatalkan.
        ['kode' => 'opname-persediaan', 'nama' => 'Stok Opname (hitung & ajukan)', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],
        // TANPA MENU sendiri: tombolnya ada di halaman transfer & opname. Dipisah supaya
        // yang menghitung/menerima bukan orang yang memutus selisihnya (dua tangan).
        ['kode' => 'persetujuan-persediaan', 'nama' => 'Persetujuan Persediaan (putus selisih transfer, setujui opname)', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],
        ['kode' => 'asset-categories', 'nama' => 'Kategori Aset', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],
        ['kode' => 'assets', 'nama' => 'Aset Tetap', 'grup' => 'KEUANGAN', 'sub' => 'Aset & Persediaan'],

        ['kode' => 'purchase-orders', 'nama' => 'Purchase Order', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Layar kasir Wafi Mart (/pos): `lihat` = membuka layar & riwayat struk,
        // `buat` = buka shift & berjualan. Pembatalan struk & penerimaan setoran
        // sengaja di modul lain — kasir tak memutus atas uangnya sendiri.
        ['kode' => 'pos', 'nama' => 'Kasir Toko / POS (buka shift & berjualan)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Pengawas kasir: `lihat` = rekap & rincian shift; `ubah` = batalkan struk,
        // tutup shift kasir yang lupa, terima setoran laci ke kas keuangan.
        ['kode' => 'shift-kasir', 'nama' => 'Shift Kasir & Setoran (rekap, batal struk, terima setoran)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Instans Wafi Mart: `lihat` = hasil pencocokan malam belanja kartu; `ubah` = jalankan ulang & tandai sudah ditangani.
        // Instans Al Wafi: buat = mencairkan hutang belanja kartu ke Wafi Mart (+ jurnal malam sekarang), hapus = membatalkan.
        ['kode' => 'pencairan-toko', 'nama' => 'Pencairan Belanja Kartu ke Wafi Mart (antar-entitas)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Instans Wafi Mart: buat = mencatat uang pencairan dari Al Wafi sudah masuk.
        ['kode' => 'penerimaan-al-wafi', 'nama' => 'Penerimaan Pencairan dari Al Wafi', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Mitra kantin penyewa lahan (9 Nov 2026): data mitra, menu, akun mitra, laporan, penarikan saldo mitra.
        ['kode' => 'mitra-kantin', 'nama' => 'Mitra Kantin Wafi Mart (data, menu, akun, laporan, penarikan)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'rekonsiliasi-kartu', 'nama' => 'Rekonsiliasi Belanja Kartu Santri (Wafi Mart ↔ Al Wafi)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Keuangan: buat = membuat sesi, ubah = jadwal/peserta/saklar buka + ambil dana, distribusi,
        // selesaikan; hapus = membatalkan sesi / penyerahan yang keliru.
        // MEMUTUS pengajuan wali sengaja di modul lain (`penarikan-tunai`, kesantrian).
        ['kode' => 'sesi-tarik-tunai', 'nama' => 'Sesi Penarikan Tunai Kegiatan (outbound/rihlah)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Pekerjaan gudang/toko: `buat` = mencatat barang datang, `hapus` = membatalkan.
        ['kode' => 'penerimaan-barang', 'nama' => 'Penerimaan Barang (stok masuk dari vendor)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Konsinyasi Wafi Mart (30 Nov 2026): buat = penerimaan/pengembalian titipan & susun setoran,
        // ubah = terbitkan setoran jadi invoice, hapus = membatalkan dokumen/draf setoran.
        ['kode' => 'konsinyasi', 'nama' => 'Konsinyasi (barang titipan & setoran ke penitip)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Belanja tempo kasir (3 Des 2026): buat = terbitkan tagihan bulanan, ubah = catat pelunasan, hapus = batalkan tagihan.
        ['kode' => 'tagihan-tempo', 'nama' => 'Tagihan Tempo Pelanggan (belanja kasir ditagih bulanan)', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Perintah Pembayaran mendahului Kas Keluar dalam urutan kerja: rencana
        // dulu, realisasi kemudian. Urutan menu mengikuti urutan itu.
        ['kode' => 'perintah-pembayaran', 'nama' => 'Perintah Pembayaran', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'cash-in', 'nama' => 'Kas Masuk', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'cash-out', 'nama' => 'Kas Keluar', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'invoices', 'nama' => 'Invoice Vendor', 'grup' => 'KEUANGAN', 'sub' => 'Kewajiban'],
        ['kode' => 'operational-advance', 'nama' => 'Uang Muka Operasional', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'advance-settlement', 'nama' => 'Penyelesaian Uang Muka', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'accrue', 'nama' => 'Accrue & Prepaid', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'book-transfer', 'nama' => 'Pindah Buku', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        // Lihat = Register Kewajiban & Pengingat Cicilan Bulanan; ubah = atur jadwal cicilan; buat = kewajiban baru
        // & membayar cicilan (membuat Kas Keluar); hapus = void.
        ['kode' => 'bank-loans', 'nama' => 'Register Kewajiban & Pengingat Cicilan Bulanan', 'grup' => 'KEUANGAN', 'sub' => 'Kewajiban'],
        ['kode' => 'pinjaman-karyawan', 'nama' => 'Pinjaman Karyawan', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'bank-reconciliation', 'nama' => 'Rekonsiliasi Bank', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],
        ['kode' => 'journal', 'nama' => 'Jurnal Umum', 'grup' => 'KEUANGAN', 'sub' => 'Transaksi'],

        ['kode' => 'reports', 'nama' => 'Laporan (Neraca, Laba Rugi, … & Export Data)', 'grup' => 'KEUANGAN', 'sub' => 'Laporan'],
        // Dipisah dari `reports`: pengelola toko perlu melihat laku/tidak lakunya barang
        // tanpa ikut membuka neraca & laba rugi yayasan.
        ['kode' => 'laporan-toko', 'nama' => 'Laporan Toko (terlaris, margin, perlu dibeli, tidak laku)', 'grup' => 'KEUANGAN', 'sub' => 'Laporan'],

        ['kode' => 'outstanding', 'nama' => 'Kontrol Outstanding (Aging, Uang Muka, Rekap)', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],
        ['kode' => 'coa-detail', 'nama' => 'Chart of Account', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],
        ['kode' => 'business-units', 'nama' => 'Unit Bisnis', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],
        ['kode' => 'unit-default', 'nama' => 'Default Unit Bisnis', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],
        ['kode' => 'bank-accounts', 'nama' => 'Kas & Rekening', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],
        ['kode' => 'opening-balance', 'nama' => 'Saldo Awal', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],
        ['kode' => 'dana', 'nama' => 'Dana Terikat (wakaf, donasi, beasiswa, bantuan)', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],
        // Pengaturan Payment Gateway (17 Des 2026): satu modul per penyedia; kode `pg-<nama>`.
        ['kode' => 'pg-doku', 'nama' => 'DOKU', 'grup' => 'KEUANGAN', 'sub' => 'Pengaturan Payment Gateway'],
        ['kode' => 'pg-bsi', 'nama' => 'BSI', 'grup' => 'KEUANGAN', 'sub' => 'Pengaturan Payment Gateway'],
        ['kode' => 'period-close', 'nama' => 'Tutup Buku Periode', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],
        // Dua tangan membuka kembali periode yang sudah ditutup:
        //   `buat` = mengajukan  → admin keuangan
        //   `ubah` = memutuskan  → direktur keuangan
        // Sengaja modul TERPISAH dari `period-close`: yang boleh menutup buku
        // (pekerjaan rutin akhir bulan) bukan orang yang sama dengan yang boleh
        // membatalkannya.
        ['kode' => 'buka-periode', 'nama' => 'Buka Periode (ajukan = admin keuangan, setujui = direktur keuangan)', 'grup' => 'KEUANGAN', 'sub' => 'Kontrol'],

        // ---- HRD (cabang fitur/hrd; seluruh modul hrd-* mati selama HRD_AKTIF mati) ----
        // Hak ini hanya membuat seseorang boleh MENDAFTAR ke brankas gaji; jalan pintas admin TIDAK
        // berlaku untuk data gaji — menjadi pemegang kunci tetap butuh persetujuan anggota HRD.
        ['kode' => 'hrd-gaji', 'nama' => 'Brankas & Data Gaji (HRD)', 'grup' => 'HRD', 'sub' => 'Payroll'],
        // Profil karyawan (biodata, keluarga, dokumen, …) terpisah dari hak `karyawan` supaya petugas pinjaman
        // tak ikut melihat data pribadi.
        ['kode' => 'hrd-kepegawaian', 'nama' => 'Profil Karyawan, Jabatan & Kontrak (HRD)', 'grup' => 'HRD', 'sub' => 'Karyawan'],
        // Piutang karyawan selain pinjaman (seragam, ganti rugi, …). Jenis & akunnya diisi pemegang Persetujuan Gaji.
        ['kode' => 'hrd-piutang', 'nama' => 'Piutang Karyawan Lain (HRD)', 'grup' => 'HRD', 'sub' => 'Karyawan'],
        // Karyawan mengajukan penundaan potongannya sendiri (Buat); HRD melihat semua & memutus (Ubah). Tak melihat gaji.
        ['kode' => 'hrd-penundaan', 'nama' => 'Penundaan Potong Gaji (HRD)', 'grup' => 'HRD', 'sub' => 'Karyawan'],
        // Petugas daycare mengisi biaya anak karyawan per bulan; tak melihat gaji.
        ['kode' => 'hrd-daycare', 'nama' => 'Daycare Anak Karyawan (HRD)', 'grup' => 'HRD', 'sub' => 'Karyawan'],
        // Absensi (tahap E): petugas absensi, pengaju izin (diri sendiri), dan atasan pemutus izin. Tak satu pun melihat gaji.
        ['kode' => 'hrd-absensi', 'nama' => 'Absensi Karyawan (HRD)', 'grup' => 'HRD', 'sub' => 'Administrasi'],
        ['kode' => 'hrd-izin', 'nama' => 'Izin & Cuti Karyawan (HRD)', 'grup' => 'HRD', 'sub' => 'Administrasi'],
        ['kode' => 'hrd-setuju-izin', 'nama' => 'Persetujuan Izin & Cuti Karyawan (HRD)', 'grup' => 'HRD', 'sub' => 'Administrasi'],
        // Rekrutmen (tahap F): pengelola lowongan & pelamar, pemutus lowongan, dan penilai dipisah. Penilai hanya
        // melihat pelamar pada lowongannya sendiri, tanpa kontak & tanpa gaji yang ditawarkan.
        ['kode' => 'hrd-rekrutmen', 'nama' => 'Rekrutmen: Lowongan & Pelamar (HRD)', 'grup' => 'HRD', 'sub' => 'Rekrutmen'],
        ['kode' => 'hrd-setuju-lowongan', 'nama' => 'Persetujuan Lowongan Kerja (HRD)', 'grup' => 'HRD', 'sub' => 'Rekrutmen'],
        ['kode' => 'hrd-nilai-pelamar', 'nama' => 'Penilai Pelamar Kerja (HRD)', 'grup' => 'HRD', 'sub' => 'Rekrutmen'],
        // Komponen gaji = STRUKTUR saja (tanpa angka per orang) → hak biasa, boleh untuk IT.
        ['kode' => 'hrd-komponen-gaji', 'nama' => 'Komponen Gaji (HRD)', 'grup' => 'HRD', 'sub' => 'Pengaturan'],
        // Aturan PPh 21 (TER, PTKP, Pasal 17) & tarif BPJS = peraturan publik → hak biasa, untuk keuangan/IT/HRD.
        ['kode' => 'hrd-aturan-pajak', 'nama' => 'Aturan Pajak & BPJS (HRD)', 'grup' => 'HRD', 'sub' => 'Pengaturan'],
        // Persetujuan paket gaji & pemetaan akun penggajian = untuk KEUANGAN. Hanya melihat ringkasan jurnal
        // (per akun & bagian, terbuka) — tanpa brankas, tanpa angka per orang.
        ['kode' => 'hrd-persetujuan-gaji', 'nama' => 'Persetujuan Gaji & Akun Penggajian (HRD)', 'grup' => 'HRD', 'sub' => 'Payroll'],

        // ---- Data Siswa/Santri ----
        // Sekelompok dengan grup sidebar bernama sama. Satu modul `santri`
        // menggerbangi SELURUH tahapnya (calon, siap aktivasi, mundur, aktif,
        // alumni, keluar): tujuh menu di sidebar, satu baris di matriks — memang
        // satu daftar orang yang sama dengan penyaring berbeda.
        ['kode' => 'wali', 'nama' => 'Wali / Keluarga Santri', 'grup' => 'DATA SISWA/SANTRI'],
        ['kode' => 'santri', 'nama' => 'Calon Santri & Santri (semua tahap)', 'grup' => 'DATA SISWA/SANTRI'],
        // 4 Nov 2026: edit biodata saja — tanpa aksi tahapan PPSB, aktivasi, buat, unduh. Boleh mengubah NAMA (tercatat di Jejak Audit).
        ['kode' => 'santri-data', 'nama' => 'Ubah Data Santri — biodata saja, termasuk nama (lihat · ubah)', 'grup' => 'DATA SISWA/SANTRI'],
        // TANPA MENU sendiri: dibuka dari halaman santri. Ikut ke grup ini karena
        // isinya berkas orang yang sama, bukan urusan pendaftaran.
        ['kode' => 'dokumen-santri', 'nama' => 'Berkas Santri (KTP, akta, KK, med check)', 'grup' => 'DATA SISWA/SANTRI'],
        // Klinik dipecah IKHWAN / AKHWAT (17 Des 2026, App\Support\BagianKlinik) — petugas hanya menyentuh kunjungan,
        // catatan kesehatan, & stok obat klinik bagiannya. lihat = dashboard, daftar, riwayat, rekap, stok & kartu stok;
        // buat = mencatat kunjungan (+ tagihan bila juga berhak Tagihan Lain-lain) & mutasi stok; ubah = menyelesaikan
        // observasi di UKS & mengelola daftar obat (bersama).
        ['kode' => 'klinik-ikhwan', 'nama' => 'Klinik Ikhwan (kunjungan & stok obat — santri putra)', 'grup' => 'KLINIK'],
        ['kode' => 'klinik-akhwat', 'nama' => 'Klinik Akhwat (kunjungan & stok obat — santri putri)', 'grup' => 'KLINIK'],
        // Laundry dipecah per bagian (3 Nov 2026) — petugas hanya menyentuh cucian santri bagiannya
        // (App\Support\BagianLaundry). lihat = papan & riwayat, buat = menerima cucian, ubah = memajukan
        // proses & menyerahkan, hapus = membatalkan kantong yang masih Diterima.
        // Grup LAIN-LAIN (18 Des 2026): modul di luar grup yang sudah ada.
        ['kode' => 'program-donasi', 'nama' => 'Program Donasi (donasi umum & spesifik di portal wali)', 'grup' => 'LAIN-LAIN'],
        ['kode' => 'laundry-ikhwan', 'nama' => 'Laundry Ikhwan (terima, proses, serahkan — santri putra)', 'grup' => 'LAUNDRY'],
        ['kode' => 'laundry-akhwat', 'nama' => 'Laundry Akhwat (terima, proses, serahkan — santri putri)', 'grup' => 'LAUNDRY'],
        // Hak per TAHAP (1 Des 2026, App\Support\TahapLaundry): menyertai hak bagian di atas; centang Lihat.
        ['kode' => 'laundry-tahap-penerimaan', 'nama' => 'Laundry · Tahap Penerimaan (terima cucian, serahkan ke tim pemeriksaan — centang Lihat)', 'grup' => 'LAUNDRY'],
        ['kode' => 'laundry-tahap-pemeriksaan', 'nama' => 'Laundry · Tahap Pemeriksaan (meja pemeriksaan, konfirmasi serah terima dari penerimaan — centang Lihat)', 'grup' => 'LAUNDRY'],
        ['kode' => 'laundry-tahap-proses', 'nama' => 'Laundry · Tahap Proses (Diproses → Selesai, serahkan ke tim penyerahan — centang Lihat)', 'grup' => 'LAUNDRY'],
        ['kode' => 'laundry-tahap-penyerahan', 'nama' => 'Laundry · Tahap Penyerahan (serahkan ke santri, konfirmasi serah terima dari tim proses — centang Lihat)', 'grup' => 'LAUNDRY'],
        // Dashboard: grafik & angka 12 bulan, termasuk nilai tagihan — hak sendiri, bukan ikut papan.
        ['kode' => 'laundry-dashboard', 'nama' => 'Laundry — Dashboard (pemakaian & tagihan 12 bulan)', 'grup' => 'LAUNDRY'],
        ['kode' => 'laundry-izin', 'nama' => 'Laundry — Izin mengambil cucian tertahan (mendesak, centang Ubah)', 'grup' => 'LAUNDRY'],
        ['kode' => 'laundry-monitor', 'nama' => 'Laundry — Monitor Kelebihan (kuota, tagihan & tunggakan)', 'grup' => 'LAUNDRY'],
        ['kode' => 'laundry-master', 'nama' => 'Laundry — Jenis Pakaian & Pengaturan (tarif, kuota)', 'grup' => 'LAUNDRY'],
        // Keuangan: lihat = daftar per bulan, buat = susun & terbitkan tagihan kelebihan, ubah = kecualikan santri.
        ['kode' => 'laundry-tagihan', 'nama' => 'Laundry — Kuota & Tagihan Kelebihan', 'grup' => 'LAUNDRY'],
        // Kelas/rombel: buat/ubah/hapus = master kelas; ubah juga = menempatkan santri ke kelas.
        ['kode' => 'kelas', 'nama' => 'Kelas (rombel) & Penempatan Kelas', 'grup' => 'DATA SISWA/SANTRI'],
        // Pengunduran diri santri aktif: lihat = membuka daftar. Wali kelas & kepala sekolah ditetapkan di
        // master Kelas/Jenjang; clearance per pihak lewat tiga modul di bawah (admin: ubah = mengeluarkan santri).
        ['kode' => 'absensi-asrama', 'nama' => 'Absensi Asrama dari ISE (data masuk & log kiriman)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan'],
        ['kode' => 'kalender-libur', 'nama' => 'Kalender Libur (per jenjang; dipakai menu Absensi portal wali)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan'],
        ['kode' => 'perizinan', 'nama' => 'Perizinan Insidental (lihat · buat = atas nama wali · ubah = pos keluar/masuk)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan'],
        ['kode' => 'perizinan-tingkat-1', 'nama' => 'Perizinan — persetujuan tingkat 1 (centang Ubah)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan'],
        ['kode' => 'perizinan-tingkat-2', 'nama' => 'Perizinan — persetujuan tingkat 2 (centang Ubah)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan'],
        ['kode' => 'perizinan-pengaturan', 'nama' => 'Perizinan — pengaturan (tingkat persetujuan, batas, tunggakan, penjemput)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan'],
        ['kode' => 'perizinan-jadwal', 'nama' => 'Perizinan Rutin — matriks & jadwal penjengukan/kepulangan (lihat · ubah)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan'],
        ['kode' => 'perizinan-tunggakan', 'nama' => 'Perizinan — izinkan santri yang tertahan tunggakan di pos (centang Ubah)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Absensi dan Perizinan'],
        ['kode' => 'pengunduran-diri', 'nama' => 'Pengunduran Diri Santri (daftar & detail)', 'grup' => 'DATA SISWA/SANTRI'],
        ['kode' => 'clearance-keuangan', 'nama' => 'Clearance Pengunduran Diri — Keuangan', 'grup' => 'DATA SISWA/SANTRI'],
        ['kode' => 'clearance-kesantrian', 'nama' => 'Clearance Pengunduran Diri — Kesantrian', 'grup' => 'DATA SISWA/SANTRI'],
        ['kode' => 'clearance-admin', 'nama' => 'Clearance Pengunduran Diri — Admin Sekolah (surat & pengeluaran)', 'grup' => 'DATA SISWA/SANTRI'],
        // Kartu RFID belanja Wafi Mart: buat = pasang/ganti kartu, ubah = blokir & buka blokir.
        ['kode' => 'kartu-santri', 'nama' => 'Kartu Santri (RFID belanja Wafi Mart)', 'grup' => 'DATA SISWA/SANTRI'],
        // Kantin mitra Wafi Mart (9 Nov 2026): mode batas gabung/pisah, batas kantin bawaan, saklar pilihan wali.
        ['kode' => 'belanja-kantin', 'nama' => 'Belanja Kartu di Kantin (batas & saklar wali)', 'grup' => 'DATA SISWA/SANTRI'],

        // ---- PPSB ----
        ['kode' => 'tahun-ajaran', 'nama' => 'Tahun Ajaran', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        // Urutan mengikuti sidebar: jalur dulu, baru jenis biaya yang tarifnya
        // dibedakan per jalur.
        ['kode' => 'jalur-pendaftaran', 'nama' => 'Jalur Pendaftaran', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        // Berkas wajib/opsional santri baru & pindahan (21 Des 2026).
        ['kode' => 'berkas-pendaftaran', 'nama' => 'Berkas Pendaftaran', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        ['kode' => 'sumber-informasi', 'nama' => 'Sumber Informasi PPSB', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        // Modul sendiri, bukan menumpang PPSB: isinya mengikat wali seperti
        // perjanjian, jadi penulisnya perlu bisa dibatasi ke orang tertentu.
        ['kode' => 'surat-pernyataan', 'nama' => 'Surat Pernyataan Wali', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        // Satu modul untuk master gelombang DAN matriks potongannya: memisahkan
        // haknya hanya melahirkan keadaan aneh — boleh mengisi potongan tapi tak
        // boleh melihat gelombang yang dipotongnya.
        ['kode' => 'potongan-gelombang', 'nama' => 'Gelombang & Potongan Uang Pangkal', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        ['kode' => 'target-santri', 'nama' => 'Target Santri per Tahun Ajaran & Jenjang', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        ['kode' => 'termin-filter', 'nama' => 'Setting Filter Termin Jatuh Tempo', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        // Ujian seleksi (21 Okt 2026): jadwal & isi kartu peserta; absensi = memindai QR kartu + daftar hadir.
        ['kode' => 'jadwal-ujian', 'nama' => 'Jadwal Ujian Seleksi & Kartu Peserta', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        // Wawancara & observasi PPSB (21 Des 2026): template di Setting Awal, sesinya di sub baru Proses Seleksi.
        ['kode' => 'template-wawancara', 'nama' => 'Template Wawancara & Observasi', 'grup' => 'PPSB', 'sub' => 'Setting Awal'],
        ['kode' => 'wawancara-ppsb', 'nama' => 'Wawancara & Observasi Calon (hasil rahasia)', 'grup' => 'PPSB', 'sub' => 'Proses Seleksi'],
        ['kode' => 'absensi-ujian', 'nama' => 'Absensi Ujian Seleksi (pindai QR kartu)', 'grup' => 'PPSB', 'sub' => 'Transaksi'],
        // Turun ke Transaksi bersama menunya: ia mengatur uang, bukan master.
        ['kode' => 'angsuran-uang-pangkal', 'nama' => 'Angsuran Uang Pangkal (Termin & Reminder)', 'grup' => 'PPSB', 'sub' => 'Transaksi'],
        ['kode' => 'pembayaran-ppsb', 'nama' => 'Pembayaran Tagihan PPSB (registrasi & uang pangkal)', 'grup' => 'PPSB', 'sub' => 'Transaksi'],
        ['kode' => 'rekap-pembayaran', 'nama' => 'Rekap Pembayaran Santri', 'grup' => 'PPSB', 'sub' => 'Transaksi'],

        // ---- Kependidikan (kode modulnya tetap `…-kesantrian`, lihat Navigation) ----
        ['kode' => 'spp', 'nama' => 'Penagihan SPP (Penerbitan Tagihan, Prabayar, Auto-debet)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Administrasi'],
        ['kode' => 'tagihan-massal', 'nama' => 'Penagihan Daftar Ulang (massal)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Administrasi'],
        // Membuka LAYAR batch saja. Menyusun & merilis batch sebuah modul tetap
        // menuntut hak modul itu sendiri (spp / tagihan-massal / tagihan-lain),
        // ditegakkan di BatchTagihanController — lihat catatan di sana.
        ['kode' => 'batch-tagihan', 'nama' => 'Batch Tagihan (draft, otorisasi, rilis terjadwal)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Administrasi'],
        // 'buat' = boleh MENJALANKAN/MENERBITKAN; 'lihat' cukup untuk menyusun
        // pratinjau, sehingga petugas bisa memeriksa dulu tanpa bisa mengeksekusi.
        ['kode' => 'kenaikan-tingkat', 'nama' => 'Kenaikan Tingkat & Kelulusan', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Administrasi'],
        // 'buat' = boleh MENERBITKAN NIS; 'ubah' = boleh menyetel formatnya.
        // Dipisah: menyetel format menyentuh seluruh angkatan berikutnya.
        ['kode' => 'nis', 'nama' => 'NIS (format & penerbitan massal)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Administrasi'],

        ['kode' => 'pembayaran-kesantrian', 'nama' => 'Pembayaran SPP & Tagihan Lain', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Transaksi'],
        ['kode' => 'dompet', 'nama' => 'Dompet & Tabungan Santri', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Transaksi'],
        // TANPA MENU sendiri (18 Des 2026): tombol Pengaturan di halaman Dompet & Tabungan. Hak terpisah dari `dompet`
        // supaya mengubah aturan setor tunai & batas belanja seluruh santri tak ikut ke setiap petugas dompet.
        ['kode' => 'pengaturan-dompet', 'nama' => 'Pengaturan Dompet Santri', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Transaksi'],
        // Kesantrian: ubah = menyetujui (boleh nominal lebih kecil) / menolak pengajuan tarik tunai kegiatan.
        ['kode' => 'penarikan-tunai', 'nama' => 'Persetujuan Penarikan Tunai Kegiatan', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Transaksi'],
        // Grupnya sendiri sejak rancangan v2 — dua watak yang cara kerjanya
        // berbeda (laundry berbasis pemakaian, kegiatan berbasis kepesertaan)
        // tak lagi muat sebagai satu baris di antara menu Kependidikan.
        // KODE MODULNYA TETAP `tagihan-lain`: ia tersimpan di `hak_akses_modul`,
        // jadi menggantinya akan memutus hak yang sudah diberikan ke pengguna.
        ['kode' => 'tagihan-lain', 'nama' => 'Tagihan Lain-lain (laundry, ekskul, kegiatan)', 'grup' => 'TAGIHAN LAIN-LAIN', 'sub' => 'Transaksi'],
        // Matriks besaran kegiatan berpeserta (per jenjang). Setoran Laundry & Matriks Tarif
        // Layanan (`setoran-laundry`, `tarif-pemakaian`) dihapus 2 Nov 2026 — laundry kini grup LAUNDRY.
        ['kode' => 'tarif-kepesertaan', 'nama' => 'Matriks Tarif Kegiatan (per jenjang)', 'grup' => 'TAGIHAN LAIN-LAIN', 'sub' => 'Setting Tagihan Lain Lain'],
        // TANPA MENU: dijalankan dari halaman santri, bukan layar tersendiri.
        // Wewenangnya sengaja terpisah dari modul tagihan mana pun — ia mengubah
        // PIUTANG YANG SUDAH DIBUKUKAN, jadi tak boleh ikut hak `ubah` biasa.
        // Diberikan hanya kepada kepala keuangan lewat matriks hak akses.
        ['kode' => 'koreksi-tagihan', 'nama' => 'Koreksi Nominal Tagihan', 'grup' => 'TANPA MENU'],
        // TANPA MENU: centangnya menempel di form input santri. 'buat' = boleh
        // MEMBEBASKAN biaya registrasi seorang calon. Dipisahkan dari hak `buat`
        // modul santri karena keduanya pekerjaan yang berbeda derajatnya:
        // memasukkan data anak itu tugas harian panitia, membatalkan pemasukan
        // bukan. Tanpa hak ini centangnya tidak muncul sama sekali.
        ['kode' => 'pembebasan-registrasi', 'nama' => 'Pembebasan Biaya Registrasi (per santri)', 'grup' => 'TANPA MENU'],
        // 'ubah' = boleh mengoreksi nominal tagihan yang salah ketik. Dipisahkan
        // dari modul `spp` (yang menerbitkan): memeriksa tunggakan adalah pekerjaan
        // harian, menerbitkan tagihan tidak.
        ['kode' => 'kebijakan-khusus', 'nama' => 'Kebijakan Khusus Santri (keringanan, potongan, beasiswa)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Kontrol'],
        ['kode' => 'outstanding-spp', 'nama' => 'Outstanding SPP (tunggakan & koreksi nominal)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Kontrol'],
        ['kode' => 'outstanding-lain', 'nama' => 'Outstanding Tagihan Lain (lain-lain & daftar ulang)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Kontrol'],
        ['kode' => 'penagihan-tunggakan', 'nama' => 'Penagihan Tunggakan (catatan penagihan manual ke wali)', 'grup' => 'KEPENDIDIKAN', 'sub' => 'Kontrol'],

        // ---- Sistem ----
        // 'void-approvals' DIBUANG 2026-07-28: menunya menunjuk /void-approvals
        // yang tak punya rute (404), dan fiturnya memang belum diport — Void/
        // Posting/EditApprovalService sudah ada tapi TIDAK dipanggil controller
        // mana pun, jadi barisnya tak akan pernah tercipta. Service, model, dan
        // tabelnya sengaja DIPERTAHANKAN; daftarkan lagi di sini + Navigation.php
        // saat pemicunya (void/edit/posting di luar wewenang → antre persetujuan)
        // benar-benar disambungkan.

        // ---- Tanpa menu ----
        ['kode' => 'coa-groups', 'nama' => 'Grup COA', 'grup' => 'TANPA MENU'],
        ['kode' => 'edit-approvals', 'nama' => 'Persetujuan Edit', 'grup' => 'TANPA MENU'],
        ['kode' => 'posting-approvals', 'nama' => 'Persetujuan Posting', 'grup' => 'TANPA MENU'],
        // Kewenangan OTORISASI & PENUTUPAN perintah pembayaran. Diwakili modul
        // tersendiri karena sistem hak di sini hanya mengenal empat aksi
        // (lihat/buat/ubah/hapus) — tak ada aksi "otorisasi". Hak `ubah` di sini
        // berarti boleh mengotorisasi dan menutup; berikan hanya ke pejabatnya.
        ['kode' => 'otorisasi-pembayaran', 'nama' => 'Otorisasi Perintah Pembayaran', 'grup' => 'TANPA MENU'],
        // Akun mana yang mengurangi dana bebas dipakai. Mengubahnya mengubah
        // batas seluruh pembayaran — bukan pengaturan untuk semua orang.
        ['kode' => 'pengaturan-dana-bebas', 'nama' => 'Akun Pengurang Dana Bebas', 'grup' => 'TANPA MENU'],
    ];

    /**
     * Urutan tampil grup — sama dengan urutan sidebar.
     *
     * Grup yang TIDAK disebut di sini tetap ikut tampil, tapi melayang ke paling
     * atas: `array_search` mengembalikan false dan false-dikurangi-angka dihitung
     * sebagai 0 (lihat HakAksesController::modulTerurut). Itulah yang terjadi pada
     * TAGIHAN LAIN-LAIN sampai sekarang — barisnya nongol mendahului UMUM.
     * Tiap grup baru WAJIB didaftarkan di sini.
     */
    public const GRUP_ORDER = [
        'UMUM',
        'SETTING AWAL',
        'ANGGARAN',
        'PENGAJUAN PEMBAYARAN',
        'KEUANGAN',
        'HRD',
        'DATA SISWA/SANTRI',
        'PPSB',
        'KEPENDIDIKAN',
        'KLINIK',
        'LAUNDRY',
        'TAGIHAN LAIN-LAIN',
        'LAIN-LAIN',
        'SISTEM',
        'TANPA MENU',
    ];

    /**
     * Urutan sub-grup di dalam grup. Grup tanpa entri di sini (mis. DATA
     * SISWA/SANTRI) menampilkan modulnya sebagai satu deret tanpa sub.
     */
    public const SUB_ORDER = [
        'HRD' => ['Pengaturan', 'Rekrutmen', 'Karyawan', 'Payroll', 'Administrasi'],
        'SETTING AWAL' => ['Setting Umum', 'Setting Biaya'],
        'PENGAJUAN PEMBAYARAN' => ['Pengajuan'],
        'KEUANGAN' => ['Vendor & Customer', 'Aset & Persediaan', 'Transaksi', 'Kewajiban', 'Laporan', 'Pengaturan Payment Gateway', 'Kontrol'],
        'PPSB' => ['Setting Awal', 'Proses Seleksi', 'Transaksi'],
        'KEPENDIDIKAN' => ['Administrasi', 'Transaksi', 'Absensi dan Perizinan', 'Kontrol'],
        'TAGIHAN LAIN-LAIN' => ['Setting Tagihan Lain Lain', 'Transaksi'],
    ];

    /**
     * Rute yang TIDAK digerbangi hak akses modul (wewenangnya di tempat lain).
     */
    public const MODUL_BEBAS = [
        'auth',
        'notification',
        'approval',
        'hak-akses',
        'referensi',
        'budget-realisasi',
    ];

    /**
     * Modul yang hidup di instans ini — matriks hak akses & menu memakai ini, bukan MODUL
     * mentah, supaya modul yang dimatikan (config/instans.php) tak bisa diberikan ke siapa pun.
     *
     * @return list<array{kode:string,nama:string,grup:string,sub?:string}>
     */
    public static function aktif(): array
    {
        $hrd = (bool) config('hrd.aktif');

        return array_values(array_map(function (array $m) use ($hrd) {
            if ($hrd && in_array($m['kode'], self::PINDAH_KE_HRD, true)) {
                $m['grup'] = 'HRD';
                $m['sub'] = 'Karyawan';
            }

            return $m;
        }, array_filter(self::MODUL, fn ($m) => Instans::modulHidup($m['kode']))));
    }

    /**
     * Modul ERP yang tampil di grup HRD (menu & matriks hak akses) saat HRD_AKTIF menyala —
     * keputusan user 14 Des 2026: kode hak tetap, hanya "rumahnya" yang pindah.
     */
    public const PINDAH_KE_HRD = ['karyawan', 'pinjaman-karyawan'];

    /** @return array{kode:string,nama:string,grup:string,sub?:string}|null */
    public static function byKode(string $kode): ?array
    {
        foreach (self::MODUL as $m) {
            if ($m['kode'] === $kode) {
                return $m;
            }
        }

        return null;
    }

    public static function isBebas(string $kode): bool
    {
        return in_array($kode, self::MODUL_BEBAS, true);
    }
}
