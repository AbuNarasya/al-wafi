{{-- Halaman PUBLIK verifikasi email slip gaji (HRD Fase 8b) — karyawan membuka tautan dari email, tanpa akun. --}}
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex">
    <title>Verifikasi Email Slip Gaji — {{ \App\Support\Instans::nama() }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex h-full items-center justify-center bg-brand-dark p-4">
@include('partials.pita-uji')
    <div class="w-full max-w-sm">
        <div class="mb-6 text-center">
            <x-logo class="mx-auto mb-3 h-20 w-20 rounded-2xl text-3xl" />
            <h1 class="text-xl font-semibold text-white">Email Slip Gaji</h1>
            <p class="text-sm text-slate-300">{{ \App\Support\Instans::nama() }}</p>
        </div>

        <div class="space-y-4 rounded-xl bg-white p-6 shadow-xl">
            @if ($selesai)
                <div class="rounded border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800">
                    Terima kasih, {{ $selesai }}. Email Anda sudah terverifikasi. Slip gaji berikutnya dikirim ke email ini
                    dan dibuka dengan sandi yang baru saja Anda buat — simpan baik-baik.
                </div>
            @elseif (! $tautan)
                <div class="rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                    Tautan ini sudah tidak berlaku — kedaluwarsa, sudah dipakai, atau sudah diganti tautan yang lebih baru.
                    Minta HRD mengirim tautan verifikasi baru.
                </div>
            @else
                <form method="POST" action="{{ route('slip_email.simpan', $token) }}" data-no-confirm class="space-y-4">
                    @csrf
                    <p class="text-sm text-gray-600">Untuk: <strong>{{ $tautan->karyawan?->nama }}</strong></p>
                    <p class="text-sm text-gray-600">Buat <strong>sandi pembuka PDF slip gaji</strong>. Setiap slip yang dikirim ke email ini hanya bisa dibuka dengan sandi ini.</p>
                    <div>
                        <label for="sandi" class="mb-1 block text-sm font-medium text-gray-700">Sandi PDF</label>
                        <input id="sandi" name="sandi" type="password" required minlength="{{ \App\Services\Hrd\EmailSlip::SANDI_MIN }}" maxlength="32" autocomplete="new-password"
                               class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-brand focus:ring-brand">
                        @error('sandi')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="sandi_confirmation" class="mb-1 block text-sm font-medium text-gray-700">Ulangi sandi</label>
                        <input id="sandi_confirmation" name="sandi_confirmation" type="password" required autocomplete="new-password"
                               class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-brand focus:ring-brand">
                    </div>
                    <p class="text-xs text-gray-500">{{ \App\Services\Hrd\EmailSlip::SANDI_MIN }}–32 karakter. Jangan memakai sandi email Anda. Lupa sandi nanti? Minta HRD mengirim ulang tautan verifikasi.</p>
                    <button type="submit" class="w-full rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Verifikasi & simpan sandi</button>
                </form>
            @endif
        </div>
    </div>
</body>
</html>
