@props(['nama', 'kelas' => 'h-6 w-6'])
{{-- Ikon garis Portal Wali (24×24, gaya SANAD Wali). Nama yang tak dikenal = lingkaran. --}}
@php
    $jalur = [
        'beranda' => 'M3 11l9-7 9 7v9a1 1 0 01-1 1h-5v-6H9v6H4a1 1 0 01-1-1z',
        'dompet' => 'M3 7.5A2.5 2.5 0 015.5 5H18v4M3 7.5V17a2 2 0 002 2h15V9H5.5A2.5 2.5 0 013 7.5zM16 14h.01',
        'tagihan' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3',
        'profil' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM5 20a7 7 0 0114 0',
        'data' => 'M3 5h18v14H3zM9 12a2 2 0 100-4 2 2 0 000 4zM5.5 16a3.5 3.5 0 017 0M15 9h3M15 13h3',
        'donasi' => 'M12 20s-7-4.4-9.2-8.6A4.8 4.8 0 0112 6.2a4.8 4.8 0 019.2 5.2C19 15.6 12 20 12 20z',
        'lonceng' => 'M6 9a6 6 0 1112 0c0 6 3 8 3 8H3s3-2 3-8zM10 21a2 2 0 004 0',
        'anak' => 'M9 11a4 4 0 100-8 4 4 0 000 8zM2 21a7 7 0 0114 0M16 4a3.5 3.5 0 010 7M22 21a6 6 0 00-4-5.6',
        'psb' => 'M9 3h6v3H9zM7 4.5H5V21h14V4.5h-2M9 11h6M9 15h4',
        'isi' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 8v8M8 12h8',
        'riwayat' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
        'absensi' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM8 12l3 3 5-6',
        'kembali' => 'M15 18l-6-6 6-6',
        'laundry' => 'M5 3h14a1 1 0 011 1v16a1 1 0 01-1 1H5a1 1 0 01-1-1V4a1 1 0 011-1zM4 7h16M7.5 5h.01M10.5 5h.01M12 18a4 4 0 100-8 4 4 0 000 8z',
        'kanan' => 'M9 6l6 6-6 6',
        'perangkat' => 'M8 2h8a1 1 0 011 1v18a1 1 0 01-1 1H8a1 1 0 01-1-1V3a1 1 0 011-1zM11 18h2',
        'keluar' => 'M15 4h4v16h-4M10 8l4 4-4 4M14 12H4',
        'kalender' => 'M5 5h14v15H5zM5 9h14M9 3v4M15 3v4M9 13h2M13 13h2M9 16h2',
        'bulan' => 'M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z',
        'bank' => 'M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 21h18',
        'unggah' => 'M12 16V4M7 9l5-5 5 5M5 20h14',
        'otomatis' => 'M20 11a8 8 0 10-2.3 5.7M20 4v7h-7',
        'kartu' => 'M3 6h18v12H3zM3 10h18M7 15h4',
        // Bulan sabit (lambang pertolongan pertama, permintaan user 21 Okt 2026) — digambar PENUH, lihat $penuh.
        'klinik' => 'M16.36 4.52A9.5 9.5 0 1 0 16.36 19.48A7.6 7.6 0 1 1 16.36 4.52Z',
        'menu' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
        'bantuan' => 'M4 5h16v11H10l-5 4v-4H4zM10 9a2 2 0 113 1.7c-.6.4-1 .8-1 1.5M12 14h.01',
        // Menu akademik dari ISE (14 Nov 2026).
        'akademik' => 'M4 19V5a2 2 0 012-2h13v16H6a2 2 0 00-2 2zM19 19v2H6M8 7h7M8 11h5',
        'prestasi' => 'M12 15a6 6 0 100-12 6 6 0 000 12zM8.5 14L7 21l5-3 5 3-1.5-7',
        'umpan_balik' => 'M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12zM8 11h8M8 14h5',
        'kegiatan' => 'M5 21V4M5 4h11l-2 4 2 4H5',
        'penilaian' => 'M9 4h6v3H9zM7 5.5H5V21h14V5.5h-2M9 13l2 2 4-4',
    ];
@endphp
@php $penuh = in_array($nama, ['klinik'], true); @endphp
{{-- Ikon berarah dicerminkan saat bahasa kanan-ke-kiri (Arab): "kembali" menunjuk ke kanan. --}}
<svg {{ $attributes->merge(['class' => $kelas.(in_array($nama, ['kembali', 'kanan', 'keluar'], true) ? ' rtl:-scale-x-100' : '')]) }} fill="{{ $penuh ? 'currentColor' : 'none' }}" stroke="{{ $penuh ? 'none' : 'currentColor' }}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $jalur[$nama] ?? 'M12 21a9 9 0 100-18 9 9 0 000 18z' }}"/></svg>
