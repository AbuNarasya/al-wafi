<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    | Payment gateway DOKU (DOKU Checkout, non-SNAP) untuk Portal Wali — keputusan user
    | 16 Des 2026 (menggantikan Midtrans): Virtual Account SAJA, biaya ditanggung wali.
    |
    | `biaya_va` = angka awal tarif VA sebelum diatur di Pengaturan Perusahaan. Ikuti tarif
    | di kontrak DOKU (termasuk PPN); yang dipungut dari wali harus sama dengan yang dipotong
    | DOKU, kalau tidak saldo akun titipan biaya admin tak kembali ke nol.
    | `metode_va` = payment_method_types DOKU Checkout yang ditawarkan ke wali.
    */
    'doku' => [
        'client_id' => env('DOKU_CLIENT_ID'),
        'secret_key' => env('DOKU_SECRET_KEY'),
        'production' => (bool) env('DOKU_PRODUCTION', false),
        'biaya_va' => (int) env('DOKU_BIAYA_VA', 4440),
        'kedaluwarsa_jam' => (int) env('DOKU_KEDALUWARSA_JAM', 24),
        // Rekening DOKU (kas/rekening tersendiri) & titipan biaya admin dari wali.
        'kode_rekening' => env('DOKU_KODE_REKENING', '1.1.01.003'),
        'akun_biaya' => env('DOKU_AKUN_BIAYA', '2.1.01.010'),
        'metode_va' => array_values(array_filter(array_map('trim', explode(',', (string) env('DOKU_METODE_VA',
            'VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI,VIRTUAL_ACCOUNT_BCA,VIRTUAL_ACCOUNT_BANK_MANDIRI,VIRTUAL_ACCOUNT_BRI,VIRTUAL_ACCOUNT_BNI,VIRTUAL_ACCOUNT_BANK_PERMATA,VIRTUAL_ACCOUNT_BANK_CIMB'))))),
    ],

    // VA BSI host-to-host lewat Maja (24 Des 2026) — App\Services\PembayaranOnline\KlienMaja. Kunci hanya di `.env`
    // (pasang lewat deploy/pasang-kunci-bsi.sh). MAJA_GRANT: client_credentials (PDF v2.2) atau password (Postman).
    'maja' => [
        'client_id' => env('MAJA_CLIENT_ID'),
        'client_secret' => env('MAJA_CLIENT_SECRET'),
        'grant' => env('MAJA_GRANT', 'client_credentials'),
        'username' => env('MAJA_USERNAME'),
        'password' => env('MAJA_PASSWORD'),
        'url' => env('MAJA_URL'),
        'token_url' => env('MAJA_TOKEN_URL'),
        'production' => (bool) env('MAJA_PRODUCTION', false),
    ],

    // Asisten bantuan AI portal wali (11 Nov 2026) — kunci API paket gratis; kosong = penyedia itu tak terpakai
    // (asisten jatuh ke pencarian artikel saja). Penyedia aktif & model dipilih di layar Pengaturan Asisten Wali.
    'asisten_wali' => [
        'groq_key' => env('GROQ_API_KEY'),
        'gemini_key' => env('GEMINI_API_KEY'),
    ],

    // Penerima kiriman ISE (absensi asrama, dst.) — kosong = pintunya mati (404). Lihat docs/integrasi-ise-absensi.md.
    'ise' => [
        'token' => env('ISE_TOKEN'),
        'ip' => env('ISE_IP'),
        // Data wali santri untuk ISE (migrasi saldo MyWafi, 29 Des 2026) — kunci terpisah, kosong = pintunya mati.
        // Pasang & cabut lewat deploy/kunci-walsan-ise.sh.
        'kunci_walsan' => env('ISE_KUNCI_WALSAN'),
        'ip_walsan' => env('ISE_IP_WALSAN'),

        // API My Al Wafi (keputusan user 13–14 Nov 2026): portal wali MEMBACA LANGSUNG histori ISE (tanpa disimpan),
        // ERP MENGIRIM biodata santri. Kunci hanya di .env server — tak pernah ke browser. Lihat App\Services\PortalWali\HistoriIse.
        'url' => env('ISE_URL', 'https://my.al-wafi.sch.id/api/all'),
        'kunci_baca' => env('ISE_KUNCI_BACA'),
        'kunci_ubah' => env('ISE_KUNCI_UBAH'),
        // Kunci baca saldo dompet Legacy (29 Des 2026), terpisah dari kunci baca histori. Lihat App\Services\Ise\SaldoLegacy.
        'kunci_dompet' => env('ISE_KUNCI_DOMPET'),
        // Menu akademik portal: mati | uji (hanya keluarga bertanda akun uji) | semua.
        'histori' => env('ISE_HISTORI', 'mati'),
        // Pengiriman biodata ERP → ISE: mati | uji (hanya santri bernama berawalan "UJI") | semua.
        'sinkron' => env('ISE_SINKRON', 'mati'),
        // Kiriman nomor kartu ke ISE (10 Des 2026): true (bawaan) = dry_run, ISE hanya memeriksa & tak menulis.
        'sinkron_coba' => filter_var(env('ISE_SINKRON_COBA', true), FILTER_VALIDATE_BOOL),
        'batas_detik' => (int) env('ISE_BATAS_DETIK', 5),
        'cache_menit' => (int) env('ISE_CACHE_MENIT', 5),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
