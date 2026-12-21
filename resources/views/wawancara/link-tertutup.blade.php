<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Wawancara PPSB</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-100 p-4">
    <div class="max-w-sm rounded-xl bg-white p-6 text-center shadow-sm">
        <p @class(['text-4xl', 'text-emerald-600' => $berhasil, 'text-gray-400' => ! $berhasil])>{{ $berhasil ? '✓' : '🔒' }}</p>
        <p class="mt-3 text-sm text-gray-700">{{ $pesan }}</p>
    </div>
</body>
</html>
