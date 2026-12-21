{{--
  Penanda PWA — aplikasi bisa dipasang ke layar utama & terbuka tanpa bilah alamat.

  SATU komponen untuk SEMUA halaman, termasuk halaman masuk. Dulu penanda ini
  hanya ada di layout ber-sesi, dan itu merusak dua hal sekaligus di halaman
  masuk: Chrome tak menawarkan "Pasang" karena tak ada manifest yang tertaut,
  dan — jauh lebih parah — `meta[name="pwa"]` yang tak ada terbaca app.js
  sebagai "mati", sehingga halaman masuk MENCABUT pekerja layanan yang sudah
  terpasang. Setiap kali keluar akun atau sesi kedaluwarsa, pemasangannya
  dibongkar sendiri.

  `pwa` dibaca app.js — bila "mati", pekerja layanan yang sudah terpasang justru
  DICABUT saat halaman dimuat. Itu tombol darurat dari sisi server (env
  PWA_AKTIF=false lalu deploy), bukan sesuatu yang perlu disentuh satu per satu
  di ponsel staf.
--}}
{{-- Portal Wali memakai manifest SENDIRI (/manifest-wali.json, lingkup /wali/) supaya terpasang
     sebagai aplikasi terpisah "SANAD Wali" (ikon & nama sendiri, ikonApple) yang langsung membuka beranda wali — bukan dasbor staf. --}}
@props(['manifest' => null, 'judul' => null, 'ikonApple' => null, 'palet' => true])
@php
    // Bawaan per instans (config/instans.php); Portal Wali tetap mengoper manifest, judul & ikonnya sendiri.
    $manifest ??= \App\Support\Instans::manifest();
    $judul ??= \App\Support\Instans::nama();
    $ikonApple ??= \App\Support\Instans::ikonApple();
    $warna = $palet ? \App\Support\Instans::warna() : [];
@endphp
<meta name="pwa" content="{{ config('app.pwa_aktif') ? 'aktif' : 'mati' }}">
<meta name="theme-color" content="{{ $warna['brand'] ?? '#164a9e' }}">
@if ($warna !== [])
    {{-- Palet instans (Wafi Mart, 21 Des 2026). Gaya TANPA @layer selalu mengalahkan @theme Tailwind
         (yang berada di layer theme), jadi urutan terhadap app.css tak berpengaruh. --}}
    <style>:root { @foreach ($warna as $nama => $hex)--color-{{ $nama }}: {{ $hex }}; @endforeach }</style>
@endif
@if ($palet && \App\Support\Instans::favicon())
    <link rel="icon" type="image/png" href="{{ \App\Support\Instans::favicon() }}">
@endif
<link rel="manifest" href="{{ $manifest }}">
{{-- `?v=` = versi ikon: server mengirim /ikon/ dengan max-age 7 hari, jadi nama yang sama
     membuat HP memakai gambar lama. Naikkan bersama manifest*.json tiap ikon diganti. --}}
<link rel="apple-touch-icon" href="{{ $ikonApple }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ $judul }}">
