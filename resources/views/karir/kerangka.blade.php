{{-- Kerangka halaman PUBLIK lowongan kerja (HRD tahap F), tanpa akun. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — {{ \App\Support\Instans::subjudul() }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-100">
@include('partials.pita-uji')
    <header class="bg-brand-dark px-4 py-6 text-center">
        <a href="{{ route('karir.index') }}" class="inline-block">
            <x-logo class="mx-auto mb-2 h-16 w-16 rounded-2xl text-2xl" />
            <span class="block text-lg font-semibold text-white">Lowongan Kerja</span>
            <span class="block text-sm text-slate-300">{{ \App\Support\Instans::subjudul() }}</span>
        </a>
    </header>
    <main class="mx-auto max-w-2xl space-y-4 p-4 pb-16">@yield('isi')</main>
</body>
</html>
