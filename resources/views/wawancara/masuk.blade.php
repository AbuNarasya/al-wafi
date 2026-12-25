<!doctype html>
{{-- Ketik kode masuk 6 digit dari layar PPSB (laptop tanpa kamera) — 22 Des 2026. --}}
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Wawancara PPSB — Masuk dengan kode</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-100 p-4">
    <form method="POST" action="{{ route('wawancara_link.tukar') }}" class="w-full max-w-sm rounded-xl bg-white p-6 text-center shadow-sm" data-no-confirm>
        @csrf
        <p class="text-lg font-bold text-gray-900">Wawancara PPSB</p>
        <p class="mt-1 text-sm text-gray-600">Ketik kode 6 digit yang tampil di layar petugas PPSB.</p>
        @if (session('error'))
            <p class="mt-3 rounded-lg bg-red-50 p-2 text-sm text-red-800">{{ session('error') }}</p>
        @endif
        <input name="kode" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus placeholder="000 000"
               class="mt-4 w-full rounded-lg border border-gray-300 px-4 py-3 text-center font-mono text-2xl tracking-[0.3em] focus:border-brand focus:ring-brand">
        <button class="mt-3 w-full rounded-lg bg-brand py-3 text-sm font-bold text-white">Masuk</button>
        <p class="mt-3 text-xs text-gray-500">Kode berlaku 10 menit dan hanya sekali pakai. Perangkat ini akan terikat ke sesi wawancara tersebut.</p>
    </form>
</body>
</html>