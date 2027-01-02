<?php

/*
 * JATI DIRI INSTANS (keputusan user 20 Okt 2026, arah B): satu kode program dipasang sebagai
 * beberapa instans — ERP Al Wafi & ERP Wafi Mart — masing-masing dengan database sendiri.
 * Instans dipilih dari `.env` (INSTANS=…), BUKAN dari layar Pengaturan: jati diri tak boleh
 * tertukar karena salah klik. Bawaannya `alwafi` sehingga ERP yang sudah berjalan tak berubah.
 *
 * Modul yang dimatikan: hilang dari menu & matriks hak akses, dan alamatnya 404 — admin pun.
 * Pemeriksaannya di [[App\Support\Instans::modulHidup]], dipanggil Akses & middleware hak akses.
 */

return [
    'kode' => env('INSTANS', 'alwafi'),

    // Tambahan modul yang dimatikan lewat .env (dipisah koma) — mis. di ERP Al Wafi saat Wafi
    // Mart resmi pindah: MODUL_MATI=pos,shift-kasir,laporan-toko
    'modul_mati_tambahan' => env('MODUL_MATI', ''),

    // PEMISAHAN WAFI MART (keputusan user 20 Okt 2026): di instans Al Wafi, fungsi toko dimatikan
    // karena Wafi Mart sudah berjalan di instansnya sendiri. Yang tetap: kartu santri & pencairan
    // belanja kartu (sisi dompet santri) serta persediaan milik pesantren. Bawaan MATI supaya laptop
    // & test (yang masih menguji kasir di instans bawaan) tak berubah; nyalakan di .env server.
    'wafimart_terpisah' => (bool) env('WAFIMART_TERPISAH', false),

    // PITA INSTANS UJI (14 Nov 2026): teks yang tampil melayang di semua halaman staf, portal, & kasir — supaya
    // instans uji ber-salinan data produksi (uji.erp.al-wafi.sch.id) tak tertukar dengan produksi. Kosong = tak tampil.
    'pita_uji' => env('PITA_UJI', ''),

    'daftar' => [
        'alwafi' => [
            'nama' => 'Al Wafi ERP',
            'subjudul' => 'Al Wafi International Islamic Boarding School',
            'logo' => 'ikon/logo.png',
            // ?v= dinaikkan tiap manifest diubah (10 Des 2026: orientation any) — Chrome menyimpan manifest lama berhari-hari
            // (tanpa Cache-Control) sehingga aplikasi yang dipasang ulang pun masih memakai versi lama.
            'manifest' => '/manifest.json?v=3',
            'portal_wali' => true,
            'grup_mati' => [],
            // Rekonsiliasi kartu berjalan di sisi kasir (instans Wafi Mart) — di sini pemilik dompet, tak dipakai.
            // Mitra kantin (9 Nov 2026) hidup di instans Wafi Mart — dompetnya lewat penghubung.
            // Konsinyasi (30 Nov 2026) milik Wafi Mart — tak dipakai pesantren.
            'modul_mati' => ['rekonsiliasi-kartu', 'penerimaan-al-wafi', 'mitra-kantin', 'konsinyasi'],
            // Berlaku hanya bila `wafimart_terpisah` menyala.
            'modul_mati_bila_toko_terpisah' => ['pos', 'shift-kasir', 'laporan-toko', 'kategori-barang', 'merk-barang', 'tagihan-tempo'],
            'grup_menu_sembunyi_bila_toko_terpisah' => ['WAFI MART'],
            'alamat_mati' => ['mitra'],
            'menu_sembunyi' => [],
            'impor_mati' => [],
            'laporan_unit_toko' => true,
            'pengaturan_santri' => true,
        ],

        'wafimart' => [
            'nama' => 'Wafi Mart ERP',
            'subjudul' => 'Wafi Mart',
            // Logo & ikon sendiri (21 Des 2026): simbol keranjang W dari logo Wafi Mart (sumber: docs/logo-wafimart-asli.jpg).
            'logo' => 'ikon-wafimart/logo.png',
            'manifest' => '/manifest-wafimart.json?v=3',   // ?v= : lihat instans alwafi
            'ikon_apple' => '/ikon-wafimart/apple-touch-icon.png?v=1',
            'favicon' => '/ikon-wafimart/favicon.png?v=1',
            // Palet hijau-emas dari logo (21 Des 2026, permintaan user) — menimpa variabel @theme di app.css,
            // jadi semua kelas bg-brand / text-accent / dst. di instans ini ikut berubah tanpa menyentuh Blade.
            'warna' => [
                'brand' => '#1c633d', 'brand-dark' => '#12442a', 'brand-soft' => '#e6f1ea',
                'accent' => '#d4a843', 'accent-dark' => '#b48a2c', 'accent-soft' => '#fbf3de',
            ],
            // Portal wali, pembayaran online (DOKU), & santri hanya ada di ERP Al Wafi (penerbit dompet santri).
            'portal_wali' => false,
            'grup_mati' => ['DATA SISWA/SANTRI', 'PPSB', 'KEPENDIDIKAN', 'TAGIHAN LAIN-LAIN', 'LAUNDRY', 'KLINIK', 'LAIN-LAIN'],
            'modul_mati' => [
                'dashboard-ppsb', 'dashboard-kesantrian',
                'jenjang', 'tipe-biaya', 'jenis-biaya', 'tarif', 'reminder-tagihan',
                'koreksi-tagihan', 'pembebasan-registrasi',
                // Sisi dompet santri tetap milik Al Wafi; di Wafi Mart diganti penghubung API (fase 3).
                'kartu-santri', 'belanja-kantin', 'sesi-tarik-tunai', 'pencairan-toko',
                // Dana terikat & pertanggungjawabannya khas yayasan nirlaba, bukan minimarket.
                'dana',
                // Payment gateway hanya untuk portal wali (pembayaran tagihan & dompet santri).
                'pg-doku',
                // Program donasi tampil di portal wali, yang tak ada di Wafi Mart.
                'program-donasi',
                // Mutasinya ke tagihan santri & Dompet Wali (2 Jan 2027).
                'rekening-koran', 'kas-belum-jelas',
            ],
            // Rute yang tak dijaga modul tersendiri: awalan alamat (tanpa "/" depan) → 404 & hilang dari menu.
            'alamat_mati' => ['wali', 'doku', 'bsi', 'settlement-doku', 'pencairan-va-bsi', 'payment-gateway', 'program-donasi', 'santri-manual', 'rekening-portal', 'reports/perubahan-aset-neto'],
            // Layar persediaan sudah ada di grup WAFI MART — di instans ini tak perlu kembar di KEUANGAN.
            'menu_sembunyi' => [
                'KEUANGAN|/inventory', 'KEUANGAN|/transfer-persediaan', 'KEUANGAN|/opname-persediaan',
                'KEUANGAN|/lokasi-persediaan', 'KEUANGAN|/kelompok-akun-barang', 'KEUANGAN|/purchase-orders', 'KEUANGAN|/penerimaan-barang',
                'KEUANGAN|/reports/persediaan',
            ],
            'impor_mati' => ['santri-lama', 'kartu-santri'],
            // Seluruh buku instans ini milik Wafi Mart: laporan biasa sudah laporan Wafi Mart,
            // jadi "Laba Rugi Wafi Mart" dkk (tersaring unit) tak perlu.
            'laporan_unit_toko' => false,
            // Isian Pengaturan Perusahaan soal dompet & jajan santri.
            'pengaturan_santri' => false,
        ],
    ],
];
