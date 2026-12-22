{{-- Tab Sesi | Rekap di PPSB › Proses Seleksi › Wawancara (22 Des 2026). --}}
<div class="flex gap-1 rounded-xl bg-gray-200 p-1 text-sm sm:inline-flex">
    <a href="{{ route('wawancara.index') }}" @class(['rounded-lg px-4 py-1.5', 'bg-white font-semibold text-gray-900 shadow-sm' => $aktif === 'sesi', 'text-gray-600 hover:text-gray-900' => $aktif !== 'sesi'])>Sesi</a>
    <a href="{{ route('wawancara.rekap') }}" @class(['rounded-lg px-4 py-1.5', 'bg-white font-semibold text-gray-900 shadow-sm' => $aktif === 'rekap', 'text-gray-600 hover:text-gray-900' => $aktif !== 'rekap'])>Rekap</a>
</div>
